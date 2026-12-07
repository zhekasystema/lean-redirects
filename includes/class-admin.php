<?php
/** Админка: Инструменты → «Переадресации» — список, журнал 404, импорт/экспорт CSV, настройки. */
defined('ABSPATH') || exit;

class Lean_Redirects_Admin {

	const PAGE = 'lean-redirects';
	const PER = 50;

	public static function cap() {
		return apply_filters('lean_redirects_capability', 'manage_options');
	}

	public static function init() {
		add_action('admin_menu', fn() => add_management_page('Переадресации', 'Переадресации', self::cap(), self::PAGE, [__CLASS__, 'page']));
		foreach (['save', 'delete', 'log_delete', 'log_clear', 'import', 'export', 'settings'] as $a) {
			add_action('admin_post_lean_redirects_' . $a, function () use ($a) {
				if (!current_user_can(self::cap())) wp_die('Нет прав.');
				check_admin_referer('lean_redirects_' . $a);
				call_user_func([__CLASS__, 'do_' . $a]);
			});
		}
		add_filter('plugin_action_links_' . plugin_basename(LEAN_REDIRECTS_FILE), function ($l) {
			array_unshift($l, '<a href="' . esc_url(self::url()) . '">Переадресации</a>');
			return $l;
		});
	}

	private static function url($args = []) {
		return add_query_arg(array_merge(['page' => self::PAGE], $args), admin_url('tools.php'));
	}

	private static function back($args) {
		wp_safe_redirect(self::url($args));
		exit;
	}

	private static function form_open($action) {
		echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" enctype="multipart/form-data">';
		wp_nonce_field('lean_redirects_' . $action);
		echo '<input type="hidden" name="action" value="lean_redirects_' . esc_attr($action) . '">';
	}

	private static function code_label($c) {
		return [301 => '301 навсегда', 302 => '302 временно', 307 => '307 временно', 308 => '308 навсегда', 410 => '410 удалено'][(int) $c] ?? $c;
	}

	public static function page() {
		if (!current_user_can(self::cap())) return;
		global $wpdb;
		$tab = sanitize_key($_GET['tab'] ?? 'list');
		$n404 = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Lean_Redirects_Store::t404());
		$tabs = ['list' => 'Переадресации', '404' => 'Журнал 404' . ($n404 ? " ($n404)" : ''), 'import' => 'Импорт и экспорт', 'settings' => 'Настройки'];
		echo '<div class="wrap"><h1>Переадресации</h1><nav class="nav-tab-wrapper">';
		foreach ($tabs as $k => $v) echo '<a class="nav-tab' . ($tab === $k ? ' nav-tab-active' : '') . '" href="' . esc_url(self::url(['tab' => $k])) . '">' . esc_html($v) . '</a>';
		echo '</nav>';
		if (isset($_GET['msg'])) {
			$m = sanitize_text_field(wp_unslash($_GET['msg']));
			$err = !empty($_GET['err']);
			echo '<div class="notice notice-' . ($err ? 'error' : 'success') . ' is-dismissible"><p>' . esc_html($m) . '</p></div>';
		}
		call_user_func([__CLASS__, 'tab_' . (isset($tabs[$tab]) ? $tab : 'list')]);
		echo '</div>';
	}

	private static function tab_list() {
		global $wpdb;
		$T = Lean_Redirects_Store::t();
		$edit = isset($_GET['edit']) ? $wpdb->get_row($wpdb->prepare("SELECT * FROM $T WHERE source=%s", wp_unslash($_GET['edit']))) : null;
		$src = $edit ? $edit->source : sanitize_text_field(wp_unslash($_GET['add'] ?? ''));
		echo '<h2>' . ($edit ? 'Изменить переадресацию' : 'Новая переадресация') . '</h2>';
		self::form_open('save');
		if ($edit) echo '<input type="hidden" name="orig" value="' . esc_attr($edit->source) . '">';
		echo '<table class="form-table"><tbody>'
			. '<tr><th><label for="lr-s">Старый адрес</label></th><td><input id="lr-s" class="large-text code" name="source" value="' . esc_attr($src) . '" placeholder="/old/page.html или https://site.ru/old/… ; маска: /old/*" required>'
			. '<p class="description">Путь от корня сайта; можно вставить полный адрес. Регистр и «/» по краям не важны. <code>*</code> в конце — все адреса с этим началом.</p></td></tr>'
			. '<tr><th><label for="lr-t">Новый адрес</label></th><td><input id="lr-t" class="large-text code" name="target" value="' . esc_attr($edit->target ?? '') . '" placeholder="/new/page/ или https://…">'
			. '<p class="description">Для маски: <code>*</code> в новом адресе заменится остатком старого (<code>/old/*</code> → <code>/new/*</code>). Для 410 не нужен.</p></td></tr>'
			. '<tr><th><label for="lr-c">Код</label></th><td><select id="lr-c" name="code">';
		foreach (Lean_Redirects_Store::CODES as $c) echo '<option value="' . $c . '"' . selected((int) ($edit->code ?? 301), $c, false) . '>' . esc_html(self::code_label($c)) . '</option>';
		echo '</select> <span class="description">301 — адрес сменился навсегда (обычный случай при переезде); 410 — страницы больше нет.</span></td></tr>'
			. '<tr><th><label for="lr-n">Заметка</label></th><td><input id="lr-n" class="regular-text" name="note" value="' . esc_attr($edit->note ?? '') . '"></td></tr>'
			. '</tbody></table>';
		submit_button($edit ? 'Сохранить' : 'Добавить', 'primary', 'submit', false);
		if ($edit) echo ' <a class="button" href="' . esc_url(self::url()) . '">Отмена</a>';
		echo '</form><hr>';

		$q = sanitize_text_field(wp_unslash($_GET['s'] ?? ''));
		$pg = max(1, (int) ($_GET['paged'] ?? 1));
		$where = $q === '' ? '' : $wpdb->prepare(' WHERE source LIKE %s OR target LIKE %s OR note LIKE %s', ...array_fill(0, 3, '%' . $wpdb->esc_like($q) . '%'));
		$total = (int) $wpdb->get_var("SELECT COUNT(*) FROM $T$where");
		$rows = $wpdb->get_results("SELECT * FROM $T$where ORDER BY created DESC, source LIMIT " . self::PER . ' OFFSET ' . (($pg - 1) * self::PER));
		echo '<form method="get"><input type="hidden" name="page" value="' . self::PAGE . '"><p class="search-box"><input type="search" name="s" value="' . esc_attr($q) . '" placeholder="адрес или заметка"> <button class="button">Найти</button></p></form>';
		echo '<p>Всего: ' . number_format_i18n($total) . '</p>';
		self::form_open('delete');
		echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" onclick="this.closest(\'table\').querySelectorAll(\'tbody input[type=checkbox]\').forEach(c=>c.checked=this.checked)"></td><th>Старый адрес</th><th>Новый адрес</th><th>Код</th><th>Переходов</th><th>Последний</th><th>Заметка</th></tr></thead><tbody>';
		if (!$rows) echo '<tr><td colspan="7">Пусто.</td></tr>';
		foreach ($rows as $r) {
			$to = $r->code == 410 ? '—' : '<a href="' . esc_url(preg_match('~^https?://~', $r->target) ? $r->target : home_url($r->target)) . '" target="_blank">' . esc_html($r->target) . '</a>';
			echo '<tr><th class="check-column"><input type="checkbox" name="sources[]" value="' . esc_attr($r->source) . '"></th>'
				. '<td><code>/' . esc_html($r->source) . '</code><div class="row-actions"><a href="' . esc_url(self::url(['edit' => $r->source])) . '">Изменить</a> | <a href="' . esc_url(home_url('/' . $r->source)) . '" target="_blank">Проверить</a></div></td>'
				. '<td>' . $to . '</td><td>' . (int) $r->code . '</td><td>' . number_format_i18n((int) $r->hits) . '</td>'
				. '<td>' . esc_html($r->last_hit ? mysql2date('d.m.Y H:i', $r->last_hit) : '—') . '</td><td>' . esc_html($r->note) . '</td></tr>';
		}
		echo '</tbody></table><p><button class="button" onclick="return confirm(\'Удалить отмеченные?\')">Удалить отмеченные</button></p></form>';
		self::pager($total, $pg, ['s' => $q]);
	}

	private static function pager($total, $pg, $args) {
		$pages = (int) ceil($total / self::PER);
		if ($pages < 2) return;
		echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links([
			'base' => add_query_arg(array_merge($args, ['paged' => '%#%']), self::url($args)), 'format' => '',
			'current' => $pg, 'total' => $pages,
		]) . '</div></div>';
	}

	private static function tab_404() {
		global $wpdb;
		$T = Lean_Redirects_Store::t404();
		$pg = max(1, (int) ($_GET['paged'] ?? 1));
		$total = (int) $wpdb->get_var("SELECT COUNT(*) FROM $T");
		$rows = $wpdb->get_results("SELECT * FROM $T ORDER BY hits DESC, last_seen DESC LIMIT " . self::PER . ' OFFSET ' . (($pg - 1) * self::PER));
		$s = Lean_Redirects_Store::settings();
		echo '<p>Адреса, по которым посетители и роботы получили «страница не найдена». Частые — повод сделать переадресацию. '
			. ($s['log_404'] ? 'Записи старше ' . (int) $s['log_days'] . ' дн. удаляются сами.' : '<strong>Журнал выключен в настройках.</strong>') . '</p>';
		self::form_open('log_delete');
		echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" onclick="this.closest(\'table\').querySelectorAll(\'tbody input[type=checkbox]\').forEach(c=>c.checked=this.checked)"></td><th>Адрес</th><th>Раз</th><th>Последний</th><th>Первый</th><th>Откуда пришли</th></tr></thead><tbody>';
		if (!$rows) echo '<tr><td colspan="6">Пусто.</td></tr>';
		foreach ($rows as $r) {
			echo '<tr><th class="check-column"><input type="checkbox" name="paths[]" value="' . esc_attr($r->path) . '"></th>'
				. '<td><code>/' . esc_html($r->path) . '</code><div class="row-actions"><a href="' . esc_url(self::url(['add' => '/' . $r->path])) . '">Переадресовать</a> | <a href="' . esc_url(home_url('/' . $r->path)) . '" target="_blank">Открыть</a></div></td>'
				. '<td>' . number_format_i18n((int) $r->hits) . '</td><td>' . esc_html(mysql2date('d.m.Y H:i', $r->last_seen)) . '</td><td>' . esc_html(mysql2date('d.m.Y', $r->first_seen)) . '</td>'
				. '<td>' . ($r->referer ? '<a href="' . esc_url($r->referer) . '" target="_blank" rel="noreferrer">' . esc_html(mb_strimwidth($r->referer, 0, 70, '…')) . '</a>' : '—') . '</td></tr>';
		}
		echo '</tbody></table><p><button class="button">Удалить отмеченные из журнала</button></p></form>';
		self::pager($total, $pg, ['tab' => '404']);
		if ($total) {
			self::form_open('log_clear');
			echo '<p><button class="button button-link-delete" onclick="return confirm(\'Очистить весь журнал 404?\')">Очистить журнал</button></p></form>';
		}
	}

	private static function tab_import() {
		echo '<h2>Импорт</h2><p>CSV: <code>старый адрес, новый адрес[, код[, заметка]]</code> — по строке на переадресацию. Разделитель — запятая, точка с запятой или табуляция; строка заголовка пропускается. Код по умолчанию 301. Совпадающие старые адреса обновляются.</p>';
		self::form_open('import');
		echo '<p><input type="file" name="csv" accept=".csv,.tsv,.txt"></p><p>или вставьте строки:</p><p><textarea name="text" rows="8" class="large-text code" placeholder="/old-page.html,/new-page/&#10;/old/*,/new/*,301,маска&#10;/removed.html,,410"></textarea></p>';
		submit_button('Импортировать', 'primary', 'submit', false);
		echo '</form><h2>Экспорт</h2>';
		self::form_open('export');
		submit_button('Скачать CSV', 'secondary', 'submit', false);
		echo '</form>';
	}

	private static function tab_settings() {
		$s = Lean_Redirects_Store::settings();
		self::form_open('settings');
		$cb = fn($k, $t) => '<label><input type="checkbox" name="' . $k . '" value="1"' . checked($s[$k], true, false) . '> ' . $t . '</label><br>';
		echo '<table class="form-table"><tbody>'
			. '<tr><th>Сравнение адресов</th><td>' . $cb('ignore_case', 'без учёта регистра (/Old.HTML = /old.html)') . $cb('keep_query', 'переносить параметры (?utm_…) на новый адрес') . '</td></tr>'
			. '<tr><th>Статистика</th><td>' . $cb('count_hits', 'считать переходы по каждой переадресации (запись в базу на каждый переход)') . '</td></tr>'
			. '<tr><th>Журнал 404</th><td>' . $cb('log_404', 'записывать адреса «страница не найдена»')
			. '<p>Хранить <input type="number" class="small-text" min="1" name="log_days" value="' . (int) $s['log_days'] . '"> дн., не больше <input type="number" class="small-text" min="100" step="100" name="log_max" value="' . (int) $s['log_max'] . '"> адресов.</p>'
			. '<p><label>Не записывать (регулярные выражения, по строке; проверяются по «/путь»):<br><textarea name="log_ignore" rows="4" class="large-text code">' . esc_textarea($s['log_ignore']) . '</textarea></label></p></td></tr>'
			. '</tbody></table>';
		submit_button('Сохранить');
		echo '</form>';
	}

	// ── обработчики форм ──

	private static function do_save() {
		$p = wp_unslash($_POST);
		$orig = isset($p['orig']) ? (string) $p['orig'] : null;
		$r = Lean_Redirects_Store::save($p['source'] ?? '', $p['target'] ?? '', $p['code'] ?? 301, $p['note'] ?? '', $orig);
		Lean_Redirects_Store::rebuild_wild();
		if ($r !== true) self::back(['msg' => $r, 'err' => 1] + ($orig !== null ? ['edit' => $orig] : ['add' => $p['source'] ?? '']));
		self::back(['msg' => 'Сохранено: /' . Lean_Redirects_Store::normalize($p['source'] ?? '')]);
	}

	private static function do_delete() {
		$s = array_map('strval', (array) wp_unslash($_POST['sources'] ?? []));
		Lean_Redirects_Store::delete($s);
		self::back(['msg' => 'Удалено: ' . count($s)]);
	}

	private static function do_log_delete() {
		global $wpdb;
		$s = array_map('strval', (array) wp_unslash($_POST['paths'] ?? []));
		foreach ($s as $p) $wpdb->delete(Lean_Redirects_Store::t404(), ['path' => $p]);
		self::back(['tab' => '404', 'msg' => 'Удалено из журнала: ' . count($s)]);
	}

	private static function do_log_clear() {
		global $wpdb;
		$wpdb->query('TRUNCATE TABLE ' . Lean_Redirects_Store::t404());
		self::back(['tab' => '404', 'msg' => 'Журнал очищен.']);
	}

	private static function do_import() {
		$text = (string) wp_unslash($_POST['text'] ?? '');
		if (!empty($_FILES['csv']['tmp_name']) && is_uploaded_file($_FILES['csv']['tmp_name'])) $text .= "\n" . file_get_contents($_FILES['csv']['tmp_name']);
		$text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
		$ok = 0; $bad = [];
		foreach (preg_split('/\R/', $text) as $i => $line) {
			if (trim($line) === '') continue;
			$d = strpos($line, "\t") !== false ? "\t" : (substr_count($line, ';') > substr_count($line, ',') ? ';' : ',');
			$c = array_map('trim', str_getcsv($line, $d));
			if ($ok === 0 && !$bad && preg_match('/^(source|old|from|старый)/iu', $c[0] ?? '')) continue;   // заголовок
			$code = (int) ($c[2] ?? 0) ?: 301;
			$r = Lean_Redirects_Store::save($c[0] ?? '', $c[1] ?? '', $code, $c[3] ?? '');
			if ($r === true) $ok++;
			else $bad[] = ($i + 1) . ': ' . $r;
		}
		Lean_Redirects_Store::rebuild_wild();
		self::back(['tab' => 'import', 'msg' => "Импортировано: $ok" . ($bad ? '; ошибки — строки ' . implode('; ', array_slice($bad, 0, 10)) . (count($bad) > 10 ? ' …' : '') : ''), 'err' => $bad ? 1 : 0]);
	}

	private static function do_export() {
		global $wpdb;
		nocache_headers();
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="redirects-' . wp_parse_url(home_url(), PHP_URL_HOST) . '-' . gmdate('Ymd') . '.csv"');
		$out = fopen('php://output', 'w');
		fwrite($out, "\xEF\xBB\xBF");
		fputcsv($out, ['source', 'target', 'code', 'note', 'hits']);
		$off = 0;
		while ($rows = $wpdb->get_results('SELECT source, target, code, note, hits FROM ' . Lean_Redirects_Store::t() . " ORDER BY source LIMIT 5000 OFFSET $off", ARRAY_N)) {
			foreach ($rows as $r) { $r[0] = '/' . $r[0]; fputcsv($out, $r); }
			$off += 5000;
		}
		exit;
	}

	private static function do_settings() {
		$p = wp_unslash($_POST);
		update_option('lean_redirects_settings', [
			'ignore_case' => !empty($p['ignore_case']), 'keep_query' => !empty($p['keep_query']), 'count_hits' => !empty($p['count_hits']),
			'log_404' => !empty($p['log_404']), 'log_days' => max(1, (int) ($p['log_days'] ?? 90)), 'log_max' => max(100, (int) ($p['log_max'] ?? 5000)),
			'log_ignore' => sanitize_textarea_field($p['log_ignore'] ?? ''),
		], false);
		self::back(['tab' => 'settings', 'msg' => 'Настройки сохранены.']);
	}
}
