<?php
// app/Models/PaymentTransaction.php

require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Crypto.php';

class PaymentTransaction {

    /**
     * Ensure payment_transactions table exists on older installations
     */
    public static function ensureTable(): void {
        static $checked = false;
        if ($checked) {
            return;
        }

        try {
            $db = Database::getInstance();
            $db->exec("
                CREATE TABLE IF NOT EXISTS `payment_transactions` (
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
        } catch (Exception $e) {
            error_log("PaymentTransaction::ensureTable error: " . $e->getMessage());
        }

        $checked = true;
    }

    /**
     * Check if a gateway transaction ID has already been recorded (idempotency guard)
     */
    public static function existsByGatewayTxId(?string $gatewayTxId): bool {
        if (empty($gatewayTxId)) {
            return false;
        }
        self::ensureTable();
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT id FROM payment_transactions WHERE gateway_transaction_id = ? LIMIT 1");
        $stmt->execute([$gatewayTxId]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Generate a unique receipt number
     */
    public static function generateReceiptNumber(): string {
        return 'RCP-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /**
     * Record a new payment transaction
     */
    public static function record(array $data): int|false {
        self::ensureTable();
        $db = Database::getInstance();

        $gatewayTxId = !empty($data['gateway_transaction_id']) ? trim((string)$data['gateway_transaction_id']) : null;
        if ($gatewayTxId !== null && self::existsByGatewayTxId($gatewayTxId)) {
            return false;
        }

        $receiptNumber = !empty($data['receipt_number'])
            ? trim((string)$data['receipt_number'])
            : self::generateReceiptNumber();

        $stmt = $db->prepare("
            INSERT INTO payment_transactions (
                user_id, plan_id, transaction_type, description, gateway,
                gateway_transaction_id, amount, currency, billing_cycle, credits_added,
                period_start, period_end, status, receipt_number, receipt_sent_to_profile
            ) VALUES (
                :user_id, :plan_id, :transaction_type, :description, :gateway,
                :gateway_transaction_id, :amount, :currency, :billing_cycle, :credits_added,
                :period_start, :period_end, :status, :receipt_number, :receipt_sent_to_profile
            )
        ");

        $ok = $stmt->execute([
            ':user_id'                 => (int)$data['user_id'],
            ':plan_id'                 => !empty($data['plan_id']) ? (int)$data['plan_id'] : null,
            ':transaction_type'        => $data['transaction_type'] ?? 'subscription',
            ':description'             => trim((string)($data['description'] ?? 'Payment')),
            ':gateway'                 => strtolower(trim((string)($data['gateway'] ?? 'stripe'))),
            ':gateway_transaction_id'  => $gatewayTxId,
            ':amount'                  => (float)($data['amount'] ?? 0.00),
            ':currency'                => strtoupper(trim((string)($data['currency'] ?? 'EUR'))),
            ':billing_cycle'           => $data['billing_cycle'] ?? null,
            ':credits_added'           => (int)($data['credits_added'] ?? 0),
            ':period_start'            => $data['period_start'] ?? null,
            ':period_end'              => $data['period_end'] ?? null,
            ':status'                  => $data['status'] ?? 'paid',
            ':receipt_number'          => $receiptNumber,
            ':receipt_sent_to_profile' => isset($data['receipt_sent_to_profile']) ? (int)$data['receipt_sent_to_profile'] : 1
        ]);

        return $ok ? (int)$db->lastInsertId() : false;
    }

    /**
     * Retrieve a single transaction with user and plan info
     */
    public static function findById(int $id): ?array {
        self::ensureTable();
        $db = Database::getInstance();

        $stmt = $db->prepare("
            SELECT pt.*, u.email AS user_email, u.timezone AS user_timezone,
                   p.name AS plan_name, p.plan_code
            FROM payment_transactions pt
            JOIN users u ON pt.user_id = u.id
            LEFT JOIN plans p ON pt.plan_id = p.id
            WHERE pt.id = ?
            LIMIT 1
        ");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        if (isset($row['user_email'])) {
            $row['user_email'] = Crypto::decrypt($row['user_email']);
        }

        return $row;
    }

    /**
     * Retrieve all transactions with user and plan details
     */
    public static function getAllWithDetails(int $limit = 300): array {
        self::ensureTable();
        $db = Database::getInstance();

        $stmt = $db->prepare("
            SELECT pt.*, u.email AS user_email, p.name AS plan_name
            FROM payment_transactions pt
            JOIN users u ON pt.user_id = u.id
            LEFT JOIN plans p ON pt.plan_id = p.id
            ORDER BY pt.created_at DESC, pt.id DESC
            LIMIT :limit_rows
        ");
        $stmt->bindValue(':limit_rows', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            if (isset($row['user_email'])) {
                $row['user_email'] = Crypto::decrypt($row['user_email']);
            }
        }

        return $rows;
    }

    /**
     * Retrieve transactions belonging to a specific user
     */
    public static function getByUserId(int $userId, bool $onlyProfileVisible = false): array {
        self::ensureTable();
        $db = Database::getInstance();

        $sql = "
            SELECT pt.*, p.name AS plan_name
            FROM payment_transactions pt
            LEFT JOIN plans p ON pt.plan_id = p.id
            WHERE pt.user_id = :user_id
        ";
        if ($onlyProfileVisible) {
            $sql .= " AND pt.receipt_sent_to_profile = 1";
        }
        $sql .= " ORDER BY pt.created_at DESC, pt.id DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Toggle or set whether a receipt is visible in the user's profile
     */
    public static function setProfileVisibility(int $id, bool $visible): bool {
        self::ensureTable();
        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE payment_transactions SET receipt_sent_to_profile = ? WHERE id = ?");
        return $stmt->execute([$visible ? 1 : 0, $id]);
    }

    /**
     * Update receipt emailed timestamp
     */
    public static function markEmailed(int $id): bool {
        self::ensureTable();
        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE payment_transactions SET receipt_emailed_at = NOW() WHERE id = ?");
        return $stmt->execute([$id]);
    }

    /**
     * Check whether at least one paid plan exists in the plans table
     */
    public static function hasPaidPlans(): bool {
        $db = Database::getInstance();
        $stmt = $db->query("SELECT COUNT(*) FROM plans WHERE price > 0");
        return ((int)$stmt->fetchColumn()) > 0;
    }

    /**
     * Retrieve paying users (active paid plans, premium status, or past paid transactions)
     * along with full quota usage, remaining limits, expiration, and latest payment details
     */
    public static function getPayingUsersSummary(?int $planFilterId = null): array {
        self::ensureTable();
        $db = Database::getInstance();

        $whereExtra = '';
        $params = [];
        if ($planFilterId !== null && $planFilterId > 0) {
            $whereExtra = " AND u.plan_id = :plan_filter_id";
            $params[':plan_filter_id'] = $planFilterId;
        }

        $sql = "
            SELECT 
                u.id, u.email, u.role, u.status, u.is_premium, u.created_at AS user_created_at,
                u.plan_id, u.stripe_customer_id, u.stripe_subscription_id,
                u.current_period_end, u.premium_expires_at,
                u.posts_used, u.rss_posts_used, u.channel_posts_used,
                u.ai_credits_used, u.extra_ai_credits, u.emails_sent_month,
                p.name AS plan_name, p.plan_code, p.price AS plan_price, p.billing_cycle,
                p.max_accounts, p.max_posts, p.post_period,
                p.max_rss_feeds, p.max_rss_posts,
                p.max_channel_automations, p.max_channel_posts,
                p.ai_credits_month, p.max_mailing_lists, p.max_subscribers_per_list,
                p.max_emails_per_month, p.max_storage_size, p.max_upload_size,
                (SELECT COUNT(*) FROM social_accounts sa WHERE sa.user_id = u.id) AS current_accounts,
                (SELECT COUNT(*) FROM rss_feeds rf WHERE rf.user_id = u.id) AS current_rss_feeds,
                (SELECT COUNT(*) FROM channel_automations ca WHERE ca.user_id = u.id) AS current_channel_automations,
                (SELECT COUNT(*) FROM mailing_lists ml WHERE ml.user_id = u.id) AS current_mailing_lists,
                (SELECT COALESCE(SUM(pt.amount), 0) FROM payment_transactions pt WHERE pt.user_id = u.id AND pt.status = 'paid') AS total_paid,
                (SELECT COUNT(*) FROM payment_transactions pt WHERE pt.user_id = u.id) AS transactions_count,
                (SELECT pt.id FROM payment_transactions pt WHERE pt.user_id = u.id ORDER BY pt.created_at DESC, pt.id DESC LIMIT 1) AS last_tx_id,
                (SELECT pt.gateway FROM payment_transactions pt WHERE pt.user_id = u.id ORDER BY pt.created_at DESC, pt.id DESC LIMIT 1) AS last_gateway,
                (SELECT pt.amount FROM payment_transactions pt WHERE pt.user_id = u.id ORDER BY pt.created_at DESC, pt.id DESC LIMIT 1) AS last_amount,
                (SELECT pt.currency FROM payment_transactions pt WHERE pt.user_id = u.id ORDER BY pt.created_at DESC, pt.id DESC LIMIT 1) AS last_currency,
                (SELECT pt.created_at FROM payment_transactions pt WHERE pt.user_id = u.id ORDER BY pt.created_at DESC, pt.id DESC LIMIT 1) AS last_payment_at,
                (SELECT pt.receipt_number FROM payment_transactions pt WHERE pt.user_id = u.id ORDER BY pt.created_at DESC, pt.id DESC LIMIT 1) AS last_receipt_number,
                (SELECT pt.transaction_type FROM payment_transactions pt WHERE pt.user_id = u.id ORDER BY pt.created_at DESC, pt.id DESC LIMIT 1) AS last_tx_type,
                (SELECT ss.setting_value FROM system_settings ss WHERE ss.setting_key = CONCAT('pending_downgrade_user_', u.id) LIMIT 1) AS pending_downgrade_plan_id
            FROM users u
            JOIN plans p ON u.plan_id = p.id
            WHERE (
                p.price > 0
                OR u.is_premium = 1
                OR u.stripe_subscription_id IS NOT NULL
                OR EXISTS (SELECT 1 FROM payment_transactions pt2 WHERE pt2.user_id = u.id)
            )
            {$whereExtra}
            ORDER BY p.price DESC, u.current_period_end DESC, u.id DESC
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            if (isset($row['email'])) {
                $row['email'] = Crypto::decrypt($row['email']);
            }

            // Determine inferred gateway when no transaction row exists yet (legacy upgrades)
            if (empty($row['last_gateway'])) {
                if (!empty($row['stripe_subscription_id']) || !empty($row['stripe_customer_id'])) {
                    $row['last_gateway'] = 'stripe';
                } elseif ((float)$row['plan_price'] > 0) {
                    $row['last_gateway'] = 'manual';
                } else {
                    $row['last_gateway'] = '-';
                }
            }
        }

        return $rows;
    }

    /**
     * Retrieve users matching a broadcast audience (all paid plans, all payers, or a specific plan)
     */
    public static function getUsersForTargetedContact(string $scope, ?int $planId = null): array {
        self::ensureTable();
        $db = Database::getInstance();

        $params = [];
        if ($scope === 'specific_plan' && $planId !== null && $planId > 0) {
            $sql = "
                SELECT u.id, u.email, p.name AS plan_name
                FROM users u
                JOIN plans p ON u.plan_id = p.id
                WHERE u.status = 'active' AND u.plan_id = :plan_id
            ";
            $params[':plan_id'] = $planId;
        } elseif ($scope === 'all_payers') {
            $sql = "
                SELECT u.id, u.email, p.name AS plan_name
                FROM users u
                JOIN plans p ON u.plan_id = p.id
                WHERE u.status = 'active' AND (
                    p.price > 0
                    OR u.is_premium = 1
                    OR EXISTS (SELECT 1 FROM payment_transactions pt WHERE pt.user_id = u.id AND pt.status = 'paid')
                )
            ";
        } else {
            // Default: all users currently on an active paid plan
            $sql = "
                SELECT u.id, u.email, p.name AS plan_name
                FROM users u
                JOIN plans p ON u.plan_id = p.id
                WHERE u.status = 'active' AND (p.price > 0 OR u.is_premium = 1)
            ";
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            if (isset($row['email'])) {
                $row['email'] = Crypto::decrypt($row['email']);
            }
        }

        return $rows;
    }

    /**
     * Build clean HTML email body for a payment receipt
     */
    public static function buildReceiptEmailHtml(array $tx, string $appName = 'My Social Manager'): string {
        $receiptNumber = htmlspecialchars($tx['receipt_number'] ?? '');
        $userEmail = htmlspecialchars($tx['user_email'] ?? '');
        $description = htmlspecialchars($tx['description'] ?? 'Payment');
        $gateway = strtoupper(htmlspecialchars($tx['gateway'] ?? 'STRIPE'));
        $gatewayTxId = htmlspecialchars($tx['gateway_transaction_id'] ?? '-');
        $amount = number_format((float)($tx['amount'] ?? 0), 2);
        $currency = htmlspecialchars($tx['currency'] ?? 'EUR');
        $paidAt = !empty($tx['created_at']) ? date('M d, Y H:i', strtotime($tx['created_at'])) : date('M d, Y H:i');
        $cycle = !empty($tx['billing_cycle']) ? ucfirst(htmlspecialchars($tx['billing_cycle'])) : 'One-Time';
        $periodEnd = !empty($tx['period_end']) ? date('M d, Y', strtotime($tx['period_end'])) : null;
        $creditsAdded = (int)($tx['credits_added'] ?? 0);

        $periodRow = $periodEnd
            ? "<tr><td style='padding:8px 0;color:#6c757d;border-bottom:1px solid #e9ecef;'>Valid Until</td><td style='padding:8px 0;text-align:right;font-weight:bold;border-bottom:1px solid #e9ecef;'>{$periodEnd}</td></tr>"
            : '';

        $creditsRow = $creditsAdded > 0
            ? "<tr><td style='padding:8px 0;color:#6c757d;border-bottom:1px solid #e9ecef;'>AI Credits Added</td><td style='padding:8px 0;text-align:right;font-weight:bold;border-bottom:1px solid #e9ecef;'>+{$creditsAdded}</td></tr>"
            : '';

        return "
        <div style='font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8f9fa;border-radius:8px;'>
            <div style='background:#ffffff;padding:24px;border-radius:8px;border:1px solid #dee2e6;'>
                <h2 style='margin:0 0 4px 0;color:#0d6efd;'>" . htmlspecialchars($appName) . "</h2>
                <p style='margin:0 0 20px 0;color:#6c757d;font-size:14px;'>Payment Receipt (Non-Fiscal Confirmation)</p>

                <div style='background:#f1f5f9;padding:12px 16px;border-radius:6px;margin-bottom:20px;'>
                    <div style='font-size:12px;color:#6c757d;'>Receipt Number</div>
                    <div style='font-size:18px;font-weight:bold;color:#212529;'>{$receiptNumber}</div>
                </div>

                <table style='width:100%;border-collapse:collapse;font-size:14px;'>
                    <tr>
                        <td style='padding:8px 0;color:#6c757d;border-bottom:1px solid #e9ecef;'>Customer</td>
                        <td style='padding:8px 0;text-align:right;font-weight:bold;border-bottom:1px solid #e9ecef;'>{$userEmail}</td>
                    </tr>
                    <tr>
                        <td style='padding:8px 0;color:#6c757d;border-bottom:1px solid #e9ecef;'>Date</td>
                        <td style='padding:8px 0;text-align:right;border-bottom:1px solid #e9ecef;'>{$paidAt}</td>
                    </tr>
                    <tr>
                        <td style='padding:8px 0;color:#6c757d;border-bottom:1px solid #e9ecef;'>Description</td>
                        <td style='padding:8px 0;text-align:right;font-weight:bold;border-bottom:1px solid #e9ecef;'>{$description}</td>
                    </tr>
                    <tr>
                        <td style='padding:8px 0;color:#6c757d;border-bottom:1px solid #e9ecef;'>Billing Type</td>
                        <td style='padding:8px 0;text-align:right;border-bottom:1px solid #e9ecef;'>{$cycle}</td>
                    </tr>
                    {$periodRow}
                    {$creditsRow}
                    <tr>
                        <td style='padding:8px 0;color:#6c757d;border-bottom:1px solid #e9ecef;'>Payment Gateway</td>
                        <td style='padding:8px 0;text-align:right;border-bottom:1px solid #e9ecef;'>{$gateway}</td>
                    </tr>
                    <tr>
                        <td style='padding:8px 0;color:#6c757d;border-bottom:1px solid #e9ecef;'>Reference ID</td>
                        <td style='padding:8px 0;text-align:right;font-family:monospace;font-size:12px;border-bottom:1px solid #e9ecef;'>{$gatewayTxId}</td>
                    </tr>
                    <tr>
                        <td style='padding:14px 0 4px 0;font-size:16px;font-weight:bold;color:#212529;'>Total Paid</td>
                        <td style='padding:14px 0 4px 0;text-align:right;font-size:18px;font-weight:bold;color:#198754;'>{$currency} {$amount}</td>
                    </tr>
                </table>

                <p style='margin-top:24px;font-size:12px;color:#6c757d;'>
                    You can also view and print this receipt anytime from your Settings page inside your account.
                </p>
            </div>
        </div>";
    }
}
