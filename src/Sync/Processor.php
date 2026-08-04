<?php

namespace Syndicore\Sync;

class Processor {
    public function processIntegration(array $integration) {
        $intervalMinutes = isset($integration['fetch_interval']) && $integration['fetch_interval'] > 0 ? (int)$integration['fetch_interval'] : 60;
        $lastFetch = isset($integration['last_fetch']) ? (int)$integration['last_fetch'] : 0;
        
        if (time() < $lastFetch + ($intervalMinutes * 60)) {
            return; // Not time yet
        }

        if (!function_exists('fetch_feed')) {
            require_once ABSPATH . WPINC . '/feed.php';
        }

        $feed = fetch_feed($integration['url']);
        if (is_wp_error($feed)) {
            error_log('Syndicore Error: Could not fetch feed for ' . $integration['url'] . '. ' . $feed->get_error_message());
            return;
        }

        $integration['last_fetch'] = time();

        $depth = $integration['fetch_depth'] > 0 ? (int)$integration['fetch_depth'] : 5;
        // Fetch a buffer to allow for skipped items
        $items = $feed->get_items(0, 20);
        $totalFound = $feed->get_item_quantity();

        $integration['articles_found'] = $totalFound;
        if (!isset($integration['articles_integrated'])) {
            $integration['articles_integrated'] = 0;
        }

        $newlyIntegrated = 0;
        $validItemsProcessed = 0;

        foreach ($items as $item) {
            if ($validItemsProcessed >= $depth) {
                break;
            }

            $status = $this->processItem($item, $integration);
            
            if ($status === 'skipped') {
                continue; // Do not count skipped items towards the fetch depth
            }

            $validItemsProcessed++;

            if ($status === 'created') {
                $newlyIntegrated++;
            }
        }

        $integration['articles_integrated'] += $newlyIntegrated;
        $this->saveIntegrationStats($integration);
    }

    private function saveIntegrationStats(array $integration) {
        $integrations = get_option('syndicore_integrations', []);
        if (isset($integrations[$integration['id']])) {
            $integrations[$integration['id']]['articles_found'] = $integration['articles_found'];
            $integrations[$integration['id']]['articles_integrated'] = $integration['articles_integrated'];
            $integrations[$integration['id']]['last_fetch'] = $integration['last_fetch'];
            update_option('syndicore_integrations', $integrations);
        }
    }

    private function processItem($item, array $integration): string {
        $guid = $item->get_id();
        if (!$guid) {
            $guid = $item->get_permalink();
        }
        if (!$guid) {
            return 'skipped'; // Cannot uniquely identify
        }
        
        // Skip unavailable content immediately
        $title = $item->get_title();
        if (strpos($title, "This content isn't available") !== false) {
            return 'skipped';
        }

        $hash = md5($title . $item->get_content());

        $existingPostId = $this->findExistingPostId($guid);

        if ($existingPostId) {
            $existingHash = get_post_meta($existingPostId, '_source_item_hash', true);
            if ($existingHash !== $hash) {
                $this->updatePost($existingPostId, $item, $integration, $hash);
            }
            return 'existing';
        }

        $created = $this->createPost($item, $integration, $guid, $hash);
        return $created ? 'created' : 'skipped';
    }

    private function findExistingPostId(string $guid): int {
        $query = new \WP_Query([
            'post_type' => 'post',
            'post_status' => 'any',
            'meta_query' => [
                [
                    'key' => '_source_item_guid',
                    'value' => $guid,
                    'compare' => '='
                ]
            ],
            'fields' => 'ids',
            'posts_per_page' => 1,
            'no_found_rows' => true,
        ]);

        return !empty($query->posts) ? (int)$query->posts[0] : 0;
    }

    private function createPost($item, array $integration, string $guid, string $hash): bool {
        $postData = $this->buildPostData($item, $integration);

        $postId = wp_insert_post($postData);
        if (is_wp_error($postId) || !$postId) {
            return false;
        }

        $sideload = $this->sideloadContentImages($postId, $postData['post_content']);
        if ($postData['post_content'] !== $sideload['html']) {
            wp_update_post(['ID' => $postId, 'post_content' => $sideload['html']]);
        }
        if ($sideload['thumbnail_id']) {
            set_post_thumbnail($postId, $sideload['thumbnail_id']);
        }

        update_post_meta($postId, '_source_item_guid', $guid);
        update_post_meta($postId, '_source_item_hash', $hash);
        update_post_meta($postId, '_source_original_url', $item->get_permalink());

        return true;
    }

    private function updatePost(int $postId, $item, array $integration, string $hash) {
        $postData = $this->buildPostData($item, $integration);
        $postData['ID'] = $postId;
        
        $sideload = $this->sideloadContentImages($postId, $postData['post_content']);
        if ($postData['post_content'] !== $sideload['html']) {
            $postData['post_content'] = $sideload['html'];
        }
        if ($sideload['thumbnail_id']) {
            set_post_thumbnail($postId, $sideload['thumbnail_id']);
        }

        wp_update_post($postData);
        update_post_meta($postId, '_source_item_hash', $hash);
    }

    private function buildPostData($item, array $integration): array {
        $tags = $this->extractTags($item, $integration);

        $title = $this->replaceTags($integration['title_format'], $tags);
        $content = $this->replaceTags($integration['body_format'], $tags);
        
        $slug = $this->generateCleanSlug($title);

        $options = get_option('syndicore_general_options', []);
        $postStatus = isset($options['default_post_status']) ? $options['default_post_status'] : 'publish';

        $postDateRule = isset($integration['post_date_rule']) ? $integration['post_date_rule'] : 'fetched';
        $postDate = $postDateRule === 'current' ? current_time('mysql') : date('Y-m-d H:i:s', strtotime($tags['{date}']));

        $postData = [
            'post_title' => $title,
            'post_content' => $content,
            'post_name' => $slug,
            'post_status' => $postStatus,
            'post_author' => $integration['author'],
            'post_type' => 'post',
            'post_date' => $postDate,
        ];

        if (isset($integration['post_category']) && $integration['post_category'] > 0) {
            $postData['post_category'] = [$integration['post_category']];
        }

        if (!empty($integration['post_tags'])) {
            $postData['tags_input'] = $integration['post_tags'];
        }

        return $postData;
    }

    public function extractTags($item, array $integration): array {
        $authorName = 'Unknown';
        if ($author = $item->get_author()) {
            $authorName = $author->get_name();
        }

        $rawContent = $item->get_content();
        $title = $item->get_title();
        
        // Remove Custom Text Blocks if any
        if (!empty($integration['remove_text_blocks']) && is_array($integration['remove_text_blocks'])) {
            foreach ($integration['remove_text_blocks'] as $block) {
                if (!empty($block)) {
                    // Use str_replace for exact text matching. Case-insensitive might be better but exact is safer.
                    // Actually, str_ireplace is better so users don't have to worry about exact casing.
                    $rawContent = str_ireplace($block, '', $rawContent);
                    $title = str_ireplace($block, '', $title);
                }
            }
        }

        // Remove FetchRSS branding (including preceding <br> tags)
        $rawContent = preg_replace('/(<br\s*\/?>\s*)*<span[^>]*>\s*\(Feed generated with.*?<\/span>\s*/is', '', $rawContent);

        if (isset($integration['remove_emojis']) && $integration['remove_emojis']) {
            $rawContent = $this->stripEmojis($rawContent);
            $title = $this->stripEmojis($title);
        }

        // Extract all images
        $allImages = [];
        if ($enclosure = $item->get_enclosure()) {
            if (strpos($enclosure->get_type(), 'image/') === 0) {
                $allImages[] = '<img src="' . esc_url($enclosure->get_link()) . '" alt="" />';
            }
        }
        
        if (preg_match_all('/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $rawContent, $matches)) {
            foreach ($matches[0] as $idx => $imgTag) {
                // To avoid duplicate if enclosure is the same as first image, check src
                $src = $matches[1][$idx];
                $imgHtml = '<img src="' . esc_url($src) . '" alt="" />';
                if (!in_array($imgHtml, $allImages)) {
                    $allImages[] = $imgHtml;
                }
            }
        }

        $firstImage = !empty($allImages) ? $allImages[0] : '';
        $imagesHtml = implode('<br>', $allImages);

        // Create text_only by removing all img tags
        $textOnly = preg_replace('/<img[^>]*>/i', '', $rawContent);

        // Handle generic titles (e.g. from Facebook)
        if (preg_match('/^Photos from.*?post$/i', $title)) {
            // Facebook/FetchRSS often uses <br> instead of <p>, so we split by both to get the first real block of text
            $blocks = preg_split('/(<\/?p>|<br\s*\/?>|\n)/i', $rawContent);
            foreach ($blocks as $block) {
                $cleanBlock = trim(strip_tags($block));
                if (!empty($cleanBlock)) {
                    // Use the first non-empty line/paragraph as the title
                    $title = mb_substr($cleanBlock, 0, 100);
                    break;
                }
            }
        }

        return [
            '{title}' => $title,
            '{date}' => $item->get_date('Y-m-d H:i:s') ?: current_time('mysql'),
            '{body}' => $rawContent,
            '{text_only}' => $textOnly,
            '{image}' => $firstImage,
            '{images}' => $imagesHtml,
            '{original_url}' => $item->get_permalink(),
            '{author_name}' => $authorName,
        ];
    }

    private function replaceTags(string $format, array $tags): string {
        return str_replace(array_keys($tags), array_values($tags), $format);
    }

    private function stripEmojis(string $text): string {
        return preg_replace('/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{1F700}-\x{1F77F}\x{1F780}-\x{1F7FF}\x{1F800}-\x{1F8FF}\x{1F900}-\x{1F9FF}\x{1FA00}-\x{1FA6F}\x{1FA70}-\x{1FAFF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}]/u', '', $text);
    }

    private function generateCleanSlug(string $title): string {
        return sanitize_title($this->stripEmojis($title));
    }

    private function sideloadContentImages(int $postId, string $html): array {
        if (!function_exists('media_handle_sideload')) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        // Global cache to prevent downloading the same image for different posts
        $imageMap = get_option('syndicore_image_cache', []);
        $changed = false;
        $firstId = 0;

        $html = preg_replace_callback('/(<img[^>]+src=["\'])([^"\']+)(["\'][^>]*>)/i', function($matches) use ($postId, &$imageMap, &$changed, &$firstId) {
            $remoteUrl = $matches[2];
            
            if (isset($imageMap[$remoteUrl])) {
                if (!$firstId) $firstId = $imageMap[$remoteUrl]['id'];
                return $matches[1] . $imageMap[$remoteUrl]['url'] . $matches[3];
            }

            $downloadUrl = html_entity_decode($remoteUrl);
            $id = $this->robustSideloadImage($downloadUrl, $postId);
            
            if (!is_wp_error($id) && $id > 0) {
                $localUrl = wp_get_attachment_url($id);
                $imageMap[$remoteUrl] = ['id' => $id, 'url' => $localUrl];
                $changed = true;
                if (!$firstId) $firstId = $id;
                return $matches[1] . $localUrl . $matches[3];
            } else {
                if (is_wp_error($id)) {
                    error_log('Syndicore Sideload Error for ' . $downloadUrl . ': ' . $id->get_error_message());
                }
            }

            return $matches[0];
        }, $html);

        if ($changed) {
            update_option('syndicore_image_cache', $imageMap, false);
        }

        return ['html' => $html, 'thumbnail_id' => $firstId];
    }

    private function robustSideloadImage(string $url, int $postId) {
        $tmp = download_url($url);
        if (is_wp_error($tmp)) {
            return $tmp;
        }

        $file_array = [
            'name' => basename(parse_url($url, PHP_URL_PATH)),
            'tmp_name' => $tmp
        ];

        // Ensure the file has an extension
        $mime = mime_content_type($tmp);
        $ext = '';
        if ($mime === 'image/jpeg') $ext = 'jpg';
        elseif ($mime === 'image/png') $ext = 'png';
        elseif ($mime === 'image/webp') $ext = 'webp';
        elseif ($mime === 'image/gif') $ext = 'gif';

        if ($ext && !preg_match("/\.$ext$/i", $file_array['name'])) {
            // Strip any query-like garbage from name and append extension
            $file_array['name'] = sanitize_file_name(preg_replace('/[^a-zA-Z0-9_-]/', '', $file_array['name'])) . '.' . $ext;
        }

        // If name is still empty, give it a random name
        if (empty($file_array['name']) || $file_array['name'] === '.' . $ext) {
            $file_array['name'] = uniqid('img_') . ($ext ? '.' . $ext : '.jpg');
        }

        $id = media_handle_sideload($file_array, $postId);
        
        if (is_wp_error($id)) {
            @unlink($file_array['tmp_name']);
        }
        
        return $id;
    }
}
