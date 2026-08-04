<?php

namespace Syndicore;

use Syndicore\Admin\AdminMenu;
use Syndicore\Sync\Cron;

use Syndicore\Admin\AjaxHandler;

class Plugin {
    public function init() {
        $adminMenu = new AdminMenu();
        add_action('admin_menu', [$adminMenu, 'registerMenu']);
        add_action('admin_init', [$adminMenu, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$adminMenu, 'enqueueScripts']);

        $ajaxHandler = new AjaxHandler();
        $ajaxHandler->registerHooks();

        $telegramApi = new \Syndicore\Api\TelegramEndpoint();
        $telegramApi->registerHooks();

        $cron = new Cron();
        register_activation_hook(dirname(__DIR__) . '/syndicore.php', [$cron, 'activate']);
        register_deactivation_hook(dirname(__DIR__) . '/syndicore.php', [$cron, 'deactivate']);
        
        add_action('syndicore_cron_hook', [$cron, 'execute']);
    }
}
