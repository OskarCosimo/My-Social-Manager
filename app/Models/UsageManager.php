<?php
// app/Models/UsageManager.php

require_once __DIR__ . '/../Core/Database.php';

class UsageManager {

    /**
     * Ensure database schema has extra_ai_credits column on users table
     */
    private static function ensureExtraCreditsColumn(): void {
        static $checked = false;
        if ($checked) return;
        
        try {
            $db = Database::getInstance();
            $db->exec("ALTER TABLE users ADD COLUMN extra_ai_credits INT NOT NULL DEFAULT 0");
        } catch (Exception $e) {
            // Column already exists
        }
        $checked = true;
    }

    /**
     * Ensure database schema has max_team_members column on plans table
     */
    private static function ensureTeamMembersColumn(): void {
        static $checked = false;
        if ($checked) return;

        try {
            $db = Database::getInstance();
            $db->exec("ALTER TABLE plans ADD COLUMN max_team_members INT NOT NULL DEFAULT 0");
        } catch (Exception $e) {
            // Column already exists
        }
        $checked = true;
    }
    
    public static function getUserLimits(int $userId): array {
        self::ensureExtraCreditsColumn();
        self::ensureTeamMembersColumn();
        $db = Database::getInstance();

        // 1. Check if subscription period has expired and process pending downgrade
        $settingKey = 'pending_downgrade_user_' . $userId;
        $stmtPending = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
        $stmtPending->execute([$settingKey]);
        $pendingPlanId = $stmtPending->fetchColumn();

        $stmtCheck = $db->prepare("SELECT plan_id, current_period_end FROM users WHERE id = ?");
        $stmtCheck->execute([$userId]);
        $user = $stmtCheck->fetch(PDO::FETCH_ASSOC);

        if ($user && !empty($user['current_period_end']) && strtotime($user['current_period_end']) < time()) {
            $targetPlanId = $pendingPlanId ? (int)$pendingPlanId : 1;

            $stmtPlan = $db->prepare("SELECT price FROM plans WHERE id = ?");
            $stmtPlan->execute([$targetPlanId]);
            $targetPrice = (float)($stmtPlan->fetchColumn() ?? 0);

            $isPremium = ($targetPrice > 0.00) ? 1 : 0;

            $stmtDowngrade = $db->prepare("
                UPDATE users 
                SET plan_id = :plan_id, 
                    is_premium = :is_premium, 
                    current_period_end = NULL 
                WHERE id = :id
            ");
            $stmtDowngrade->execute([
                ':plan_id'    => $targetPlanId,
                ':is_premium' => $isPremium,
                ':id'         => $userId
            ]);

            $stmtClean = $db->prepare("DELETE FROM system_settings WHERE setting_key = ?");
            $stmtClean->execute([$settingKey]);
            $pendingPlanId = false;
        }

        // 2. Main query retrieving all limits including dedicated Channel Automations and Team limits
        $stmt = $db->prepare("
            SELECT u.posts_used, u.rss_posts_used, u.channel_posts_used, u.ai_credits_used, u.extra_ai_credits, u.emails_sent_month, u.plan_id,
                   u.is_premium, u.premium_expires_at, u.current_period_end,
                   p.name as plan_name, p.price, p.billing_cycle, p.max_accounts, p.max_posts, 
                   p.max_rss_feeds, p.max_rss_posts, 
                   p.max_channel_automations, p.max_channel_posts,
                   p.post_period, p.ai_credits_month,
                   p.max_mailing_lists, p.max_subscribers_per_list, p.max_emails_per_month,
                   p.max_team_members,
                   p.max_storage_size, p.max_upload_size,
                   (SELECT COUNT(*) FROM social_accounts WHERE user_id = u.id) as current_accounts,
                   (SELECT COUNT(*) FROM rss_feeds WHERE user_id = u.id) as current_rss_feeds,
                   (SELECT COUNT(*) FROM channel_automations WHERE user_id = u.id) as current_channel_automations,
                   (SELECT COUNT(*) FROM posts WHERE user_id = u.id AND is_rss = 1 AND status = 'published') as real_rss_posts
            FROM users u
            JOIN plans p ON u.plan_id = p.id
            WHERE u.id = :user_id
        ");
        
        $stmt->execute([':user_id' => $userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        // Safely count active + pending team members
        $currentTeamMembers = 0;
        try {
            $stmtTeam = $db->prepare("
                SELECT COUNT(*) FROM team_members 
                WHERE owner_user_id = ? AND status IN ('pending', 'accepted')
            ");
            $stmtTeam->execute([$userId]);
            $currentTeamMembers = (int)$stmtTeam->fetchColumn();
        } catch (\Throwable $e) {
            $currentTeamMembers = 0;
        }
        if (!empty($result)) {
            $result['current_team_members'] = $currentTeamMembers;
        }

        if ($pendingPlanId) {
            $stmtTarget = $db->prepare("SELECT name FROM plans WHERE id = ?");
            $stmtTarget->execute([(int)$pendingPlanId]);
            $result['pending_plan_name'] = $stmtTarget->fetchColumn() ?: 'Free';
            $result['has_pending_downgrade'] = true;
        } else {
            $result['has_pending_downgrade'] = false;
        }

        return $result;
    }

    public static function getAiLimits(int $userId): array {
        self::ensureExtraCreditsColumn();
        $db = Database::getInstance();
        
        $stmt = $db->prepare("
            SELECT 
                u.ai_credits_used,
                u.extra_ai_credits,
                p.ai_credits_month,
                p.ai_max_campaign_posts,
                p.ai_max_daily_posts,
                COALESCE(p.ai_credits_period, 'monthly') as ai_credits_period
            FROM users u
            LEFT JOIN plans p ON u.plan_id = p.id
            WHERE u.id = ?
        ");
        $stmt->execute([$userId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$data) {
            return [
                'ai_credits_used'       => 0,
                'ai_credits_month'      => 0,
                'extra_ai_credits'      => 0,
                'total_ai_credits'      => 0,
                'ai_max_campaign_posts' => 3,
                'ai_max_daily_posts'    => 1,
                'ai_credits_balance'    => 0,
                'ai_credits_period'     => 'monthly'
            ];
        }

        $used = (int)($data['ai_credits_used'] ?? 0);
        $planCredits = (int)($data['ai_credits_month'] ?? 0);
        $extraCredits = (int)($data['extra_ai_credits'] ?? 0);
        $totalCredits = $planCredits + $extraCredits;
        $balance = max(0, $totalCredits - $used);

        return [
            'ai_credits_used'       => $used,
            'ai_credits_month'      => $planCredits,
            'extra_ai_credits'      => $extraCredits,
            'total_ai_credits'      => $totalCredits,
            'ai_max_campaign_posts' => (int)($data['ai_max_campaign_posts'] ?? 3),
            'ai_max_daily_posts'    => (int)($data['ai_max_daily_posts'] ?? 1),
            'ai_credits_balance'    => $balance,
            'ai_credits_period'     => $data['ai_credits_period'] ?? 'monthly'
        ];
    }

    public static function canAddAccount(int $userId): bool {
        $limits = self::getUserLimits($userId);
        if (empty($limits)) return false;
        return $limits['current_accounts'] < $limits['max_accounts'];
    }

    public static function canAddTeamMember(int $userId): bool {
        $limits = self::getUserLimits($userId);
        if (empty($limits)) return false;

        $max = (int)($limits['max_team_members'] ?? 0);
        $current = (int)($limits['current_team_members'] ?? 0);

        if ($max <= 0) return false;
        return $current < $max;
    }

    public static function canPublishPost(int $userId): bool {
        $limits = self::getUserLimits($userId);
        if (empty($limits)) return false;
        return $limits['posts_used'] < $limits['max_posts'];
    }

    public static function canPublishRssPost(int $userId, int $count = 1): bool {
        $limits = self::getUserLimits($userId);
        if (empty($limits)) return false;
        return ($limits['rss_posts_used'] + $count) <= $limits['max_rss_posts'];
    }

    public static function canAddChannelAutomation(int $userId): bool {
        $limits = self::getUserLimits($userId);
        if (empty($limits)) return false;

        $max = (int)($limits['max_channel_automations'] ?? 0);
        $current = (int)($limits['current_channel_automations'] ?? 0);

        if ($max <= 0) return true;
        return $current < $max;
    }

    public static function canPublishChannelPost(int $userId, int $count = 1): bool {
        $limits = self::getUserLimits($userId);
        if (empty($limits)) return false;

        $max = (int)($limits['max_channel_posts'] ?? 0);
        $used = (int)($limits['channel_posts_used'] ?? 0);

        if ($max <= 0) return true;
        return ($used + $count) <= $max;
    }

    public static function canGenerateAi(int $userId): bool {
        $limits = self::getAiLimits($userId);
        return $limits['ai_credits_balance'] > 0;
    }

    public static function incrementPostUsage(int $userId): void {
        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE users SET posts_used = posts_used + 1 WHERE id = :user_id");
        $stmt->execute([':user_id' => $userId]);
    }

    public static function incrementRssPostUsage(int $userId, int $amount = 1): void {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("UPDATE users SET rss_posts_used = rss_posts_used + :amount WHERE id = :user_id");
            $stmt->execute([
                ':amount'  => (int)$amount,
                ':user_id' => (int)$userId
            ]);
        } catch (Exception $e) {
            error_log("Failed to increment RSS post usage for user {$userId}: " . $e->getMessage());
        }
    }

    public static function incrementChannelPostUsage(int $userId, int $amount = 1): void {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("UPDATE users SET channel_posts_used = channel_posts_used + :amount WHERE id = :user_id");
            $stmt->execute([
                ':amount'  => (int)$amount,
                ':user_id' => (int)$userId
            ]);
        } catch (Exception $e) {
            error_log("Failed to increment channel post usage for user {$userId}: " . $e->getMessage());
        }
    }

    /**
     * Consume AI credits: plan quota first, then extra purchased credits
     */
    public static function incrementAiUsage(int $userId, int $amount = 1): void {
        self::ensureExtraCreditsColumn();
        $db = Database::getInstance();
        $limits = self::getAiLimits($userId);

        if ($limits['ai_credits_used'] >= $limits['ai_credits_month'] && $limits['extra_ai_credits'] > 0) {
            // Deduct directly from purchased credits so they survive monthly resets
            $stmt = $db->prepare("UPDATE users SET extra_ai_credits = GREATEST(0, extra_ai_credits - :amount) WHERE id = :user_id");
            $stmt->execute([':amount' => $amount, ':user_id' => $userId]);
        } else {
            // Increment standard monthly usage
            $stmt = $db->prepare("UPDATE users SET ai_credits_used = ai_credits_used + :amount WHERE id = :user_id");
            $stmt->execute([':amount' => $amount, ':user_id' => $userId]);
        }
    }

    /**
     * Add purchased AI credits to user account
     */
    public static function addPurchasedAiCredits(int $userId, int $credits): bool {
        self::ensureExtraCreditsColumn();
        if ($userId <= 0 || $credits <= 0) return false;

        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE users SET extra_ai_credits = extra_ai_credits + :credits WHERE id = :user_id");
        return $stmt->execute([':credits' => $credits, ':user_id' => $userId]);
    }

    public static function canSendEmails(int $userId, int $count = 1): bool {
        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT u.emails_sent_month, p.max_emails_per_month 
            FROM users u
            JOIN plans p ON u.plan_id = p.id
            WHERE u.id = ?
        ");
        $stmt->execute([$userId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$data) return false;

        $maxEmails = (int)($data['max_emails_per_month'] ?? 0);
        $sentEmails = (int)($data['emails_sent_month'] ?? 0);

        if ($maxEmails <= 0) return false;
        return ($sentEmails + $count) <= $maxEmails;
    }

    public static function incrementEmailUsage(int $userId, int $count = 1): void {
        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE users SET emails_sent_month = emails_sent_month + :count WHERE id = :user_id");
        $stmt->execute([
            ':count'   => $count,
            ':user_id' => $userId
        ]);
    }
}
