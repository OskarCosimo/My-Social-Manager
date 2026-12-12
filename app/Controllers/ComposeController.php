<?php
// app/Controllers/ComposeController.php

require_once __DIR__ . '/../Core/Workspace.php';
require_once __DIR__ . '/../Models/SocialAccount.php';
require_once __DIR__ . '/../Core/PluginManager.php';
require_once __DIR__ . '/../Models/UsageManager.php';
require_once __DIR__ . '/../Models/Group.php';
require_once __DIR__ . '/../Models/MailingList.php';
require_once __DIR__ . '/../Core/Mailer.php';

class ComposeController {

    public function index(): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        Workspace::requirePermission('compose');

        $workspaceContext = Workspace::getContext();
        $userId = (int)$workspaceContext['workspace_user_id'];
        $requiresApproval = (bool)$workspaceContext['requires_approval'];
        $workspaceTimezone = Workspace::getTimezone();
        $canManageMailingLists = Workspace::can('manage_mailing_lists');
        $canUseAiCompose = Workspace::can('use_ai_compose');
        $canManageAccounts = Workspace::can('manage_accounts');

        $db = Database::getInstance(); 
        
        // 1. Fetch Workspace Owner Plan Limits (Monthly Usage)
        $limits = UsageManager::getUserLimits($userId);

        // 2. Fetch Post Status Statistics for the active workspace
        $statsStmt = $db->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published,
                SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
            FROM posts 
            WHERE user_id = ?
        ");
        $statsStmt->execute([$userId]);
        $stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [
            'total' => 0, 
            'published' => 0, 
            'scheduled' => 0, 
            'failed' => 0
        ];

        // Fetch workspace owner's connected accounts
        $connectedAccounts = SocialAccount::getUserAccounts($userId);

        // Fetch workspace owner's Groups
        $groupModel = new \App\Models\Group($db);
        $groups = $groupModel->getUserGroups($userId);

        // Fetch Mailing Lists only if user role allows managing mailing lists
        $mailingLists = $canManageMailingLists ? MailingList::getUserLists($userId) : [];

        require_once __DIR__ . '/../Views/compose/index.php';
    }

    /**
     * Normalize user-supplied tags input into a clean comma-separated string without leading '#'
     */
    private function normalizeTagsInput(string $rawTags): ?string {
        $trimmed = trim($rawTags);
        if ($trimmed === '') {
            return null;
        }

        // Split by commas; if no commas are present and '#' is used, also allow space-separated hashtags
        if (str_contains($trimmed, ',')) {
            $parts = explode(',', $trimmed);
        } elseif (str_contains($trimmed, '#')) {
            $parts = preg_split('/\s+/u', $trimmed) ?: [];
        } else {
            $parts = [$trimmed];
        }

        $cleanTags = [];
        foreach ($parts as $part) {
            $tag = trim(ltrim(trim($part), '#'));
            if ($tag === '') {
                continue;
            }
            $lowerKey = mb_strtolower($tag, 'UTF-8');
            if (!isset($cleanTags[$lowerKey])) {
                $cleanTags[$lowerKey] = $tag;
            }
        }

        return !empty($cleanTags) ? implode(',', array_values($cleanTags)) : null;
    }

    public function publish(): void {
        if (!isset($_SESSION['user_id'])) exit;

        Workspace::requirePermission('compose');

        $authUserId = Workspace::getAuthUserId();
        $userId = Workspace::getWorkspaceUserId();
        $requiresApproval = Workspace::requiresApproval();

        $content = $_POST['content'] ?? '';
        $rawTargetAccounts = $_POST['target_accounts'] ?? [];
        $targetMailingLists = Workspace::can('manage_mailing_lists') ? ($_POST['target_mailing_lists'] ?? []) : [];
        $scheduledInput = $_POST['scheduled_time'] ?? ($_POST['scheduled_at'] ?? '');
        
        // Catch the source link, hidden tags, and media attachments
        $sourceLink = !empty($_POST['source_link']) ? trim($_POST['source_link']) : null;
        $normalizedTags = $this->normalizeTagsInput((string)($_POST['tags'] ?? ''));
        $mediaUrls = $_POST['media_urls'] ?? [];

        // Keep media title only when at least one media file is attached
        $rawTitle = trim(strip_tags((string)($_POST['title'] ?? '')));
        $postTitle = (!empty($mediaUrls) && $rawTitle !== '') ? mb_substr($rawTitle, 0, 255) : null;

        // Validate that selected social accounts actually belong to the active workspace owner
        $validAccountIds = [];
        if (!empty($rawTargetAccounts) && is_array($rawTargetAccounts)) {
            $ownerAccounts = SocialAccount::getUserAccounts($userId);
            $ownerAccountMap = array_flip(array_map(fn($a) => (int)$a['id'], $ownerAccounts));
            foreach ($rawTargetAccounts as $accId) {
                $intId = (int)$accId;
                if ($intId > 0 && isset($ownerAccountMap[$intId])) {
                    $validAccountIds[] = $intId;
                }
            }
            $validAccountIds = array_values(array_unique($validAccountIds));
        }

        if (empty($content) && empty($mediaUrls) && empty($sourceLink)) {
            $_SESSION['error'] = "Post content, media, and link cannot all be empty.";
        } elseif (!empty($mediaUrls) && $postTitle === null) {
            $_SESSION['error'] = "Please enter a title for the attached media content.";
        } elseif (empty($validAccountIds) && empty($targetMailingLists)) {
            $_SESSION['error'] = "Please select at least one social account or mailing list.";
        } else {
            // --- USAGE ENFORCEMENT (against Workspace Owner's plan) ---
            if (!UsageManager::canPublishPost($userId)) {
                $_SESSION['error'] = "Monthly post limit reached! Upgrade your plan to publish more.";
                header('Location: /compose');
                exit;
            }

            // Handle timezone conversion to UTC using active workspace timezone
            $scheduledForUTC = null;
            if (!empty($scheduledInput)) {
                try {
                    $userTz = new DateTimeZone(Workspace::getTimezone());
                    $date = new DateTime($scheduledInput, $userTz);
                    $date->setTimezone(new DateTimeZone('UTC'));
                    $scheduledForUTC = $date->format('Y-m-d H:i:s');
                } catch (Exception $e) {
                    $scheduledForUTC = null;
                }
            }

            if (empty($scheduledForUTC)) {
                $scheduledForUTC = gmdate('Y-m-d H:i:s');
            }

            // Encode the media array to JSON for database storage
            $mediaUrlJson = !empty($mediaUrls) ? json_encode($mediaUrls) : null;
            $postStatus = $requiresApproval ? 'pending_approval' : 'scheduled';

            // 1. Save posts targeting social accounts
            if (!empty($validAccountIds)) {
                $db = Database::getInstance();
                
                $stmt = $db->prepare("
                    INSERT INTO posts (user_id, created_by_user_id, social_account_id, content, media_urls, source_link, tags, title, status, scheduled_for, scheduled_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                foreach ($validAccountIds as $accountId) {
                    $stmt->execute([
                        $userId,
                        $authUserId,
                        (int)$accountId, 
                        $content, 
                        $mediaUrlJson, 
                        $sourceLink,
                        $normalizedTags,
                        $postTitle,
                        $postStatus,
                        $scheduledForUTC,
                        $scheduledForUTC
                    ]);
                }
            }

            // 2. Send to selected Mailing Lists (only when authorized and not pending approval)
            if (!$requiresApproval && !empty($targetMailingLists)) {
                $totalRecipients = 0;
                $listsData = [];

                foreach ($targetMailingLists as $listId) {
                    $listId = (int)$listId;
                    $subscribers = MailingList::getActiveSubscribers($listId);
                    $listInfo = MailingList::getById($listId, $userId);
                    
                    if ($listInfo && !empty($subscribers)) {
                        $listsData[] = [
                            'info'        => $listInfo,
                            'subscribers' => $subscribers
                        ];
                        $totalRecipients += count($subscribers);
                    }
                }

                if ($totalRecipients > 0) {
                    if (!UsageManager::canSendEmails($userId, $totalRecipients)) {
                        $_SESSION['error'] = "Monthly email limit exceeded! You cannot send emails to " . $totalRecipients . " recipients with your current plan.";
                        header('Location: /compose');
                        exit;
                    }

                    $emailsSentCount = 0;
                    foreach ($listsData as $item) {
                        $subject = $item['info'] ? $item['info']['name'] : "Newsletter Update";

                        $htmlBody = "<div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>";
                        if ($postTitle !== null) {
                            $htmlBody .= "<h2 style='margin-top: 0;'>" . htmlspecialchars($postTitle, ENT_QUOTES, 'UTF-8') . "</h2>";
                        }
                        $htmlBody .= $content;

                        if (!empty($sourceLink)) {
                            $htmlBody .= "<p><a href='" . htmlspecialchars($sourceLink) . "' target='_blank'>" . htmlspecialchars($sourceLink) . "</a></p>";
                        }

                        if (!empty($mediaUrls)) {
                            $htmlBody .= "<div style='margin-top: 20px;'>";
                            foreach ($mediaUrls as $mediaUrl) {
                                $htmlBody .= "<p><a href='" . htmlspecialchars($mediaUrl) . "' target='_blank'><img src='" . htmlspecialchars($mediaUrl) . "' style='max-width: 100%; height: auto; border-radius: 8px;' alt='Attached Media' /></a></p>";
                            }
                            $htmlBody .= "</div>";
                        }
                        $htmlBody .= "</div>";

                        foreach ($item['subscribers'] as $subscriberEmail) {
                            if (Mailer::send($subscriberEmail, $subject, $htmlBody)) {
                                $emailsSentCount++;
                            }
                        }
                    }

                    if ($emailsSentCount > 0) {
                        UsageManager::incrementEmailUsage($userId, $emailsSentCount);
                    }
                }
            }

            if ($requiresApproval) {
                $_SESSION['success'] = __('team_post_submitted_approval') ?: 'Post submitted for approval! A Moderator, Editor, or Administrator must approve it before publishing.';
            } else {
                UsageManager::incrementPostUsage($userId);
                $_SESSION['success'] = "Post / Newsletter dispatched successfully!";
            }
        }

        header('Location: /compose');
        exit;
    }
}
