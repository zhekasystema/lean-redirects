<?php
/**
 * Сайт: переадресация до того, как тема что-то выведет, и запись 404 в журнал.
 * template_redirect, приоритет 1 — раньше штатного redirect_canonical (10).
 */
defined('ABSPATH') || exit;

class Lean_Redirects_Front {

	public static function init() {
		add_action('template_redirect', [__CLASS__, 'run'], 1);
	}

	public static function run() {
		if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) return;
		if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) return;
		$uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
		$path = Lean_Redirects_Store::normalize($uri);
		if ($path === '') return;
		$s = Lean_Redirects_Store::settings();
		$r = Lean_Redirects_Store::find($path);
		if ($r) {
			if ($s['count_hits']) Lean_Redirects_Store::hit($r->source);
			if ((int) $r->code === 410) {
				global $wp_query;
				$wp_query->set_404();
				status_header(410);
				nocache_headers();
				return;   // тема покажет свою страницу 404 с кодом 410
			}
			$to = preg_match('~^https?://~i', $r->target) ? $r->target : home_url('/' . ltrim($r->target, '/'));
			$q = (string) wp_parse_url($uri, PHP_URL_QUERY);
			if ($s['keep_query'] && $q !== '' && strpos($to, '?') === false) $to .= '?' . $q;
			wp_redirect($to, (int) $r->code, 'Lean Redirects');
			exit;
		}
		if ($s['log_404'] && is_404()) {
			Lean_Redirects_Store::log404($path, esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'] ?? '')));
		}
	}
}
