<?php // migrate.php
// Safe incremental database migration script executed during updates

$rootDir = __DIR__;

// Load configuration and database connection
require_once $rootDir . '/app/Core/Config.php';
require_once $rootDir . '/app/Core/Crypto.php';

try {
    $host = Config::DB_HOST;
    $port = defined('Config::DB_PORT') ? Config::DB_PORT : 3306;
    $db   = Config::DB_NAME;
    $user = Config::DB_USER;
    $pass = Config::DB_PASS;
    $charset = 'utf8mb4';

    $dsn = "mysql:host={$host};port={$port};dbname={$db};charset={$charset}";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (\Throwable $e) {
    if (php_sapi_name() === 'cli') {
        fwrite(STDERR, "Migration Error: Unable to connect to database: " . $e->getMessage() . "\n");
        exit(1);
    }
    return;
}

/**
 * Helper: Check if a column exists in a given table
 */
function migration_column_exists(PDO $pdo, string $table, string $column): bool {
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM information_schema.columns 
            WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?
        ");
        $stmt->execute([$table, $column]);
        return (bool)$stmt->fetchColumn();
    } catch (\Throwable $e) {
        return false;
    }
}

/**
 * Helper: Check if an index exists in a given table
 */
function migration_index_exists(PDO $pdo, string $table, string $indexName): bool {
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM information_schema.statistics 
            WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?
        ");
        $stmt->execute([$table, $indexName]);
        return (bool)$stmt->fetchColumn();
    } catch (\Throwable $e) {
        return false;
    }
}

/**
 * Helper: Check if a table exists in the database
 */
function migration_table_exists(PDO $pdo, string $table): bool {
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM information_schema.tables 
            WHERE table_schema = DATABASE() AND table_name = ?
        ");
        $stmt->execute([$table]);
        return (bool)$stmt->fetchColumn();
    } catch (\Throwable $e) {
        return false;
    }
}

/**
 * Helper: Check if a foreign key constraint exists in the database
 */
function migration_fk_exists(PDO $pdo, string $table, string $constraintName): bool {
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM information_schema.table_constraints 
            WHERE table_schema = DATABASE() AND table_name = ? AND constraint_name = ? AND constraint_type = 'FOREIGN KEY'
        ");
        $stmt->execute([$table, $constraintName]);
        return (bool)$stmt->fetchColumn();
    } catch (\Throwable $e) {
        return false;
    }
}

try {
    // =========================================================================
    // INCREMENTAL MIGRATIONS LOGIC
    // =========================================================================

    // v.1.0.0
    // Migration: Encrypt mailing list subscriber emails at rest and add deterministic HMAC blind index
    if (migration_table_exists($pdo, 'mailing_list_subscribers')) {

        // 1. Drop legacy unique key on (list_id, email) FIRST so MySQL allows modifying email to TEXT
        $stmtIdx = $pdo->prepare("
            SELECT COUNT(*) FROM information_schema.statistics 
            WHERE table_schema = DATABASE() 
              AND table_name = 'mailing_list_subscribers' 
              AND index_name = 'unique_subscription' 
              AND column_name = 'email'
        ");
        $stmtIdx->execute();
        $isOldIndex = (bool)$stmtIdx->fetchColumn();

        if ($isOldIndex) {
            $pdo->exec("ALTER TABLE `mailing_list_subscribers` DROP INDEX `unique_subscription`");
        }

        // 2. Add email_hash column and expand email column to TEXT
        if (!migration_column_exists($pdo, 'mailing_list_subscribers', 'email_hash')) {
            $pdo->exec("
                ALTER TABLE `mailing_list_subscribers` 
                MODIFY `email` TEXT COLLATE utf8mb4_bin NOT NULL,
                ADD COLUMN `email_hash` VARCHAR(64) COLLATE utf8mb4_bin DEFAULT NULL AFTER `email`
            ");
        }

        // 3. Encrypt existing plain emails and calculate email_hash for unmigrated rows
        $stmt = $pdo->query("SELECT `id`, `email` FROM `mailing_list_subscribers` WHERE `email_hash` IS NULL OR `email_hash` = ''");
        $unhashedSubscribers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($unhashedSubscribers)) {
            $updateStmt = $pdo->prepare("UPDATE `mailing_list_subscribers` SET `email` = ?, `email_hash` = ? WHERE `id` = ?");
            foreach ($unhashedSubscribers as $sub) {
                $plainEmail = strtolower(trim(Crypto::decrypt($sub['email']) ?? $sub['email']));
                $encryptedEmail = Crypto::encrypt($plainEmail);
                $emailHash = Crypto::hashEmail($plainEmail);

                $updateStmt->execute([$encryptedEmail, $emailHash, $sub['id']]);
            }
        }

        // 4. Create new unique index on (list_id, email_hash)
        if (!migration_index_exists($pdo, 'mailing_list_subscribers', 'unique_subscription')) {
            $pdo->exec("ALTER TABLE `mailing_list_subscribers` ADD UNIQUE KEY `unique_subscription` (`list_id`, `email_hash`)");
        }
    }

    // v.1.0.1
    // Migration: Add keyword/tag filter and YouTube playlist filter support to channel automations
    if (migration_table_exists($pdo, 'channel_automations')) {
        if (!migration_column_exists($pdo, 'channel_automations', 'filter_keywords')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `filter_keywords` VARCHAR(500) DEFAULT NULL AFTER `random_repost_limit`");
        }

        if (!migration_column_exists($pdo, 'channel_automations', 'filter_playlist_id')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `filter_playlist_id` VARCHAR(255) DEFAULT NULL AFTER `filter_keywords`");
        }
    }

    // v.1.0.2
    // Migration: Add AI captioning configuration columns to rss_feeds and channel_automations
    if (migration_table_exists($pdo, 'rss_feeds')) {
        if (!migration_column_exists($pdo, 'rss_feeds', 'ai_enabled')) {
            $pdo->exec("ALTER TABLE `rss_feeds` ADD COLUMN `ai_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `random_repost_limit`");
        }
        if (!migration_column_exists($pdo, 'rss_feeds', 'ai_prompt')) {
            $pdo->exec("ALTER TABLE `rss_feeds` ADD COLUMN `ai_prompt` TEXT COLLATE utf8mb4_bin NULL AFTER `ai_enabled`");
        }
        if (!migration_column_exists($pdo, 'rss_feeds', 'ai_detail_level')) {
            $pdo->exec("ALTER TABLE `rss_feeds` ADD COLUMN `ai_detail_level` VARCHAR(20) COLLATE utf8mb4_bin NOT NULL DEFAULT 'medium' AFTER `ai_prompt`");
        }
        if (!migration_column_exists($pdo, 'rss_feeds', 'ai_max_tokens')) {
            $pdo->exec("ALTER TABLE `rss_feeds` ADD COLUMN `ai_max_tokens` INT NOT NULL DEFAULT 350 AFTER `ai_detail_level`");
        }
        if (!migration_column_exists($pdo, 'rss_feeds', 'ai_max_chars')) {
            $pdo->exec("ALTER TABLE `rss_feeds` ADD COLUMN `ai_max_chars` INT NOT NULL DEFAULT 0 AFTER `ai_max_tokens`");
        }
    }

    if (migration_table_exists($pdo, 'channel_automations')) {
        if (!migration_column_exists($pdo, 'channel_automations', 'ai_enabled')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `ai_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `filter_playlist_id`");
        }
        if (!migration_column_exists($pdo, 'channel_automations', 'ai_prompt')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `ai_prompt` TEXT COLLATE utf8mb4_bin NULL AFTER `ai_enabled`");
        }
        if (!migration_column_exists($pdo, 'channel_automations', 'ai_detail_level')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `ai_detail_level` VARCHAR(20) COLLATE utf8mb4_bin NOT NULL DEFAULT 'medium' AFTER `ai_prompt`");
        }
        if (!migration_column_exists($pdo, 'channel_automations', 'ai_max_tokens')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `ai_max_tokens` INT NOT NULL DEFAULT 350 AFTER `ai_detail_level`");
        }
        if (!migration_column_exists($pdo, 'channel_automations', 'ai_max_chars')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `ai_max_chars` INT NOT NULL DEFAULT 0 AFTER `ai_max_tokens`");
        }
    }

    // v.1.0.3
    // Migration: Decouple only_new_items cutoff timestamp (only_new_after) from cron last_checked timestamp
    if (migration_table_exists($pdo, 'rss_feeds')) {
        if (!migration_column_exists($pdo, 'rss_feeds', 'only_new_after')) {
            $pdo->exec("ALTER TABLE `rss_feeds` ADD COLUMN `only_new_after` DATETIME DEFAULT NULL AFTER `only_new_items`");

            $pdo->exec("
                UPDATE `rss_feeds` 
                SET `only_new_after` = COALESCE(`last_checked`, UTC_TIMESTAMP()) 
                WHERE `only_new_items` = 1 AND `only_new_after` IS NULL
            ");
        }
    }

    // v.1.0.4
    // Migration: Add default_media and per-account platform_settings JSON column on social_accounts
    if (migration_table_exists($pdo, 'social_accounts')) {
        if (!migration_column_exists($pdo, 'social_accounts', 'default_media')) {
            $pdo->exec("ALTER TABLE `social_accounts` ADD COLUMN `default_media` TEXT COLLATE utf8mb4_bin NULL AFTER `platform_user_id`");
        }
        if (!migration_column_exists($pdo, 'social_accounts', 'platform_settings')) {
            $pdo->exec("ALTER TABLE `social_accounts` ADD COLUMN `platform_settings` TEXT COLLATE utf8mb4_bin NULL AFTER `default_media`");
        }
    }

    // v.1.0.5
    // Migration: Decouple only_new_items cutoff timestamp (only_new_after) from cron last_checked timestamp on channel_automations
    if (migration_table_exists($pdo, 'channel_automations')) {
        if (!migration_column_exists($pdo, 'channel_automations', 'only_new_after')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `only_new_after` DATETIME DEFAULT NULL AFTER `only_new_items`");

            $pdo->exec("
                UPDATE `channel_automations` 
                SET `only_new_after` = COALESCE(`last_checked`, UTC_TIMESTAMP()) 
                WHERE `only_new_items` = 1 AND `only_new_after` IS NULL
            ");
        }
    }

    // v.1.0.6
    // Migration: Create payment_transactions table for paying users tracking & receipts, plus missing user/plan columns
    if (migration_table_exists($pdo, 'users') && !migration_column_exists($pdo, 'users', 'extra_ai_credits')) {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `extra_ai_credits` INT NOT NULL DEFAULT 0 AFTER `ai_credits_used`");
    }

    if (migration_table_exists($pdo, 'plans')) {
        if (!migration_column_exists($pdo, 'plans', 'ai_credits_period')) {
            $pdo->exec("ALTER TABLE `plans` ADD COLUMN `ai_credits_period` VARCHAR(20) COLLATE utf8mb4_bin NOT NULL DEFAULT 'monthly' AFTER `ai_credits_month`");
        }
        $pdo->exec("ALTER TABLE `plans` MODIFY COLUMN `billing_cycle` ENUM('monthly','yearly','lifetime') COLLATE utf8mb4_bin DEFAULT 'monthly'");
    }

    if (!migration_table_exists($pdo, 'payment_transactions')) {
        $pdo->exec("
            CREATE TABLE `payment_transactions` (
              `id` int NOT NULL AUTO_INCREMENT,
              `user_id` int NOT NULL,
              `plan_id` int DEFAULT NULL,
              `transaction_type` enum('subscription','ai_credits','manual') COLLATE utf8mb4_bin NOT NULL DEFAULT 'subscription',
              `description` varchar(255) COLLATE utf8mb4_bin NOT NULL,
              `gateway` varchar(50) COLLATE utf8mb4_bin NOT NULL DEFAULT 'stripe',
              `gateway_transaction_id` varchar(255) COLLATE utf8mb4_bin DEFAULT NULL,
              `amount` decimal(10,2) NOT NULL DEFAULT '0.00',
              `currency` varchar(10) COLLATE utf8mb4_bin NOT NULL DEFAULT 'EUR',
              `billing_cycle` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
              `credits_added` int NOT NULL DEFAULT '0',
              `period_start` datetime DEFAULT NULL,
              `period_end` datetime DEFAULT NULL,
              `status` varchar(30) COLLATE utf8mb4_bin NOT NULL DEFAULT 'paid',
              `receipt_number` varchar(64) COLLATE utf8mb4_bin NOT NULL,
              `receipt_sent_to_profile` tinyint(1) NOT NULL DEFAULT '1',
              `receipt_emailed_at` datetime DEFAULT NULL,
              `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `idx_receipt_number` (`receipt_number`),
              KEY `idx_pt_user_id` (`user_id`),
              KEY `idx_pt_gateway_tx` (`gateway_transaction_id`),
              KEY `idx_pt_plan_id` (`plan_id`),
              CONSTRAINT `fk_pt_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_pt_plan` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin
        ");
    }

    // v.1.0.7
    // Migration: Add YouTube content type filter (all, videos, shorts) to channel_automations
    if (migration_table_exists($pdo, 'channel_automations')) {
        if (!migration_column_exists($pdo, 'channel_automations', 'youtube_content_type')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `youtube_content_type` VARCHAR(20) COLLATE utf8mb4_bin NOT NULL DEFAULT 'all' AFTER `filter_playlist_id`");
        }
    }

    // v.1.0.8
    // Migration: Team collaboration, workspace limits, post authorship & approval workflow, and internal team messaging
    if (migration_table_exists($pdo, 'plans')) {
        if (!migration_column_exists($pdo, 'plans', 'max_team_members')) {
            $pdo->exec("ALTER TABLE `plans` ADD COLUMN `max_team_members` INT NOT NULL DEFAULT 0 AFTER `max_mailing_lists`");
        }
    }

    if (migration_table_exists($pdo, 'posts')) {
        if (!migration_column_exists($pdo, 'posts', 'created_by_user_id')) {
            $pdo->exec("ALTER TABLE `posts` ADD COLUMN `created_by_user_id` INT DEFAULT NULL AFTER `user_id`");
        }
        if (!migration_index_exists($pdo, 'posts', 'idx_posts_created_by')) {
            $pdo->exec("ALTER TABLE `posts` ADD KEY `idx_posts_created_by` (`created_by_user_id`)");
        }
        if (!migration_fk_exists($pdo, 'posts', 'fk_posts_created_by')) {
            $pdo->exec("ALTER TABLE `posts` ADD CONSTRAINT `fk_posts_created_by` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL");
        }
        $pdo->exec("ALTER TABLE `posts` MODIFY COLUMN `status` ENUM('draft','pending_approval','scheduled','published','failed') COLLATE utf8mb4_bin DEFAULT 'draft'");
    }

    if (!migration_table_exists($pdo, 'team_members')) {
        $pdo->exec("
            CREATE TABLE `team_members` (
              `id` int NOT NULL AUTO_INCREMENT,
              `owner_user_id` int NOT NULL,
              `member_user_id` int DEFAULT NULL,
              `member_email` text COLLATE utf8mb4_bin NOT NULL,
              `member_email_hash` varchar(64) COLLATE utf8mb4_bin NOT NULL,
              `role` enum('editor','moderator','content_provider') COLLATE utf8mb4_bin NOT NULL DEFAULT 'content_provider',
              `requires_approval` tinyint(1) NOT NULL DEFAULT '1',
              `status` enum('pending','accepted','declined','revoked') COLLATE utf8mb4_bin NOT NULL DEFAULT 'pending',
              `invite_token` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
              `invited_by_user_id` int NOT NULL,
              `accepted_at` datetime DEFAULT NULL,
              `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `idx_team_owner_email_hash` (`owner_user_id`,`member_email_hash`),
              UNIQUE KEY `idx_team_invite_token` (`invite_token`),
              KEY `idx_team_member_user_id` (`member_user_id`),
              KEY `idx_team_status` (`status`),
              CONSTRAINT `fk_team_owner` FOREIGN KEY (`owner_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_team_member` FOREIGN KEY (`member_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_team_inviter` FOREIGN KEY (`invited_by_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin
        ");
    }

    if (!migration_table_exists($pdo, 'team_messages')) {
        $pdo->exec("
            CREATE TABLE `team_messages` (
              `id` int NOT NULL AUTO_INCREMENT,
              `owner_user_id` int NOT NULL,
              `sender_user_id` int NOT NULL,
              `recipient_user_id` int DEFAULT NULL,
              `message` text COLLATE utf8mb4_bin NOT NULL,
              `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_tm_owner` (`owner_user_id`),
              KEY `idx_tm_sender` (`sender_user_id`),
              KEY `idx_tm_recipient` (`recipient_user_id`),
              CONSTRAINT `fk_tm_owner` FOREIGN KEY (`owner_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_tm_sender` FOREIGN KEY (`sender_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_tm_recipient` FOREIGN KEY (`recipient_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin
        ");
    }

    // v.1.0.9
    // Migration: Add optional hidden tags column on posts for platforms supporting dedicated tag fields
    if (migration_table_exists($pdo, 'posts')) {
        if (!migration_column_exists($pdo, 'posts', 'tags')) {
            $pdo->exec("ALTER TABLE `posts` ADD COLUMN `tags` TEXT COLLATE utf8mb4_bin DEFAULT NULL AFTER `source_link`");
        }
    }

    // v.1.1.0
    // Migration: Add optional title column on posts for media/article platforms
    if (migration_table_exists($pdo, 'posts')) {
        if (!migration_column_exists($pdo, 'posts', 'title')) {
            $pdo->exec("ALTER TABLE `posts` ADD COLUMN `title` VARCHAR(255) COLLATE utf8mb4_bin DEFAULT NULL AFTER `tags`");
        }
    }

    // v.1.1.1
    // Migration: Add YouTube video duration filters and Facebook/Instagram hashtags/media filters to channel_automations
    if (migration_table_exists($pdo, 'channel_automations')) {
        if (!migration_column_exists($pdo, 'channel_automations', 'yt_duration_preset')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `yt_duration_preset` VARCHAR(30) COLLATE utf8mb4_bin NOT NULL DEFAULT 'any' AFTER `youtube_content_type`");
        }
        if (!migration_column_exists($pdo, 'channel_automations', 'yt_min_minutes')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `yt_min_minutes` INT NOT NULL DEFAULT 0 AFTER `yt_duration_preset`");
        }
        if (!migration_column_exists($pdo, 'channel_automations', 'yt_max_minutes')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `yt_max_minutes` INT NOT NULL DEFAULT 0 AFTER `yt_min_minutes`");
        }
        if (!migration_column_exists($pdo, 'channel_automations', 'social_media_filter')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `social_media_filter` VARCHAR(30) COLLATE utf8mb4_bin NOT NULL DEFAULT 'all' AFTER `yt_max_minutes`");
        }
        if (!migration_column_exists($pdo, 'channel_automations', 'filter_hashtags')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `filter_hashtags` VARCHAR(500) COLLATE utf8mb4_bin DEFAULT NULL AFTER `social_media_filter`");
        }
        if (!migration_column_exists($pdo, 'channel_automations', 'filter_match_mode')) {
            $pdo->exec("ALTER TABLE `channel_automations` ADD COLUMN `filter_match_mode` VARCHAR(10) COLLATE utf8mb4_bin NOT NULL DEFAULT 'any' AFTER `filter_hashtags`");
        }
    }

    // v.1.1.2
    // Migration: Add per-list subscriber language selection toggle and subscriber preferred language
    if (migration_table_exists($pdo, 'mailing_lists')) {
        if (!migration_column_exists($pdo, 'mailing_lists', 'allow_subscriber_language')) {
            $pdo->exec("ALTER TABLE `mailing_lists` ADD COLUMN `allow_subscriber_language` TINYINT(1) NOT NULL DEFAULT 0 AFTER `require_confirmation`");
        }
    }

    if (migration_table_exists($pdo, 'mailing_list_subscribers')) {
        if (!migration_column_exists($pdo, 'mailing_list_subscribers', 'language')) {
            $pdo->exec("ALTER TABLE `mailing_list_subscribers` ADD COLUMN `language` VARCHAR(10) COLLATE utf8mb4_bin NOT NULL DEFAULT 'en' AFTER `email_hash`");
        }
    }

    if (php_sapi_name() === 'cli') {
        echo "Database migrations executed successfully.\n";
    }
} catch (\Throwable $e) {
    error_log("Database Migration Failed: " . $e->getMessage());
    if (php_sapi_name() === 'cli') {
        fwrite(STDERR, "Migration failed: " . $e->getMessage() . "\n");
        exit(1);
    }
}
