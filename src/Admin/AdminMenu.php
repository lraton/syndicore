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
                        update_option('telegram_webhook_status', 'Connected');
                    } else {
                        $error = isset($body['description']) ? $body['description'] : 'Unknown error';
                        update_option('telegram_webhook_status', 'Failed: ' . esc_html($error));
                    }
                } else {
                    update_option('telegram_webhook_status', 'Failed: Server unreachable');
                }
            } elseif (empty($new_token)) {
                if (!empty($old_token)) {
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
        echo "<input type='number' name='syndicore_general_options[global_heartbeat]' value='" . esc_attr($val) . "' min='1' max='1440' class='syndicore-modern-input' style='max-width: 300px;' />";
        echo "<p class='description'>How often the master cron task runs to check all integrations. Default: 5 minutes.</p>";
    }

    public function renderPostStatusField() {
        $options = get_option('syndicore_general_options', []);
        $val = isset($options['default_post_status']) ? $options['default_post_status'] : 'publish';
        $statuses = ['publish' => 'Published', 'draft' => 'Draft', 'pending' => 'Pending Review'];
        echo "<select name='syndicore_general_options[default_post_status]' class='syndicore-modern-input' style='max-width: 300px;'>";
        foreach ($statuses as $k => $v) {
            echo "<option value='$k' " . selected($val, $k, false) . ">$v</option>";
        }
        echo "</select>";
    }

    public function renderDeleteOldPostsField() {
        $options = get_option('syndicore_general_options', []);
        $val = isset($options['delete_old_posts']) ? absint($options['delete_old_posts']) : 0;
        echo "<input type='number' name='syndicore_general_options[delete_old_posts]' value='" . esc_attr($val) . "' min='0' class='syndicore-modern-input' style='max-width: 300px;' />";
        echo "<p class='description'>Set to 0 to disable. If set (e.g. 30), imported posts older than this will be automatically deleted to save space.</p>";
    }

    public function renderTelegramTokenField() {
        $options = get_option('syndicore_general_options', []);
        $val = isset($options['telegram_bot_token']) ? $options['telegram_bot_token'] : '';
        echo "<input type='text' name='syndicore_general_options[telegram_bot_token]' value='" . esc_attr($val) . "' class='syndicore-modern-input' style='max-width: 500px;' placeholder='123456789:ABCdefGHIjklMNOpqrSTUvwxYZ' />";
        echo "<p class='description'>Create a bot using @BotFather on Telegram and paste the HTTP API Token here.</p>";
    }

    public function renderTelegramUsersField() {
        $options = get_option('syndicore_general_options', []);
        $val = isset($options['telegram_authorized_users']) ? $options['telegram_authorized_users'] : '';
        echo "<input type='text' name='syndicore_general_options[telegram_authorized_users]' value='" . esc_attr($val) . "' class='syndicore-modern-input' style='max-width: 500px;' placeholder='123456789, 987654321' />";
        echo "<p class='description'>Comma-separated list of Telegram Chat IDs allowed to publish remotely.</p>";
    }

    public function renderTelegramWebhookField() {
        $url = get_rest_url(null, 'Syndicore/v1/telegram');
        $status = get_option('telegram_webhook_status', '');
        
        echo "<div class='syndicore-webhook-card'>";
        echo "<div class='syndicore-webhook-header'>";
        echo "<h4 class='syndicore-webhook-title'>Automated Telegram Webhook Endpoint</h4>";
        if (strpos($status, 'Connected') !== false) {
            echo "<span class='syndicore-badge-pulse'><span class='syndicore-pulse-dot'></span> Connected</span>";
        } else {
            echo "<span class='syndicore-badge-pulse' style='background:#fef2f2; color:#ef4444; border-color:#fecaca;'><span class='syndicore-pulse-dot' style='background:#ef4444;'></span> " . esc_html($status ?: 'Not Configured') . "</span>";
        }
        echo "</div>";
        
        echo "<div class='syndicore-webhook-url-box'>";
        echo "<input type='text' id='syndicore-webhook-url' value='" . esc_attr($url) . "' class='syndicore-modern-input syndicore-webhook-input' readonly />";
        echo "<button type='button' class='syn-btn syn-btn-secondary syn-btn-sm syndicore-copy-btn' data-target='syndicore-webhook-url'>";
        echo "<svg viewBox='0 0 24 24' width='14' height='14' fill='none' stroke='currentColor' stroke-width='2'><rect x='9' y='9' width='13' height='13' rx='2' ry='2'></rect><path d='M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1'></path></svg> Copy REST URL";
        echo "</button>";
        echo "</div>";
        echo "<p style='font-size: 12px; color: #94a3b8; margin: 0;'>Syndicore automatically registers this Webhook with Telegram when you save a valid Bot Token.</p>";
        echo "</div>";
    }

    public function enqueueScripts($hook) {
        if (strpos($hook, 'syndicore') !== false) {
            wp_enqueue_style('syndicore-admin-css', plugins_url('assets/css/admin.css', dirname(__DIR__)), [], time());
            wp_enqueue_script('syndicore-admin-js', plugins_url('assets/js/admin.js', dirname(__DIR__)), ['jquery'], time(), true);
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

        echo '<div class="wrap syndicore-wrap">';
        
        // Reusable Header Component
        $this->renderHeader('Global Options & Telegram Setup');
        
        echo '<div class="syndicore-tabs-nav">';
        echo '<button type="button" class="syndicore-tab-btn active" data-tab="global"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg> Global Automation</button>';
        echo '<button type="button" class="syndicore-tab-btn" data-tab="telegram"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"></path></svg> Telegram Bot</button>';
        echo '<button type="button" class="syndicore-tab-btn" data-tab="defaults"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg> Telegram Defaults</button>';
        echo '</div>';
        
        echo '<form method="post" action="options.php">';
        settings_fields('syndicore_options_group');
        
        // TAB 1: GLOBAL AUTOMATION
        echo '<div id="tab-global" class="syndicore-tab-content active">';
        echo '<div class="syndicore-section">';
        echo '<h2 class="syndicore-section-title"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg> Global Cron & Sync Engine</h2>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Global Sync Heartbeat (minutes)</label>';
        echo "<input type='number' name='syndicore_general_options[global_heartbeat]' value='" . esc_attr($heartbeat) . "' min='1' max='1440' class='syndicore-modern-input' style='max-width: 300px;' />";
        echo "<p class='description'>Frequency of the master background task checking active integrations. Default: 5 minutes.</p>";
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Default Post Status</label>';
        echo "<select name='syndicore_general_options[default_post_status]' class='syndicore-modern-input' style='max-width: 300px;'>";
        foreach (['publish' => 'Published', 'draft' => 'Draft', 'pending' => 'Pending Review'] as $k => $v) {
            echo "<option value='$k' " . selected($postStatus, $k, false) . ">$v</option>";
        }
        echo "</select>";
        echo "<p class='description'>Initial WordPress publication status assigned to ingested content.</p>";
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Auto-Delete Retention Policy (days)</label>';
        echo "<input type='number' name='syndicore_general_options[delete_old_posts]' value='" . esc_attr($deleteOld) . "' min='0' class='syndicore-modern-input' style='max-width: 300px;' />";
        echo "<p class='description'>Automatically prune syndication posts older than the designated timeframe (0 disables pruning).</p>";
        echo '</div>';
        echo '</div>'; // End Section
        echo '</div>'; // End Tab 1
        
        // TAB 2: TELEGRAM BOT
        echo '<div id="tab-telegram" class="syndicore-tab-content">';
        echo '<div class="syndicore-section">';
        echo '<h2 class="syndicore-section-title"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"></path></svg> Telegram Bot Credentials & Webhook</h2>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Telegram Bot Token</label>';
        echo "<input type='text' name='syndicore_general_options[telegram_bot_token]' value='" . esc_attr($tgToken) . "' class='syndicore-modern-input' placeholder='123456789:ABCdefGHIjklMNOpqrSTUvwxYZ' />";
        echo "<p class='description'>Obtain a Bot Token from <strong>@BotFather</strong> on Telegram.</p>";
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Authorized Chat / User IDs</label>';
        echo "<input type='text' name='syndicore_general_options[telegram_authorized_users]' value='" . esc_attr($tgUsers) . "' class='syndicore-modern-input' placeholder='123456789, 987654321' />";
        echo "<p class='description'>Comma-separated Telegram IDs allowed to remotely submit articles.</p>";
        echo '</div>';

        $this->renderTelegramWebhookField();
        echo '</div>'; // End Section
        echo '</div>'; // End Tab 2
        
        // TAB 3: TELEGRAM DEFAULTS
        echo '<div id="tab-defaults" class="syndicore-tab-content">';
        echo '<div class="syndicore-section">';
        echo '<h2 class="syndicore-section-title"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg> Telegram Remote Post Defaults</h2>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Default Post Author</label>';
        wp_dropdown_users(['name' => 'syndicore_general_options[telegram_default_author]', 'selected' => $tgAuthor, 'class' => 'syndicore-modern-input']);
        echo "<p class='description'>WordPress user profile assigned to posts created via Telegram.</p>";
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Default Category</label>';
        wp_dropdown_categories([
            'hide_empty' => 0,
            'name' => 'syndicore_general_options[telegram_default_category]',
            'selected' => $tgCat,
            'show_option_all' => 'Uncategorized',
            'class' => 'syndicore-modern-input'
        ]);
        echo "<p class='description'>Taxonomy category assigned to Telegram posts.</p>";
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Default Tags</label>';
        echo "<input type='text' name='syndicore_general_options[telegram_default_tags]' value='" . esc_attr($tgTags) . "' class='syndicore-modern-input' placeholder='telegram, news, quick-update'>";
        echo "<p class='description'>Comma-separated tags automatically attached to Telegram articles.</p>";
        echo '</div>';
        echo '</div>'; // End Section
        echo '</div>'; // End Tab 3
        
        echo '<div style="margin-top: 24px;">';
        submit_button('Save All Settings', 'primary syn-btn syn-btn-primary', 'submit', false);
        echo '</div>';
        
        echo '</form>';
        echo '</div>';
    }

    public function renderIntegrationsPage() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $integrations = get_option('syndicore_integrations', []);
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['syndicore_nonce']) && wp_verify_nonce($_POST['syndicore_nonce'], 'syndicore_save_integration')) {
            $this->handleIntegrationSave($integrations);
            $integrations = get_option('syndicore_integrations', []);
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

    private function renderHeader(string $subtitle = 'Automated Syndication & Remote Publishing') {
        echo '<div class="syndicore-header">';
        echo '<div class="syndicore-header-brand">';
        echo '<img src="' . esc_url(plugins_url('assets/syndicore_logo.png', dirname(__DIR__))) . '" alt="Syndicore Logo" class="syndicore-logo" />';
        echo '<div class="syndicore-title-area">';
        echo '<h1>Syndicore Engine</h1>';
        echo '<p class="syndicore-subtitle">' . esc_html($subtitle) . ' <span class="syndicore-badge-pulse"><span class="syndicore-pulse-dot"></span> Cron Active</span></p>';
        echo '</div>';
        echo '</div>';
        
        echo '<div class="syndicore-header-actions">';
        echo '<a href="?page=syndicore-integrations&action=new" class="syn-btn syn-btn-primary">';
        echo '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg> Add Integration';
        echo '</a>';
        echo '<a href="?page=syndicore" class="syn-btn syn-btn-secondary">';
        echo '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg> Options';
        echo '</a>';
        echo '</div>';
        echo '</div>';
    }

    private function handleIntegrationSave(array $integrations) {
        $id = isset($_POST['integration_id']) && $_POST['integration_id'] !== '' ? sanitize_text_field($_POST['integration_id']) : uniqid('int_');
        
        $url = esc_url_raw($_POST['url']);
        if (empty($url)) {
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

        wp_schedule_single_event(time(), 'syndicore_force_sync', [$id]);
        spawn_cron();
    }

    private function handleIntegrationDelete(array $integrations, string $id) {
        if (isset($integrations[$id])) {
            unset($integrations[$id]);
            update_option('syndicore_integrations', $integrations);
        }
    }

    private function displayIntegrationsList(array $integrations) {
        echo '<div class="wrap syndicore-wrap">';
        
        $this->renderHeader('Active Syndication Feeds & Streams');

        // Metrics Overview Grid
        $totalCount = count($integrations);
        $activeCount = 0;
        $totalIntegrated = 0;

        foreach ($integrations as $int) {
            if (!empty($int['active'])) $activeCount++;
            $totalIntegrated += isset($int['articles_integrated']) ? (int)$int['articles_integrated'] : 0;
        }

        $tgStatus = get_option('telegram_webhook_status', '');
        $isTgConnected = strpos($tgStatus, 'Connected') !== false;

        echo '<div class="syndicore-metrics-grid">';
        
        echo '<div class="syndicore-metric-card">';
        echo '<div class="syndicore-metric-icon blue"><svg viewBox="0 0 24 24"><path d="M4 11a9 9 0 0 1 9 9"></path><path d="M4 4a16 16 0 0 1 16 16"></path><circle cx="5" cy="19" r="1"></circle></svg></div>';
        echo '<div class="syndicore-metric-info">';
        echo '<span class="syndicore-metric-value">' . esc_html($activeCount) . '<span style="font-size:16px; font-weight:400; color:var(--syn-text-muted);">/' . esc_html($totalCount) . '</span></span>';
        echo '<span class="syndicore-metric-label">Active Feeds</span>';
        echo '</div>';
        echo '</div>';

        echo '<div class="syndicore-metric-card">';
        echo '<div class="syndicore-metric-icon green"><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"></polyline></svg></div>';
        echo '<div class="syndicore-metric-info">';
        echo '<span class="syndicore-metric-value">' . esc_html($totalIntegrated) . '</span>';
        echo '<span class="syndicore-metric-label">Articles Ingested</span>';
        echo '</div>';
        echo '</div>';

        echo '<div class="syndicore-metric-card">';
        echo '<div class="syndicore-metric-icon purple"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg></div>';
        echo '<div class="syndicore-metric-info">';
        echo '<span class="syndicore-metric-value">5m</span>';
        echo '<span class="syndicore-metric-label">Cron Heartbeat</span>';
        echo '</div>';
        echo '</div>';

        echo '<div class="syndicore-metric-card">';
        echo '<div class="syndicore-metric-icon ' . ($isTgConnected ? 'green' : 'amber') . '"><svg viewBox="0 0 24 24"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"></path></svg></div>';
        echo '<div class="syndicore-metric-info">';
        echo '<span class="syndicore-metric-value" style="font-size: 18px;">' . ($isTgConnected ? 'Connected' : 'Standby') . '</span>';
        echo '<span class="syndicore-metric-label">Telegram Bot</span>';
        echo '</div>';
        echo '</div>';

        echo '</div>'; // End Metrics Grid

        // Search & Filter Toolbar
        echo '<div class="syndicore-toolbar">';
        echo '<div class="syndicore-search-box">';
        echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>';
        echo '<input type="text" id="syndicore-search-input" class="syndicore-search-input" placeholder="Search integrations by title or URL..." />';
        echo '</div>';
        
        echo '<div class="syndicore-filter-group">';
        echo '<button type="button" class="syndicore-filter-btn active" data-filter="all">All (' . esc_html($totalCount) . ')</button>';
        echo '<button type="button" class="syndicore-filter-btn" data-filter="active">Active (' . esc_html($activeCount) . ')</button>';
        echo '<button type="button" class="syndicore-filter-btn" data-filter="inactive">Inactive (' . esc_html($totalCount - $activeCount) . ')</button>';
        echo '</div>';
        echo '</div>';

        // Grid of Integration Cards
        echo '<div class="syndicore-grid">';
        
        if (empty($integrations)) {
            echo '<div class="syndicore-empty-state">';
            echo '<div class="syndicore-empty-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 11a9 9 0 0 1 9 9"></path><path d="M4 4a16 16 0 0 1 16 16"></path><circle cx="5" cy="19" r="1"></circle></svg></div>';
            echo '<h3 class="syndicore-empty-title">No Content Integrations Active</h3>';
            echo '<p class="syndicore-empty-desc">Connect YouTube channels, Reddit communities, standard RSS feeds, or custom scrapers to automate article publishing into WordPress.</p>';
            echo '<a href="?page=syndicore-integrations&action=new" class="syn-btn syn-btn-primary">';
            echo '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg> Create First Integration';
            echo '</a>';
            echo '</div>';
        } else {
            foreach ($integrations as $id => $int) {
                $delete_url = wp_nonce_url(add_query_arg(['action' => 'delete', 'id' => $id]), 'syndicore_delete_' . $id);
                $isActive = !empty($int['active']);
                
                $found = isset($int['articles_found']) ? $int['articles_found'] : 0;
                $integrated = isset($int['articles_integrated']) ? $int['articles_integrated'] : 0;
                
                $lastFetch = isset($int['last_fetch']) && $int['last_fetch'] > 0 ? get_date_from_gmt(date('Y-m-d H:i:s', $int['last_fetch']), 'Y-m-d H:i') : 'Never';
                $intervalMinutes = isset($int['fetch_interval']) && $int['fetch_interval'] > 0 ? (int)$int['fetch_interval'] : 60;
                $nextFetch = isset($int['last_fetch']) && $int['last_fetch'] > 0 ? get_date_from_gmt(date('Y-m-d H:i:s', $int['last_fetch'] + ($intervalMinutes * 60)), 'Y-m-d H:i') : 'Now';

                // Detect Platform Badge
                $platform = 'rss';
                $platformName = 'RSS Feed';
                $urlLower = strtolower($int['url']);

                if (strpos($urlLower, 'youtube.com') !== false || strpos($urlLower, 'youtu.be') !== false) {
                    $platform = 'youtube';
                    $platformName = 'YouTube Channel';
                } elseif (strpos($urlLower, 'reddit.com') !== false) {
                    $platform = 'reddit';
                    $platformName = 'Reddit Community';
                } elseif (strpos($urlLower, 't.me') !== false || strpos($urlLower, 'telegram') !== false) {
                    $platform = 'telegram';
                    $platformName = 'Telegram Stream';
                }

                echo '<div class="syndicore-card ' . ($isActive ? 'is-active' : '') . '">';
                
                echo '<div class="syndicore-card-header">';
                echo '<div>';
                echo '<span class="syndicore-platform-badge ' . esc_attr($platform) . '">' . esc_html($platformName) . '</span>';
                echo '<h3 class="syndicore-card-title">' . esc_html($int['url']) . '</h3>';
                echo '</div>';
                
                // Switch toggle
                echo '<label class="syn-switch">';
                echo '<input type="checkbox" class="syn-toggle-integration" data-id="' . esc_attr($id) . '" ' . checked(1, $isActive ? 1 : 0, false) . ' />';
                echo '<span class="syn-slider"></span>';
                echo '</label>';
                echo '</div>';
                
                echo '<div class="syndicore-card-stats">';
                echo '<div class="syndicore-stat-box"><span class="syndicore-stat-num stat-found">' . esc_html($found) . '</span><span class="syndicore-stat-lbl">Discovered</span></div>';
                echo '<div class="syndicore-stat-box"><span class="syndicore-stat-num stat-integrated">' . esc_html($integrated) . '</span><span class="syndicore-stat-lbl">Published</span></div>';
                echo '</div>';

                echo '<div class="syndicore-timestamps">';
                echo '<strong>Last Check:</strong> <span class="stat-last-fetch">' . esc_html($lastFetch) . '</span><br>';
                echo '<strong>Next Schedule:</strong> ' . esc_html($nextFetch) . ' (' . esc_html($intervalMinutes) . 'm interval)';
                echo '</div>';
                
                echo '<div class="syndicore-card-footer">';
                echo '<button type="button" class="syn-btn syn-btn-secondary syn-btn-sm syndicore-sync-now-btn" data-id="' . esc_attr($id) . '">';
                echo '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg> Sync Now';
                echo '</button>';
                
                echo '<div style="display: flex; gap: 6px;">';
                echo '<a href="?page=syndicore-integrations&action=edit&id=' . esc_attr($id) . '" class="syn-btn syn-btn-secondary syn-btn-sm">Edit</a>';
                echo '<a href="' . esc_url($delete_url) . '" class="syn-btn syn-btn-danger syn-btn-sm" onclick="return confirm(\'Delete this syndicore feed integration?\')">Delete</a>';
                echo '</div>';
                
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
        
        $this->renderHeader($current ? 'Edit Integration Settings' : 'Create New Content Ingestion Stream');

        echo '<form method="post" action="?page=syndicore-integrations">';
        wp_nonce_field('syndicore_save_integration', 'syndicore_nonce');
        echo '<input type="hidden" name="integration_id" value="' . esc_attr($edit_id) . '">';
        
        echo '<div class="syndicore-form-layout">';
        
        // LEFT COLUMN: MAIN FORM SECTIONS
        echo '<div class="syndicore-form-col-main">';
        
        // SECTION 1: SOURCE CONFIG
        echo '<div class="syndicore-section">';
        echo '<h2 class="syndicore-section-title"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg> 1. Source & Connection</h2>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Feed or Social Media URL</label>';
        echo '<div style="display: flex; gap: 10px;">';
        echo '<input type="url" name="url" id="syndicore-url" value="' . esc_attr($url) . '" required class="syndicore-modern-input" placeholder="https://www.youtube.com/channel/..." style="flex:1;" />';
        echo '<button type="button" id="syndicore-validate-btn" class="syn-btn syn-btn-secondary" style="white-space:nowrap;">Validate & Preview</button>';
        echo '</div>';
        echo '<p class="description">Supports standard RSS/Atom feeds, YouTube channel URLs, Reddit subreddits, and third-party RSS bridges (e.g. FetchRSS).</p>';
        echo '</div>';
        echo '</div>'; // End Section 1
        
        // SECTION 2: SCHEDULING & RULES
        echo '<div class="syndicore-section">';
        echo '<h2 class="syndicore-section-title"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg> 2. Scheduling & Ingestion Rules</h2>';
        
        echo '<div class="syndicore-form-group" style="display: flex; align-items: center; justify-content: space-between; background: var(--syn-bg); padding: 14px; border-radius: var(--syn-radius-md); border: 1px solid var(--syn-border);">';
        echo '<div><strong style="font-size: 14px;">Enable Active Syncing</strong><p class="description" style="margin:2px 0 0 0;">Toggle whether background cron worker processes this stream.</p></div>';
        echo '<label class="syn-switch"><input type="checkbox" name="active" value="1" ' . checked(1, $active, false) . ' /><span class="syn-slider"></span></label>';
        echo '</div>';
        
        echo '<div class="syndicore-form-group" style="display: flex; align-items: center; justify-content: space-between; background: var(--syn-bg); padding: 14px; border-radius: var(--syn-radius-md); border: 1px solid var(--syn-border);">';
        echo '<div><strong style="font-size: 14px;">Sanitize & Strip Emojis</strong><p class="description" style="margin:2px 0 0 0;">Automatically clean emoji icons from article titles and bodies.</p></div>';
        echo '<label class="syn-switch"><input type="checkbox" name="remove_emojis" value="1" ' . checked(1, isset($current['remove_emojis']) ? $current['remove_emojis'] : 0, false) . ' /><span class="syn-slider"></span></label>';
        echo '</div>';

        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Fetch Frequency Interval (minutes)</label>';
        echo '<input type="number" name="fetch_interval" value="' . esc_attr($fetch_interval) . '" min="5" class="syndicore-modern-input" style="max-width: 250px;" />';
        echo '<p class="description">Minimum time buffer between stream retrieval cycles (Min 5m).</p>';
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Post Date Rule</label>';
        echo '<select name="post_date_rule" class="syndicore-modern-input" style="max-width: 350px;">';
        echo '<option value="fetched" ' . selected('fetched', $post_date_rule, false) . '>Original Timestamp (From RSS Feed)</option>';
        echo '<option value="current" ' . selected('current', $post_date_rule, false) . '>Current Date (Time of Ingestion)</option>';
        echo '</select>';
        echo '</div>';

        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Text & HTML Tag Blacklist (One per line)</label>';
        echo '<textarea name="remove_text_blocks" rows="3" class="syndicore-modern-input" placeholder="Sponsored Content&#10;<div class=&quot;ad&quot;>...</div>">' . esc_textarea($remove_text_blocks) . '</textarea>';
        echo '<p class="description">Phrases, scripts, or tags listed here will be stripped prior to publishing.</p>';
        echo '</div>';
        echo '</div>'; // End Section 2

        // SECTION 3: CONTENT MAPPING
        echo '<div class="syndicore-section">';
        echo '<h2 class="syndicore-section-title"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg> 3. Content Mapping & Template Engine</h2>';
        
        echo '<div style="margin-bottom: 16px;">';
        echo '<label class="field-label">Quick Tag Helper (Click tag pill to insert into focused field):</label>';
        echo '<div class="syndicore-tag-pills">';
        foreach (['{title}', '{body}', '{text_only}', '{original_url}', '{image}', '{images}', '{author_name}', '{date}'] as $t) {
            echo '<span class="syndicore-tag-pill" data-tag="' . esc_attr($t) . '">' . esc_html($t) . '</span>';
        }
        echo '</div>';
        echo '</div>';

        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Post Title Format</label>';
        echo '<input type="text" name="title_format" value="' . esc_attr($title_format) . '" class="syndicore-modern-input">';
        echo '</div>';
              
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Post Body Template</label>';
        echo '<textarea name="body_format" rows="6" class="syndicore-modern-input" style="font-family:monospace; font-size:13px;">' . esc_textarea($body_format) . '</textarea>';
        echo '</div>';
              
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Assign Category</label>';
        wp_dropdown_categories([
            'hide_empty' => 0,
            'name' => 'post_category',
            'selected' => $current && isset($current['post_category']) ? $current['post_category'] : 0,
            'show_option_all' => 'Uncategorized (Default)',
            'class' => 'syndicore-modern-input'
        ]);
        echo '</div>';

        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Assign Post Tags</label>';
        $post_tags = $current && isset($current['post_tags']) ? $current['post_tags'] : '';
        echo '<input type="text" name="post_tags" value="' . esc_attr($post_tags) . '" class="syndicore-modern-input" placeholder="news, tech, syndicate">';
        echo '</div>';

        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Assigned Author</label>';
        wp_dropdown_users(['name' => 'author', 'selected' => $author, 'class' => 'syndicore-modern-input']);
        echo '</div>';
        
        echo '<div class="syndicore-form-group">';
        echo '<label class="field-label">Fetch Depth Limit (Items per run)</label>';
        echo '<input type="number" name="fetch_depth" value="' . esc_attr($fetch_depth) . '" min="1" max="50" class="syndicore-modern-input" style="max-width: 250px;">';
        echo '</div>';
        echo '</div>'; // End Section 3
        
        echo '<div style="display: flex; gap: 14px; margin-top: 24px;">';
        submit_button('Save Integration Stream', 'primary syn-btn syn-btn-primary', 'submit', false);
        echo '<a href="?page=syndicore-integrations" class="syn-btn syn-btn-secondary">Cancel</a>';
        echo '</div>';

        echo '</div>'; // End Left Column
        
        // RIGHT COLUMN: LIVE INSPECTION SIDEBAR
        echo '<div class="syndicore-form-col-sidebar">';
        echo '<div class="syndicore-preview-card">';
        echo '<h3 style="font-size: 16px; font-weight: 700; color: var(--syn-text-main); margin: 0 0 10px 0; display:flex; align-items:center; gap:8px;">';
        echo '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg> Feed Inspector';
        echo '</h3>';
        echo '<p style="font-size: 13px; color: var(--syn-text-muted); margin-bottom: 16px;">Paste a Feed URL and click "Validate & Preview" to inspect parsed posts in real-time.</p>';
        echo '<div class="syndicore-preview-container" style="display:none;">';
        echo '<div id="syndicore-preview-content"></div>';
        echo '</div>';
        echo '</div>';
        echo '</div>'; // End Right Column

        echo '</div>'; // End Form Layout
        
        echo '</form>';
        echo '</div>';
    }
}
