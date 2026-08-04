<?php

namespace Syndicore\Api;

use Syndicore\Telegram\Bot;

class TelegramEndpoint {
    public function registerHooks() {
        add_action('rest_api_init', function () {
            register_rest_route('Syndicore/v1', '/telegram', [
                'methods' => 'POST',
                'callback' => [$this, 'handleRequest'],
                'permission_callback' => '__return_true'
            ]);
        });
    }

    public function handleRequest(\WP_REST_Request $request) {
        $secret_token = get_option('telegram_webhook_secret', '');
        $header_token = $request->get_header('x_telegram_bot_api_secret_token');
        
        if (!empty($secret_token) && $header_token !== $secret_token) {
            return new \WP_Error('unauthorized', 'Invalid secret token', ['status' => 403]);
        }
        
        $bot = new Bot();
        return $bot->handleWebhook($request);
    }
}
