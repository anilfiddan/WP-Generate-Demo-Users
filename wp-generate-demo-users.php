<?php
/**
 * Plugin Name: WP Generate Demo Users
 * Plugin URI:  https://anilfidan.com/wp-generate-demo-users
 * Description: OpenAI destekli demo kullanıcı ve içerik üretim eklentisi.
 * Version:     1.0.0
 * Author:      Anıl Fidan
 * Text Domain: wp-generate-demo-users
 * Domain Path: /languages
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

define('WP_GDU_VERSION', '1.0.0');
define('WP_GDU_PATH', plugin_dir_path(__FILE__));
define('WP_GDU_URL', plugin_dir_url(__FILE__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'WpGenerateDemoUsers\\';
    $baseDir = WP_GDU_PATH . 'includes/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

add_action('plugins_loaded', static function (): void {
    load_plugin_textdomain('wp-generate-demo-users', false, dirname(plugin_basename(__FILE__)) . '/languages');

    $plugin = new WpGenerateDemoUsers\Plugin();
    $plugin->init();
});

register_activation_hook(__FILE__, static function (): void {
    if (! wp_next_scheduled('wp_gdu_generate_scheduled_content')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'wp_gdu_generate_scheduled_content');
    }
});

register_deactivation_hook(__FILE__, static function (): void {
    wp_clear_scheduled_hook('wp_gdu_generate_scheduled_content');
});
