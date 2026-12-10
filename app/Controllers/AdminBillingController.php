<?php
// app/Controllers/AdminBillingController.php

require_once __DIR__ . '/../Models/SystemSetting.php';
require_once __DIR__ . '/../Models/Plan.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/PaymentTransaction.php';
require_once __DIR__ . '/../Core/Mailer.php';

class AdminBillingController {

    /**
     * Enforce admin authorization
     */
    private function requireAdmin(): void {
        if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
            header('Location: /dashboard');
            exit;
        }
    }

    public function index(): void {
        if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
            header('Location: /dashboard');
            exit;
        }

        $stripePublicKey = SystemSetting::get('stripe_public_key');
        $stripeSecretKey = SystemSetting::get('stripe_secret_key');
        $stripeWebhookSecret = SystemSetting::get('stripe_webhook_secret');
        $isMailConfigured = !empty(SystemSetting::get('smtp_sender'));

        $plans = Plan::getAll();
        $planNamesMap = [];
        $paidPlans = [];
        foreach ($plans as $p) {
            $planNamesMap[(int)$p['id']] = $p['name'];
            if ((float)($p['price'] ?? 0) > 0) {
                $paidPlans[] = $p;
            }
        }

        $hasPaidPlans = !empty($paidPlans);
        $planFilterId = isset($_GET['plan_filter']) && (int)$_GET['plan_filter'] > 0
            ? (int)$_GET['plan_filter']
            : null;

        // Fetch paying users with usage limits and transaction history
        $payingUsers = PaymentTransaction::getPayingUsersSummary($planFilterId);
        $transactions = PaymentTransaction::getAllWithDetails(300);

        // Compute quick summary metrics
        $totalPayingUsers = count($payingUsers);
        $activeSubscriptionsCount = 0;
        $totalRevenue = 0.00;
        foreach ($payingUsers as $pu) {
            if ((float)($pu['plan_price'] ?? 0) > 0 || (int)($pu['is_premium'] ?? 0) === 1) {
                $activeSubscriptionsCount++;
            }
        }
        foreach ($transactions as $tx) {
            if (($tx['status'] ?? '') === 'paid') {
                $totalRevenue += (float)($tx['amount'] ?? 0);
            }
        }

        // Get saved AI credit top-up packages
        $rawPacks = SystemSetting::get('ai_credit_packs');
        $aiPacks = !empty($rawPacks) ? json_decode($rawPacks, true) : [
            ['credits' => 100,  'price' => 5.00],
            ['credits' => 500,  'price' => 20.00],
            ['credits' => 1000, 'price' => 35.00]
        ];

        require_once __DIR__ . '/../Views/admin/billing.php';
    }

    public function saveStripeSettings(): void {
        if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            die("Unauthorized");
        }

        SystemSetting::set('stripe_public_key', trim($_POST['stripe_public_key'] ?? ''));
        SystemSetting::set('stripe_secret_key', trim($_POST['stripe_secret_key'] ?? ''));
        SystemSetting::set('stripe_webhook_secret', trim($_POST['stripe_webhook_secret'] ?? ''));

        $_SESSION['success'] = "Stripe settings saved successfully.";
        header('Location: /admin/billing');
        exit;
    }

    /**
     * Save AI credit packs available for purchase
     */
    public function saveAiCreditPacks(): void {
        if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            die("Unauthorized");
        }

        $credits = $_POST['pack_credits'] ?? [];
        $prices = $_POST['pack_prices'] ?? [];
        $packs = [];

        foreach ($credits as $idx => $creditVal) {
            $creditAmount = (int)$creditVal;
            $priceAmount = (float)($prices[$idx] ?? 0);

            if ($creditAmount > 0 && $priceAmount > 0) {
                $packs[] = [
                    'credits' => $creditAmount,
                    'price'   => round($priceAmount, 2)
                ];
            }
        }

        SystemSetting::set('ai_credit_packs', json_encode($packs));

        $_SESSION['success'] = "AI Credit packages updated successfully.";
        header('Location: /admin/billing');
        exit;
    }

    public function createPlan(): void {
        if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            die("Unauthorized");
        }

        $stripePriceId = trim($_POST['stripe_price_id'] ?? ($_POST['new_stripe_price_id'] ?? ''));
        $planCode = strtolower(trim($_POST['plan_code'] ?? ''));

        Plan::create([
            'name'                     => trim($_POST['name'] ?? ($_POST['new_name'] ?? 'New Plan')),
            'plan_code'                => !empty($planCode) ? $planCode : null,
            'stripe_price_id'          => !empty($stripePriceId) ? $stripePriceId : null,
            'price'                    => (float)($_POST['price'] ?? ($_POST['new_price'] ?? 0)),
            'billing_cycle'            => trim($_POST['billing_cycle'] ?? ($_POST['new_billing_cycle'] ?? 'monthly')),
            'max_accounts'             => (int)($_POST['max_accounts'] ?? ($_POST['new_max_accounts'] ?? 1)),
            'max_posts'                => (int)($_POST['max_posts'] ?? ($_POST['new_max_posts'] ?? 10)),
            'post_period'              => trim($_POST['post_period'] ?? ($_POST['new_post_period'] ?? 'monthly')),
            'max_rss_feeds'            => (int)($_POST['max_rss_feeds'] ?? ($_POST['new_max_rss_feeds'] ?? 5)),
            'max_rss_posts'            => (int)($_POST['max_rss_posts'] ?? ($_POST['new_max_rss_posts'] ?? 50)),
            'max_channel_automations'  => (int)($_POST['max_channel_automations'] ?? ($_POST['new_max_channel_automations'] ?? 5)),
            'max_channel_posts'        => (int)($_POST['max_channel_posts'] ?? ($_POST['new_max_channel_posts'] ?? 50)),
            'ai_credits_month'         => (int)($_POST['ai_credits_month'] ?? ($_POST['new_ai_credits_month'] ?? 0)),
            'ai_credits_period'        => trim($_POST['ai_credits_period'] ?? 'monthly'),
            'ai_max_campaign_posts'    => (int)($_POST['ai_max_campaign_posts'] ?? ($_POST['new_ai_max_campaign_posts'] ?? 10)),
            'ai_max_daily_posts'       => (int)($_POST['ai_max_daily_posts'] ?? ($_POST['new_ai_max_daily_posts'] ?? 2)),
            'max_storage_size'         => trim($_POST['max_storage_size'] ?? ($_POST['new_max_storage_size'] ?? '1GB')),
            'max_upload_size'          => trim($_POST['max_upload_size'] ?? ($_POST['new_max_upload_size'] ?? '50MB')),
            'max_mailing_lists'        => (int)($_POST['max_mailing_lists'] ?? ($_POST['new_max_mailing_lists'] ?? 0)),
            'max_subscribers_per_list' => (int)($_POST['max_subscribers_per_list'] ?? ($_POST['new_max_subscribers_per_list'] ?? 0)),
            'max_emails_per_month'     => (int)($_POST['max_emails_per_month'] ?? ($_POST['new_max_emails_per_month'] ?? 0)),
            'max_team_members'         => max(0, (int)($_POST['max_team_members'] ?? 0)),
            'is_default'               => isset($_POST['is_default']) ? 1 : 0,
            'is_hidden'                => isset($_POST['is_hidden']) ? 1 : 0
        ]);

        $_SESSION['success'] = "Plan created successfully.";
        header('Location: /admin/billing');
        exit;
    }

    public function updatePlan(): void {
        if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            die("Unauthorized");
        }

        $planId = (int)($_POST['id'] ?? ($_POST['plan_id'] ?? 0));

        if (!$planId) {
            $_SESSION['error'] = "Invalid plan ID.";
            header('Location: /admin/billing');
            exit;
        }

        $stripePriceId = trim($_POST['stripe_price_id'] ?? '');
        $planCode = strtolower(trim($_POST['plan_code'] ?? ''));

        Plan::update($planId, [
            'name'                     => trim($_POST['name'] ?? ''),
            'plan_code'                => !empty($planCode) ? $planCode : null,
            'stripe_price_id'          => !empty($stripePriceId) ? $stripePriceId : null,
            'price'                    => (float)($_POST['price'] ?? 0),
            'billing_cycle'            => trim($_POST['billing_cycle'] ?? 'monthly'),
            'max_accounts'             => (int)($_POST['max_accounts'] ?? 1),
            'max_posts'                => (int)($_POST['max_posts'] ?? 10),
            'post_period'              => trim($_POST['post_period'] ?? 'monthly'),
            'max_rss_feeds'            => (int)($_POST['max_rss_feeds'] ?? 5),
            'max_rss_posts'            => (int)($_POST['max_rss_posts'] ?? 50),
            'max_channel_automations'  => (int)($_POST['max_channel_automations'] ?? 5),
            'max_channel_posts'        => (int)($_POST['max_channel_posts'] ?? 50),
            'ai_credits_month'         => (int)($_POST['ai_credits_month'] ?? 0),
            'ai_credits_period'        => trim($_POST['ai_credits_period'] ?? 'monthly'),
            'ai_max_campaign_posts'    => (int)($_POST['ai_max_campaign_posts'] ?? 10),
            'ai_max_daily_posts'       => (int)($_POST['ai_max_daily_posts'] ?? 2),
            'max_storage_size'         => trim($_POST['max_storage_size'] ?? '1GB'),
            'max_upload_size'          => trim($_POST['max_upload_size'] ?? '50MB'),
            'max_mailing_lists'        => (int)($_POST['max_mailing_lists'] ?? 0),
            'max_subscribers_per_list' => (int)($_POST['max_subscribers_per_list'] ?? 0),
            'max_emails_per_month'     => (int)($_POST['max_emails_per_month'] ?? 0),
            'max_team_members'         => max(0, (int)($_POST['max_team_members'] ?? 0)),
            'is_default'               => isset($_POST['is_default']) ? 1 : 0,
            'is_hidden'                => isset($_POST['is_hidden']) ? 1 : 0
        ]);

        $_SESSION['success'] = "Plan updated successfully.";
        header('Location: /admin/billing');
        exit;
    }

    public function updatePlans(): void {
        $this->updatePlan();
    }

    public function deletePlan(): void {
        if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            die("Unauthorized");
        }

        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

        if ($id > 0) {
            if (Plan::delete($id)) {
                $_SESSION['success'] = "Plan deleted successfully.";
            } else {
                $_SESSION['error'] = "Failed to delete plan.";
            }
        } else {
            $_SESSION['error'] = "Invalid plan ID.";
        }

        header('Location: /admin/billing');
        exit;
    }

    /**
     * Create a manual receipt/transaction for a user and optionally send it to their profile & email
     */
    public function createManualReceipt(): void {
        $this->requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/billing#paying-users');
            exit;
        }

        $userId = (int)($_POST['user_id'] ?? 0);
        $user = User::findById($userId);

        if (!$user) {
            $_SESSION['error'] = "User not found.";
            header('Location: /admin/billing#paying-users');
            exit;
        }

        $planId = !empty($_POST['plan_id']) ? (int)$_POST['plan_id'] : (int)($user['plan_id'] ?? 1);
        $plan = null;
        foreach (Plan::getAll() as $p) {
            if ((int)$p['id'] === $planId) {
                $plan = $p;
                break;
            }
        }

        $txType = $_POST['transaction_type'] ?? 'subscription';
        if (!in_array($txType, ['subscription', 'ai_credits', 'manual'], true)) {
            $txType = 'manual';
        }

        $gateway = strtolower(trim((string)($_POST['gateway'] ?? 'admin')));
        $amount = (float)($_POST['amount'] ?? ($plan['price'] ?? 0.00));
        $description = trim((string)($_POST['description'] ?? ''));
        if ($description === '') {
            $description = $plan ? ($plan['name'] . ' (' . ucfirst($plan['billing_cycle'] ?? 'monthly') . ')') : 'Manual Payment Receipt';
        }

        $sendToProfile = isset($_POST['send_to_profile']) ? 1 : 0;
        $sendEmail = isset($_POST['send_email']) && $_POST['send_email'] === '1';

        $periodStart = date('Y-m-d H:i:s');
        $periodEnd = !empty($user['current_period_end']) ? $user['current_period_end'] : null;

        $txId = PaymentTransaction::record([
            'user_id'                 => $userId,
            'plan_id'                 => $planId ?: null,
            'transaction_type'        => $txType,
            'description'             => $description,
            'gateway'                 => $gateway,
            'gateway_transaction_id'  => trim((string)($_POST['gateway_transaction_id'] ?? '')) ?: ('ADM-' . strtoupper(bin2hex(random_bytes(4)))),
            'amount'                  => $amount,
            'currency'                => 'EUR',
            'billing_cycle'           => $plan['billing_cycle'] ?? 'one-time',
            'period_start'            => $periodStart,
            'period_end'              => $periodEnd,
            'status'                  => 'paid',
            'receipt_sent_to_profile' => $sendToProfile
        ]);

        if (!$txId) {
            $_SESSION['error'] = "Failed to generate payment receipt.";
            header('Location: /admin/billing#paying-users');
            exit;
        }

        $msg = "Receipt created successfully";
        if ($sendToProfile) {
            $msg .= " and published to user profile";
        }

        if ($sendEmail && !empty($user['email'])) {
            $tx = PaymentTransaction::findById($txId);
            if ($tx) {
                $html = PaymentTransaction::buildReceiptEmailHtml($tx);
                $subject = "Payment Receipt " . ($tx['receipt_number'] ?? '') . " - My Social Manager";
                if (Mailer::send($user['email'], $subject, $html)) {
                    PaymentTransaction::markEmailed($txId);
                    $msg .= " and emailed to {$user['email']}";
                } else {
                    $msg .= " (email delivery failed: check mail settings)";
                }
            }
        }

        $_SESSION['success'] = $msg . ".";
        header('Location: /admin/billing#paying-users');
        exit;
    }

    /**
     * Toggle or publish a receipt to the user's profile (/settings)
     */
    public function toggleReceiptProfile(): void {
        $this->requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/billing#transactions');
            exit;
        }

        $txId = (int)($_POST['transaction_id'] ?? 0);
        $visible = (int)($_POST['visible'] ?? 1) === 1;

        if ($txId > 0 && PaymentTransaction::setProfileVisibility($txId, $visible)) {
            $_SESSION['success'] = $visible
                ? "Receipt is now visible in the user's profile."
                : "Receipt hidden from the user's profile.";
        } else {
            $_SESSION['error'] = "Unable to update receipt visibility.";
        }

        header('Location: /admin/billing#transactions');
        exit;
    }

    /**
     * Email an existing receipt to the customer
     */
    public function emailReceipt(): void {
        $this->requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/billing#transactions');
            exit;
        }

        $txId = (int)($_POST['transaction_id'] ?? 0);
        $tx = $txId > 0 ? PaymentTransaction::findById($txId) : null;

        if (!$tx || empty($tx['user_email'])) {
            $_SESSION['error'] = "Transaction or user email not found.";
            header('Location: /admin/billing#transactions');
            exit;
        }

        $html = PaymentTransaction::buildReceiptEmailHtml($tx);
        $subject = "Payment Receipt " . ($tx['receipt_number'] ?? '') . " - My Social Manager";

        if (Mailer::send($tx['user_email'], $subject, $html)) {
            PaymentTransaction::markEmailed($txId);
            $_SESSION['success'] = "Receipt {$tx['receipt_number']} sent via email to {$tx['user_email']}.";
        } else {
            $_SESSION['error'] = "Failed to send receipt email. Please verify Email / SMTP settings in Admin Panel.";
        }

        header('Location: /admin/billing#transactions');
        exit;
    }

    /**
     * Send a direct email to a single paying user
     */
    public function contactUser(): void {
        $this->requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/billing#paying-users');
            exit;
        }

        $userId = (int)($_POST['user_id'] ?? 0);
        $user = User::findById($userId);

        if (!$user || empty($user['email'])) {
            $_SESSION['error'] = "User not found or email missing.";
            header('Location: /admin/billing#paying-users');
            exit;
        }

        $subject = $this->decodeField('subject');
        $message = $this->decodeField('message');

        if ($subject === '' || $message === '') {
            $_SESSION['error'] = "Subject and message cannot be empty.";
            header('Location: /admin/billing#paying-users');
            exit;
        }

        $htmlBody = $this->wrapAdminEmailBody($subject, $message);

        if (Mailer::send($user['email'], $subject, $htmlBody)) {
            $_SESSION['success'] = "Message sent successfully to {$user['email']}.";
        } else {
            $_SESSION['error'] = "Failed to send email to {$user['email']}. Check Email / SMTP settings.";
        }

        header('Location: /admin/billing#paying-users');
        exit;
    }

    /**
     * Broadcast an email to premium/paying users filtered by active plan or payer status
     */
    public function contactPremiumUsers(): void {
        $this->requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/billing#paying-users');
            exit;
        }

        $scope = trim((string)($_POST['target_scope'] ?? 'all_paid'));
        $planId = !empty($_POST['target_plan_id']) ? (int)$_POST['target_plan_id'] : null;

        $subject = $this->decodeField('subject');
        $message = $this->decodeField('message');

        if ($subject === '' || $message === '') {
            $_SESSION['error'] = "Subject and message cannot be empty.";
            header('Location: /admin/billing#paying-users');
            exit;
        }

        $recipients = PaymentTransaction::getUsersForTargetedContact($scope, $planId);
        if (empty($recipients)) {
            $_SESSION['error'] = "No active paying users matched the selected audience.";
            header('Location: /admin/billing#paying-users');
            exit;
        }

        $sentCount = 0;
        $failCount = 0;

        foreach ($recipients as $recipient) {
            if (empty($recipient['email'])) {
                continue;
            }
            $personalizedHtml = $this->wrapAdminEmailBody(
                $subject,
                str_replace('{plan}', (string)($recipient['plan_name'] ?? 'Premium'), $message)
            );

            if (Mailer::send($recipient['email'], $subject, $personalizedHtml)) {
                $sentCount++;
            } else {
                $failCount++;
            }
        }

        if ($sentCount > 0) {
            $_SESSION['success'] = "Email sent to {$sentCount} user(s)" . ($failCount > 0 ? " ({$failCount} failed)." : ".");
        } else {
            $_SESSION['error'] = "Failed to send emails ({$failCount} errors). Please verify Email / SMTP settings.";
        }

        header('Location: /admin/billing#paying-users');
        exit;
    }

    /**
     * Decode optional base64-encoded form fields used to prevent WAF false positives
     */
    private function decodeField(string $fieldName): string {
        $b64Key = $fieldName . '_b64';
        if (isset($_POST[$b64Key]) && $_POST[$b64Key] !== '') {
            $decoded = base64_decode((string)$_POST[$b64Key], true);
            if ($decoded !== false) {
                return trim($decoded);
            }
        }
        return trim((string)($_POST[$fieldName] ?? ''));
    }

    /**
     * Format an admin message inside a clean responsive HTML email wrapper
     */
    private function wrapAdminEmailBody(string $subject, string $rawMessage): string {
        $safeSubject = htmlspecialchars($subject);
        $formattedBody = nl2br(htmlspecialchars($rawMessage));

        return "
        <div style='font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8f9fa;border-radius:8px;'>
            <div style='background:#ffffff;padding:24px;border-radius:8px;border:1px solid #dee2e6;'>
                <h3 style='margin:0 0 16px 0;color:#0d6efd;'>{$safeSubject}</h3>
                <div style='font-size:15px;line-height:1.6;color:#212529;'>{$formattedBody}</div>
                <hr style='margin:24px 0;border:none;border-top:1px solid #e9ecef;'>
                <p style='margin:0;font-size:12px;color:#6c757d;'>My Social Manager — Customer Communication</p>
            </div>
        </div>";
    }
}
