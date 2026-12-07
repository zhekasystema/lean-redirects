<?php
defined('WP_UNINSTALL_PLUGIN') || exit;
global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}lean_redirects, {$wpdb->prefix}lean_redirects_404");
foreach (['lean_redirects_db', 'lean_redirects_settings', 'lean_redirects_wild'] as $o) delete_option($o);
wp_clear_scheduled_hook('lean_redirects_prune');
