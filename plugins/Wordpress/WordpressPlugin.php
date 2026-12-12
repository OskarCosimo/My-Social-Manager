<?php
// plugins/Wordpress/WordpressPlugin.php

require_once __DIR__ . '/../../app/Core/Config.php';
require_once __DIR__ . '/../../app/Models/UsageManager.php';

class WordpressPlugin implements SocialPluginInterface {

    public function getId(): string {
        return 'wordpress';
    }

    public function getName(): string {
        return 'WordPress (REST API)';
    }

    /**
     * Get official brand color hex code for WordPress
     */
    public function getColor(): string {
        return '#21759B';
    }

    public function getSettingsFields(): array {
        return [];
    }

    public function getAuthUrl(): string {
        return '/accounts/manual-setup?platform=' . $this->getId();
    }

    public function getManualSetupHtml(): string {
        return '
        <div class="alert alert-info small mb-4">
            <strong>Connect your WordPress Site:</strong><br><br>
            1. Open your WordPress Admin Dashboard (WordPress 5.6+ required).<br>
            2. Go to <strong>Users &rarr; Profile</strong> and scroll to <strong>Application Passwords</strong>.<br>
            3. Enter <code>My Social Manager</code> and click <strong>Add New Application Password</strong>.<br>
            4. Copy the generated 24-character password and enter your details below.
        </div>

        <input type="hidden" name="wp_submit" value="1">

        <div class="mb-3">
            <label class="form-label fw-bold">WordPress Site URL</label>
            <input type="url" name="site_url" class="form-control" placeholder="https://example.com" required>
            <div class="form-text">Include https:// and no trailing slash.</div>
        </div>

        <div class="mb-3">
            <label class="form-label fw-bold">WordPress Username or Email</label>
            <input type="text" name="wp_username" class="form-control" placeholder="e.g. admin or editor" required>
        </div>

        <div class="mb-4">
            <label class="form-label fw-bold">Application Password</label>
            <input type="password" name="app_password" class="form-control" placeholder="xxxx xxxx xxxx xxxx xxxx xxxx" required>
        </div>
        ';
    }

    public function handleCallback(array $requestData): array {
        if (!isset($requestData['wp_submit'])) {
            throw new Exception("Invalid form submission.");
        }

        $rawSiteUrl = trim($requestData['site_url'] ?? '');
        $username = trim($requestData['wp_username'] ?? '');
        $appPassword = trim($requestData['app_password'] ?? '');

        if (empty($rawSiteUrl) || empty($username) || empty($appPassword)) {
            throw new Exception("Site URL, Username, and Application Password are required.");
        }

        $parsed = parse_url($rawSiteUrl);
        if (!isset($parsed['scheme']) || !isset($parsed['host'])) {
            throw new Exception("Please enter a valid Site URL (e.g. https://yourblog.com).");
        }

        $siteUrl = rtrim($parsed['scheme'] . '://' . $parsed['host'] . ($parsed['path'] ?? ''), '/');

        // Test credentials by requesting current user profile
        $authHeader = 'Basic ' . base64_encode("{$username}:{$appPassword}");
        $apiUrl = "{$siteUrl}/wp-json/wp/v2/users/me";

        $ch = curl_init($apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: {$authHeader}",
            "Accept: application/json"
        ]);
        $resRaw = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $res = json_decode($resRaw, true) ?? [];

        if ($httpCode !== 200 || empty($res['id'])) {
            $errorMsg = $res['message'] ?? "WordPress rejected credentials (HTTP {$httpCode}). Make sure REST API and Application Passwords are enabled.";
            throw new Exception($errorMsg);
        }

        $userDisplayName = $res['name'] ?? $username;
        $hostName = $parsed['host'];

        $bundledData = json_encode([
            'site_url'     => $siteUrl,
            'username'     => $username,
            'app_password' => $appPassword,
            'user_id'      => $res['id']
        ]);

        if (!UsageManager::canAddAccount($_SESSION['user_id'])) {
            throw new Exception("You have reached the maximum number of social accounts allowed for your plan.");
        }

        return [
            'access_token'     => $bundledData,
            'platform_user_id' => $siteUrl . '_' . $res['id'],
            'platform_name'    => "{$userDisplayName} ({$hostName})"
        ];
    }

    /**
     * Live verification of WordPress REST API credentials
     */
    public function checkTokenStatus(string $accessToken): array {
        $decoded = json_decode($accessToken, true);
        if (!is_array($decoded)) {
            return ['valid' => false, 'message' => 'Malformed WordPress credentials.'];
        }

        $siteUrl = $decoded['site_url'] ?? '';
        $username = $decoded['username'] ?? '';
        $appPassword = $decoded['app_password'] ?? '';

        if (empty($siteUrl) || empty($username) || empty($appPassword)) {
            return ['valid' => false, 'message' => 'Incomplete WordPress credentials stored.'];
        }

        $authHeader = 'Basic ' . base64_encode("{$username}:{$appPassword}");
        $apiUrl = "{$siteUrl}/wp-json/wp/v2/users/me";

        $ch = curl_init($apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: {$authHeader}",
            "Accept: application/json"
        ]);
        $resRaw = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $res = json_decode($resRaw, true) ?? [];

        if ($httpCode === 200 && !empty($res['id'])) {
            $name = $res['name'] ?? $username;
            $host = parse_url($siteUrl, PHP_URL_HOST);
            return [
                'valid'   => true,
                'message' => "WordPress active (@{$name} on {$host})"
            ];
        }

        $errorMsg = $res['message'] ?? "WordPress authorization failed (HTTP {$httpCode}). Check Application Password.";
        return [
            'valid'   => false,
            'message' => $errorMsg
        ];
    }

    /**
     * Merge explicit hidden post tags with hashtags extracted from post text
     */
    private function extractHashtags(string $text, array $explicitTags = []): array {
        $tags = [];

        // 1. Add explicit tags passed from compose/worker first
        foreach ($explicitTags as $rawTag) {
            $cleanTag = trim(ltrim(trim((string)$rawTag), '#'));
            if ($cleanTag !== '') {
                $lowerKey = mb_strtolower($cleanTag, 'UTF-8');
                if (!isset($tags[$lowerKey])) {
                    $tags[$lowerKey] = $cleanTag;
                }
            }
        }

        // 2. Strip URLs first to prevent matching URL fragments (#anchor) as tags
        $textWithoutUrls = preg_replace('/https?:\/\/[^\s<>"\'\)]+/u', ' ', $text);
        if (preg_match_all('/(?:^|\s)#([\p{L}\p{N}_\-]+)/u', $textWithoutUrls, $matches)) {
            foreach ($matches[1] as $rawTag) {
                $cleanTag = trim($rawTag);
                if ($cleanTag !== '') {
                    $lowerKey = mb_strtolower($cleanTag, 'UTF-8');
                    if (!isset($tags[$lowerKey])) {
                        $tags[$lowerKey] = $cleanTag;
                    }
                }
            }
        }

        return array_values($tags);
    }

    /**
     * Resolve tag names to WordPress numeric term IDs (creating missing tags when permitted)
     */
    private function resolveTagIds(string $siteUrl, string $authHeader, array $tagNames): array {
        if (empty($tagNames)) {
            return [];
        }

        $tagIds = [];
        $tagsEndpoint = "{$siteUrl}/wp-json/wp/v2/tags";

        foreach ($tagNames as $tagName) {
            // Try creating the tag first; WordPress returns term_exists + term_id if it already exists
            $ch = curl_init($tagsEndpoint);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 8);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['name' => $tagName]));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Authorization: {$authHeader}",
                "Content-Type: application/json",
                "Accept: application/json"
            ]);
            $resRaw = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $res = json_decode((string)$resRaw, true) ?? [];

            if ($httpCode === 201 && !empty($res['id'])) {
                $tagIds[] = (int)$res['id'];
                continue;
            }

            if ($httpCode === 400 && ($res['code'] ?? '') === 'term_exists' && !empty($res['data']['term_id'])) {
                $tagIds[] = (int)$res['data']['term_id'];
                continue;
            }

            // Fallback lookup by search query if creation failed or user cannot create new tags
            $searchUrl = $tagsEndpoint . '?search=' . urlencode($tagName) . '&per_page=10';
            $chGet = curl_init($searchUrl);
            curl_setopt($chGet, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($chGet, CURLOPT_TIMEOUT, 8);
            curl_setopt($chGet, CURLOPT_HTTPHEADER, [
                "Authorization: {$authHeader}",
                "Accept: application/json"
            ]);
            $getRaw = curl_exec($chGet);
            $getCode = curl_getinfo($chGet, CURLINFO_HTTP_CODE);
            curl_close($chGet);

            if ($getCode === 200) {
                $terms = json_decode((string)$getRaw, true);
                if (is_array($terms)) {
                    $targetLower = mb_strtolower($tagName, 'UTF-8');
                    foreach ($terms as $term) {
                        $termName = mb_strtolower((string)($term['name'] ?? ''), 'UTF-8');
                        $termSlug = mb_strtolower((string)($term['slug'] ?? ''), 'UTF-8');
                        if (($termName === $targetLower || $termSlug === $targetLower) && !empty($term['id'])) {
                            $tagIds[] = (int)$term['id'];
                            break;
                        }
                    }
                }
            }
        }

        return array_values(array_unique($tagIds));
    }

    public function publishPost(string $content, array $mediaUrls, string $accessToken): array {
        return $this->publishPostWithLink($content, $mediaUrls, $accessToken, null, []);
    }

    public function publishPostWithLink(
        string $content,
        array $mediaUrls,
        string $accessToken,
        ?string $sourceLink = null,
        array $platformSettings = []
    ): array {
        $decoded = json_decode($accessToken, true);
        if (!is_array($decoded)) {
            return ['success' => false, 'error' => 'Invalid WordPress credentials stored.'];
        }

        $siteUrl = $decoded['site_url'] ?? '';
        $username = $decoded['username'] ?? '';
        $appPassword = $decoded['app_password'] ?? '';

        $authHeader = 'Basic ' . base64_encode("{$username}:{$appPassword}");

        // Format HTML content
        $formattedContent = preg_replace('/<br\s*\/?>/i', "\n", $content);
        $cleanText = trim(strip_tags(html_entity_decode($formattedContent, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        // Merge explicit hidden tags and text hashtags, then resolve WordPress term IDs
        $explicitTags = isset($platformSettings['post_tags']) && is_array($platformSettings['post_tags'])
            ? $platformSettings['post_tags']
            : [];
        $tagNames = $this->extractHashtags($cleanText, $explicitTags);
        $tagIds = $this->resolveTagIds($siteUrl, $authHeader, $tagNames);

        // Use explicit post_title when supplied, otherwise fall back to the first 80 chars of text
        $explicitTitle = isset($platformSettings['post_title']) ? trim(strip_tags((string)$platformSettings['post_title'])) : '';
        if ($explicitTitle !== '') {
            $title = mb_substr($explicitTitle, 0, 200);
        } else {
            $lines = explode("\n", $cleanText);
            $title = !empty($lines[0]) ? mb_substr($lines[0], 0, 80) : 'Social Update ' . date('Y-m-d H:i');
        }

        $bodyContent = nl2br(htmlspecialchars($cleanText, ENT_QUOTES, 'UTF-8'));
        if (!empty($sourceLink)) {
            $bodyContent .= '<p><a href="' . htmlspecialchars($sourceLink, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer">' . htmlspecialchars($sourceLink, ENT_QUOTES, 'UTF-8') . '</a></p>';
        }

        // 1. Upload featured image to WordPress media library if image exists
        $featuredMediaId = null;
        if (!empty($mediaUrls[0])) {
            $featuredMediaId = $this->uploadMediaToWordPress($siteUrl, $authHeader, $mediaUrls[0]);
        }

        // 2. Publish post via REST API
        $postsUrl = "{$siteUrl}/wp-json/wp/v2/posts";
        $postData = [
            'title'   => $title,
            'content' => $bodyContent,
            'status'  => 'publish'
        ];

        if ($featuredMediaId) {
            $postData['featured_media'] = $featuredMediaId;
        }

        if (!empty($tagIds)) {
            $postData['tags'] = $tagIds;
        }

        $ch = curl_init($postsUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: {$authHeader}",
            "Content-Type: application/json",
            "Accept: application/json"
        ]);
        $resRaw = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $res = json_decode($resRaw, true) ?? [];

        if ($httpCode === 201 && !empty($res['id'])) {
            return [
                'success' => true,
                'post_id' => (string)$res['id']
            ];
        }

        return [
            'success' => false,
            'error'   => $res['message'] ?? "WordPress REST API Error (HTTP {$httpCode})"
        ];
    }

    /**
     * Upload an image to the WordPress Media Library and return its attachment ID
     */
    private function uploadMediaToWordPress(string $siteUrl, string $authHeader, string $imageUrl): ?int {
        $imageData = @file_get_contents($imageUrl);
        if (!$imageData) {
            return null;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_buffer($finfo, $imageData) ?: 'image/jpeg';
        finfo_close($finfo);

        $filename = basename(parse_url($imageUrl, PHP_URL_PATH)) ?: 'image.jpg';

        $mediaUrl = "{$siteUrl}/wp-json/wp/v2/media";
        $ch = curl_init($mediaUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $imageData);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: {$authHeader}",
            "Content-Type: {$mimeType}",
            "Content-Disposition: attachment; filename=\"{$filename}\"",
            "Accept: application/json"
        ]);
        $resRaw = curl_exec($ch);
        curl_close($ch);

        $res = json_decode($resRaw, true) ?? [];
        return $res['id'] ?? null;
    }
}
