<?php

namespace Syndicore\Admin;

class AjaxHandler {
    public function registerHooks() {
        add_action('wp_ajax_syndicore_validate_url', [$this, 'validateUrl']);
    }

    public function validateUrl() {
        check_ajax_referer('syndicore_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $url = esc_url_raw($_POST['url']);
        if (empty($url)) {
            wp_send_json_error('Invalid URL provided.');
        }

        $convertedUrl = $this->attemptSocialConversion($url);
        $finalUrl = $convertedUrl ?: $url;

        if (!function_exists('fetch_feed')) {
            require_once ABSPATH . WPINC . '/feed.php';
        }

        $feed = fetch_feed($finalUrl);
        
        if (is_wp_error($feed)) {
            wp_send_json_error('Could not fetch feed. Error: ' . $feed->get_error_message());
        }

        $items = $feed->get_items(0, 10); // Check first 10
        $previewData = [];
        $processor = new \Syndicore\Sync\Processor();

        foreach ($items as $item) {
            $tags = $processor->extractTags($item, []);
            
            // Skip items that say "This content isn't available"
            $rawTitle = $item->get_title();
            if (strpos($rawTitle, "This content isn't available") !== false) {
                continue;
            }

            $previewData[] = [
                'title' => esc_html($tags['{title}']),
                'date' => esc_html($tags['{date}']),
                'image' => $tags['{images}'] ?: $tags['{image}'],
            ];

            if (count($previewData) >= 5) { // Preview up to 5 valid ones
                break;
            }
        }

        wp_send_json_success([
            'converted_url' => $convertedUrl !== false && $convertedUrl !== $url ? $convertedUrl : null,
            'items' => $previewData
        ]);
    }

    private function attemptSocialConversion(string $url) {
        // Very basic attempt to convert social URLs if they are common formats
        // Note: For true social mapping like FB, usually a 3rd party like RSS.app or fetchrss is used.
        // If they pasted a standard URL, we might try to find an RSS link in its HTML head.
        
        // Example: if someone pastes a fetchrss atom feed or normal feed, it works out of the box.
        // If it's a reddit URL like https://www.reddit.com/r/programming/
        if (preg_match('/reddit\.com\/r\/([^\/]+)\/?$/i', $url)) {
            return rtrim($url, '/') . '/.rss';
        }

        // Example: YouTube Channel
        if (preg_match('/youtube\.com\/channel\/([a-zA-Z0-9_-]+)/i', $url, $matches)) {
            return 'https://www.youtube.com/feeds/videos.xml?channel_id=' . $matches[1];
        }

        return false;
    }
}
