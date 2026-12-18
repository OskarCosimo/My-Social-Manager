<?php
// app/Models/MailingList.php

require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Crypto.php';
require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Language.php';

class MailingList {

    /**
     * Ensure database schema has subscriber language columns on mailing_lists and mailing_list_subscribers
     */
    private static function ensureLanguageColumns(): void {
        static $checked = false;
        if ($checked) return;

        try {
            $db = Database::getInstance();
            $db->exec("ALTER TABLE mailing_lists ADD COLUMN allow_subscriber_language TINYINT(1) NOT NULL DEFAULT 0 AFTER require_confirmation");
        } catch (\Throwable $e) {
            // Column already exists
        }

        try {
            $db = Database::getInstance();
            $db->exec("ALTER TABLE mailing_list_subscribers ADD COLUMN language VARCHAR(10) COLLATE utf8mb4_bin NOT NULL DEFAULT 'en' AFTER email_hash");
        } catch (\Throwable $e) {
            // Column already exists
        }

        $checked = true;
    }

    /**
     * Get all mailing lists for a specific user
     */
    public static function getUserLists(int $userId): array {
        self::ensureLanguageColumns();
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT * FROM mailing_lists WHERE user_id = ? ORDER BY created_at DESC");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get a specific mailing list by ID and owner User ID
     */
    public static function getById(int $listId, int $userId): ?array {
        self::ensureLanguageColumns();
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT * FROM mailing_lists WHERE id = ? AND user_id = ?");
        $stmt->execute([$listId, $userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }

    /**
     * Get a mailing list by its public hash
     */
    public static function getByPublicHash(string $hash): ?array {
        self::ensureLanguageColumns();
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT * FROM mailing_lists WHERE public_hash = ?");
        $stmt->execute([$hash]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }

    /**
     * Create a new mailing list with paid and language options
     */
    public static function create(
        int $userId,
        string $name,
        bool $requireConfirmation = false,
        bool $isPaid = false,
        string $gateway = 'stripe',
        string $type = 'one_time',
        string $period = 'monthly',
        float $price = 0.00,
        string $currency = 'EUR',
        bool $allowSubscriberLanguage = false
    ): bool {
        self::ensureLanguageColumns();
        $db = Database::getInstance();
        $publicHash = bin2hex(random_bytes(16));

        $stmt = $db->prepare("
            INSERT INTO mailing_lists 
            (user_id, name, public_hash, require_confirmation, allow_subscriber_language, is_paid, payment_gateway, payment_type, billing_period, price, currency) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        return $stmt->execute([
            $userId,
            $name,
            $publicHash,
            $requireConfirmation ? 1 : 0,
            $allowSubscriberLanguage ? 1 : 0,
            $isPaid ? 1 : 0,
            $gateway,
            $type,
            $period,
            $price,
            strtoupper($currency)
        ]);
    }

    /**
     * Update an existing mailing list
     */
    public static function update(
        int $listId,
        int $userId,
        string $name,
        bool $requireConfirmation = false,
        bool $isPaid = false,
        string $gateway = 'stripe',
        string $type = 'one_time',
        string $period = 'monthly',
        float $price = 0.00,
        string $currency = 'EUR',
        bool $allowSubscriberLanguage = false
    ): bool {
        self::ensureLanguageColumns();
        $db = Database::getInstance();
        $stmt = $db->prepare("
            UPDATE mailing_lists 
            SET name = ?, 
                require_confirmation = ?, 
                allow_subscriber_language = ?, 
                is_paid = ?, 
                payment_gateway = ?, 
                payment_type = ?, 
                billing_period = ?, 
                price = ?, 
                currency = ? 
            WHERE id = ? AND user_id = ?
        ");
        return $stmt->execute([
            $name,
            $requireConfirmation ? 1 : 0,
            $allowSubscriberLanguage ? 1 : 0,
            $isPaid ? 1 : 0,
            $gateway,
            $type,
            $period,
            $price,
            strtoupper($currency),
            $listId,
            $userId
        ]);
    }

    /**
     * Add subscriber with payment details, preferred language, and encrypted email at rest
     */
    public static function addSubscriber(
        int $listId,
        string $email,
        bool $requireConfirmation = false,
        string $paymentStatus = 'free',
        ?string $subscriptionId = null,
        ?string $expiresAt = null,
        ?string $language = null
    ) {
        self::ensureLanguageColumns();
        $db = Database::getInstance();
        $normalizedEmail = strtolower(trim($email));
        $emailHash = Crypto::hashEmail($normalizedEmail);

        $normalizedLang = null;
        if ($language !== null) {
            $cleaned = strtolower((string)preg_replace('/[^a-zA-Z0-9_-]/', '', trim($language)));
            $normalizedLang = $cleaned !== '' ? substr($cleaned, 0, 10) : 'en';
        }

        $stmt = $db->prepare("SELECT id, is_confirmed, payment_status FROM mailing_list_subscribers WHERE list_id = ? AND email_hash = ?");
        $stmt->execute([$listId, $emailHash]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            if ($normalizedLang !== null) {
                $stmtUpdate = $db->prepare("
                    UPDATE mailing_list_subscribers 
                    SET payment_status = ?, gateway_subscription_id = ?, expires_at = ?, is_confirmed = 1, language = ? 
                    WHERE id = ?
                ");
                $stmtUpdate->execute([$paymentStatus, $subscriptionId, $expiresAt, $normalizedLang, $existing['id']]);
            } else {
                $stmtUpdate = $db->prepare("
                    UPDATE mailing_list_subscribers 
                    SET payment_status = ?, gateway_subscription_id = ?, expires_at = ?, is_confirmed = 1 
                    WHERE id = ?
                ");
                $stmtUpdate->execute([$paymentStatus, $subscriptionId, $expiresAt, $existing['id']]);
            }
            return true;
        }

        $isConfirmed = ($requireConfirmation && $paymentStatus === 'free') ? 0 : 1;
        $token = ($requireConfirmation && $paymentStatus === 'free') ? bin2hex(random_bytes(32)) : null;
        $encryptedEmail = Crypto::encrypt($normalizedEmail);
        $insertLang = $normalizedLang ?? 'en';

        $stmt = $db->prepare("
            INSERT INTO mailing_list_subscribers 
            (list_id, email, email_hash, language, is_confirmed, confirmation_token, payment_status, gateway_subscription_id, expires_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $success = $stmt->execute([$listId, $encryptedEmail, $emailHash, $insertLang, $isConfirmed, $token, $paymentStatus, $subscriptionId, $expiresAt]);

        if ($success && $requireConfirmation && $paymentStatus === 'free') {
            return $token;
        }

        return $success;
    }

    /**
     * Activate paid subscriber after successful webhook notification
     */
    public static function activatePaidSubscriber(int $listId, string $email, string $subscriptionId, ?string $expiresAt): bool {
        $db = Database::getInstance();
        $emailHash = Crypto::hashEmail($email);

        $stmt = $db->prepare("
            UPDATE mailing_list_subscribers 
            SET payment_status = 'paid', is_confirmed = 1, gateway_subscription_id = ?, expires_at = ? 
            WHERE list_id = ? AND email_hash = ?
        ");
        return $stmt->execute([$subscriptionId, $expiresAt, $listId, $emailHash]);
    }

    /**
     * Cancel or expire subscription via webhook
     */
    public static function setSubscriberPaymentStatus(string $subscriptionId, string $status): bool {
        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE mailing_list_subscribers SET payment_status = ? WHERE gateway_subscription_id = ?");
        return $stmt->execute([$status, $subscriptionId]);
    }

    public static function confirmSubscriber(string $token): bool {
        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE mailing_list_subscribers SET is_confirmed = 1, confirmation_token = NULL WHERE confirmation_token = ?");
        $stmt->execute([$token]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Check whether an email address is currently registered in a mailing list
     */
    public static function isSubscribed(int $listId, string $email): bool {
        $db = Database::getInstance();
        $emailHash = Crypto::hashEmail($email);
        $stmt = $db->prepare("SELECT id FROM mailing_list_subscribers WHERE list_id = ? AND email_hash = ? LIMIT 1");
        $stmt->execute([$listId, $emailHash]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Remove a subscriber from a mailing list by email address
     */
    public static function unsubscribeByEmail(int $listId, string $email): bool {
        $db = Database::getInstance();
        $emailHash = Crypto::hashEmail($email);
        $stmt = $db->prepare("DELETE FROM mailing_list_subscribers WHERE list_id = ? AND email_hash = ?");
        $stmt->execute([$listId, $emailHash]);
        return $stmt->rowCount() > 0;
    }

    public static function toggleExclusion(int $subscriberId, int $listId, int $userId): bool {
        $db = Database::getInstance();
        $stmtCheck = $db->prepare("SELECT id FROM mailing_lists WHERE id = ? AND user_id = ?");
        $stmtCheck->execute([$listId, $userId]);
        if (!$stmtCheck->fetch()) {
            return false;
        }

        $stmt = $db->prepare("UPDATE mailing_list_subscribers SET is_excluded = IF(is_excluded = 1, 0, 1) WHERE id = ? AND list_id = ?");
        return $stmt->execute([$subscriberId, $listId]);
    }

    public static function delete(int $listId, int $userId): bool {
        $db = Database::getInstance();
        $stmtSub = $db->prepare("DELETE FROM mailing_list_subscribers WHERE list_id = ?");
        $stmtSub->execute([$listId]);

        $stmtList = $db->prepare("DELETE FROM mailing_lists WHERE id = ? AND user_id = ?");
        return $stmtList->execute([$listId, $userId]);
    }

    public static function deleteSubscriber(int $subscriberId, int $listId, int $userId): bool {
        $db = Database::getInstance();
        $stmtCheck = $db->prepare("SELECT id FROM mailing_lists WHERE id = ? AND user_id = ?");
        $stmtCheck->execute([$listId, $userId]);
        if (!$stmtCheck->fetch()) {
            return false;
        }

        $stmt = $db->prepare("DELETE FROM mailing_list_subscribers WHERE id = ? AND list_id = ?");
        return $stmt->execute([$subscriberId, $listId]);
    }

    /**
     * Get detailed list of subscribers with decrypted email addresses
     */
    public static function getSubscribersDetailed(int $listId, int $userId): array {
        self::ensureLanguageColumns();
        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT mls.* 
            FROM mailing_list_subscribers mls
            JOIN mailing_lists ml ON mls.list_id = ml.id
            WHERE mls.list_id = ? AND ml.user_id = ?
            ORDER BY mls.id DESC
        ");
        $stmt->execute([$listId, $userId]);
        $subscribers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($subscribers as &$sub) {
            if (isset($sub['email'])) {
                $sub['email'] = Crypto::decrypt($sub['email']);
            }
        }
        unset($sub);

        return $subscribers;
    }

    /**
     * Get active non-excluded confirmed subscriber emails for sending campaigns.
     * Checks if payment is valid (free or paid and non-expired) and decrypts emails.
     */
    public static function getActiveSubscribers(int $listId): array {
        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT email FROM mailing_list_subscribers 
            WHERE list_id = ? 
              AND is_confirmed = 1 
              AND is_excluded = 0
              AND (payment_status = 'free' OR (payment_status = 'paid' AND (expires_at IS NULL OR expires_at > NOW())))
        ");
        $stmt->execute([$listId]);
        $encryptedEmails = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return array_map(function ($email) {
            return Crypto::decrypt($email);
        }, $encryptedEmails);
    }

    /**
     * Get active non-excluded confirmed subscribers together with their preferred language.
     */
    public static function getActiveSubscribersWithLanguage(int $listId): array {
        self::ensureLanguageColumns();
        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT email, COALESCE(NULLIF(language, ''), 'en') AS language
            FROM mailing_list_subscribers 
            WHERE list_id = ? 
              AND is_confirmed = 1 
              AND is_excluded = 0
              AND (payment_status = 'free' OR (payment_status = 'paid' AND (expires_at IS NULL OR expires_at > NOW())))
        ");
        $stmt->execute([$listId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $subscribers = [];
        foreach ($rows as $row) {
            $subscribers[] = [
                'email'    => Crypto::decrypt($row['email']),
                'language' => strtolower((string)($row['language'] ?? 'en')) ?: 'en'
            ];
        }

        return $subscribers;
    }

    /**
     * Encode binary/string data using URL-safe Base64 without padding
     */
    private static function base64UrlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Decode URL-safe Base64 data
     */
    private static function base64UrlDecode(string $data): ?string {
        if ($data === '') {
            return null;
        }
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded !== false ? $decoded : null;
    }

    /**
     * Create an encrypted and HMAC-signed stateless token for mailing list unsubscribe links and temporary challenges
     */
    public static function createTempUnsubscribeToken(
        int $listId,
        ?string $email,
        string $purpose = 'unsub_confirm',
        int $ttlSeconds = 600
    ): string {
        $normalizedEmail = $email !== null ? strtolower(trim($email)) : null;
        $payload = json_encode([
            'lid'     => $listId,
            'em'      => $normalizedEmail,
            'exp'     => time() + max(60, $ttlSeconds),
            'nonce'   => bin2hex(random_bytes(8)),
            'purpose' => $purpose
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $encrypted = self::base64UrlEncode(Crypto::encrypt((string)$payload));
        $sig = self::base64UrlEncode(hash_hmac('sha256', $encrypted, Config::HMAC_KEY, true));

        return $encrypted . '.' . $sig;
    }

    /**
     * Verify and decode a signed stateless unsubscribe token
     */
    public static function verifyTempUnsubscribeToken(
        string $token,
        string $expectedPurpose = 'unsub_confirm',
        ?int $expectedListId = null
    ): ?array {
        $parts = explode('.', trim($token));
        if (count($parts) !== 2) {
            return null;
        }

        [$encryptedPart, $sigPart] = $parts;
        if ($encryptedPart === '' || $sigPart === '') {
            return null;
        }

        $expectedSig = self::base64UrlEncode(hash_hmac('sha256', $encryptedPart, Config::HMAC_KEY, true));
        if (!hash_equals($expectedSig, $sigPart)) {
            return null;
        }

        $cipherPayload = self::base64UrlDecode($encryptedPart);
        if ($cipherPayload === null) {
            return null;
        }

        $json = Crypto::decrypt($cipherPayload);
        if (!is_string($json) || $json === '') {
            return null;
        }

        $data = json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }

        if (($data['purpose'] ?? '') !== $expectedPurpose) {
            return null;
        }

        if ((int)($data['exp'] ?? 0) < time()) {
            return null;
        }

        $tokenListId = (int)($data['lid'] ?? 0);
        if ($tokenListId <= 0 || ($expectedListId !== null && $tokenListId !== $expectedListId)) {
            return null;
        }

        return $data;
    }

    /**
     * Create a long-lived encrypted token embedded in outbound campaign email footers
     * so recipients can initiate unsubscription days or weeks after delivery
     */
    public static function createUnsubscribeEmailToken(int $listId, string $email, int $ttlSeconds = 7776000): string {
        return self::createTempUnsubscribeToken($listId, $email, 'ml_unsub_email', $ttlSeconds);
    }

    /**
     * Verify an outbound email footer unsubscribe token and return the subscriber email
     */
    public static function verifyUnsubscribeEmailToken(string $token, int $expectedListId): ?string {
        $data = self::verifyTempUnsubscribeToken($token, 'ml_unsub_email', $expectedListId);
        if (!$data || empty($data['em'])) {
            return null;
        }

        $email = filter_var(trim((string)$data['em']), FILTER_VALIDATE_EMAIL);
        return $email ? strtolower($email) : null;
    }

    /**
     * Mask an email address for safe UI display (e.g. j***@example.com)
     */
    public static function maskEmail(string $email): string {
        $parts = explode('@', trim($email));
        if (count($parts) !== 2) {
            return '***';
        }
        [$local, $domain] = $parts;
        $visible = mb_substr($local, 0, min(2, mb_strlen($local, 'UTF-8')), 'UTF-8');
        return $visible . str_repeat('*', max(3, mb_strlen($local, 'UTF-8') - mb_strlen($visible, 'UTF-8'))) . '@' . $domain;
    }

    /**
     * Append a secure personalized unsubscribe footer to an outbound mailing list email
     */
    public static function appendUnsubscribeFooter(
        string $htmlBody,
        array $list,
        string $recipientEmail,
        string $baseUrl,
        string $langCode = 'en'
    ): string {
        $listId = (int)($list['id'] ?? 0);
        $publicHash = (string)($list['public_hash'] ?? '');
        if ($listId <= 0 || $publicHash === '' || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            return $htmlBody;
        }

        $token = self::createUnsubscribeEmailToken($listId, $recipientEmail);
        $cleanLang = strtolower((string)preg_replace('/[^a-zA-Z0-9_-]/', '', $langCode));
        $unsubscribeUrl = rtrim($baseUrl, '/') . '/unsubscribe/' . rawurlencode($publicHash) . '?t=' . rawurlencode($token);
        if ($cleanLang !== '') {
            $unsubscribeUrl .= '&lang=' . rawurlencode($cleanLang);
        }

        $lang = new Language($cleanLang !== '' ? $cleanLang : 'en');
        $footerPrefix = $lang->get('unsubscribe_email_footer_text');
        if ($footerPrefix === 'unsubscribe_email_footer_text') {
            $footerPrefix = 'If you no longer wish to receive these emails from';
        }
        $linkLabel = $lang->get('unsubscribe_link_label');
        if ($linkLabel === 'unsubscribe_link_label') {
            $linkLabel = 'Unsubscribe';
        }

        $safeListName = htmlspecialchars((string)($list['name'] ?? 'Mailing List'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $safeUrl = htmlspecialchars($unsubscribeUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $footerHtml = "\n<div style='margin-top: 28px; padding-top: 14px; border-top: 1px solid #e5e7eb; font-family: Arial, Helvetica, sans-serif; font-size: 12px; line-height: 1.5; color: #6c757d; text-align: center;'>"
            . htmlspecialchars($footerPrefix, ENT_QUOTES | ENT_HTML5, 'UTF-8') . " <strong>{$safeListName}</strong>, "
            . "<a href='{$safeUrl}' target='_blank' rel='noopener noreferrer' style='color: #0d6efd; text-decoration: underline;'>"
            . htmlspecialchars($linkLabel, ENT_QUOTES | ENT_HTML5, 'UTF-8')
            . "</a>."
            . "</div>";

        if (stripos($htmlBody, '</body>') !== false) {
            return preg_replace('/<\/body>/i', $footerHtml . "\n</body>", $htmlBody, 1);
        }

        return $htmlBody . $footerHtml;
    }
}
