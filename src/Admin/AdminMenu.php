<?php

namespace Syndicore\Admin;

class AdminMenu {
    public function registerMenu() {
        add_menu_page(
            'Syndicore',
            'Syndicore',
            'manage_options',
            'syndicore',
            [$this, 'renderOptionsPage'],
            'dashicons-rss',
            30
        );

        add_submenu_page(
            'syndicore',
            'Options',
            'Options',
            'manage_options',
            'syndicore',
            [$this, 'renderOptionsPage']
        );

        add_submenu_page(
            'syndicore',
            'Integrations',
            'Integrations',
            'manage_options',
            'syndicore-integrations',
            [$this, 'renderIntegrationsPage']
        );
    }

    public function registerSettings() {
        register_setting('syndicore_options_group', 'syndicore_general_options');
        register_setting('syndicore_integrations_group', 'syndicore_integrations');

        add_settings_section('syndicore_main_section', 'Main Settings', null, 'syndicore_options_group');

        add_settings_field('global_heartbeat', 'Global Sync Heartbeat (minutes)', [$this, 'renderHeartbeatField'], 'syndicore_options_group', 'syndicore_main_section');
        add_settings_field('default_post_status', 'Default Post Status', [$this, 'renderPostStatusField'], 'syndicore_options_group', 'syndicore_main_section');
        add_settings_field('delete_old_posts', 'Auto-Delete Posts Older Than (days)', [$this, 'renderDeleteOldPostsField'], 'syndicore_options_group', 'syndicore_main_section');

        add_settings_section('syndicore_telegram_section', 'Telegram Bot Integration', null, 'syndicore_options_group');
        add_settings_field('telegram_bot_token', 'Bot Token', [$this, 'renderTelegramTokenField'], 'syndicore_options_group', 'syndicore_telegram_section');
        add_settings_field('telegram_authorized_users', 'Authorized Chat IDs', [$this, 'renderTelegramUsersField'], 'syndicore_options_group', 'syndicore_telegram_section');
        add_settings_field('telegram_webhook_url', 'Webhook Status', [$this, 'renderTelegramWebhookField'], 'syndicore_options_group', 'syndicore_telegram_section');

        // Automatically register Webhook with Telegram on token update
        add_action('update_option_syndicore_general_options', function($old_value, $new_value) {
            $old_token = isset($old_value['telegram_bot_token']) ? preg_replace('/\s+/', '', $old_value['telegram_bot_token']) : '';
            $new_token = isset($new_value['telegram_bot_token']) ? preg_replace('/\s+/', '', $new_value['telegram_bot_token']) : '';
            
            if (!empty($new_token) && $old_token !== $new_token) {
                $url = "https://api.telegram.org/bot{$new_token}/setWebhook";
                $webhook = get_rest_url(null, 'Syndicore/v1/telegram');
                
                $secret_token = get_option('telegram_webhook_secret', '');
                if (empty($secret_token)) {
                    $secret_token = wp_generate_password(32, false);
                    update_option('telegram_webhook_secret', $secret_token);
                }
                
                $response = wp_remote_post($url, [
                    'body' => [
                        'url' => $webhook,
                        'secret_token' => $secret_token
                    ]
                ]);
                
                if (!is_wp_error($response)) {
                    $body = json_decode(wp_remote_retrieve_body($response), true);
                    if (isset($body['ok']) && $body['ok']) {
                        update_option('telegram_webhook_status', '<span style="color: green;"><strong>✅ Connected!</strong> Telegram verified the token and Webhook successfully.</span>');
                    } else {
                        $error = isset($body['description']) ? $body['description'] : 'Unknown error';
                        update_option('telegram_webhook_status', '<span style="color: red;"><strong>❌ Connection Failed:</strong> ' . esc_html($error) . '</span>');
                    }
                } else {
                    update_option('telegram_webhook_status', '<span style="color: red;"><strong>❌ Connection Failed:</strong> Could not reach Telegram servers.</span>');
                }
            } elseif (empty($new_token)) {
                if (!empty($old_token)) {
                    // Tell Telegram to detach the webhook
                    $url = "https://api.telegram.org/bot{$old_token}/deleteWebhook";
                    wp_remote_get($url);
                }
                delete_option('telegram_webhook_status');
                delete_option('telegram_webhook_secret');
            }
        }, 10, 2);
    }

    public function renderHeartbeatField() {
        $options = get_option('syndicore_general_options', []);
        $val = isset($options['global_heartbeat']) ? absint($options['global_heartbeat']) : 5;
        echo "<input type='number' name='syndicore_general_options[global_heartbeat]' value='" . esc_attr($val) . "' min='1' max='1440' />";
        echo "<p class='description'>How often the master cron task runs to check all integrations. Default: 5 minutes.</p>";
    }

    public function renderPostStatusField() {
        $options = get_option('syndicore_general_options', []);
        $val = isset($options['default_post_status']) ? $options['default_post_status'] : 'publish';
        $statuses = ['publish' => 'Published', 'draft' => 'Draft', 'pending' => 'Pending Review'];
        echo "<select name='syndicore_general_options[default_post_status]'>";
        foreach ($statuses as $k => $v) {
            echo "<option value='$k' " . selected($val, $k, false) . ">$v</option>";
        }
        echo "</select>";
    }

    public function renderDeleteOldPostsField() {
        $options = get_option('syndicore_general_options', []);
        $val = isset($options['delete_old_posts']) ? absint($options['delete_old_posts']) : 0;
        echo "<input type='number' name='syndicore_general_options[delete_old_posts]' value='" . esc_attr($val) . "' min='0' />";
        echo "<p class='description'>Set to 0 to disable. If set (e.g. 30), imported posts older than this will be automatically deleted to save space.</p>";
    }

    public function renderTelegramTokenField() {
        $options = get_option('syndicore_general_options', []);
        $val = isset($options['telegram_bot_token']) ? $options['telegram_bot_token'] : '';
        echo "<input type='text' name='syndicore_general_options[telegram_bot_token]' value='" . esc_attr($val) . "' style='width:100%; max-width:400px;' placeholder='123456789:ABCdefGHIjklMNOpqrSTUvwxYZ' />";
        echo "<p class='description'>Create a bot using BotFather on Telegram and paste the token here.</p>";
    }

    public function renderTelegramUsersField() {
        $options = get_option('syndicore_general_options', []);
        $val = isset($options['telegram_authorized_users']) ? $options['telegram_authorized_users'] : '';
        echo "<input type='text' name='syndicore_general_options[telegram_authorized_users]' value='" . esc_attr($val) . "' style='width:100%; max-width:400px;' placeholder='123456789, 987654321' />";
        echo "<p class='description'>Comma-separated list of Telegram Chat IDs or User IDs that are allowed to publish posts. Leave empty to allow nobody.</p>";
    }

    public function renderTelegramWebhookField() {
        $url = get_rest_url(null, 'Syndicore/v1/telegram');
        $status = get_option('telegram_webhook_status', '');
        
        echo "<input type='text' value='" . esc_attr($url) . "' style='width:100%; max-width:400px;' readonly />";
        echo "<p class='description'><strong>✅ Automated:</strong> Syndicore automatically registers this Webhook URL with Telegram for you whenever you save a new Bot Token. No manual setup required!</p>";
        
        if (!empty($status)) {
            echo "<div style='margin-top: 10px; padding: 10px; background: #fff; border: 1px solid #ccd0d4; border-left: 4px solid " . (strpos($status, '✅') !== false ? '#46b450' : '#dc3232') . "; display: inline-block;'>";
            echo $status;
            echo "</div>";
        }
    }

    public function enqueueScripts($hook) {
        if (strpos($hook, 'syndicore') !== false) {
            wp_enqueue_style('syndicore-admin-css', plugins_url('assets/css/admin.css', dirname(__DIR__)), [], time());
            wp_enqueue_script('syndicore-admin-js', plugins_url('assets/js/admin.js', dirname(__DIR__)), ['jquery'], '1.0.1', true);
            wp_localize_script('syndicore-admin-js', 'SyndicoreAdmin', [
                'nonce' => wp_create_nonce('syndicore_admin_nonce')
            ]);
        }
    }

    public function renderOptionsPage() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $options = get_option('syndicore_general_options', []);
        
        $heartbeat = isset($options['global_heartbeat']) ? absint($options['global_heartbeat']) : 5;
        $postStatus = isset($options['default_post_status']) ? $options['default_post_status'] : 'publish';
        $deleteOld = isset($options['delete_old_posts']) ? absint($options['delete_old_posts']) : 0;
        
        $tgToken = isset($options['telegram_bot_token']) ? $options['telegram_bot_token'] : '';
        $tgUsers = isset($options['telegram_authorized_users']) ? $options['telegram_authorized_users'] : '';
        $tgAuthor = isset($options['telegram_default_author']) ? $options['telegram_default_author'] : get_current_user_id();
        $tgCat = isset($options['telegram_default_category']) ? $options['telegram_default_category'] : 0;
        $tgTags = isset($options['telegram_default_tags']) ? $options['telegram_default_tags'] : '';
        $webhookStatus = get_option('telegram_webhook_status', '');

        echo '<div class="wrap syndicore-wrap">';
        echo '<div style="display: flex; align-items: center; gap: 15px; margin-bottom: 10px;">';
        echo '<img src="' . esc_url(plugins_url('assets/syndicore_logo.png', dirname(__DIR__))) . '" alt="Syndicore Logo" style="height: 40px; width: auto;" />';
        echo '<h1 class="wp-heading-inline" style="margin: 0;">Syndicore Options</h1>';
        echo '</div>';
        echo '<hr class="wp-header-end">';
        
        echo '<div class="syndicore-form-container" style="margin-top: 20px;">';
        echo '<form method="post" action="options.php">';
        settings_fields('syndicore_options_group');
        
        // GLOBAL SETTINGS SECTION
        echo '<div class="syndicore-section">';
        echo '<h2 class="syndicore-section-title">Global Settings</h2>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label>Global Sync Heartbeat (minutes)</label>';
        echo "<input type='number' name='syndicore_general_options[global_heartbeat]' value='" . esc_attr($heartbeat) . "' min='1' max='1440' />";
        echo "<p class='description'>How often the master cron task runs to check all integrations. Default: 5.</p>";
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label>Default Post Status</label>';
        echo "<select name='syndicore_general_options[default_post_status]' style='width: 100%; max-width: 400px;'>";
        foreach (['publish' => 'Published', 'draft' => 'Draft', 'pending' => 'Pending Review'] as $k => $v) {
            echo "<option value='$k' " . selected($postStatus, $k, false) . ">$v</option>";
        }
        echo "</select>";
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label>Auto-Delete Posts Older Than (days)</label>';
        echo "<input type='number' name='syndicore_general_options[delete_old_posts]' value='" . esc_attr($deleteOld) . "' min='0' />";
        echo "<p class='description'>Set to 0 to disable. Old posts are deleted to save space.</p>";
        echo '</div>';
        echo '</div>'; // End Global Settings
        
        // TELEGRAM SETTINGS SECTION
        echo '<div class="syndicore-section">';
        echo '<h2 class="syndicore-section-title">Telegram Bot Integration</h2>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label>Bot Token</label>';
        echo "<input type='text' name='syndicore_general_options[telegram_bot_token]' value='" . esc_attr($tgToken) . "' style='width:100%;' placeholder='123456789:ABCdef...' />";
        echo "<p class='description'>Create a bot using BotFather on Telegram.</p>";
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label>Authorized Chat IDs</label>';
        echo "<input type='text' name='syndicore_general_options[telegram_authorized_users]' value='" . esc_attr($tgUsers) . "' style='width:100%;' placeholder='123456789, 987654321' />";
        echo "<p class='description'>Comma-separated Chat IDs allowed to publish.</p>";
        echo '</div>';

        echo '<div class="syndicore-form-group">';
        echo '<label>Telegram Webhook Status</label>';
        echo "<input type='text' value='" . esc_attr(get_rest_url(null, 'Syndicore/v1/telegram')) . "' style='width:100%;' readonly />";
        if (!empty($webhookStatus)) {
            echo "<div style='margin-top: 10px; padding: 10px; background: #fff; border: 1px solid #ccd0d4; border-left: 4px solid " . (strpos($webhookStatus, '✅') !== false ? '#46b450' : '#dc3232') . ";'>$webhookStatus</div>";
        }
        echo '</div>';
        echo '</div>'; // End Telegram API
        
        // TELEGRAM CONTENT DEFAULTS
        echo '<div class="syndicore-section">';
        echo '<h2 class="syndicore-section-title">Telegram Defaults</h2>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label>Default Author</label>';
        wp_dropdown_users(['name' => 'syndicore_general_options[telegram_default_author]', 'selected' => $tgAuthor]);
        echo "<p class='description'>Author assigned to Telegram posts.</p>";
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label>Default Category</label>';
        wp_dropdown_categories([
            'hide_empty' => 0,
            'name' => 'syndicore_general_options[telegram_default_category]',
            'selected' => $tgCat,
            'show_option_all' => 'Uncategorized',
            'class' => 'syndicore-modern-input'
        ]);
        echo "<p class='description'>Category for Telegram posts.</p>";
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label>Default Tags</label>';
        echo "<input type='text' name='syndicore_general_options[telegram_default_tags]' value='" . esc_attr($tgTags) . "' class='syndicore-modern-input' placeholder='news, update'>";
        echo "<p class='description'>Comma-separated tags for Telegram posts.</p>";
        echo '</div>';
        echo '</div>'; // End Telegram Defaults
        
        echo '<div class="rss-form-submit-area" style="grid-column: 1 / -1; margin-top: 10px;">';
        submit_button('Save Settings', 'primary', 'submit', false);
        echo '</div>';
        
        echo '</form>';
        echo '</div>';
        echo '</div>';
    }

    public function renderIntegrationsPage() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $integrations = get_option('syndicore_integrations', []);
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['syndicore_nonce']) && wp_verify_nonce($_POST['syndicore_nonce'], 'syndicore_save_integration')) {
            $this->handleIntegrationSave($integrations);
            $integrations = get_option('syndicore_integrations', []); // refresh
            
            // Redirect back to list
            echo '<script>window.location.href="?page=syndicore-integrations";</script>';
            return;
        }

        if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
            $id = sanitize_text_field($_GET['id']);
            if (isset($_GET['_wpnonce']) && wp_verify_nonce($_GET['_wpnonce'], 'syndicore_delete_' . $id)) {
                $this->handleIntegrationDelete($integrations, $id);
                $integrations = get_option('syndicore_integrations', []);
            }
        }

        if (isset($_GET['action']) && in_array($_GET['action'], ['new', 'edit'])) {
            $this->displayIntegrationForm($integrations);
        } else {
            $this->displayIntegrationsList($integrations);
        }
    }

    private function handleIntegrationSave(array $integrations) {
        $id = isset($_POST['integration_id']) && $_POST['integration_id'] !== '' ? sanitize_text_field($_POST['integration_id']) : uniqid('int_');
        
        $url = esc_url_raw($_POST['url']);
        if (empty($url)) {
            echo '<div class="error"><p>Invalid URL.</p></div>';
            return;
        }

        $existing = isset($integrations[$id]) ? $integrations[$id] : [];

        $integrations[$id] = [
            'id' => $id,
            'url' => $url,
            'active' => isset($_POST['active']) ? 1 : 0,
            'title_format' => sanitize_text_field($_POST['title_format']),
            'body_format' => wp_kses_post($_POST['body_format']),
            'author' => absint($_POST['author']),
            'fetch_depth' => absint($_POST['fetch_depth']),
            'fetch_interval' => isset($_POST['fetch_interval']) ? max(5, absint($_POST['fetch_interval'])) : 60,
            'post_date_rule' => isset($_POST['post_date_rule']) && $_POST['post_date_rule'] === 'current' ? 'current' : 'fetched',
            'post_category' => isset($_POST['post_category']) ? absint($_POST['post_category']) : 0,
            'post_tags' => isset($_POST['post_tags']) ? sanitize_text_field($_POST['post_tags']) : '',
            'remove_emojis' => isset($_POST['remove_emojis']) ? 1 : 0,
            'remove_text_blocks' => isset($_POST['remove_text_blocks']) ? array_filter(array_map('trim', explode("\n", stripslashes($_POST['remove_text_blocks'])))) : [],
            'articles_found' => isset($existing['articles_found']) ? $existing['articles_found'] : 0,
            'articles_integrated' => isset($existing['articles_integrated']) ? $existing['articles_integrated'] : 0,
            'last_fetch' => isset($existing['last_fetch']) ? $existing['last_fetch'] : 0,
        ];

        update_option('syndicore_integrations', $integrations);

        // Schedule an immediate, one-off background sync for this specific integration
        wp_schedule_single_event(time(), 'syndicore_force_sync', [$id]);
        spawn_cron();
    }

    private function handleIntegrationDelete(array $integrations, string $id) {
        if (isset($integrations[$id])) {
            unset($integrations[$id]);
            update_option('syndicore_integrations', $integrations);
            echo '<div class="updated"><p>Integration deleted.</p></div>';
        }
    }

    private function displayIntegrationsList(array $integrations) {
        echo '<div class="wrap syndicore-wrap">';
        
        // Standard WP header structure prevents notices from breaking flexbox layouts
        echo '<div style="display: flex; align-items: center; gap: 15px; margin-bottom: 10px;">';
        echo '<img src="' . esc_url(plugins_url('assets/syndicore_logo.png', dirname(__DIR__))) . '" alt="Syndicore Logo" style="height: 40px; width: auto;" />';
        echo '<h1 class="wp-heading-inline" style="margin: 0;">Syndicore Integrations</h1>';
        echo '<a href="?page=syndicore-integrations&action=new" class="page-title-action">Add New Integration</a>';
        echo '</div>';
        echo '<hr class="wp-header-end">';
        
        echo '<div class="syndicore-grid" style="margin-top: 20px;">';
        
        if (empty($integrations)) {
            echo '<p>No integrations found. Click "Add New Integration" to get started.</p>';
        } else {
            foreach ($integrations as $id => $int) {
                $delete_url = wp_nonce_url(add_query_arg(['action' => 'delete', 'id' => $id]), 'syndicore_delete_' . $id);
                $active = $int['active'] ? '<span class="syndicore-card-status active">Active</span>' : '<span class="syndicore-card-status inactive">Inactive</span>';
                
                $found = isset($int['articles_found']) ? $int['articles_found'] : 0;
                $integrated = isset($int['articles_integrated']) ? $int['articles_integrated'] : 0;
                
                $lastFetch = isset($int['last_fetch']) && $int['last_fetch'] > 0 ? get_date_from_gmt(date('Y-m-d H:i:s', $int['last_fetch']), 'Y-m-d H:i') : 'Never';
                $intervalMinutes = isset($int['fetch_interval']) && $int['fetch_interval'] > 0 ? (int)$int['fetch_interval'] : 60;
                $nextFetch = isset($int['last_fetch']) && $int['last_fetch'] > 0 ? get_date_from_gmt(date('Y-m-d H:i:s', $int['last_fetch'] + ($intervalMinutes * 60)), 'Y-m-d H:i') : 'Now';

                echo '<div class="syndicore-card">';
                echo '<div class="syndicore-card-header">';
                echo '<h3 class="syndicore-card-title">' . esc_html($int['url']) . '</h3>';
                echo $active;
                echo '</div>';
                
                echo '<div class="syndicore-card-stats">';
                echo '<div class="syndicore-stat"><span class="syndicore-stat-value">' . esc_html($found) . '</span><span class="syndicore-stat-label">Found</span></div>';
                echo '<div class="syndicore-stat"><span class="syndicore-stat-value">' . esc_html($integrated) . '</span><span class="syndicore-stat-label">Integrated</span></div>';
                echo '</div>';

                echo '<div style="font-size: 12px; color: #646970; margin-bottom: 15px;">';
                echo '<strong>Last Retrieve:</strong> ' . esc_html($lastFetch) . '<br>';
                echo '<strong>Next Retrieve:</strong> ' . esc_html($nextFetch);
                echo '</div>';
                
                echo '<div class="syndicore-card-actions">';
                echo '<a href="?page=syndicore-integrations&action=edit&id=' . esc_attr($id) . '" class="edit">Edit Settings</a>';
                echo '<a href="' . esc_url($delete_url) . '" class="delete" onclick="return confirm(\'Are you sure?\')">Delete</a>';
                echo '</div>';
                
                echo '</div>';
            }
        }
        
        echo '</div>';
        echo '</div>';
    }

    private function displayIntegrationForm(array $integrations) {
        $edit_id = isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id']) ? sanitize_text_field($_GET['id']) : '';
        $current = $edit_id && isset($integrations[$edit_id]) ? $integrations[$edit_id] : null;

        $url = $current ? $current['url'] : '';
        $active = $current ? $current['active'] : 1;
        $title_format = $current ? $current['title_format'] : '{title}';
        $body_format = $current ? $current['body_format'] : "<p>{text_only}</p>\n<hr>\n<div class=\"gallery\">\n    {images}\n</div>\n<br>\n<small><a href=\"{original_url}\" target=\"_blank\">View original post</a></small>";
        $author = $current ? $current['author'] : get_current_user_id();
        $fetch_depth = $current ? $current['fetch_depth'] : 5;
        $fetch_interval = $current && isset($current['fetch_interval']) ? $current['fetch_interval'] : 60;
        $post_date_rule = $current && isset($current['post_date_rule']) ? $current['post_date_rule'] : 'fetched';
        $remove_text_blocks = $current && isset($current['remove_text_blocks']) ? implode("\n", $current['remove_text_blocks']) : '';

        echo '<div class="wrap syndicore-wrap">';
        echo '<h1 class="wp-heading-inline">' . ($current ? 'Edit Integration' : 'Add New Integration') . '</h1>';
        echo '<a href="?page=syndicore-integrations" class="page-title-action">Cancel</a>';
        echo '<hr class="wp-header-end">';

        echo '<div class="syndicore-form-container" style="margin-top: 20px;">';
        echo '<form method="post" action="?page=syndicore-integrations">';
        wp_nonce_field('syndicore_save_integration', 'syndicore_nonce');
        echo '<input type="hidden" name="integration_id" value="' . esc_attr($edit_id) . '">';
        
        echo '<div class="syndicore-section">';
        echo '<h2 class="syndicore-section-title">Source Configuration</h2>';
        echo '<div class="syndicore-form-group">';
        echo '<label>Feed or Social URL</label>';
        echo '<div class="syndicore-validation-area">';
        echo '<input type="url" name="url" id="syndicore-url" value="' . esc_attr($url) . '" required placeholder="https://...">';
        echo '<button type="button" id="syndicore-validate-btn" class="button">Validate & Preview</button>';
        echo '</div>';
        echo '<p class="description" style="color: #50575e; margin-top: 5px;"><strong>Note:</strong> You can use standard URLs for RSS feeds, standard blogs, YouTube channels, and Reddit. For complex social networks (like Facebook, Instagram, Twitter) that block scraping, you <strong>must</strong> use an RSS scraper service (like <a href="https://fetchrss.com" target="_blank">fetchrss.com</a>) and paste the generated XML/Atom link here.</p>';
        echo '<span class="syndicore-spinner dashicons dashicons-update spin" style="display:none;"></span>';
        echo '</div>';
        
        echo '<div class="syndicore-preview-container" style="display:none;">';
        echo '<div id="syndicore-preview-content"></div>';
        echo '</div>';
        echo '</div>'; // End Section
        
        echo '<div class="syndicore-section">';
        echo '<h2 class="syndicore-section-title">Scheduling & Rules</h2>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="syndicore-toggle-wrapper">';
        echo '<input type="checkbox" name="active" value="1" ' . checked(1, $active, false) . '>';
        echo '<div class="syndicore-toggle-switch"></div>';
        echo '<span class="syndicore-toggle-label">Enable Syncing</span>';
        echo '</label>';
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="syndicore-toggle-wrapper">';
        echo '<input type="checkbox" name="remove_emojis" value="1" ' . checked(1, isset($current['remove_emojis']) ? $current['remove_emojis'] : 0, false) . '>';
        echo '<div class="syndicore-toggle-switch"></div>';
        echo '<span class="syndicore-toggle-label">Remove Emojis from Content</span>';
        echo '</label>';
        echo '</div>';

        echo '<div class="syndicore-form-group">';
        echo '<label>Remove Specific Text / Tags</label>';
        echo '<textarea name="remove_text_blocks" rows="3" placeholder="Paste text here to remove it...">' . esc_textarea($remove_text_blocks) . '</textarea>';
        echo '<p class="description">Enter specific phrases, words, or HTML tags you want to automatically strip from the content. <strong>Put each one on a new line.</strong></p>';
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label>Fetch Interval (minutes)</label>';
        echo '<input type="number" name="fetch_interval" value="' . esc_attr($fetch_interval) . '" min="5">';
        echo '<p class="description">How often should we check this feed? (Minimum 5 minutes)</p>';
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label>Post Date Rule</label>';
        echo '<select name="post_date_rule" style="width: 100%; max-width: 400px;">';
        echo '<option value="fetched" ' . selected('fetched', $post_date_rule, false) . '>Original Fetched Date (From Feed)</option>';
        echo '<option value="current" ' . selected('current', $post_date_rule, false) . '>Current Date (Time of Import)</option>';
        echo '</select>';
        echo '<p class="description">Choose what date to assign to the WordPress post when it is imported.</p>';
        echo '</div>';
        echo '</div>'; // End Section

        echo '<div class="syndicore-section">';
        echo '<h2 class="syndicore-section-title">Content Mapping</h2>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label>Title Format</label>';
        echo '<input type="text" name="title_format" value="' . esc_attr($title_format) . '" class="syndicore-modern-input">';
        echo '<p class="description">Tags: {title}, {date}, {author_name}</p>';
        echo '</div>';
              
        echo '<div class="syndicore-form-group">';
        echo '<label>Body Format</label>';
        echo '<textarea name="body_format" rows="5">' . esc_textarea($body_format) . '</textarea>';
        echo '<p class="description">Tags: {title}, {date}, {body}, {text_only}, {image}, {images}, {original_url}, {author_name}</p>';
        echo '</div>';
              
        echo '<div class="syndicore-form-group">';
        echo '<label>Assign Category</label>';
        wp_dropdown_categories([
            'hide_empty' => 0,
            'name' => 'post_category',
            'selected' => $current && isset($current['post_category']) ? $current['post_category'] : 0,
            'show_option_all' => 'Uncategorized (Default)',
            'class' => 'syndicore-modern-input'
        ]);
        echo '<p class="description">Select the WordPress category for the imported posts.</p>';
        echo '</div>';

        echo '<div class="syndicore-form-group">';
        echo '<label>Assign Tags</label>';
        $post_tags = $current && isset($current['post_tags']) ? $current['post_tags'] : '';
        echo '<input type="text" name="post_tags" value="' . esc_attr($post_tags) . '" class="syndicore-modern-input" placeholder="e.g. news, technology, sports">';
        echo '<p class="description">Comma-separated tags for the imported posts.</p>';
        echo '</div>';

        echo '<div class="syndicore-form-group">';
        echo '<label>Author</label>';
        wp_dropdown_users(['name' => 'author', 'selected' => $author]);
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label>Fetch Depth</label>';
        echo '<input type="number" name="fetch_depth" value="' . esc_attr($fetch_depth) . '" min="1" max="50">';
        echo '<p class="description">Number of recent items to check per sync.</p>';
        echo '</div>';
        echo '</div>'; // End Section
        
        echo '<div class="rss-form-submit-area" style="display: flex; gap: 15px; align-items: center; margin-top: 10px;">';
        submit_button('Save Integration', 'primary', 'submit', false);
        echo '<a href="?page=syndicore-integrations" class="button button-secondary">Exit Without Saving</a>';
        echo '</div>';
        echo '</form>';
        echo '</div>';
        echo '</div>';
    }
}
