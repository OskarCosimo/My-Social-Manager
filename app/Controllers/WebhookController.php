<?php
// app/Controllers/WebhookController.php

require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Models/SystemSetting.php';
require_once __DIR__ . '/../Models/MailingList.php';
require_once __DIR__ . '/../Models/UsageManager.php';
require_once __DIR__ . '/../Models/PaymentTransaction.php';

class WebhookController {

    public function handleStripe(): void {
        $payload = file_get_contents('php://input');
        $sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
        
        $webhookSecret = SystemSetting::get('stripe_webhook_secret', ''); 

        if (!empty($webhookSecret) && !$this->verifyStripeSignature($payload, $sigHeader, $webhookSecret)) {
            http_response_code(400);
            die('Webhook Error: Invalid signature.');
        }

        $event = json_decode($payload, true);
        if (!$event) {
            http_response_code(400);
            die('Webhook Error: Invalid payload.');
        }

        $db = Database::getInstance();

        try {
            switch ($event['type']) {
                
                case 'checkout.session.completed':
                    $session = $event['data']['object'];
                    $sessionId = $session['id'] ?? null;
                    $clientRef = $session['client_reference_id'] ?? '';
                    $metadata = $session['metadata'] ?? [];
                    $amountTotal = isset($session['amount_total']) ? round(((float)$session['amount_total']) / 100, 2) : 0.00;
                    $currency = strtoupper((string)($session['currency'] ?? 'EUR'));

                    // ROUTE A: AI Credits One-Time Top-Up
                    if (($metadata['type'] ?? '') === 'ai_credits' || str_starts_with($clientRef, 'ai_credits|')) {
                        $parts = explode('|', $clientRef);
                        $targetUserId = (int)($metadata['user_id'] ?? ($parts[1] ?? 0));
                        $creditsAmount = (int)($metadata['credits'] ?? ($parts[2] ?? 0));

                        if ($targetUserId > 0 && $creditsAmount > 0) {
                            // Guard against duplicate processing with redirect return endpoint
                            if (!PaymentTransaction::existsByGatewayTxId($sessionId)) {
                                UsageManager::addPurchasedAiCredits($targetUserId, $creditsAmount);
                                PaymentTransaction::record([
                                    'user_id'                => $targetUserId,
                                    'plan_id'                => null,
                                    'transaction_type'       => 'ai_credits',
                                    'description'            => "{$creditsAmount} AI Credits Top-Up",
                                    'gateway'                => 'stripe',
                                    'gateway_transaction_id' => $sessionId,
                                    'amount'                 => $amountTotal,
                                    'currency'               => $currency,
                                    'billing_cycle'          => 'one-time',
                                    'credits_added'          => $creditsAmount,
                                    'status'                 => 'paid'
                                ]);
                                error_log("AI Credits Webhook Success: Added {$creditsAmount} credits to User ID {$targetUserId}.");
                            }
                        }
                    }
                    // ROUTE B: Mailing List subscription ("list_id|email")
                    elseif (str_contains($clientRef, '|')) {
                        $parts = explode('|', $clientRef, 2);
                        $listId = (int)$parts[0];
                        $email = trim($parts[1]);

                        if ($listId > 0 && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $subId = $session['subscription'] ?? $session['payment_intent'] ?? 'PAYMENT_OK';
                            $expiresAt = date('Y-m-d H:i:s', strtotime('+1 month'));

                            MailingList::addSubscriber($listId, $email, false, 'paid', $subId, $expiresAt);
                            error_log("Mailing List Payment Success: Email {$email} added to List ID {$listId}.");
                        }
                    } 
                    // ROUTE C: Platform Plan Subscription Upgrade (pure integer user_id)
                    else {
                        $userId = (int)$clientRef;
                        $stripeCustomerId = $session['customer'] ?? null;
                        $subscriptionId = $session['subscription'] ?? null;
                        $planId = (int)($session['metadata']['plan_id'] ?? 1);

                        if ($userId > 0 && !empty($stripeCustomerId)) {
                            $stmtPlan = $db->prepare("SELECT name, price, billing_cycle FROM plans WHERE id = ? LIMIT 1");
                            $stmtPlan->execute([$planId]);
                            $plan = $stmtPlan->fetch(PDO::FETCH_ASSOC);

                            $cycle = strtolower((string)($plan['billing_cycle'] ?? 'monthly'));
                            $planPrice = (float)($plan['price'] ?? 0.00);
                            $paidAmount = $amountTotal > 0 ? $amountTotal : $planPrice;
                            $periodStart = date('Y-m-d H:i:s');

                            if ($cycle === 'yearly') {
                                $periodEnd = date('Y-m-d H:i:s', strtotime('+1 year'));
                            } elseif ($cycle === 'lifetime' || $planPrice <= 0) {
                                $periodEnd = null;
                            } else {
                                $periodEnd = date('Y-m-d H:i:s', strtotime('+1 month'));
                            }

                            $isPremium = ($paidAmount > 0 || $planPrice > 0) ? 1 : 0;

                            $stmt = $db->prepare("
                                UPDATE users 
                                SET plan_id = :plan_id, 
                                    is_premium = :is_premium,
                                    current_period_end = :period_end,
                                    stripe_customer_id = :customer_id, 
                                    stripe_subscription_id = :sub_id 
                                WHERE id = :user_id
                            ");
                            
                            $stmt->execute([
                                ':plan_id'     => $planId,
                                ':is_premium'  => $isPremium,
                                ':period_end'  => $periodEnd,
                                ':customer_id' => $stripeCustomerId,
                                ':sub_id'      => $subscriptionId,
                                ':user_id'     => $userId
                            ]);

                            // Clear any pending downgrade when upgrading/subscribing
                            $stmtClean = $db->prepare("DELETE FROM system_settings WHERE setting_key = ?");
                            $stmtClean->execute(['pending_downgrade_user_' . $userId]);

                            PaymentTransaction::record([
                                'user_id'                => $userId,
                                'plan_id'                => $planId,
                                'transaction_type'       => 'subscription',
                                'description'            => ($plan['name'] ?? 'Subscription Plan') . ' (' . ucfirst($cycle) . ')',
                                'gateway'                => 'stripe',
                                'gateway_transaction_id' => $sessionId ?: $subscriptionId,
                                'amount'                 => $paidAmount,
                                'currency'               => $currency,
                                'billing_cycle'          => $cycle,
                                'period_start'           => $periodStart,
                                'period_end'             => $periodEnd,
                                'status'                 => 'paid'
                            ]);
                            
                            error_log("Platform Plan Upgrade: User ID {$userId} upgraded to Plan ID {$planId}.");
                        }
                    }
                    break;

                case 'invoice.payment_succeeded':
                    $invoice = $event['data']['object'];
                    $billingReason = $invoice['billing_reason'] ?? '';
                    $invoiceId = $invoice['id'] ?? null;
                    $stripeCustomerId = $invoice['customer'] ?? '';
                    $subscriptionId = $invoice['subscription'] ?? '';

                    // Record recurring subscription renewals (initial checkout is handled by checkout.session.completed)
                    if ($billingReason === 'subscription_cycle' && !empty($stripeCustomerId) && !PaymentTransaction::existsByGatewayTxId($invoiceId)) {
                        $stmtUser = $db->prepare("
                            SELECT u.id, u.plan_id, p.name AS plan_name, p.price, p.billing_cycle
                            FROM users u
                            LEFT JOIN plans p ON u.plan_id = p.id
                            WHERE u.stripe_customer_id = ? OR u.stripe_subscription_id = ?
                            LIMIT 1
                        ");
                        $stmtUser->execute([$stripeCustomerId, $subscriptionId]);
                        $userRow = $stmtUser->fetch(PDO::FETCH_ASSOC);

                        if ($userRow) {
                            $cycle = strtolower((string)($userRow['billing_cycle'] ?? 'monthly'));
                            $periodStart = date('Y-m-d H:i:s');
                            $periodEnd = ($cycle === 'yearly')
                                ? date('Y-m-d H:i:s', strtotime('+1 year'))
                                : date('Y-m-d H:i:s', strtotime('+1 month'));

                            $amountPaid = isset($invoice['amount_paid'])
                                ? round(((float)$invoice['amount_paid']) / 100, 2)
                                : (float)($userRow['price'] ?? 0.00);
                            $currency = strtoupper((string)($invoice['currency'] ?? 'EUR'));

                            $stmtUpd = $db->prepare("UPDATE users SET is_premium = 1, current_period_end = ? WHERE id = ?");
                            $stmtUpd->execute([$periodEnd, $userRow['id']]);

                            PaymentTransaction::record([
                                'user_id'                => (int)$userRow['id'],
                                'plan_id'                => (int)$userRow['plan_id'],
                                'transaction_type'       => 'subscription',
                                'description'            => ($userRow['plan_name'] ?? 'Subscription') . ' Renewal (' . ucfirst($cycle) . ')',
                                'gateway'                => 'stripe',
                                'gateway_transaction_id' => $invoiceId,
                                'amount'                 => $amountPaid,
                                'currency'               => $currency,
                                'billing_cycle'          => $cycle,
                                'period_start'           => $periodStart,
                                'period_end'             => $periodEnd,
                                'status'                 => 'paid'
                            ]);
                        }
                    }
                    break;

                case 'customer.subscription.deleted':
                    $subscription = $event['data']['object'];
                    $subscriptionId = $subscription['id'] ?? '';
                    $stripeCustomerId = $subscription['customer'] ?? '';
                    
                    if (!empty($subscriptionId)) {
                        $updatedListSub = MailingList::setSubscriberPaymentStatus($subscriptionId, 'expired');
                        if ($updatedListSub) {
                            error_log("Mailing List Subscription Cancelled: Subscription ID {$subscriptionId} set to expired.");
                        }
                    }

                    if (!empty($stripeCustomerId)) {
                        $stmt = $db->prepare("
                            UPDATE users 
                            SET plan_id = 1,
                                is_premium = 0,
                                current_period_end = NULL,
                                stripe_subscription_id = NULL 
                            WHERE stripe_customer_id = :customer_id
                        ");
                        
                        $stmt->execute([
                            ':customer_id' => $stripeCustomerId
                        ]);
                        
                        error_log("Platform Plan Cancelled: Customer {$stripeCustomerId} downgraded to Free Tier.");
                    }
                    break;

                default:
                    error_log("Received unhandled Stripe event: " . $event['type']);
            }
            
        } catch (Exception $e) {
            error_log("Webhook Error: " . $e->getMessage());
            http_response_code(500);
            die('Database error processing webhook.');
        }

        http_response_code(200);
        echo 'Webhook handled successfully.';
    }

    private function verifyStripeSignature(string $payload, string $sigHeader, string $secret): bool {
        if (empty($sigHeader)) return false;

        $elements = explode(',', $sigHeader);
        $timestamp = '';
        $signatures = [];

        foreach ($elements as $element) {
            $parts = explode('=', $element, 2);
            if (count($parts) === 2) {
                if ($parts[0] === 't') {
                    $timestamp = $parts[1];
                } elseif ($parts[0] === 'v1') {
                    $signatures[] = $parts[1];
                }
            }
        }

        if (empty($timestamp) || empty($signatures)) return false;

        $signedPayload = $timestamp . '.' . $payload;
        $expectedSignature = hash_hmac('sha256', $signedPayload, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expectedSignature, $signature)) {
                return true;
            }
        }

        return false;
    }
}
