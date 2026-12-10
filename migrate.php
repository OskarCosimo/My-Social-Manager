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
                // If already encrypted, Crypto::decrypt retrieves the plain text; otherwise falls back to raw value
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

            // Backfill existing feeds with only_new_items enabled so their current watermark is preserved without re-posting archives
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

            // Backfill existing automations with only_new_items enabled so their current watermark is preserved without re-posting archives
            $pdo->exec("
                UPDATE `channel_automations` 
                SET `only_new_after` = COALESCE(`last_checked`, UTC_TIMESTAMP()) 
                WHERE `only_new_items` = 1 AND `only_new_after` IS NULL
            ");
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
