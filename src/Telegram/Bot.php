<?php

namespace Syndicore\Telegram;

class Bot {
    private $token;
    private $authorizedUsers;
    
    public function __construct() {
        $options = get_option('syndicore_general_options', []);
        $this->token = isset($options['telegram_bot_token']) ? trim($options['telegram_bot_token']) : '';
        $usersStr = isset($options['telegram_authorized_users']) ? $options['telegram_authorized_users'] : '';
        $this->authorizedUsers = array_filter(array_map('trim', explode(',', $usersStr)));
    }

    public function handleWebhook(\WP_REST_Request $request) {
        if (empty($this->token)) {
            return new \WP_Error('no_token', 'No token configured', ['status' => 400]);
        }

        $body = $request->get_json_params();
        if (!$body || !isset($body['message'])) {
            return rest_ensure_response(['status' => 'ignored']);
        }

        $message = $body['message'];
        $chatId = isset($message['chat']['id']) ? (string)$message['chat']['id'] : '';
        $text = isset($message['text']) ? $message['text'] : '';
        
        if (empty($chatId) || !in_array($chatId, $this->authorizedUsers, true)) {
            // Uncomment to debug or let user know their ID
            // $this->sendMessage($chatId, "Unauthorized. Your Chat ID is: " . $chatId);
            return rest_ensure_response(['status' => 'unauthorized']);
        }

        // State Machine
        $stateKey = 'Syndicore_tg_state_' . $chatId;
        $dataKey = 'Syndicore_tg_data_' . $chatId;
        
        $state = get_transient($stateKey) ?: 'idle';
        $data = get_transient($dataKey) ?: [];

        if (strtolower(trim($text)) === '/cancel') {
            delete_transient($stateKey);
            delete_transient($dataKey);
            $this->sendMessage($chatId, "Cancelled. Type /new to start a new article.");
            return rest_ensure_response(['status' => 'cancelled']);
        }

        if (strtolower(trim($text)) === '/new' || strtolower(trim($text)) === '/start') {
            set_transient($stateKey, 'waiting_for_title', 3600); // 1 hour timeout
            set_transient($dataKey, [], 3600);
            $this->sendMessage($chatId, "Let's create an article! Send me the *Title*.", "Markdown");
            return rest_ensure_response(['status' => 'started']);
        }

        if ($state === 'waiting_for_title') {
            if (empty($text)) {
                $this->sendMessage($chatId, "Please send a valid text title.");
                return rest_ensure_response(['status' => 'error']);
            }
            $data['title'] = sanitize_text_field($text);
            set_transient($dataKey, $data, 3600);
            set_transient($stateKey, 'waiting_for_body', 3600);
            $this->sendMessage($chatId, "Title saved: *{$data['title']}*\n\nNow, send me the *Body text*.", "Markdown");
            return rest_ensure_response(['status' => 'title_saved']);
        }

        if ($state === 'waiting_for_body') {
            if (empty($text)) {
                $this->sendMessage($chatId, "Please send a valid body text.");
                return rest_ensure_response(['status' => 'error']);
            }
            // Preserve line breaks
            $data['body'] = wpautop(wp_kses_post($text));
            set_transient($dataKey, $data, 3600);
            set_transient($stateKey, 'waiting_for_media_or_publish', 3600);
            $this->sendMessage($chatId, "Body saved. \n\nSend an *Image* (as a photo) to attach as the featured image, or type `/publish` to finish.", "Markdown");
            return rest_ensure_response(['status' => 'body_saved']);
        }

        if ($state === 'waiting_for_media_or_publish') {
            if (strtolower(trim($text)) === '/publish') {
                $options = get_option('syndicore_general_options', []);
                
                $postData = [
                    'post_title' => $data['title'],
                    'post_content' => $data['body'],
                    'post_status' => 'publish',
                    'post_type' => 'post',
                    'post_author' => isset($options['telegram_default_author']) ? $options['telegram_default_author'] : get_current_user_id()
                ];
                
                if (!empty($options['telegram_default_category'])) {
                    $postData['post_category'] = [$options['telegram_default_category']];
                }
                if (!empty($options['telegram_default_tags'])) {
                    $postData['tags_input'] = $options['telegram_default_tags'];
                }

                if (isset($data['thumbnail_id'])) {
                    $imgUrl = wp_get_attachment_url($data['thumbnail_id']);
                    if ($imgUrl) {
                        $postData['post_content'] = '<figure><img src="' . esc_url($imgUrl) . '" alt="" /></figure>' . "\n\n" . $postData['post_content'];
                    }
                }

                // Do Publish
                $postId = wp_insert_post($postData);

                if ($postId && !is_wp_error($postId)) {
                    if (isset($data['thumbnail_id'])) {
                        set_post_thumbnail($postId, $data['thumbnail_id']);
                    }
                    $url = get_permalink($postId);
                    $this->sendMessage($chatId, "✅ *Article Published!*\n\nView it here: $url", "Markdown");
                } else {
                    $this->sendMessage($chatId, "Error publishing the article.");
                }

                delete_transient($stateKey);
                delete_transient($dataKey);
                return rest_ensure_response(['status' => 'published']);
            }

            // Check if photo was sent
            if (isset($message['photo']) && is_array($message['photo'])) {
                // Telegram sends multiple sizes. Grab the largest one.
                $photo = end($message['photo']);
                $fileId = $photo['file_id'];
                
                $this->sendMessage($chatId, "Downloading image...");
                
                $attachmentId = $this->downloadTelegramFile($fileId, $postId = 0); // No post id yet
                
                if ($attachmentId) {
                    $data['thumbnail_id'] = $attachmentId;
                    set_transient($dataKey, $data, 3600);
                    $this->sendMessage($chatId, "Image attached successfully! Type `/publish` to finish.", "Markdown");
                } else {
                    $this->sendMessage($chatId, "Failed to download image. Try again or type `/publish`.");
                }
                return rest_ensure_response(['status' => 'media_saved']);
            }
            
            $this->sendMessage($chatId, "I didn't understand. Please send an image or type `/publish` (or `/cancel`).");
            return rest_ensure_response(['status' => 'waiting']);
        }

        $this->sendMessage($chatId, "Hi! I am your Syndicore bot. Type `/new` to create a new article.");
        return rest_ensure_response(['status' => 'idle']);
    }

    private function sendMessage($chatId, $text, $parseMode = '') {
        $url = "https://api.telegram.org/bot{$this->token}/sendMessage";
        $body = [
            'chat_id' => $chatId,
            'text' => $text,
        ];
        if ($parseMode) {
            $body['parse_mode'] = $parseMode;
        }

        wp_remote_post($url, [
            'body' => json_encode($body),
            'headers' => ['Content-Type' => 'application/json'],
            'timeout' => 10
        ]);
    }

    private function downloadTelegramFile($fileId, $postId = 0) {
        $url = "https://api.telegram.org/bot{$this->token}/getFile?file_id={$fileId}";
        $response = wp_remote_get($url);
        if (is_wp_error($response)) return false;
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!$body || empty($body['result']['file_path'])) return false;

        $filePath = $body['result']['file_path'];
        $downloadUrl = "https://api.telegram.org/file/bot{$this->token}/{$filePath}";

        if (!function_exists('media_sideload_image')) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $id = media_sideload_image($downloadUrl, $postId, null, 'id');
        return is_wp_error($id) ? false : $id;
    }
}
