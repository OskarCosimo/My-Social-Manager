<?php // app/Services/ChannelSourceService.php

require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Models/SocialAccount.php';
require_once __DIR__ . '/../Models/PluginSetting.php';

class ChannelSourceService {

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
     * Resolve effective min/max duration bounds in seconds from channel automation settings.
     */
    public static function resolveDurationBoundsSeconds(array $auto): array {
        $preset = (string)($auto['yt_duration_preset'] ?? 'any');
        $presets = self::getYoutubeDurationPresets();

        if ($preset === 'custom') {
            $minMin = max(0, (int)($auto['yt_min_minutes'] ?? 0));
            $maxMin = max(0, (int)($auto['yt_max_minutes'] ?? 0));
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
}
