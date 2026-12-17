<?php // app/Models/ChannelAutomation.php

require_once __DIR__ . '/../Core/Database.php';

class ChannelAutomation {

    /**
     * Ensure database schema has AI caption, only_new_after, target_mailing_lists, and content/duration filter columns on channel_automations table
     */
    private static function ensureAiColumns(): void {
        static $checked = false;
        if ($checked) return;

        $db = Database::getInstance();
        $columns = [
            "ALTER TABLE channel_automations ADD COLUMN ai_enabled TINYINT(1) NOT NULL DEFAULT 0",
            "ALTER TABLE channel_automations ADD COLUMN ai_prompt TEXT NULL",
            "ALTER TABLE channel_automations ADD COLUMN ai_detail_level VARCHAR(20) NOT NULL DEFAULT 'medium'",
            "ALTER TABLE channel_automations ADD COLUMN ai_max_tokens INT NOT NULL DEFAULT 350",
            "ALTER TABLE channel_automations ADD COLUMN ai_max_chars INT NOT NULL DEFAULT 0",
            "ALTER TABLE channel_automations ADD COLUMN only_new_after DATETIME NULL",
            "ALTER TABLE channel_automations ADD COLUMN youtube_content_type VARCHAR(20) NOT NULL DEFAULT 'all'",
            "ALTER TABLE channel_automations ADD COLUMN yt_duration_preset VARCHAR(30) NOT NULL DEFAULT 'any'",
            "ALTER TABLE channel_automations ADD COLUMN yt_min_minutes INT NOT NULL DEFAULT 0",
            "ALTER TABLE channel_automations ADD COLUMN yt_max_minutes INT NOT NULL DEFAULT 0",
            "ALTER TABLE channel_automations ADD COLUMN social_media_filter VARCHAR(30) NOT NULL DEFAULT 'all'",
            "ALTER TABLE channel_automations ADD COLUMN filter_hashtags VARCHAR(500) NULL",
            "ALTER TABLE channel_automations ADD COLUMN filter_match_mode VARCHAR(10) NOT NULL DEFAULT 'any'",
            "ALTER TABLE channel_automations ADD COLUMN target_mailing_lists TEXT NULL"
        ];

        foreach ($columns as $sql) {
            try {
                $db->exec($sql);
            } catch (Exception $e) {
                // Column already exists
            }
        }

        $checked = true;
    }

    /**
     * Add a new channel automation rule with AI caption settings, YouTube duration filters, social filters, and target mailing lists
     */
    public static function add(
        int $userId,
        string $sourceType,
        ?int $sourceAccountId,
        ?string $sourceIdentifier,
        string $sourceTitle,
        array $targetAccounts,
        int $intervalHours = 1,
        int $onlyNewItems = 0,
        int $randomRepostEnabled = 0,
        int $randomRepostLimit = 10,
        ?string $filterKeywords = null,
        ?string $filterPlaylistId = null,
        int $aiEnabled = 0,
        ?string $aiPrompt = null,
        string $aiDetailLevel = 'medium',
        int $aiMaxTokens = 350,
        int $aiMaxChars = 0,
        string $youtubeContentType = 'all',
        string $ytDurationPreset = 'any',
        int $ytMinMinutes = 0,
        int $ytMaxMinutes = 0,
        string $socialMediaFilter = 'all',
        ?string $filterHashtags = null,
        string $filterMatchMode = 'any',
        array $targetMailingLists = []
    ): bool {
        self::ensureAiColumns();
        $db = Database::getInstance();

        if (!in_array($youtubeContentType, ['all', 'shorts', 'videos'], true)) {
            $youtubeContentType = 'all';
        }
        if (!in_array($socialMediaFilter, ['all', 'images_only', 'videos_only', 'media_only', 'text_only'], true)) {
            $socialMediaFilter = 'all';
        }
        if (!in_array($filterMatchMode, ['any', 'all'], true)) {
            $filterMatchMode = 'any';
        }

        // Baseline UTC timestamp for "only new items" (kept separate from last_checked)
        $onlyNewAfter = ($onlyNewItems === 1) ? gmdate('Y-m-d H:i:s') : null;

        $stmt = $db->prepare("
            INSERT INTO channel_automations (
                user_id,
                source_type,
                source_account_id,
                source_identifier,
                source_title,
                target_accounts,
                target_mailing_lists,
                post_interval_hours,
                only_new_items,
                only_new_after,
                random_repost_enabled,
                random_repost_limit,
                filter_keywords,
                filter_playlist_id,
                youtube_content_type,
                yt_duration_preset,
                yt_min_minutes,
                yt_max_minutes,
                social_media_filter,
                filter_hashtags,
                filter_match_mode,
                ai_enabled,
                ai_prompt,
                ai_detail_level,
                ai_max_tokens,
                ai_max_chars
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        return $stmt->execute([
            $userId,
            $sourceType,
            $sourceAccountId,
            $sourceIdentifier,
            $sourceTitle,
            json_encode($targetAccounts),
            json_encode(array_values(array_map('intval', $targetMailingLists))),
            $intervalHours,
            $onlyNewItems,
            $onlyNewAfter,
            $randomRepostEnabled,
            $randomRepostLimit,
            $filterKeywords,
            $filterPlaylistId,
            $youtubeContentType,
            $ytDurationPreset,
            $ytMinMinutes,
            $ytMaxMinutes,
            $socialMediaFilter,
            $filterHashtags,
            $filterMatchMode,
            $aiEnabled,
            $aiPrompt,
            $aiDetailLevel,
            $aiMaxTokens,
            $aiMaxChars
        ]);
    }

    /**
     * Update an existing automation rule
     */
    public static function update(
        int $id,
        int $userId,
        array $targetAccounts,
        int $intervalHours,
        int $onlyNewItems,
        int $randomRepostEnabled,
        int $randomRepostLimit,
        ?string $filterKeywords = null,
        ?string $filterPlaylistId = null,
        int $aiEnabled = 0,
        ?string $aiPrompt = null,
        string $aiDetailLevel = 'medium',
        int $aiMaxTokens = 350,
        int $aiMaxChars = 0,
        string $youtubeContentType = 'all',
        string $ytDurationPreset = 'any',
        int $ytMinMinutes = 0,
        int $ytMaxMinutes = 0,
        string $socialMediaFilter = 'all',
        ?string $filterHashtags = null,
        string $filterMatchMode = 'any',
        array $targetMailingLists = []
    ): bool {
        self::ensureAiColumns();
        $db = Database::getInstance();

        if (!in_array($youtubeContentType, ['all', 'shorts', 'videos'], true)) {
            $youtubeContentType = 'all';
        }
        if (!in_array($socialMediaFilter, ['all', 'images_only', 'videos_only', 'media_only', 'text_only'], true)) {
            $socialMediaFilter = 'all';
        }
        if (!in_array($filterMatchMode, ['any', 'all'], true)) {
            $filterMatchMode = 'any';
        }

        $existing = self::getById($id, $userId);
        $onlyNewAfter = $existing['only_new_after'] ?? null;

        if ($onlyNewItems === 1) {
            // Set cutoff only if only_new_items was just enabled or had no cutoff yet
            if (empty($existing['only_new_items']) || empty($onlyNewAfter)) {
                $onlyNewAfter = gmdate('Y-m-d H:i:s');
            }
        } else {
            $onlyNewAfter = null;
        }

        $stmt = $db->prepare("
            UPDATE channel_automations 
            SET target_accounts = ?,
                target_mailing_lists = ?,
                post_interval_hours = ?,
                only_new_items = ?,
                only_new_after = ?,
                random_repost_enabled = ?,
                random_repost_limit = ?,
                filter_keywords = ?,
                filter_playlist_id = ?,
                youtube_content_type = ?,
                yt_duration_preset = ?,
                yt_min_minutes = ?,
                yt_max_minutes = ?,
                social_media_filter = ?,
                filter_hashtags = ?,
                filter_match_mode = ?,
                ai_enabled = ?,
                ai_prompt = ?,
                ai_detail_level = ?,
                ai_max_tokens = ?,
                ai_max_chars = ?
            WHERE id = ? AND user_id = ?
        ");

        return $stmt->execute([
            json_encode($targetAccounts),
            json_encode(array_values(array_map('intval', $targetMailingLists))),
            $intervalHours,
            $onlyNewItems,
            $onlyNewAfter,
            $randomRepostEnabled,
            $randomRepostLimit,
            $filterKeywords,
            $filterPlaylistId,
            $youtubeContentType,
            $ytDurationPreset,
            $ytMinMinutes,
            $ytMaxMinutes,
            $socialMediaFilter,
            $filterHashtags,
            $filterMatchMode,
            $aiEnabled,
            $aiPrompt,
            $aiDetailLevel,
            $aiMaxTokens,
            $aiMaxChars,
            $id,
            $userId
        ]);
    }

    /**
     * Get automation record by ID ensuring user ownership
     */
    public static function getById(int $id, int $userId): ?array {
        self::ensureAiColumns();
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT * FROM channel_automations WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Get all automations for a given user
     */
    public static function getUserAutomations(int $userId): array {
        self::ensureAiColumns();
        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT ca.*, sa.platform_name, sa.plugin_id AS source_plugin_id
            FROM channel_automations ca
            LEFT JOIN social_accounts sa ON ca.source_account_id = sa.id
            WHERE ca.user_id = ?
            ORDER BY ca.id DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get all active records across the platform for the cron worker
     */
    public static function getAllForCron(): array {
        self::ensureAiColumns();
        $db = Database::getInstance();
        $stmt = $db->query("
            SELECT ca.*, sa.platform_name, sa.plugin_id AS source_plugin_id, sa.access_token AS source_access_token, sa.platform_user_id AS source_platform_user_id
            FROM channel_automations ca
            LEFT JOIN social_accounts sa ON ca.source_account_id = sa.id
            ORDER BY ca.last_checked ASC
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Update last_checked timestamp after processing using pure UTC timestamp
     */
    public static function updateLastChecked(int $id): void {
        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE channel_automations SET last_checked = UTC_TIMESTAMP() WHERE id = ?");
        $stmt->execute([$id]);
    }

    /**
     * Set the fixed only_new_after cutoff timestamp (UTC)
     */
    public static function setOnlyNewAfter(int $id, string $utcDatetime): void {
        self::ensureAiColumns();
        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE channel_automations SET only_new_after = ? WHERE id = ?");
        $stmt->execute([$utcDatetime, $id]);
    }

    /**
     * Delete an automation record
     */
    public static function delete(int $id, int $userId): bool {
        $db = Database::getInstance();
        $stmt = $db->prepare("DELETE FROM channel_automations WHERE id = ? AND user_id = ?");
        return $stmt->execute([$id, $userId]);
    }
}
