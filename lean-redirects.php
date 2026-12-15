<?php
/**
 * Plugin Name: Lean Redirects
 * Description: Переадресации для переезда сайта: «старый адрес → новый» (301/302/307/308, 410 — удалено), маски с *, импорт и экспорт CSV, журнал 404 с кнопкой «переадресовать». Своя таблица в базе, один запрос по индексу на страницу.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Евгений Федь
 * Author URI: https://github.com/zhekasystema
 * Plugin URI: https://github.com/zhekasystema/wp-lean-redirects
 * License: GPL-2.0-or-later
 * Text Domain: lean-redirects
 * Update URI: false
 */
defined('ABSPATH') || exit;

define('LEAN_REDIRECTS_VERSION', '1.0.0');
define('LEAN_REDIRECTS_FILE', __FILE__);

require_once __DIR__ . '/includes/class-store.php';
require_once __DIR__ . '/includes/class-front.php';

register_activation_hook(__FILE__, ['Lean_Redirects_Store', 'install']);
register_deactivation_hook(__FILE__, fn() => wp_clear_scheduled_hook('lean_redirects_prune'));
add_action('plugins_loaded', function () {
	if (get_option('lean_redirects_db') !== LEAN_REDIRECTS_VERSION) Lean_Redirects_Store::install();
});
add_action('lean_redirects_prune', ['Lean_Redirects_Store', 'prune']);

Lean_Redirects_Front::init();

if (is_admin()) {
	require_once __DIR__ . '/includes/class-admin.php';
	Lean_Redirects_Admin::init();
}
