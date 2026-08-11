<?php

namespace Syndicore\Admin;

class AjaxHandler {
    public function registerHooks() {
        add_action('wp_ajax_syndicore_validate_url', [$this, 'validateUrl']);
        add_action('wp_ajax_syndicore_toggle_integration', [$this, 'toggleIntegration']);
        add_action('wp_ajax_syndicore_force_sync_now', [$this, 'forceSyncNow']);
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

    public function toggleIntegration() {
        check_ajax_referer('syndicore_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $id = sanitize_text_field($_POST['id']);
        $active = isset($_POST['active']) && $_POST['active'] === '1' ? 1 : 0;

        $integrations = get_option('syndicore_integrations', []);
        if (isset($integrations[$id])) {
            $integrations[$id]['active'] = $active;
            update_option('syndicore_integrations', $integrations);
            wp_send_json_success(['active' => $active, 'message' => $active ? 'Integration activated' : 'Integration deactivated']);
        }

        wp_send_json_error('Integration not found.');
    }

    public function forceSyncNow() {
        check_ajax_referer('syndicore_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $id = sanitize_text_field($_POST['id']);
        $integrations = get_option('syndicore_integrations', []);

        if (!isset($integrations[$id])) {
            wp_send_json_error('Integration not found.');
        }

        $integration = $integrations[$id];
        $processor = new \Syndicore\Sync\Processor();
        $importedCount = $processor->syncIntegration($id, $integration);

        // Refresh integrations option to get updated stats
        $updatedIntegrations = get_option('syndicore_integrations', []);
        $updatedInt = isset($updatedIntegrations[$id]) ? $updatedIntegrations[$id] : $integration;

        $lastFetch = isset($updatedInt['last_fetch']) && $updatedInt['last_fetch'] > 0 
            ? get_date_from_gmt(date('Y-m-d H:i:s', $updatedInt['last_fetch']), 'Y-m-d H:i') 
            : 'Just now';

        wp_send_json_success([
            'imported' => $importedCount,
            'found' => isset($updatedInt['articles_found']) ? $updatedInt['articles_found'] : 0,
            'integrated' => isset($updatedInt['articles_integrated']) ? $updatedInt['articles_integrated'] : 0,
            'last_fetch' => $lastFetch,
            'message' => "Sync complete! Ingested {$importedCount} new article(s)."
        ]);
    }

    private function attemptSocialConversion(string $url) {
        if (preg_match('/reddit\.com\/r\/([^\/]+)\/?$/i', $url)) {
            return rtrim($url, '/') . '/.rss';
        }

        if (preg_match('/youtube\.com\/channel\/([a-zA-Z0-9_-]+)/i', $url, $matches)) {
            return 'https://www.youtube.com/feeds/videos.xml?channel_id=' . $matches[1];
        }

        return false;
    }
}

