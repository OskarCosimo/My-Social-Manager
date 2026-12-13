<?php
// app/Controllers/AiStudioController.php

require_once __DIR__ . '/../Core/Workspace.php';
require_once __DIR__ . '/../Models/AiCampaign.php';
require_once __DIR__ . '/../Models/SocialAccount.php';
require_once __DIR__ . '/../Models/UsageManager.php';
require_once __DIR__ . '/../Models/Group.php';
require_once __DIR__ . '/../Models/MailingList.php';
require_once __DIR__ . '/../Services/AiContentService.php';
require_once __DIR__ . '/../Core/Database.php';

class AiStudioController {
    
    /**
     * Display the AI Studio campaign creation form, real-time stats and active campaigns list
     */
    public function index() {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        Workspace::requirePermission('use_ai_studio');
        $userId = Workspace::getWorkspaceUserId();
        $db = Database::getInstance(); 
        
        $accounts = SocialAccount::getUserAccounts($userId);
        $aiLimits = UsageManager::getAiLimits($userId);

        // Fetch workspace owner mailing lists
        $mailingLists = MailingList::getUserLists($userId);

        // AI Credits Quota for top banner
        $aiCreditsUsed    = (int)($aiLimits['ai_credits_used'] ?? 0);
        $aiCreditsMonth   = (int)($aiLimits['ai_credits_month'] ?? 0);
        $aiCreditsBalance = (int)($aiLimits['ai_credits_balance'] ?? 0);
        $aiPercent = ($aiCreditsMonth > 0) ? (int)min(100, round(($aiCreditsUsed / $aiCreditsMonth) * 100)) : 0;

        // Workspace target groups
        $groupModel = new \App\Models\Group($db);
        $groups = $groupModel->getUserGroups($userId);

        // All workspace campaigns (with published & scheduled counters)
        $campaigns = AiCampaign::getByUserId($userId);

        require_once __DIR__ . '/../Views/ai_studio/index.php';
    }

    /**
     * Sanitize and build normalized campaign schedule & AI settings from POST input
     */
    private function extractScheduleSettings(array $post, array $fallback = []): array {
        $allowedModes = ['prompt_only', 'links_list'];
        $sourceMode = $post['source_mode'] ?? ($fallback['source_mode'] ?? 'prompt_only');
        if (!in_array($sourceMode, $allowedModes, true)) {
            $sourceMode = 'prompt_only';
        }

        // Build structured items array: [['target' => '...', 'instruction' => '...'], ...]
        $linksItems = [];
        if (isset($post['item_targets']) && is_array($post['item_targets'])) {
            $targets = $post['item_targets'];
            $instructions = is_array($post['item_instructions'] ?? null) ? $post['item_instructions'] : [];
            foreach ($targets as $idx => $rawTarget) {
                $target = trim((string)$rawTarget);
                if ($target === '') {
                    continue;
                }
                $instruction = trim((string)($instructions[$idx] ?? ''));
                $linksItems[] = [
                    'target'      => $target,
                    'instruction' => $instruction
                ];
            }
        } elseif (!empty($fallback['links_items'])) {
            foreach ((array)$fallback['links_items'] as $item) {
                if (is_array($item) && !empty($item['target'])) {
                    $linksItems[] = [
                        'target'      => trim((string)$item['target']),
                        'instruction' => trim((string)($item['instruction'] ?? ''))
                    ];
                } elseif (is_string($item) && trim($item) !== '') {
                    $linksItems[] = [
                        'target'      => trim($item),
                        'instruction' => ''
                    ];
                }
            }
        }

        $allowedDistributionModes = ['total_campaign', 'per_item'];
        $linksDistributionMode = $post['links_distribution_mode'] ?? ($fallback['links_distribution_mode'] ?? 'total_campaign');
        if (!in_array($linksDistributionMode, $allowedDistributionModes, true)) {
            $linksDistributionMode = 'total_campaign';
        }

        $selectionMode = $post['selection_mode'] ?? ($fallback['selection_mode'] ?? 'sequential');
        if (!in_array($selectionMode, ['random', 'sequential'], true)) {
            $selectionMode = 'sequential';
        }

        $detailLevel = $post['ai_detail_level'] ?? ($fallback['ai_detail_level'] ?? 'medium');
        if (!in_array($detailLevel, ['light', 'medium', 'detailed'], true)) {
            $detailLevel = 'medium';
        }

        $levelDefaults = AiContentService::getDetailLevelConfig($detailLevel);
        $maxTokens = (int)($post['ai_max_tokens'] ?? ($fallback['ai_max_tokens'] ?? $levelDefaults['tokens']));
        if ($maxTokens <= 0) {
            $maxTokens = $levelDefaults['tokens'];
        }
        $maxTokens = max(50, min(4096, $maxTokens));

        $maxChars = max(0, (int)($post['ai_max_chars'] ?? ($fallback['ai_max_chars'] ?? 0)));
        $includeSourceLink = !empty($post['include_source_link']) ? 1 : 0;

        $uniquePosts = !empty($post['unique_posts']) ? 1 : 0;
        $targetMailingLists = isset($post['target_mailing_lists'])
            ? array_map('intval', (array)$post['target_mailing_lists'])
            : ($fallback['target_mailing_lists'] ?? []);

        return [
            'total_posts'             => max(1, (int)($post['total_posts'] ?? ($fallback['total_posts'] ?? 1))),
            'posts_per_day'           => max(1, (int)($post['posts_per_day'] ?? ($fallback['posts_per_day'] ?? 1))),
            'start_time'              => $post['start_time'] ?? ($fallback['start_time'] ?? '09:00'),
            'end_time'                => $post['end_time'] ?? ($fallback['end_time'] ?? '18:00'),
            'unique_posts'            => $uniquePosts,
            'target_mailing_lists'    => $targetMailingLists,
            'source_mode'             => $sourceMode,
            'links_items'             => $linksItems,
            'links_distribution_mode' => $linksDistributionMode,
            'selection_mode'          => $selectionMode,
            'ai_detail_level'         => $detailLevel,
            'ai_max_tokens'           => $maxTokens,
            'ai_max_chars'            => $maxChars,
            'include_source_link'     => $includeSourceLink
        ];
    }

    /**
     * Compute effective total AI post slots for a campaign based on distribution mode
     */
    private function computeEffectiveTotalPosts(array $scheduleSettings): int {
        $baseTotal = max(1, (int)($scheduleSettings['total_posts'] ?? 1));
        if (($scheduleSettings['source_mode'] ?? 'prompt_only') === 'links_list'
            && ($scheduleSettings['links_distribution_mode'] ?? 'total_campaign') === 'per_item') {
            $itemCount = count($scheduleSettings['links_items'] ?? []);
            if ($itemCount > 0) {
                return $baseTotal * $itemCount;
            }
        }
        return $baseTotal;
    }

    /**
     * Process the form submission and store the campaign
     */
    public function store() {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        Workspace::requirePermission('use_ai_studio');
        $userId = Workspace::getWorkspaceUserId();
        
        $prompt = trim($_POST['prompt'] ?? '');
        $rawSelectedAccounts = array_map('intval', $_POST['accounts'] ?? []);

        // Validate accounts belong to workspace owner
        $ownerAccounts = SocialAccount::getUserAccounts($userId);
        $ownerAccountMap = array_flip(array_map(fn($a) => (int)$a['id'], $ownerAccounts));
        $selectedAccounts = array_values(array_filter($rawSelectedAccounts, fn($id) => $id > 0 && isset($ownerAccountMap[$id])));

        $scheduleSettings = $this->extractScheduleSettings($_POST);

        if (empty($prompt) || (empty($selectedAccounts) && empty($scheduleSettings['target_mailing_lists']))) {
            $_SESSION['error'] = __('ai_studio_missing_fields') ?? 'Prompt and at least one target account or mailing list are required.';
            header('Location: /ai-studio');
            exit;
        }

        if ($scheduleSettings['source_mode'] === 'links_list' && empty($scheduleSettings['links_items'])) {
            $_SESSION['error'] = __('ai_studio_empty_links_list') ?? 'Please add at least one link or topic.';
            header('Location: /ai-studio');
            exit;
        }

        $aiLimits = UsageManager::getAiLimits($userId);

        if ($aiLimits['ai_credits_balance'] <= 0) {
            $_SESSION['error'] = __('ai_credits_exhausted_error') ?? 'You have exhausted your AI credits for this month.';
            header('Location: /ai-studio');
            exit;
        }
        
        $effectiveTotalPosts = $this->computeEffectiveTotalPosts($scheduleSettings);
        if ($effectiveTotalPosts > $aiLimits['ai_max_campaign_posts']) {
            $_SESSION['error'] = __('plan_campaign_limit_exceeded') ?? 'Your plan does not allow this many posts in a single campaign.';
            header('Location: /ai-studio');
            exit;
        }

        if ($scheduleSettings['posts_per_day'] > $aiLimits['ai_max_daily_posts']) {
            $_SESSION['error'] = __('plan_daily_limit_exceeded') ?? 'Your plan does not allow this many posts per day.';
            header('Location: /ai-studio');
            exit;
        }

        AiCampaign::create($userId, $prompt, $selectedAccounts, $scheduleSettings);

        $_SESSION['success'] = __('campaign_queued_success') ?? 'Campaign successfully queued! The AI worker will process it shortly.';
        header('Location: /ai-studio');
        exit;
    }

    /**
     * Update an existing campaign (enforces plan limits)
     */
    public function update() {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        Workspace::requirePermission('use_ai_studio');
        $userId = Workspace::getWorkspaceUserId();

        $campaignId = (int)($_POST['campaign_id'] ?? 0);
        $prompt = trim($_POST['prompt'] ?? '');
        $status = $_POST['status'] ?? 'active';

        if (!in_array($status, ['active', 'paused', 'completed'])) {
            $status = 'active';
        }

        $existing = AiCampaign::getById($campaignId, $userId);
        if (!$existing) {
            $_SESSION['error'] = __('campaign_not_found') ?? 'Campaign not found or access denied.';
            header('Location: /ai-studio');
            exit;
        }

        $existingSettings = $existing['schedule_settings'] ?? [];
        $scheduleSettings = $this->extractScheduleSettings($_POST, $existingSettings);

        if (empty($prompt)) {
            $_SESSION['error'] = __('ai_studio_missing_fields') ?? 'Prompt is required.';
            header('Location: /ai-studio');
            exit;
        }

        if ($scheduleSettings['source_mode'] === 'links_list' && empty($scheduleSettings['links_items'])) {
            $_SESSION['error'] = __('ai_studio_empty_links_list') ?? 'Please add at least one link or topic.';
            header('Location: /ai-studio');
            exit;
        }

        $aiLimits = UsageManager::getAiLimits($userId);

        // Server-side strict limit checks against effective total posts
        $effectiveTotalPosts = $this->computeEffectiveTotalPosts($scheduleSettings);
        if ($effectiveTotalPosts > $aiLimits['ai_max_campaign_posts']) {
            $_SESSION['error'] = __('plan_campaign_limit_exceeded') ?? 'Total posts exceed your plan allowance.';
            header('Location: /ai-studio');
            exit;
        }

        if ($scheduleSettings['posts_per_day'] > $aiLimits['ai_max_daily_posts']) {
            $_SESSION['error'] = __('plan_daily_limit_exceeded') ?? 'Daily posts exceed your plan allowance.';
            header('Location: /ai-studio');
            exit;
        }

        AiCampaign::update($campaignId, $userId, $prompt, $scheduleSettings, $status);

        $_SESSION['success'] = __('campaign_updated_success') ?? 'Campaign updated successfully.';
        header('Location: /ai-studio');
        exit;
    }

    /**
     * Delete a campaign and its scheduled posts (published posts are preserved)
     */
    public function delete() {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        Workspace::requirePermission('use_ai_studio');
        $userId = Workspace::getWorkspaceUserId();
        $campaignId = (int)($_POST['campaign_id'] ?? 0);

        if ($campaignId <= 0) {
            $_SESSION['error'] = __('invalid_campaign_id') ?? 'Invalid campaign ID.';
            header('Location: /ai-studio');
            exit;
        }

        $success = AiCampaign::deleteWithScheduledPosts($campaignId, $userId);

        if ($success) {
            $_SESSION['success'] = __('campaign_deleted_success') ?? 'Campaign and its scheduled posts have been deleted.';
        } else {
            $_SESSION['error'] = __('campaign_delete_error') ?? 'Failed to delete campaign.';
        }

        header('Location: /ai-studio');
        exit;
    }

    /**
     * Return scheduled posts of a campaign in JSON format for the modal DataTables
     */
    public function getCampaignPosts($campaignId): void {
        header('Content-Type: application/json');

        if (!isset($_SESSION['user_id'])) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }

        Workspace::requirePermission('use_ai_studio', '/dashboard', true);
        $userId = Workspace::getWorkspaceUserId();
        $campaignId = (int)$campaignId;

        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT p.id, p.content, p.scheduled_for, p.status, p.source_link,
                   s.platform_name, s.plugin_id
            FROM posts p
            LEFT JOIN social_accounts s ON p.social_account_id = s.id
            WHERE p.campaign_id = :campaign_id 
              AND p.user_id = :user_id 
              AND p.status = 'scheduled'
            ORDER BY p.scheduled_for ASC
        ");
        $stmt->execute([':campaign_id' => $campaignId, ':user_id' => $userId]);
        $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'posts' => $posts]);
        exit;
    }

    /**
     * Delete selected scheduled posts
     */
    public function deleteCampaignPosts(): void {
        header('Content-Type: application/json');

        if (!isset($_SESSION['user_id'])) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }

        Workspace::requirePermission('use_ai_studio', '/dashboard', true);
        $userId = Workspace::getWorkspaceUserId();
        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $postIds = $input['post_ids'] ?? [];

        if (!is_array($postIds)) {
            $postIds = [$postIds];
        }

        $postIds = array_map('intval', array_filter($postIds));

        if (empty($postIds)) {
            echo json_encode(['success' => false, 'error' => 'No posts selected']);
            exit;
        }

        $db = Database::getInstance();
        $placeholders = implode(',', array_fill(0, count($postIds), '?'));
        $params = array_merge($postIds, [$userId]);

        $stmt = $db->prepare("
            DELETE FROM posts 
            WHERE id IN ($placeholders) 
              AND user_id = ? 
              AND status = 'scheduled'
        ");
        $stmt->execute($params);
        $deletedCount = $stmt->rowCount();

        echo json_encode(['success' => true, 'deleted_count' => $deletedCount]);
        exit;
    }

    /**
     * Delete all scheduled posts for a campaign
     */
    public function deleteAllCampaignPosts(): void {
        header('Content-Type: application/json');

        if (!isset($_SESSION['user_id'])) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }

        Workspace::requirePermission('use_ai_studio', '/dashboard', true);
        $userId = Workspace::getWorkspaceUserId();
        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $campaignId = (int)($input['campaign_id'] ?? 0);

        if ($campaignId <= 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid campaign ID']);
            exit;
        }

        $db = Database::getInstance();
        $stmt = $db->prepare("
            DELETE FROM posts 
            WHERE campaign_id = :campaign_id 
              AND user_id = :user_id 
              AND status = 'scheduled'
        ");
        $stmt->execute([':campaign_id' => $campaignId, ':user_id' => $userId]);
        $deletedCount = $stmt->rowCount();

        echo json_encode(['success' => true, 'deleted_count' => $deletedCount]);
        exit;
    }
}
