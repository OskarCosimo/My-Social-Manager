<?php // app/Services/ChannelSourceService.php

require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Models/SocialAccount.php';
require_once __DIR__ . '/../Models/PluginSetting.php';

class ChannelSourceService {

    private const ALLOWED_PLUGINS = ['youtube', 'facebook', 'instagram'];

    /**
     * Return predefined YouTube duration presets in minutes.
     * Bounds are inclusive for min_minutes and max_minutes (0 = unbounded).
     */
    public static function getYoutubeDurationPresets(): array {
        return [
            'any'       => ['min' => 0,   'max' => 0],
            'up_to_3'   => ['min' => 0,   'max' => 3],
            '3_to_5'    => ['min' => 3,   'max' => 5],
            '5_to_30'   => ['min' => 5,   'max' => 30],
            '30_to_120' => ['min' => 30,  'max' => 120],
            'over_120'  => ['min' => 120, 'max' => 0],
        ];
    }

    /**
     * Resolve effective min/max duration bounds in seconds from campaign settings.
     */
    public static function resolveDurationBoundsSeconds(array $config): array {
        $preset = (string)($config['yt_duration_preset'] ?? 'any');
        $presets = self::getYoutubeDurationPresets();

        if ($preset === 'custom') {
            $minMin = max(0, (int)($config['yt_min_minutes'] ?? 0));
            $maxMin = max(0, (int)($config['yt_max_minutes'] ?? 0));
            if ($maxMin > 0 && $minMin > $maxMin) {
                $tmp = $minMin;
                $minMin = $maxMin;
                $maxMin = $tmp;
            }
            return [
                'min_seconds' => $minMin * 60,
                'max_seconds' => $maxMin * 60
            ];
        }

        $bounds = $presets[$preset] ?? ['min' => 0, 'max' => 0];
        return [
            'min_seconds' => ((int)$bounds['min']) * 60,
            'max_seconds' => ((int)$bounds['max']) * 60
        ];
    }

    /**
     * Resolve a YouTube Channel ID (UC...) from a URL, @handle, or raw ID.
     */
    public static function resolveYoutubeChannelId(string $input): ?string {
        $input = trim($input);
        if ($input === '') {
            return null;
        }

        if (preg_match('/^UC[a-zA-Z0-9_-]{22}$/', $input)) {
            return $input;
        }

        if (preg_match('/(?:youtube\.com\/channel\/)(UC[a-zA-Z0-9_-]{22})/i', $input, $matches)) {
            return $matches[1];
        }

        $url = $input;
        if (str_starts_with($url, '@')) {
            $url = 'https://www.youtube.com/' . $url;
        } elseif (!preg_match('~^https?://~i', $url)) {
            $url = 'https://www.youtube.com/@' . ltrim($url, '/');
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: en-US,en;q=0.9',
            'Cookie: SOCS=CAESEwgDEgk0ODE3Nzk3MjQaAmVuIAEaBgiA_LyaBg;'
        ]);

        $html = curl_exec($ch);
        $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        if ($finalUrl && preg_match('/(?:youtube\.com\/channel\/)(UC[a-zA-Z0-9_-]{22})/i', $finalUrl, $m)) {
            return $m[1];
        }

        if (!empty($html)) {
            if (preg_match('/feeds\/videos\.xml\?channel_id=(UC[a-zA-Z0-9_-]{22})/i', $html, $m)) {
                return $m[1];
            }
            if (preg_match('/<link\s+rel="canonical"\s+href="https:\/\/www\.youtube\.com\/channel\/(UC[a-zA-Z0-9_-]{22})"/i', $html, $m)) {
                return $m[1];
            }
            if (preg_match('/<meta\s+itemprop="(?:channelId|identifier)"\s+content="(UC[a-zA-Z0-9_-]{22})"/i', $html, $m)) {
                return $m[1];
            }
            if (preg_match('/"(?:browseId|externalId|channelId)":"(UC[a-zA-Z0-9_-]{22})"/i', $html, $m)) {
                return $m[1];
            }
        }

        return null;
    }

    /**
     * Resolve a YouTube Playlist ID from a URL or raw ID.
     */
    public static function resolveYoutubePlaylistId(?string $input): ?string {
        $input = trim((string)$input);
        if ($input === '') {
            return null;
        }

        if (preg_match('/[?&]list=([a-zA-Z0-9_-]+)/i', $input, $matches)) {
            return $matches[1];
        }

        if (preg_match('/^[a-zA-Z0-9_-]{10,}$/', $input)) {
            return $input;
        }

        return $input;
    }

    /**
     * Fetch and filter items for AI Studio according to channel source configuration.
     * Supports YouTube (public URL or connected account), Facebook Page, and Instagram Business.
     */
    public static function fetchFilteredItems(array $config, int $userId, int $limit = 50): array {
        $sourceType = (string)($config['channel_source_type'] ?? 'youtube_url');
        $pluginId = (string)($config['source_plugin_id'] ?? '');
        $accessTokenRaw = '';
        $platformUserId = (string)($config['source_identifier'] ?? '');

        if ($sourceType === 'connected_account') {
            $accountId = (int)($config['source_account_id'] ?? 0);
            if ($accountId <= 0) {
                return [];
            }

            $account = SocialAccount::getAccountById($accountId, $userId);
            if (!$account || !in_array($account['plugin_id'], self::ALLOWED_PLUGINS, true)) {
                return [];
            }

            $pluginId = (string)$account['plugin_id'];
            $accessTokenRaw = (string)($account['access_token'] ?? '');
            $platformUserId = (string)($account['platform_user_id'] ?? $platformUserId);
        } else {
            $pluginId = 'youtube';
        }

        if ($pluginId === 'youtube') {
            return self::fetchAndFilterYoutubeItems($config, $platformUserId, $accessTokenRaw, $limit);
        }

        if ($pluginId === 'facebook') {
            return self::fetchAndFilterFacebookItems($config, $platformUserId, $accessTokenRaw, $limit);
        }

        if ($pluginId === 'instagram') {
            return self::fetchAndFilterInstagramItems($config, $platformUserId, $accessTokenRaw, $limit);
        }

        return [];
    }

    /**
     * Fetch YouTube videos/shorts and apply content type, duration, and keyword filters.
     */
    private static function fetchAndFilterYoutubeItems(
        array $config,
        string $channelId,
        string $accessTokenRaw,
        int $limit
    ): array {
        $playlistId = self::resolveYoutubePlaylistId($config['filter_playlist_id'] ?? null);
        $contentType = (string)($config['youtube_content_type'] ?? 'all');
        if (!in_array($contentType, ['all', 'videos', 'shorts'], true)) {
            $contentType = 'all';
        }

        if ($playlistId === null && $channelId !== '' && !preg_match('/^UC[a-zA-Z0-9_-]{22}$/', $channelId)) {
            $resolved = self::resolveYoutubeChannelId($channelId);
            if ($resolved) {
                $channelId = $resolved;
            }
        }

        if ($channelId === '' && empty($playlistId)) {
            return [];
        }

        $oauthToken = self::getValidYoutubeAccessToken($accessTokenRaw);
        $rawItems = [];

        // Tier 1: Official YouTube RSS feed (supports channel, playlist, UUSH shorts, UULF long videos)
        if (!empty($playlistId)) {
            $xmlData = self::httpGetRaw("https://www.youtube.com/feeds/videos.xml?playlist_id=" . urlencode($playlistId));
            if ($xmlData) {
                $rawItems = self::parseYoutubeRssItems($xmlData);
            }
        } else {
            if ($contentType !== 'all' && str_starts_with($channelId, 'UC')) {
                $sysPrefix = ($contentType === 'shorts') ? 'UUSH' : 'UULF';
                $sysXml = self::httpGetRaw("https://www.youtube.com/feeds/videos.xml?playlist_id=" . urlencode($sysPrefix . substr($channelId, 2)));
                if ($sysXml) {
                    $rawItems = self::parseYoutubeRssItems($sysXml);
                }
            }

            if (empty($rawItems) && $channelId !== '') {
                $mainXml = self::httpGetRaw("https://www.youtube.com/feeds/videos.xml?channel_id=" . urlencode($channelId));
                if ($mainXml) {
                    $rawItems = self::parseYoutubeRssItems($mainXml);
                }
            }
        }

        // Tier 2: Connected OAuth YouTube Data API v3
        if (empty($rawItems) && $oauthToken !== '') {
            if (!empty($playlistId)) {
                $rawItems = self::fetchYoutubeApiPlaylistItems($playlistId, $oauthToken, min(50, max(15, $limit)));
            } elseif (str_starts_with($channelId, 'UC')) {
                if ($contentType !== 'all') {
                    $sysPrefix = ($contentType === 'shorts') ? 'UUSH' : 'UULF';
                    $rawItems = self::fetchYoutubeApiPlaylistItems($sysPrefix . substr($channelId, 2), $oauthToken, min(50, max(15, $limit)));
                }
                if (empty($rawItems)) {
                    $rawItems = self::fetchYoutubeApiPlaylistItems('UU' . substr($channelId, 2), $oauthToken, min(50, max(15, $limit)));
                }
            }
        }

        // Tier 3: Direct channel/playlist HTML fallback
        if (empty($rawItems)) {
            $rawItems = self::fetchYoutubeVideosDirect($channelId, $playlistId, $contentType, max(20, $limit));
        }

        if (empty($rawItems)) {
            return [];
        }

        // Filter by keyword in title/description before expensive duration lookups
        $keywords = self::parseCommaList((string)($config['filter_keywords'] ?? ''));
        $matchMode = (($config['filter_match_mode'] ?? 'any') === 'all') ? 'all' : 'any';

        if (!empty($keywords)) {
            $rawItems = array_values(array_filter($rawItems, function (array $item) use ($keywords, $matchMode) {
                $haystack = trim(($item['title'] ?? '') . ' ' . ($item['description'] ?? ''));
                return self::matchesKeywords($haystack, $keywords, $matchMode);
            }));
        }

        if (empty($rawItems)) {
            return [];
        }

        // Filter Shorts vs Long Videos
        if ($contentType !== 'all') {
            $rawItems = array_values(array_filter($rawItems, function (array $item) use ($contentType) {
                $vId = (string)($item['remote_id'] ?? '');
                $link = (string)($item['link'] ?? '');
                $isShort = self::isYoutubeShortVideo($vId, $link);

                if ($contentType === 'shorts') {
                    return $isShort === true;
                }
                if ($contentType === 'videos') {
                    return $isShort === false;
                }
                return true;
            }));
        }

        if (empty($rawItems)) {
            return [];
        }

        // Apply YouTube duration filter ONLY when Long Videos ('videos') is selected
        if ($contentType === 'videos') {
            $bounds = self::resolveDurationBoundsSeconds($config);
            $minSec = $bounds['min_seconds'];
            $maxSec = $bounds['max_seconds'];

            if ($minSec > 0 || $maxSec > 0) {
                $videoIds = array_values(array_filter(array_map(fn($it) => (string)($it['remote_id'] ?? ''), $rawItems)));
                $durations = self::fetchYoutubeVideoDurations($videoIds, $oauthToken);

                $rawItems = array_values(array_filter($rawItems, function (array $item) use ($durations, $minSec, $maxSec) {
                    $vId = (string)($item['remote_id'] ?? '');
                    if ($vId === '' || !isset($durations[$vId])) {
                        return false;
                    }
                    $dur = (int)$durations[$vId];
                    if ($minSec > 0 && $dur < $minSec) {
                        return false;
                    }
                    if ($maxSec > 0 && $dur > $maxSec) {
                        return false;
                    }
                    return true;
                }));
            }
        }

        return array_slice($rawItems, 0, $limit);
    }

    /**
     * Fetch Facebook Page posts and apply media type, hashtag, and keyword filters.
     */
    private static function fetchAndFilterFacebookItems(
        array $config,
        string $fallbackPageId,
        string $accessTokenRaw,
        int $limit
    ): array {
        $tokenData = json_decode($accessTokenRaw, true);
        $pageToken = is_array($tokenData) ? ($tokenData['token'] ?? '') : $accessTokenRaw;
        $pageId = is_array($tokenData) ? ($tokenData['page_id'] ?? $fallbackPageId) : ($fallbackPageId ?: 'me');

        if ($pageToken === '') {
            return [];
        }

        $fetchCount = min(50, max(20, $limit * 2));
        $fields = urlencode('id,message,permalink_url,created_time,full_picture,attachments{media_type,type,url,media,subattachments}');
        $url = "https://graph.facebook.com/v19.0/{$pageId}/posts?fields={$fields}&limit={$fetchCount}&access_token=" . urlencode($pageToken);

        $res = self::httpGetJson($url);
        if (empty($res['data']) || !is_array($res['data'])) {
            return [];
        }

        $items = [];
        foreach ($res['data'] as $post) {
            $link = trim((string)($post['permalink_url'] ?? ''));
            if ($link === '') {
                continue;
            }

            $message = trim((string)($post['message'] ?? ''));
            $hasImage = false;
            $hasVideo = false;
            $mediaUrls = [];

            if (!empty($post['attachments']['data']) && is_array($post['attachments']['data'])) {
                foreach ($post['attachments']['data'] as $att) {
                    $mediaType = strtolower((string)($att['media_type'] ?? ''));
                    $attType = strtolower((string)($att['type'] ?? ''));

                    if ($mediaType === 'video' || str_contains($attType, 'video')) {
                        $hasVideo = true;
                        if (!empty($att['media']['source'])) {
                            $mediaUrls[] = (string)$att['media']['source'];
                        }
                    } elseif ($mediaType === 'photo' || $attType === 'photo' || $attType === 'added_photos') {
                        $hasImage = true;
                        if (!empty($att['media']['image']['src'])) {
                            $mediaUrls[] = (string)$att['media']['image']['src'];
                        }
                    } elseif ($mediaType === 'album' || !empty($att['subattachments']['data'])) {
                        foreach ((array)($att['subattachments']['data'] ?? []) as $sub) {
                            $subType = strtolower((string)($sub['media_type'] ?? ($sub['type'] ?? '')));
                            if (str_contains($subType, 'video')) {
                                $hasVideo = true;
                                if (!empty($sub['media']['source'])) {
                                    $mediaUrls[] = (string)$sub['media']['source'];
                                }
                            } elseif (str_contains($subType, 'photo') || str_contains($subType, 'image')) {
                                $hasImage = true;
                                if (!empty($sub['media']['image']['src'])) {
                                    $mediaUrls[] = (string)$sub['media']['image']['src'];
                                }
                            }
                        }
                    }
                }
            }

            if (!$hasImage && !$hasVideo && !empty($post['full_picture'])) {
                $hasImage = true;
                $mediaUrls[] = (string)$post['full_picture'];
            }

            if (empty($mediaUrls) && !empty($post['full_picture']) && $hasImage) {
                $mediaUrls[] = (string)$post['full_picture'];
            }

            $items[] = [
                'remote_id'   => (string)($post['id'] ?? ''),
                'title'       => $message !== '' ? mb_strimwidth(preg_replace('/\s+/', ' ', $message), 0, 90, '...') : 'Facebook Post',
                'description' => $message,
                'link'        => $link,
                'has_image'   => $hasImage,
                'has_video'   => $hasVideo,
                'media_urls'  => array_values(array_unique(array_filter($mediaUrls))),
                'hashtags'    => self::extractHashtags($message)
            ];
        }

        return self::applySocialFilters($items, $config, $limit);
    }

    /**
     * Fetch Instagram Business media posts and apply media type, hashtag, and keyword filters.
     */
    private static function fetchAndFilterInstagramItems(
        array $config,
        string $fallbackIgId,
        string $accessTokenRaw,
        int $limit
    ): array {
        $tokenData = json_decode($accessTokenRaw, true);
        $igToken = is_array($tokenData) ? ($tokenData['token'] ?? '') : $accessTokenRaw;
        $igId = is_array($tokenData) ? ($tokenData['ig_id'] ?? $fallbackIgId) : $fallbackIgId;

        if ($igToken === '' || $igId === '') {
            return [];
        }

        $fetchCount = min(50, max(20, $limit * 2));
        $fields = urlencode('id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,children{media_type,media_url,thumbnail_url}');
        $url = "https://graph.facebook.com/v19.0/{$igId}/media?fields={$fields}&limit={$fetchCount}&access_token=" . urlencode($igToken);

        $res = self::httpGetJson($url);
        if (empty($res['data']) || !is_array($res['data'])) {
            return [];
        }

        $items = [];
        foreach ($res['data'] as $media) {
            $link = trim((string)($media['permalink'] ?? ''));
            if ($link === '') {
                continue;
            }

            $caption = trim((string)($media['caption'] ?? ''));
            $mediaType = strtoupper((string)($media['media_type'] ?? ''));
            $hasImage = false;
            $hasVideo = false;
            $mediaUrls = [];

            if ($mediaType === 'VIDEO') {
                $hasVideo = true;
                if (!empty($media['media_url'])) {
                    $mediaUrls[] = (string)$media['media_url'];
                }
            } elseif ($mediaType === 'IMAGE') {
                $hasImage = true;
                if (!empty($media['media_url'])) {
                    $mediaUrls[] = (string)$media['media_url'];
                }
            } elseif ($mediaType === 'CAROUSEL_ALBUM') {
                if (!empty($media['children']['data']) && is_array($media['children']['data'])) {
                    foreach ($media['children']['data'] as $child) {
                        $cType = strtoupper((string)($child['media_type'] ?? ''));
                        if ($cType === 'VIDEO') {
                            $hasVideo = true;
                        } else {
                            $hasImage = true;
                        }
                        if (!empty($child['media_url'])) {
                            $mediaUrls[] = (string)$child['media_url'];
                        }
                    }
                } else {
                    $hasImage = true;
                    if (!empty($media['media_url'])) {
                        $mediaUrls[] = (string)$media['media_url'];
                    }
                }
            }

            $items[] = [
                'remote_id'   => (string)($media['id'] ?? ''),
                'title'       => $caption !== '' ? mb_strimwidth(preg_replace('/\s+/', ' ', $caption), 0, 90, '...') : 'Instagram Post',
                'description' => $caption,
                'link'        => $link,
                'has_image'   => $hasImage,
                'has_video'   => $hasVideo,
                'media_urls'  => array_values(array_unique(array_filter($mediaUrls))),
                'hashtags'    => self::extractHashtags($caption)
            ];
        }

        return self::applySocialFilters($items, $config, $limit);
    }

    /**
     * Apply media type, hashtag, and keyword filters for Facebook & Instagram items.
     */
    private static function applySocialFilters(array $items, array $config, int $limit): array {
        $mediaFilter = (string)($config['social_media_filter'] ?? 'all');
        if (!in_array($mediaFilter, ['all', 'images_only', 'videos_only', 'media_only', 'text_only'], true)) {
            $mediaFilter = 'all';
        }

        $hashtags = self::parseCommaList((string)($config['filter_hashtags'] ?? ''), true);
        $keywords = self::parseCommaList((string)($config['filter_keywords'] ?? ''), false);
        $matchMode = (($config['filter_match_mode'] ?? 'any') === 'all') ? 'all' : 'any';

        $filtered = array_values(array_filter($items, function (array $item) use ($mediaFilter, $hashtags, $keywords, $matchMode) {
            $hasImage = !empty($item['has_image']);
            $hasVideo = !empty($item['has_video']);

            if ($mediaFilter === 'images_only' && !$hasImage) {
                return false;
            }
            if ($mediaFilter === 'videos_only' && !$hasVideo) {
                return false;
            }
            if ($mediaFilter === 'media_only' && !$hasImage && !$hasVideo) {
                return false;
            }
            if ($mediaFilter === 'text_only' && ($hasImage || $hasVideo)) {
                return false;
            }

            if (!empty($hashtags)) {
                $itemTags = $item['hashtags'] ?? [];
                if (!self::matchesHashtags($itemTags, $hashtags, $matchMode)) {
                    return false;
                }
            }

            if (!empty($keywords)) {
                $haystack = (string)($item['description'] ?? ($item['title'] ?? ''));
                if (!self::matchesKeywords($haystack, $keywords, $matchMode)) {
                    return false;
                }
            }

            return true;
        }));

        return array_slice($filtered, 0, $limit);
    }

    /**
     * Fetch durations in seconds for a list of YouTube video IDs.
     * Uses YouTube Data API v3 in batch when OAuth token is available, falling back to watch page metadata.
     */
    public static function fetchYoutubeVideoDurations(array $videoIds, string $oauthToken = ''): array {
        $durations = [];
        $videoIds = array_values(array_unique(array_filter(array_map('trim', $videoIds))));
        if (empty($videoIds)) {
            return [];
        }

        // Batch lookup via YouTube Data API v3 (50 IDs per request)
        if ($oauthToken !== '') {
            foreach (array_chunk($videoIds, 50) as $chunk) {
                $apiUrl = "https://www.googleapis.com/youtube/v3/videos?part=contentDetails&id=" . urlencode(implode(',', $chunk));
                $ch = curl_init($apiUrl);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 10);
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    "Authorization: Bearer {$oauthToken}",
                    "Accept: application/json"
                ]);
                $raw = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($code === 200 && $raw) {
                    $data = json_decode($raw, true);
                    foreach ((array)($data['items'] ?? []) as $video) {
                        $id = (string)($video['id'] ?? '');
                        $iso = (string)($video['contentDetails']['duration'] ?? '');
                        if ($id !== '' && $iso !== '') {
                            $durations[$id] = self::parseIso8601Duration($iso);
                        }
                    }
                }
            }
        }

        // Fallback to watch page scraping for any video IDs still missing duration
        foreach ($videoIds as $vId) {
            if (isset($durations[$vId])) {
                continue;
            }
            $sec = self::scrapeYoutubeWatchDurationSeconds($vId);
            if ($sec !== null) {
                $durations[$vId] = $sec;
            }
        }

        return $durations;
    }

    /**
     * Parse ISO 8601 duration string (e.g. PT1H12M30S) into total seconds.
     */
    public static function parseIso8601Duration(string $iso): int {
        if (!preg_match('/^P(?:(\d+)D)?T?(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/i', trim($iso), $m)) {
            return 0;
        }
        $days    = (int)($m[1] ?? 0);
        $hours   = (int)($m[2] ?? 0);
        $minutes = (int)($m[3] ?? 0);
        $seconds = (int)($m[4] ?? 0);
        return ($days * 86400) + ($hours * 3600) + ($minutes * 60) + $seconds;
    }

    /**
     * Scrape a single YouTube watch page to extract video duration in seconds.
     */
    private static function scrapeYoutubeWatchDurationSeconds(string $videoId): ?int {
        $url = "https://www.youtube.com/watch?v=" . rawurlencode($videoId);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
            'Accept-Language: en-US,en;q=0.9',
            'Cookie: SOCS=CAESEwgDEgk0ODE3Nzk3MjQaAmVuIAEaBgiA_LyaBg;'
        ]);
        $html = curl_exec($ch);
        curl_close($ch);

        if (empty($html)) {
            return null;
        }

        if (preg_match('/"lengthSeconds":"(\d+)"/', $html, $m)) {
            return (int)$m[1];
        }

        if (preg_match('/<meta\s+itemprop="duration"\s+content="(P[^"]+)"/i', $html, $m)) {
            return self::parseIso8601Duration($m[1]);
        }

        if (preg_match('/"approxDurationMs":"(\d+)"/', $html, $m)) {
            return (int)round(((int)$m[1]) / 1000);
        }

        return null;
    }

    /**
     * Refresh and return a valid YouTube OAuth access token when available.
     */
    private static function getValidYoutubeAccessToken(string $accessTokenRaw): string {
        if ($accessTokenRaw === '') {
            return '';
        }

        $tokenData = json_decode($accessTokenRaw, true);
        if (!is_array($tokenData)) {
            return $accessTokenRaw;
        }

        $token = (string)($tokenData['token'] ?? '');
        $refreshToken = (string)($tokenData['refresh_token'] ?? '');
        $clientId = (string)($tokenData['client_id'] ?? '');
        $clientSecret = (string)($tokenData['client_secret'] ?? '');

        if ($clientId === '' || $clientSecret === '') {
            $settings = PluginSetting::getForPlugin('youtube');
            $clientId = (string)($settings['client_id'] ?? '');
            $clientSecret = (string)($settings['client_secret'] ?? '');
        }

        if ($refreshToken !== '' && $clientId !== '' && $clientSecret !== '') {
            $ch = curl_init('https://oauth2.googleapis.com/token');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 8);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
                'refresh_token' => $refreshToken,
                'grant_type'    => 'refresh_token'
            ]));
            $res = json_decode((string)curl_exec($ch), true);
            curl_close($ch);

            if (!empty($res['access_token'])) {
                return (string)$res['access_token'];
            }
        }

        return $token;
    }

    /**
     * Determine whether a YouTube video ID is a Short (true), regular video (false), or unknown (null).
     */
    private static function isYoutubeShortVideo(string $videoId, string $knownLink = ''): ?bool {
        static $cache = [];

        $videoId = trim($videoId);
        if ($videoId === '' && preg_match('/(?:v=|\/shorts\/)([a-zA-Z0-9_-]{11})/', $knownLink, $m)) {
            $videoId = $m[1];
        }
        if ($videoId === '') {
            return null;
        }

        if (array_key_exists($videoId, $cache)) {
            return $cache[$videoId];
        }

        if ($knownLink !== '' && stripos($knownLink, '/shorts/') !== false) {
            $cache[$videoId] = true;
            return true;
        }

        $shortsUrl = "https://www.youtube.com/shorts/" . rawurlencode($videoId);
        $headers = [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
            'Accept-Language: en-US,en;q=0.9',
            'Cookie: SOCS=CAESEwgDEgk0ODE3Nzk3MjQaAmVuIAEaBgiA_LyaBg;'
        ];

        $ch = curl_init($shortsUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $redirectUrl = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);

        if ($httpCode === 405) {
            $chGet = curl_init($shortsUrl);
            curl_setopt($chGet, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($chGet, CURLOPT_RANGE, '0-0');
            curl_setopt($chGet, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($chGet, CURLOPT_TIMEOUT, 6);
            curl_setopt($chGet, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($chGet, CURLOPT_HTTPHEADER, $headers);
            curl_exec($chGet);
            $httpCode = (int)curl_getinfo($chGet, CURLINFO_HTTP_CODE);
            $redirectUrl = (string)curl_getinfo($chGet, CURLINFO_REDIRECT_URL);
            curl_close($chGet);
        }

        if ($httpCode === 200) {
            $cache[$videoId] = true;
            return true;
        }

        if (in_array($httpCode, [301, 302, 303, 307, 308], true) && $redirectUrl !== '') {
            if (stripos($redirectUrl, '/watch') !== false) {
                $cache[$videoId] = false;
                return false;
            }
            if (stripos($redirectUrl, '/shorts/') !== false) {
                $cache[$videoId] = true;
                return true;
            }
        }

        $cache[$videoId] = null;
        return null;
    }

    private static function parseYoutubeRssItems(string $xmlData): array {
        $xml = @simplexml_load_string($xmlData);
        if (!$xml || !isset($xml->entry)) {
            return [];
        }

        $items = [];
        foreach ($xml->entry as $entry) {
            $title = trim((string)$entry->title);
            $remoteId = (string)($entry->children('yt', true)->videoId ?? '');
            if ($remoteId === '') {
                $remoteId = (string)$entry->id;
            }

            $link = '';
            foreach ($entry->link as $l) {
                if ((string)$l['rel'] === 'alternate') {
                    $link = (string)$l['href'];
                    break;
                }
            }
            if ($link === '' && isset($entry->link['href'])) {
                $link = (string)$entry->link['href'];
            }
            if ($link === '' && $remoteId !== '') {
                $link = 'https://www.youtube.com/watch?v=' . $remoteId;
            }

            $desc = '';
            $mediaGroup = $entry->children('media', true)->group ?? null;
            if ($mediaGroup && isset($mediaGroup->description)) {
                $desc = trim((string)$mediaGroup->description);
            }

            if ($title !== '' && $link !== '') {
                $items[] = [
                    'remote_id'   => $remoteId,
                    'title'       => $title,
                    'description' => $desc,
                    'link'        => $link
                ];
            }
        }

        return $items;
    }

    private static function fetchYoutubeApiPlaylistItems(string $playlistId, string $accessToken, int $maxResults = 30): array {
        $apiUrl = "https://www.googleapis.com/youtube/v3/playlistItems?part=snippet&playlistId=" . urlencode($playlistId) . "&maxResults=" . min(50, max(1, $maxResults));
        $ch = curl_init($apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer {$accessToken}",
            "Accept: application/json"
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200 || !$raw) {
            return [];
        }

        $data = json_decode($raw, true);
        $items = [];
        foreach ((array)($data['items'] ?? []) as $item) {
            $vId = (string)($item['snippet']['resourceId']['videoId'] ?? '');
            $title = trim((string)($item['snippet']['title'] ?? ''));
            $desc = trim((string)($item['snippet']['description'] ?? ''));
            if ($vId !== '') {
                $items[] = [
                    'remote_id'   => $vId,
                    'title'       => $title,
                    'description' => $desc,
                    'link'        => "https://www.youtube.com/watch?v={$vId}"
                ];
            }
        }

        return $items;
    }

    private static function fetchYoutubeVideosDirect(string $channelId, ?string $playlistId, string $contentType, int $limit): array {
        if (!empty($playlistId)) {
            $url = "https://www.youtube.com/playlist?list=" . urlencode($playlistId);
        } else {
            $baseUrl = str_starts_with($channelId, 'UC')
                ? "https://www.youtube.com/channel/{$channelId}"
                : (str_starts_with($channelId, '@') ? "https://www.youtube.com/{$channelId}" : "https://www.youtube.com/@" . ltrim($channelId, '/'));

            if ($contentType === 'shorts') {
                $url = $baseUrl . '/shorts';
            } elseif ($contentType === 'videos') {
                $url = $baseUrl . '/videos';
            } else {
                $url = $baseUrl;
            }
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
            'Accept-Language: en-US,en;q=0.9',
            'Cookie: SOCS=CAESEwgDEgk0ODE3Nzk3MjQaAmVuIAEaBgiA_LyaBg;'
        ]);
        $html = curl_exec($ch);
        curl_close($ch);

        if (empty($html)) {
            return [];
        }

        preg_match_all('/"videoId":"([a-zA-Z0-9_-]{11})"/i', $html, $matches);
        $videoIds = array_slice(array_values(array_unique($matches[1] ?? [])), 0, $limit);

        $items = [];
        foreach ($videoIds as $vId) {
            $videoUrl = ($contentType === 'shorts')
                ? "https://www.youtube.com/shorts/{$vId}"
                : "https://www.youtube.com/watch?v={$vId}";

            $title = 'YouTube Video';
            $oembed = self::httpGetJson("https://www.youtube.com/oembed?url=" . urlencode("https://www.youtube.com/watch?v={$vId}") . "&format=json");
            if (!empty($oembed['title'])) {
                $title = trim((string)$oembed['title']);
            }

            $items[] = [
                'remote_id'   => $vId,
                'title'       => $title,
                'description' => '',
                'link'        => $videoUrl
            ];
        }

        return $items;
    }

    private static function extractHashtags(string $text): array {
        $tags = [];
        if (preg_match_all('/#([\p{L}\p{N}_\-]+)/u', $text, $matches)) {
            foreach ($matches[1] as $tag) {
                $clean = mb_strtolower(trim($tag), 'UTF-8');
                if ($clean !== '') {
                    $tags[$clean] = $clean;
                }
            }
        }
        return array_values($tags);
    }

    private static function parseCommaList(string $raw, bool $stripHash = false): array {
        $parts = explode(',', $raw);
        $result = [];
        foreach ($parts as $p) {
            $val = trim($p);
            if ($stripHash) {
                $val = ltrim($val, '#');
            }
            $val = mb_strtolower(trim($val), 'UTF-8');
            if ($val !== '') {
                $result[] = $val;
            }
        }
        return array_values(array_unique($result));
    }

    private static function matchesHashtags(array $itemTags, array $targetTags, string $matchMode): bool {
        if ($matchMode === 'all') {
            foreach ($targetTags as $t) {
                if (!in_array($t, $itemTags, true)) {
                    return false;
                }
            }
            return true;
        }

        foreach ($targetTags as $t) {
            if (in_array($t, $itemTags, true)) {
                return true;
            }
        }
        return false;
    }

    private static function matchesKeywords(string $haystack, array $keywords, string $matchMode): bool {
        $haystackLower = mb_strtolower($haystack, 'UTF-8');
        if ($matchMode === 'all') {
            foreach ($keywords as $kw) {
                if (!str_contains($haystackLower, $kw)) {
                    return false;
                }
            }
            return true;
        }

        foreach ($keywords as $kw) {
            if (str_contains($haystackLower, $kw)) {
                return true;
            }
        }
        return false;
    }

    private static function httpGetRaw(string $url): ?string {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'User-Agent: MySocialManager/1.0 (+https://socialmanager.myetv.tv)'
        ]);
        $data = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ($code === 200 && !empty($data)) ? $data : null;
    }

    private static function httpGetJson(string $url): array {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $raw = curl_exec($ch);
        curl_close($ch);

        $decoded = json_decode((string)$raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
