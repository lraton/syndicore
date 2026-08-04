<?php
/**
 * Plugin Name: Syndicore - Automated Content Syndication & Publishing for WordPress
 * Plugin URI:  https://Syndicore.com/
 * Description: An automated content engine that effortlessly syncs RSS feeds and Social Media into your WordPress blog. Includes a powerful Telegram Bot integration to write and publish articles directly from your phone. Built by Iraton.
 * Version:     1.1.0
 * Author:      Iraton
 * Author URI:  https://github.com/Iraton
 * License:     GPLv2 or later
 * Text Domain: Syndicore
 */

if (!defined('ABSPATH')) {
    exit;
}

spl_autoload_register(function ($class) {
    $prefix = 'Syndicore\\';
    $base_dir = plugin_dir_path(__FILE__) . 'src/';
    $len = strlen($prefix);
    
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    
    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
    
    if (file_exists($file)) {
        require $file;
    }
});

add_action('syndicore_custom', function() {
    $cron = new \Syndicore\Sync\Cron();
    $cron->run();
});

add_action('syndicore_force_sync', function($integration_id) {
    $integrations = get_option('syndicore_integrations', []);
    if (isset($integrations[$integration_id])) {
        $processor = new \Syndicore\Sync\Processor();
        // Temporarily clear last_fetch to bypass interval checks during forced sync
        $integrations[$integration_id]['last_fetch'] = 0;
        $processor->processIntegration($integrations[$integration_id]);
    }
}, 10, 1);

function run_syndicore() {
    $plugin = new Syndicore\Plugin();
    $plugin->init();
}

run_syndicore();
