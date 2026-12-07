<?php
/**
 * Хранение. Таблицы: {prefix}lean_redirects (source → target, code, hits, last_hit, note),
 * {prefix}lean_redirects_404 (path, hits, first_seen, last_seen, referer).
 * source — путь от корня сайта без «/» по краям, в нижнем регистре (если не отключено), без query.
 * Маска: source оканчивается на «*» — совпадение по началу; «*» в target заменяется остатком пути.
 * Маски (их обычно мало) держим в автозагружаемой опции, точные адреса ищем по первичному ключу.
 */
defined('ABSPATH') || exit;

class Lean_Redirects_Store {

	const CODES = [301, 302, 307, 308, 410];

	public static function t()   { global $wpdb; return $wpdb->prefix . 'lean_redirects'; }
	public static function t404() { global $wpdb; return $wpdb->prefix . 'lean_redirects_404'; }

	public static function settings() {
		return array_merge([
			'ignore_case' => true, 'keep_query' => true, 'count_hits' => true,
			'log_404' => true, 'log_days' => 90, 'log_max' => 5000,
			'log_ignore' => "\\.(php|env|git|sql|bak|zip|tar|gz|ini|log)(/|$)\nwp-login|xmlrpc|wp-admin|/\\.well-known/\n\\.(jpe?g|png|gif|webp|svg|ico|css|js|map|woff2?)$",
		], (array) get_option('lean_redirects_settings', []));
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta("CREATE TABLE " . self::t() . " (
			source varchar(255) NOT NULL,
			target varchar(1000) NOT NULL DEFAULT '',
			code smallint NOT NULL DEFAULT 301,
			hits bigint unsigned NOT NULL DEFAULT 0,
			last_hit datetime NULL,
			note varchar(255) NOT NULL DEFAULT '',
			created datetime NOT NULL,
			PRIMARY KEY  (source)
		) $c;");
		dbDelta("CREATE TABLE " . self::t404() . " (
			path varchar(255) NOT NULL,
			hits bigint unsigned NOT NULL DEFAULT 1,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			referer varchar(500) NOT NULL DEFAULT '',
			PRIMARY KEY  (path),
			KEY last_seen (last_seen)
		) $c;");
		update_option('lean_redirects_db', LEAN_REDIRECTS_VERSION);
		if (!wp_next_scheduled('lean_redirects_prune')) wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'lean_redirects_prune');
	}

	/** Адрес (полный, путь, с query) → ключ: путь от корня сайта без «/» по краям. */
	public static function normalize($url) {
		$url = trim((string) $url);
		if (preg_match('~^https?://~i', $url)) $url = (string) wp_parse_url($url, PHP_URL_PATH);
		$url = (string) strtok($url, '?#');
		$path = rawurldecode($url);
		$home = trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
		$path = trim($path, '/');
		if ($home !== '' && ($path === $home || strpos($path, $home . '/') === 0)) $path = trim(substr($path, strlen($home)), '/');
		if (self::settings()['ignore_case']) $path = mb_strtolower($path);
		return mb_substr($path, 0, 255);
	}

	public static function find($path) {
		global $wpdb;
		$row = $wpdb->get_row($wpdb->prepare('SELECT source, target, code FROM ' . self::t() . ' WHERE source=%s', $path));
		if ($row) return $row;
		foreach ((array) get_option('lean_redirects_wild', []) as $src => [$target, $code]) {
			$pre = substr($src, 0, -1);
			if ($pre === '' || strpos($path, $pre) === 0) {
				return (object) ['source' => $src, 'target' => str_replace('*', substr($path, strlen($pre)), $target), 'code' => $code];
			}
		}
		return null;
	}

	public static function hit($source) {
		global $wpdb;
		$wpdb->query($wpdb->prepare('UPDATE ' . self::t() . ' SET hits=hits+1, last_hit=%s WHERE source=%s', current_time('mysql'), $source));
	}

	/** @return true|string — ошибка текстом. После серии save() с масками (*) — rebuild_wild(). */
	public static function save($source, $target, $code, $note = '', $orig = null) {
		global $wpdb;
		$source = self::normalize($source);
		$code = (int) $code;
		$target = trim((string) $target);
		if ($source === '') return 'Пустой старый адрес (главную переадресовать нельзя).';
		if (!in_array($code, self::CODES, true)) return 'Неизвестный код ответа.';
		if ($code !== 410 && $target === '') return 'Не указан новый адрес.';
		if ($code !== 410 && !preg_match('~^https?://~i', $target)) $target = '/' . ltrim($target, '/');
		if ($code !== 410 && self::normalize($target) === $source && strpos($target, '*') === false && !preg_match('~^https?://~i', $target)) return 'Адрес ведёт сам на себя.';
		if ($orig !== null && $orig !== $source) $wpdb->delete(self::t(), ['source' => $orig]);
		$wpdb->query($wpdb->prepare('INSERT INTO ' . self::t() . ' (source, target, code, note, created) VALUES (%s, %s, %d, %s, %s)
			ON DUPLICATE KEY UPDATE target=VALUES(target), code=VALUES(code), note=VALUES(note)',
			$source, $code === 410 ? '' : esc_url_raw($target), $code, mb_substr(sanitize_text_field($note), 0, 255), current_time('mysql')));
		$wpdb->delete(self::t404(), ['path' => $source]);
		return true;
	}

	public static function delete(array $sources) {
		global $wpdb;
		foreach ($sources as $s) $wpdb->delete(self::t(), ['source' => $s]);
		self::rebuild_wild();
	}

	public static function rebuild_wild() {
		global $wpdb;
		$w = [];
		foreach ($wpdb->get_results('SELECT source, target, code FROM ' . self::t() . " WHERE source LIKE '%*'") as $r) $w[$r->source] = [$r->target, (int) $r->code];
		uksort($w, fn($a, $b) => strlen($b) - strlen($a));   // длинные маски точнее — первыми
		update_option('lean_redirects_wild', $w, true);
		do_action('lean_redirects_changed');
	}

	public static function log404($path, $referer) {
		global $wpdb;
		$s = self::settings();
		foreach (preg_split('/\R/', (string) $s['log_ignore']) as $rx) {
			$rx = trim($rx);
			if ($rx !== '' && @preg_match('~' . str_replace('~', '\~', $rx) . '~i', '/' . $path)) return;
		}
		$now = current_time('mysql');
		$wpdb->query($wpdb->prepare('INSERT INTO ' . self::t404() . ' (path, hits, first_seen, last_seen, referer) VALUES (%s, 1, %s, %s, %s)
			ON DUPLICATE KEY UPDATE hits=hits+1, last_seen=VALUES(last_seen), referer=IF(VALUES(referer)="", referer, VALUES(referer))',
			$path, $now, $now, mb_substr($referer, 0, 500)));
	}

	/** Раз в сутки: старше log_days — удалить, больше log_max — оставить самые частые. */
	public static function prune() {
		global $wpdb;
		$s = self::settings();
		$wpdb->query($wpdb->prepare('DELETE FROM ' . self::t404() . ' WHERE last_seen < %s', gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS * max(1, (int) $s['log_days']))));
		$n = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . self::t404());
		$max = max(100, (int) $s['log_max']);
		if ($n > $max) $wpdb->query('DELETE FROM ' . self::t404() . ' ORDER BY hits ASC, last_seen ASC LIMIT ' . ($n - $max));
	}
}
