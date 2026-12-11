<?php
// app/Controllers/CalendarController.php

require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/PluginManager.php';
require_once __DIR__ . '/../Core/Workspace.php';
require_once __DIR__ . '/../Core/Crypto.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/UsageManager.php';

class CalendarController {

    /**
     * Render the main calendar view with dynamic plugin color mapping and team authorship
     */
    public function index(): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        Workspace::requirePermission('view_calendar');

        $authUserId = Workspace::getAuthUserId();
        $userId = Workspace::getWorkspaceUserId();
        $db = Database::getInstance();

        // Retrieve effective workspace timezone
        $userTimezone = Workspace::getTimezone();
        if (empty($userTimezone)) {
            $user = User::findById($userId);
            $userTimezone = $user['timezone'] ?? 'UTC';
        }

        // Validate timezone instantiation with strict fallback to UTC
        try {
            $userTzObj = new DateTimeZone($userTimezone);
            $utcTzObj  = new DateTimeZone('UTC');
        } catch (Exception $e) {
            $userTimezone = 'UTC';
            $userTzObj = new DateTimeZone('UTC');
            $utcTzObj  = new DateTimeZone('UTC');
        }

        // Fetch dynamic plugin colors using the existing PluginManager
        $pluginManager = new PluginManager();
        $pluginColorMap = $pluginManager->getPluginColors();

        // Fetch all workspace posts joined with social account and author metadata
        $stmt = $db->prepare("
            SELECT p.id, p.created_by_user_id, p.content, p.status, p.scheduled_for, p.scheduled_at, p.published_at, 
                   s.platform_name, s.plugin_id,
                   cu.email AS author_email
            FROM posts p
            LEFT JOIN social_accounts s ON p.social_account_id = s.id
            LEFT JOIN users cu ON p.created_by_user_id = cu.id
            WHERE p.user_id = ?
        ");
        $stmt->execute([$userId]);
        $posts = $stmt->fetchAll();

        $canEditAny   = Workspace::can('edit_any_post');
        $canEditOwn   = Workspace::can('edit_own_post');
        $canDeleteAny = Workspace::can('delete_any_post');
        $canDeleteOwn = Workspace::can('delete_own_post');
        $canApprove   = Workspace::can('approve_posts');

        $events = [];

        foreach ($posts as $post) {
            $rawDate = $post['scheduled_for'] ?? $post['scheduled_at'] ?? $post['published_at'] ?? null;
            if (!$rawDate) continue;

            // Convert UTC timestamp to the workspace's configured timezone
            try {
                $dt = new DateTime($rawDate, $utcTzObj);
                $dt->setTimezone($userTzObj);
                
                $formattedDateIso   = $dt->format('Y-m-d\TH:i:s'); 
                $formattedDateHuman = $dt->format('Y-m-d H:i'); 
            } catch (Exception $e) {
                $formattedDateIso   = $rawDate;
                $formattedDateHuman = $rawDate;
            }

            $cleanContent = strip_tags($post['content']);
            $title = mb_strlen($cleanContent) > 30 ? mb_substr($cleanContent, 0, 30) . '...' : $cleanContent;
            $fullTitle = ($post['platform_name'] ?? 'Social') . ': ' . $title;

            $pluginKey = strtolower(trim($post['plugin_id'] ?? ''));
            $pluginColor = $pluginColorMap[$pluginKey] ?? '#6c757d';

            $statusRaw = strtolower((string)$post['status']);
            if ($statusRaw === 'failed') {
                $eventColor = '#dc3545';
            } elseif ($statusRaw === 'pending_approval') {
                $eventColor = '#fd7e14';
            } else {
                $eventColor = $pluginColor;
            }

            $pluginName = !empty($post['plugin_id']) ? ucfirst($post['plugin_id']) : 'Standard';
            $authorId = isset($post['created_by_user_id']) ? (int)$post['created_by_user_id'] : $userId;
            $authorEmail = !empty($post['author_email']) ? (Crypto::decrypt((string)$post['author_email']) ?? '') : '';

            $isEditableStatus = in_array($statusRaw, ['scheduled', 'pending_approval'], true);
            $isOwnPost = ($authorId === $authUserId);

            $events[] = [
                'id' => $post['id'],
                'title' => $fullTitle,
                'start' => $formattedDateIso,
                'backgroundColor' => $eventColor,
                'borderColor' => $eventColor,
                'extendedProps' => [
                    'postId'       => (int)$post['id'],
                    'status'       => ucfirst(str_replace('_', ' ', $statusRaw)),
                    'statusRaw'    => $statusRaw,
                    'platform'     => $post['platform_name'] ?? 'Social',
                    'pluginName'   => $pluginName,
                    'pluginColor'  => $pluginColor,
                    'fullContent'  => $post['content'],
                    'scheduledFor' => $formattedDateHuman,
                    'authorEmail'  => $authorEmail,
                    'canEdit'      => $isEditableStatus && ($canEditAny || ($canEditOwn && $isOwnPost)),
                    'canDelete'    => $isEditableStatus && ($canDeleteAny || ($canDeleteOwn && $isOwnPost)),
                    'canApprove'   => ($statusRaw === 'pending_approval') && $canApprove
                ]
            ];
        }

        $eventsJson = json_encode($events);

        require_once __DIR__ . '/../Views/calendar/index.php';
    }

    /**
     * Approve a pending content provider post and move it into the scheduled queue
     */
    public function approve(): void {
        header('Content-Type: application/json');

        if (!isset($_SESSION['user_id'])) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }

        Workspace::requirePermission('approve_posts', '/calendar', true);

        $userId = Workspace::getWorkspaceUserId();
        $postId = (int)($_POST['id'] ?? 0);

        if (!$postId) {
            echo json_encode(['success' => false, 'error' => 'Invalid post ID']);
            exit;
        }

        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT id, status FROM posts WHERE id = ? AND user_id = ?");
        $stmt->execute([$postId, $userId]);
        $post = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$post) {
            echo json_encode(['success' => false, 'error' => 'Post not found']);
            exit;
        }

        if ($post['status'] !== 'pending_approval') {
            echo json_encode(['success' => false, 'error' => 'Only pending posts can be approved']);
            exit;
        }

        if (!UsageManager::canPublishPost($userId)) {
            echo json_encode(['success' => false, 'error' => 'Workspace post limit reached for the current period.']);
            exit;
        }

        $updateStmt = $db->prepare("UPDATE posts SET status = 'scheduled' WHERE id = ? AND user_id = ? AND status = 'pending_approval'");
        $updateStmt->execute([$postId, $userId]);

        if ($updateStmt->rowCount() > 0) {
            UsageManager::incrementPostUsage($userId);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to approve post']);
        }
        exit;
    }

    /**
     * Delete a scheduled or pending post via AJAX
     */
    public function delete(): void {
        header('Content-Type: application/json');

        if (!isset($_SESSION['user_id'])) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $userId = Workspace::getWorkspaceUserId();
        $postId = (int)($_POST['id'] ?? 0);

        if (!$postId) {
            echo json_encode(['success' => false, 'error' => 'Invalid post ID']);
            exit;
        }

        $db = Database::getInstance();

        $stmt = $db->prepare("SELECT status, created_by_user_id FROM posts WHERE id = ? AND user_id = ?");
        $stmt->execute([$postId, $userId]);
        $post = $stmt->fetch();

        if (!$post) {
            echo json_encode(['success' => false, 'error' => 'Post not found']);
            exit;
        }

        $authorId = isset($post['created_by_user_id']) ? (int)$post['created_by_user_id'] : $userId;
        $canDelete = Workspace::can('delete_any_post') || (Workspace::can('delete_own_post') && $authorId === $authUserId);
        if (!$canDelete) {
            echo json_encode(['success' => false, 'error' => 'Permission denied to delete this post']);
            exit;
        }

        if (!in_array($post['status'], ['scheduled', 'pending_approval'], true)) {
            echo json_encode(['success' => false, 'error' => 'Published or processed posts cannot be deleted from calendar']);
            exit;
        }

        $deleteStmt = $db->prepare("DELETE FROM posts WHERE id = ? AND user_id = ? AND status IN ('scheduled', 'pending_approval')");
        $deleteStmt->execute([$postId, $userId]);

        echo json_encode(['success' => true]);
        exit;
    }

    /**
     * Update a scheduled or pending post via AJAX
     */
    public function update(): void {
        header('Content-Type: application/json');

        if (!isset($_SESSION['user_id'])) {
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $userId = Workspace::getWorkspaceUserId();
        $postId = (int)($_POST['id'] ?? 0);
        $content = trim($_POST['content'] ?? '');
        $scheduledFor = trim($_POST['scheduled_for'] ?? '');

        if (!$postId || empty($content)) {
            echo json_encode(['success' => false, 'error' => 'Content and ID are required']);
            exit;
        }

        $db = Database::getInstance();

        $stmt = $db->prepare("SELECT status, created_by_user_id FROM posts WHERE id = ? AND user_id = ?");
        $stmt->execute([$postId, $userId]);
        $post = $stmt->fetch();

        if (!$post) {
            echo json_encode(['success' => false, 'error' => 'Post not found']);
            exit;
        }

        $authorId = isset($post['created_by_user_id']) ? (int)$post['created_by_user_id'] : $userId;
        $canEdit = Workspace::can('edit_any_post') || (Workspace::can('edit_own_post') && $authorId === $authUserId);
        if (!$canEdit) {
            echo json_encode(['success' => false, 'error' => 'Permission denied to modify this post']);
            exit;
        }

        if (!in_array($post['status'], ['scheduled', 'pending_approval'], true)) {
            echo json_encode(['success' => false, 'error' => 'Published or processed posts cannot be modified']);
            exit;
        }

        $userTimezone = Workspace::getTimezone();
        try {
            $dt = new DateTime($scheduledFor, new DateTimeZone($userTimezone));
            $dt->setTimezone(new DateTimeZone('UTC'));
            $utcScheduledFor = $dt->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            $utcScheduledFor = $scheduledFor;
        }

        $updateStmt = $db->prepare("
            UPDATE posts 
            SET content = ?, scheduled_for = ?, scheduled_at = ? 
            WHERE id = ? AND user_id = ? AND status IN ('scheduled', 'pending_approval')
        ");
        $updateStmt->execute([$content, $utcScheduledFor, $utcScheduledFor, $postId, $userId]);

        echo json_encode(['success' => true]);
        exit;
    }
}
