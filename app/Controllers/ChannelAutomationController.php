<?php // app/Controllers/ChannelAutomationController.php

require_once __DIR__ . '/../Core/Workspace.php';
require_once __DIR__ . '/../Models/ChannelAutomation.php';
require_once __DIR__ . '/../Models/SocialAccount.php';
require_once __DIR__ . '/../Models/Group.php';
require_once __DIR__ . '/../Models/MailingList.php';
require_once __DIR__ . '/../Models/UsageManager.php';
require_once __DIR__ . '/../Services/AiContentService.php';
require_once __DIR__ . '/../Core/Database.php';

class ChannelAutomationController {

    private const ALLOWED_SOURCE_PLUGINS = [
        'youtube', 
        'facebook', 
        'instagram', 
        'linkedin_pages', 
        'tumblr', 
        'wordpress', 
        'twitch', 
        'medium', 
        'myetv', 
        'threads', 
        'devto'
    ];

    public function index(): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        Workspace::requirePermission('manage_channel_automations');
        $userId = Workspace::getWorkspaceUserId();
        $db = Database::getInstance();

        $automations = ChannelAutomation::getUserAutomations($userId);
        $connectedAccounts = SocialAccount::getUserAccounts($userId);

        $groupModel = new \App\Models\Group($db);
        $groups = $groupModel->getUserGroups($userId);

        $canManageMailingLists = Workspace::can('manage_mailing_lists');
        $mailingLists = $canManageMailingLists ? MailingList::getUserLists($userId) : [];

        $limits = UsageManager::getUserLimits($userId);

        require_once __DIR__ . '/../Views/channel_automations/index.php';
    }

    /**
     * Extract and validate target mailing list IDs belonging to the workspace owner
     */
    private function extractTargetMailingLists(int $userId, array $post): array {
        if (!Workspace::can('manage_mailing_lists')) {
            return [];
        }

        $rawMailingLists = $post['target_mailing_lists'] ?? [];
        if (empty($rawMailingLists) || !is_array($rawMailingLists)) {
            return [];
        }

        $ownerLists = MailingList::getUserLists($userId);
        $ownerListMap = array_flip(array_map(fn($list) => (int)$list['id'], $ownerLists));

        $validListIds = [];
        foreach ($rawMailingLists as $listId) {
            $intId = (int)$listId;
            if ($intId > 0 && isset($ownerListMap[$intId])) {
                $validListIds[] = $intId;
            }
        }

        return array_values(array_unique($validListIds));
    }

    /**
     * Extract and normalize AI caption settings from POST payload
     */
    private function extractAiSettings(array $post): array {
        $aiEnabled = isset($post['ai_enabled']) ? 1 : 0;
        $aiPrompt = !empty($post['ai_prompt']) ? trim((string)$post['ai_prompt']) : null;

        $detailLevel = $post['ai_detail_level'] ?? 'medium';
        if (!in_array($detailLevel, ['light', 'medium', 'detailed'], true)) {
            $detailLevel = 'medium';
        }

        $defaults = AiContentService::getDetailLevelConfig($detailLevel);
        $maxTokens = (int)($post['ai_max_tokens'] ?? $defaults['tokens']);
        if ($maxTokens <= 0) {
            $maxTokens = $defaults['tokens'];
        }
        $maxTokens = max(50, min(4096, $maxTokens));

        $maxChars = max(0, (int)($post['ai_max_chars'] ?? 0));

        return [
            'ai_enabled'      => $aiEnabled,
            'ai_prompt'       => $aiPrompt,
            'ai_detail_level' => $detailLevel,
            'ai_max_tokens'   => $maxTokens,
            'ai_max_chars'    => $maxChars
        ];
    }

    /**
     * Extract and validate YouTube content type filter ('all', 'videos', 'shorts')
     */
    private function extractYoutubeContentType(array $post, bool $isYoutube): string {
        if (!$isYoutube) {
            return 'all';
        }

        $contentType = trim((string)($post['youtube_content_type'] ?? 'all'));
        if (!in_array($contentType, ['all', 'shorts', 'videos'], true)) {
            return 'all';
        }

        return $contentType;
    }

    /**
     * Extract YouTube video duration filters (presets and custom minute range)
     */
    private function extractYoutubeDurationSettings(array $post, bool $isYoutube): array {
        if (!$isYoutube) {
            return [
                'yt_duration_preset' => 'any',
                'yt_min_minutes'     => 0,
                'yt_max_minutes'     => 0
            ];
        }

        $preset = trim((string)($post['yt_duration_preset'] ?? 'any'));
        $allowedPresets = ['any', 'up_to_3', '3_to_5', '5_to_30', '30_to_120', 'over_120', 'custom'];
        if (!in_array($preset, $allowedPresets, true)) {
            $preset = 'any';
        }

        $minMinutes = max(0, (int)($post['yt_min_minutes'] ?? 0));
        $maxMinutes = max(0, (int)($post['yt_max_minutes'] ?? 0));
        if ($maxMinutes > 0 && $minMinutes > $maxMinutes) {
            $tmp = $minMinutes;
            $minMinutes = $maxMinutes;
            $maxMinutes = $tmp;
        }

        return [
            'yt_duration_preset' => $preset,
            'yt_min_minutes'     => $minMinutes,
            'yt_max_minutes'     => $maxMinutes
        ];
    }

    /**
     * Extract Facebook & Instagram media and hashtag filters
     */
    private function extractSocialFilters(array $post, bool $isSocial): array {
        if (!$isSocial) {
            return [
                'social_media_filter' => 'all',
                'filter_hashtags'     => null,
                'filter_match_mode'   => 'any'
            ];
        }

        $mediaFilter = trim((string)($post['social_media_filter'] ?? 'all'));
        if (!in_array($mediaFilter, ['all', 'images_only', 'videos_only', 'media_only', 'text_only'], true)) {
            $mediaFilter = 'all';
        }

        $hashtags = !empty($post['filter_hashtags']) ? trim((string)$post['filter_hashtags']) : null;

        $matchMode = trim((string)($post['filter_match_mode'] ?? 'any'));
        if (!in_array($matchMode, ['any', 'all'], true)) {
            $matchMode = 'any';
        }

        return [
            'social_media_filter' => $mediaFilter,
            'filter_hashtags'     => $hashtags,
            'filter_match_mode'   => $matchMode
        ];
    }

    /**
     * Add a new channel automation
     */
    public function add(): void {
        if (!isset($_SESSION['user_id'])) exit;

        Workspace::requirePermission('manage_channel_automations');
        $userId = Workspace::getWorkspaceUserId();

        if (!UsageManager::canAddChannelAutomation($userId)) {
            $_SESSION['error'] = "You have reached the maximum number of Channel Automations allowed by your plan.";
            header('Location: /channel-automations');
            exit;
        }

        $sourceType = $_POST['source_type'] ?? 'connected_account';
        $rawTargetAccounts = $_POST['target_accounts'] ?? [];

        // Validate target accounts belong to the workspace owner
        $ownerAccounts = SocialAccount::getUserAccounts($userId);
        $ownerAccountMap = array_flip(array_map(fn($a) => (int)$a['id'], $ownerAccounts));
        $targetAccounts = [];
        foreach ((array)$rawTargetAccounts as $accId) {
            $intId = (int)$accId;
            if ($intId > 0 && isset($ownerAccountMap[$intId])) {
                $targetAccounts[] = $intId;
            }
        }

        // Validate target mailing lists belong to the workspace owner
        $targetMailingLists = $this->extractTargetMailingLists($userId, $_POST);

        $intervalHours       = max(1, min(24, (int)($_POST['post_interval_hours'] ?? 1)));
        $onlyNewItems        = isset($_POST['only_new_items']) ? 1 : 0;
        $randomRepostEnabled = isset($_POST['random_repost_enabled']) ? 1 : 0;
        $randomRepostLimit   = max(10, min(100, (int)($_POST['random_repost_limit'] ?? 10)));

        $filterKeywords      = !empty($_POST['filter_keywords']) ? trim($_POST['filter_keywords']) : null;
        $filterPlaylistId    = !empty($_POST['filter_playlist_id']) ? $this->resolveYoutubePlaylistId($_POST['filter_playlist_id']) : null;
        $generalMatchMode    = !empty($_POST['filter_match_mode']) ? trim($_POST['filter_match_mode']) : 'any';

        $aiSettings = $this->extractAiSettings($_POST);

        $sourceAccountId = null;
        $sourceIdentifier = null;
        $sourceTitle = '';
        $isYoutube = false;
        $isSocial = false;

        if ($sourceType === 'youtube_url') {
            $rawUrl = trim($_POST['youtube_url'] ?? '');
            if (empty($rawUrl)) {
                $_SESSION['error'] = "Please provide a valid YouTube channel URL or handle.";
                header('Location: /channel-automations');
                exit;
            }

            $channelId = $this->resolveYoutubeChannelId($rawUrl);
            if (!$channelId) {
                $_SESSION['error'] = "Could not resolve a valid YouTube Channel ID from the provided URL. Please check the link.";
                header('Location: /channel-automations');
                exit;
            }

            $sourceIdentifier = $channelId;
            $sourceTitle = "YouTube: " . htmlspecialchars($rawUrl);
            $isYoutube = true;
        } else {
            $sourceAccountId = (int)($_POST['source_account_id'] ?? 0);
            $account = SocialAccount::getAccountById($sourceAccountId, $userId);

            if (!$account) {
                $_SESSION['error'] = "Selected source account not found or unauthorized.";
                header('Location: /channel-automations');
                exit;
            }

            if (!in_array($account['plugin_id'], self::ALLOWED_SOURCE_PLUGINS, true)) {
                $_SESSION['error'] = "The selected platform does not support automated content monitoring.";
                header('Location: /channel-automations');
                exit;
            }

            $sourceTitle = ucfirst(str_replace('_', ' ', $account['plugin_id'])) . " - " . $account['platform_name'];
            $sourceIdentifier = (string)$account['platform_user_id'];
            $isYoutube = ($account['plugin_id'] === 'youtube');
            $isSocial  = in_array($account['plugin_id'], ['facebook', 'instagram'], true);

            // ANTI-LOOP: Filter out the source account from target accounts
            $targetAccounts = array_filter($targetAccounts, function($id) use ($sourceAccountId) {
                return (int)$id !== $sourceAccountId;
            });
        }

        if (empty($targetAccounts) && empty($targetMailingLists)) {
            $_SESSION['error'] = "You must select at least one target social account (different from the source) or mailing list.";
            header('Location: /channel-automations');
            exit;
        }

        $youtubeContentType = $this->extractYoutubeContentType($_POST, $isYoutube);
        $durationSettings   = $this->extractYoutubeDurationSettings($_POST, $isYoutube);
        $socialFilters      = $this->extractSocialFilters($_POST, $isSocial);
        $socialFilters['filter_match_mode'] = $generalMatchMode;

        ChannelAutomation::add(
            $userId,
            $sourceType,
            $sourceAccountId,
            $sourceIdentifier,
            $sourceTitle,
            array_values($targetAccounts),
            $intervalHours,
            $onlyNewItems,
            $randomRepostEnabled,
            $randomRepostLimit,
            $filterKeywords,
            $isYoutube ? $filterPlaylistId : null,
            $aiSettings['ai_enabled'],
            $aiSettings['ai_prompt'],
            $aiSettings['ai_detail_level'],
            $aiSettings['ai_max_tokens'],
            $aiSettings['ai_max_chars'],
            $youtubeContentType,
            $durationSettings['yt_duration_preset'],
            $durationSettings['yt_min_minutes'],
            $durationSettings['yt_max_minutes'],
            $socialFilters['social_media_filter'],
            $socialFilters['filter_hashtags'],
            $socialFilters['filter_match_mode'],
            $targetMailingLists
        );

        $_SESSION['success'] = "Channel automation added successfully! Anti-loop guards and filters are active.";
        header('Location: /channel-automations');
        exit;
    }

    public function update(): void {
        if (!isset($_SESSION['user_id'])) exit;

        Workspace::requirePermission('manage_channel_automations');
        $userId = Workspace::getWorkspaceUserId();

        $id = (int)($_POST['automation_id'] ?? 0);
        $rawTargetAccounts = $_POST['target_accounts'] ?? [];

        // Validate target accounts belong to the workspace owner
        $ownerAccounts = SocialAccount::getUserAccounts($userId);
        $ownerAccountMap = array_flip(array_map(fn($a) => (int)$a['id'], $ownerAccounts));
        $targetAccounts = [];
        foreach ((array)$rawTargetAccounts as $accId) {
            $intId = (int)$accId;
            if ($intId > 0 && isset($ownerAccountMap[$intId])) {
                $targetAccounts[] = $intId;
            }
        }

        $intervalHours       = max(1, min(24, (int)($_POST['post_interval_hours'] ?? 1)));
        $onlyNewItems        = isset($_POST['only_new_items']) ? 1 : 0;
        $randomRepostEnabled = isset($_POST['random_repost_enabled']) ? 1 : 0;
        $randomRepostLimit   = max(10, min(100, (int)($_POST['random_repost_limit'] ?? 10)));

        $filterKeywords      = !empty($_POST['filter_keywords']) ? trim($_POST['filter_keywords']) : null;
        $filterPlaylistId    = !empty($_POST['filter_playlist_id']) ? $this->resolveYoutubePlaylistId($_POST['filter_playlist_id']) : null;
        $generalMatchMode    = !empty($_POST['filter_match_mode']) ? trim($_POST['filter_match_mode']) : 'any';

        $aiSettings = $this->extractAiSettings($_POST);

        $existing = ChannelAutomation::getById($id, $userId);
        if (!$existing) {
            $_SESSION['error'] = "Automation rule not found.";
            header('Location: /channel-automations');
            exit;
        }

        if (Workspace::can('manage_mailing_lists')) {
            $targetMailingLists = $this->extractTargetMailingLists($userId, $_POST);
        } else {
            $existingLists = json_decode((string)($existing['target_mailing_lists'] ?? '[]'), true);
            $targetMailingLists = is_array($existingLists) ? array_values(array_map('intval', $existingLists)) : [];
        }

        $isYoutube = ($existing['source_type'] === 'youtube_url');
        $isSocial = false;
        if (!$isYoutube && !empty($existing['source_account_id'])) {
            $srcAccount = SocialAccount::getAccountById((int)$existing['source_account_id'], $userId);
            $isYoutube = (($srcAccount['plugin_id'] ?? '') === 'youtube');
            $isSocial  = in_array($srcAccount['plugin_id'] ?? '', ['facebook', 'instagram'], true);
        } else {
            $isSocial = true; // Public YouTube URL or general
        }

        if (!empty($existing['source_account_id'])) {
            $srcId = (int)$existing['source_account_id'];
            $targetAccounts = array_filter($targetAccounts, function($accId) use ($srcId) {
                return (int)$accId !== $srcId;
            });
        }

        if (empty($targetAccounts) && empty($targetMailingLists)) {
            $_SESSION['error'] = "You must select at least one target social account (different from the source) or mailing list.";
            header('Location: /channel-automations');
            exit;
        }

        $youtubeContentType = $this->extractYoutubeContentType($_POST, $isYoutube);
        $durationSettings   = $this->extractYoutubeDurationSettings($_POST, $isYoutube);
        $socialFilters      = $this->extractSocialFilters($_POST, $isSocial);
        $socialFilters['filter_match_mode'] = $generalMatchMode;

        ChannelAutomation::update(
            $id,
            $userId,
            array_values($targetAccounts),
            $intervalHours,
            $onlyNewItems,
            $randomRepostEnabled,
            $randomRepostLimit,
            $filterKeywords,
            $isYoutube ? $filterPlaylistId : null,
            $aiSettings['ai_enabled'],
            $aiSettings['ai_prompt'],
            $aiSettings['ai_detail_level'],
            $aiSettings['ai_max_tokens'],
            $aiSettings['ai_max_chars'],
            $youtubeContentType,
            $durationSettings['yt_duration_preset'],
            $durationSettings['yt_min_minutes'],
            $durationSettings['yt_max_minutes'],
            $socialFilters['social_media_filter'],
            $socialFilters['filter_hashtags'],
            $socialFilters['filter_match_mode'],
            $targetMailingLists
        );

        $_SESSION['success'] = "Channel automation updated successfully.";
        header('Location: /channel-automations');
        exit;
    }

    public function delete(): void {
        if (!isset($_SESSION['user_id'])) exit;

        Workspace::requirePermission('manage_channel_automations');
        $userId = Workspace::getWorkspaceUserId();
        $id = (int)($_POST['automation_id'] ?? 0);

        if ($id > 0 && ChannelAutomation::delete($id, $userId)) {
            $_SESSION['success'] = "Channel automation deleted successfully.";
        } else {
            $_SESSION['error'] = "Failed to delete channel automation.";
        }

        header('Location: /channel-automations');
        exit;
    }

    /**
     * Resolve YouTube Playlist ID from a URL or raw ID
     */
    private function resolveYoutubePlaylistId(string $input): ?string {
        $input = trim($input);
        if (empty($input)) {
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
     * Robust resolution of YouTube Channel ID (handles handles, custom URLs, and direct IDs)
     */
    private function resolveYoutubeChannelId(string $input): ?string {
        $input = trim($input);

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
            if (preg_match('/<link\s+rel="canonical"\s+href="https:\/\/www\.youtube\.com\/channel\/(UC[a-zA-Z0-9_-]{22})"/i', $html, $m)) {
                return $m[1];
            }
            if (preg_match('/<meta\s+itemprop="(?:channelId|identifier)"\s+content="(UC[a-zA-Z0-9_-]{22})"/i', $html, $m)) {
                return $m[1];
            }
            if (preg_match('/"(?:browseId|externalId|channelId)":"(UC[a-zA-Z0-9_-]{22})"/i', $html, $m)) {
                return $m[1];
            }
            if (preg_match('/\/channel\/(UC[a-zA-Z0-9_-]{22})["\/]/i', $html, $m)) {
                return $m[1];
            }
        }

        return null;
    }
}
