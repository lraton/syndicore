<?php

namespace Syndicore\Sync;

class Cron {
    private const HOOK_NAME = 'syndicore_cron_hook';
    
    public function __construct() {
        add_filter('cron_schedules', [$this, 'addCustomSchedules']);
    }

    public function addCustomSchedules($schedules) {
        $options = get_option('syndicore_general_options', []);
        $interval = isset($options['global_heartbeat']) ? max(1, absint($options['global_heartbeat'])) : 5;
        
        $schedules['syndicore_custom'] = [
            'interval' => $interval * 60,
            'display' => "Every {$interval} Minutes"
        ];
        return $schedules;
    }

    public function activate() {
        if (!wp_next_scheduled(self::HOOK_NAME)) {
            wp_schedule_event(time(), 'syndicore_custom', self::HOOK_NAME);
        }
    }

    public function deactivate() {
        $timestamp = wp_next_scheduled(self::HOOK_NAME);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::HOOK_NAME);
        }
    }

    public function execute() {
        if (get_transient('syndicore_cron_lock')) {
            return;
        }
        $options = get_option('syndicore_general_options', []);
        $interval = isset($options['global_heartbeat']) ? max(1, absint($options['global_heartbeat'])) : 5;
        set_transient('syndicore_cron_lock', true, ($interval * 60) - 30); // Lock until just before next run

        $integrations = get_option('syndicore_integrations', []);
        if (empty($integrations)) {
            delete_transient('syndicore_cron_lock');
            return;
        }

        $processor = new Processor();
        
        foreach ($integrations as $integration) {
            if (isset($integration['active']) && $integration['active']) {
                $processor->processIntegration($integration);
            }
        }

        $this->cleanupOldPosts($options);

        delete_transient('syndicore_cron_lock');
    }

    private function cleanupOldPosts(array $options) {
        $days = isset($options['delete_old_posts']) ? (int)$options['delete_old_posts'] : 0;
        if ($days <= 0) {
            return;
        }

        $query = new \WP_Query([
            'post_type' => 'post',
            'post_status' => 'any',
            'meta_query' => [
                [
                    'key' => '_source_item_guid',
                    'compare' => 'EXISTS' // Only delete posts created by this plugin
                ]
            ],
            'date_query' => [
                [
                    'column' => 'post_date',
                    'before' => "$days days ago"
                ]
            ],
            'fields' => 'ids',
            'posts_per_page' => 100, // Batch limit to prevent timeouts
        ]);

        if (!empty($query->posts)) {
            foreach ($query->posts as $postId) {
                wp_delete_post($postId, true);
            }
        }
    }
}
