<?php // app/Controllers/MailingListController.php

require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Workspace.php';
require_once __DIR__ . '/../Core/Language.php';
require_once __DIR__ . '/../Models/MailingList.php';
require_once __DIR__ . '/../Models/SystemSetting.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/Plan.php';
require_once __DIR__ . '/../Models/UsageManager.php';
require_once __DIR__ . '/../Core/Mailer.php';
require_once __DIR__ . '/../Services/MailingListPaymentService.php';
require_once __DIR__ . '/../Services/AiContentService.php';

class MailingListController {

    public function index(): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        Workspace::requirePermission('manage_mailing_lists');
        $userId = Workspace::getWorkspaceUserId();
        $lists = MailingList::getUserLists($userId);

        // Fetch workspace owner limits and usage data using UsageManager
        $limits = UsageManager::getUserLimits($userId);

        // Add current mailing lists count
        $limits['current_mailing_lists'] = count($lists);

        require_once __DIR__ . '/../Views/mailing_lists/index.php';
    }

    public function subscribers(int $listId): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        Workspace::requirePermission('manage_mailing_lists');
        $userId = Workspace::getWorkspaceUserId();
        $list = MailingList::getById($listId, $userId);

        if (!$list) {
            $_SESSION['error'] = "Mailing list not found.";
            header('Location: /mailinglists');
            exit;
        }

        $subscribers = MailingList::getSubscribersDetailed($listId, $userId);

        require_once __DIR__ . '/../Views/mailing_lists/subscribers.php';
    }

    /**
     * Show the HTML email compose view for a specific mailing list
     */
    public function showSend(int $listId): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        Workspace::requirePermission('manage_mailing_lists');
        $userId = Workspace::getWorkspaceUserId();
        $list = MailingList::getById($listId, $userId);

        if (!$list) {
            $_SESSION['error'] = "Mailing list not found.";
            header('Location: /mailinglists');
            exit;
        }

        $activeSubscribers = MailingList::getActiveSubscribersWithLanguage($listId);
        $activeSubscribersCount = count($activeSubscribers);

        $subscriberLanguageBreakdown = [];
        foreach ($activeSubscribers as $sub) {
            $lang = $sub['language'] ?? 'en';
            $subscriberLanguageBreakdown[$lang] = ($subscriberLanguageBreakdown[$lang] ?? 0) + 1;
        }
        arsort($subscriberLanguageBreakdown);

        $limits = UsageManager::getUserLimits($userId);
        $aiLimits = UsageManager::getAiLimits($userId);

        require_once __DIR__ . '/../Views/mailing_lists/send.php';
    }

    /**
     * Dispatch an HTML email campaign directly to active subscribers of a mailing list,
     * optionally translating/adapting subject and HTML body per subscriber language via AI.
     */
    public function send(int $listId): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /mailinglists/' . $listId . '/send');
            exit;
        }

        Workspace::requirePermission('manage_mailing_lists');
        $userId = Workspace::getWorkspaceUserId();
        $list = MailingList::getById($listId, $userId);

        if (!$list) {
            $_SESSION['error'] = "Mailing list not found.";
            header('Location: /mailinglists');
            exit;
        }

        $subject = trim($_POST['subject'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $requestedAiTranslation = isset($_POST['ai_translate_by_language']) && $_POST['ai_translate_by_language'] === '1';
        $useAiTranslation = $requestedAiTranslation
            && !empty($list['allow_subscriber_language'])
            && Workspace::can('use_ai_compose');

        if ($subject === '' || trim(strip_tags($content, '<img><iframe><hr>')) === '') {
            $_SESSION['error'] = "Subject and email body are required.";
            header('Location: /mailinglists/' . $listId . '/send');
            exit;
        }

        $subscribers = MailingList::getActiveSubscribersWithLanguage($listId);
        $totalRecipients = count($subscribers);

        if ($totalRecipients === 0) {
            $_SESSION['error'] = "No active subscribers found in this mailing list.";
            header('Location: /mailinglists/' . $listId . '/send');
            exit;
        }

        if (!UsageManager::canSendEmails($userId, $totalRecipients)) {
            $_SESSION['error'] = "Monthly email limit exceeded! You cannot send emails to " . $totalRecipients . " recipients with your current plan.";
            header('Location: /mailinglists/' . $listId . '/send');
            exit;
        }

        if ($useAiTranslation) {
            @set_time_limit(300);
        }

        // Group recipients by preferred language so AI runs at most once per distinct language
        $groupedByLang = [];
        foreach ($subscribers as $sub) {
            $subLang = (string)($sub['language'] ?? 'en');
            $langKey = $useAiTranslation ? $subLang : 'default';
            $groupedByLang[$langKey][] = [
                'email' => $sub['email'],
                'lang'  => !empty($list['allow_subscriber_language']) ? $subLang : 'en'
            ];
        }

        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $baseUrl = !empty($_SERVER['HTTP_HOST'])
            ? ($scheme . '://' . $_SERVER['HTTP_HOST'])
            : rtrim(Config::APP_URL, '/');

        $emailsSentCount = 0;
        $failedCount = 0;
        $translatedLanguagesCount = 0;

        foreach ($groupedByLang as $langCode => $recipientEntries) {
            $sendSubject = $subject;
            $sendContent = $content;

            if ($useAiTranslation && $langCode !== 'default') {
                if (UsageManager::canGenerateAi($userId)) {
                    $translation = AiContentService::translateEmailContent($subject, $content, $langCode);
                    if (!empty($translation['success'])) {
                        $sendSubject = $translation['subject'];
                        $sendContent = $translation['html'];
                        UsageManager::incrementAiUsage($userId, 1);
                        $translatedLanguagesCount++;
                    }
                }
            }

            $htmlBody = "<div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>" . $sendContent . "</div>";

            foreach ($recipientEntries as $entry) {
                $to = trim((string)$entry['email']);
                if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    $failedCount++;
                    continue;
                }

                $personalizedHtmlBody = MailingList::appendUnsubscribeFooter(
                    $htmlBody,
                    $list,
                    $to,
                    $baseUrl,
                    (string)($entry['lang'] ?? 'en')
                );

                if (Mailer::send($to, $sendSubject, $personalizedHtmlBody)) {
                    $emailsSentCount++;
                } else {
                    $failedCount++;
                }
            }
        }

        if ($emailsSentCount > 0) {
            UsageManager::incrementEmailUsage($userId, $emailsSentCount);
        }

        $aiSummaryNote = ($useAiTranslation && $translatedLanguagesCount > 0)
            ? " (AI adapted for {$translatedLanguagesCount} language(s))"
            : '';

        if ($emailsSentCount > 0 && $failedCount === 0) {
            $_SESSION['success'] = "Email sent successfully to {$emailsSentCount} subscriber(s)!{$aiSummaryNote}";
            header('Location: /mailinglists');
            exit;
        } elseif ($emailsSentCount > 0) {
            $_SESSION['success'] = "Broadcast completed: {$emailsSentCount} sent, {$failedCount} failed.{$aiSummaryNote}";
            header('Location: /mailinglists');
            exit;
        }

        $_SESSION['error'] = "Failed to send email. Please check your mail server settings.";
        header('Location: /mailinglists/' . $listId . '/send');
        exit;
    }

    public function toggleExclusion(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /mailinglists');
            exit;
        }

        Workspace::requirePermission('manage_mailing_lists');
        $userId = Workspace::getWorkspaceUserId();
        $subscriberId = (int)($_POST['subscriber_id'] ?? 0);
        $listId = (int)($_POST['list_id'] ?? 0);

        if ($subscriberId > 0 && $listId > 0) {
            MailingList::toggleExclusion($subscriberId, $listId, $userId);
            $_SESSION['success'] = "Subscriber status updated.";
        }

        header('Location: /mailinglists/' . $listId . '/subscribers');
        exit;
    }

    public function deleteSubscriber(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /mailinglists');
            exit;
        }

        Workspace::requirePermission('manage_mailing_lists');
        $userId = Workspace::getWorkspaceUserId();
        $subscriberId = (int)($_POST['subscriber_id'] ?? 0);
        $listId = (int)($_POST['list_id'] ?? 0);

        if ($subscriberId > 0 && $listId > 0) {
            MailingList::deleteSubscriber($subscriberId, $listId, $userId);
            $_SESSION['success'] = "Subscriber removed.";
        }

        header('Location: /mailinglists/' . $listId . '/subscribers');
        exit;
    }

    public function store(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /mailinglists');
            exit;
        }

        Workspace::requirePermission('manage_mailing_lists');
        $userId = Workspace::getWorkspaceUserId();
        $isTeamMode = Workspace::isTeamWorkspace();

        $name = trim($_POST['name'] ?? '');
        $requireConfirmation = isset($_POST['require_confirmation']) && $_POST['require_confirmation'] === '1';
        $allowSubscriberLanguage = isset($_POST['allow_subscriber_language']) && $_POST['allow_subscriber_language'] === '1';

        $isPaid = isset($_POST['is_paid']) && $_POST['is_paid'] === '1';
        $paymentGateway = $_POST['payment_gateway'] ?? 'stripe';
        $paymentType = $_POST['payment_type'] ?? 'one_time';
        $billingPeriod = $_POST['billing_period'] ?? 'monthly';
        $price = (float)($_POST['price'] ?? 0.00);
        $currency = trim($_POST['currency'] ?? 'EUR');

        $creatorStripeId = trim($_POST['creator_stripe_account_id'] ?? '');
        $creatorPaypalEmail = trim($_POST['creator_paypal_email'] ?? '');

        if (empty($name)) {
            $_SESSION['error'] = "List name cannot be empty.";
            header('Location: /mailinglists');
            exit;
        }

        if ($isPaid) {
            // Prevent collaborators from altering the workspace owner's payout credentials
            if ($isTeamMode) {
                $owner = User::findById($userId);
                $creatorStripeId = (string)($owner['creator_stripe_account_id'] ?? '');
                $creatorPaypalEmail = (string)($owner['creator_paypal_email'] ?? '');
            }

            if ($price <= 0) {
                $_SESSION['error'] = "Price must be greater than zero for paid mailing lists.";
                header('Location: /mailinglists');
                exit;
            }

            if ($paymentGateway === 'stripe') {
                if (empty($creatorStripeId) || !preg_match('/^acct_[a-zA-Z0-9]+$/', $creatorStripeId)) {
                    $_SESSION['error'] = $isTeamMode
                        ? "The workspace owner must configure their Stripe Connected Account ID before creating paid mailing lists."
                        : "Invalid Stripe Connected Account ID. It must start with 'acct_'.";
                    header('Location: /mailinglists');
                    exit;
                }
            }

            if ($paymentGateway === 'paypal' && (empty($creatorPaypalEmail) || !filter_var($creatorPaypalEmail, FILTER_VALIDATE_EMAIL))) {
                $_SESSION['error'] = $isTeamMode
                    ? "The workspace owner must configure their PayPal Payout Email before creating paid mailing lists."
                    : "A valid PayPal Email address is required for paid mailing lists using PayPal.";
                header('Location: /mailinglists');
                exit;
            }

            if (!$isTeamMode) {
                $db = Database::getInstance();
                if ($paymentGateway === 'stripe') {
                    $stmt = $db->prepare("UPDATE users SET creator_stripe_account_id = ? WHERE id = ?");
                    $stmt->execute([$creatorStripeId, $userId]);
                } elseif ($paymentGateway === 'paypal') {
                    $stmt = $db->prepare("UPDATE users SET creator_paypal_email = ? WHERE id = ?");
                    $stmt->execute([$creatorPaypalEmail, $userId]);
                }
            }
        }

        $limits = UsageManager::getUserLimits($userId);
        $maxLists = (int)($limits['max_mailing_lists'] ?? 0);
        $currentListsCount = count(MailingList::getUserLists($userId));

        if ($maxLists > 0 && $currentListsCount >= $maxLists) {
            $_SESSION['error'] = "You have reached the maximum allowed mailing lists (" . $maxLists . ") for your plan.";
            header('Location: /mailinglists');
            exit;
        }

        MailingList::create($userId, $name, $requireConfirmation, $isPaid, $paymentGateway, $paymentType, $billingPeriod, $price, $currency, $allowSubscriberLanguage);
        $_SESSION['success'] = "Mailing list created successfully!";

        header('Location: /mailinglists');
        exit;
    }

    public function update(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /mailinglists');
            exit;
        }

        Workspace::requirePermission('manage_mailing_lists');
        $userId = Workspace::getWorkspaceUserId();
        $isTeamMode = Workspace::isTeamWorkspace();

        $listId = (int)($_POST['list_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $requireConfirmation = isset($_POST['require_confirmation']) && $_POST['require_confirmation'] === '1';
        $allowSubscriberLanguage = isset($_POST['allow_subscriber_language']) && $_POST['allow_subscriber_language'] === '1';

        $isPaid = isset($_POST['is_paid']) && $_POST['is_paid'] === '1';
        $paymentGateway = $_POST['payment_gateway'] ?? 'stripe';
        $paymentType = $_POST['payment_type'] ?? 'one_time';
        $billingPeriod = $_POST['billing_period'] ?? 'monthly';
        $price = (float)($_POST['price'] ?? 0.00);
        $currency = trim($_POST['currency'] ?? 'EUR');

        $creatorStripeId = trim($_POST['creator_stripe_account_id'] ?? '');
        $creatorPaypalEmail = trim($_POST['creator_paypal_email'] ?? '');

        if ($listId <= 0 || empty($name)) {
            $_SESSION['error'] = "Invalid mailing list data or list name is empty.";
            header('Location: /mailinglists');
            exit;
        }

        $existingList = MailingList::getById($listId, $userId);
        if (!$existingList) {
            $_SESSION['error'] = "Mailing list not found or unauthorized.";
            header('Location: /mailinglists');
            exit;
        }

        if ($isPaid) {
            if ($isTeamMode) {
                $owner = User::findById($userId);
                $creatorStripeId = (string)($owner['creator_stripe_account_id'] ?? '');
                $creatorPaypalEmail = (string)($owner['creator_paypal_email'] ?? '');
            }

            if ($price <= 0) {
                $_SESSION['error'] = "Price must be greater than zero for paid mailing lists.";
                header('Location: /mailinglists');
                exit;
            }

            if ($paymentGateway === 'stripe') {
                if (empty($creatorStripeId) || !preg_match('/^acct_[a-zA-Z0-9]+$/', $creatorStripeId)) {
                    $_SESSION['error'] = $isTeamMode
                        ? "The workspace owner must configure their Stripe Connected Account ID first."
                        : "Invalid Stripe Connected Account ID. It must start with 'acct_'.";
                    header('Location: /mailinglists');
                    exit;
                }
            }

            if ($paymentGateway === 'paypal' && (empty($creatorPaypalEmail) || !filter_var($creatorPaypalEmail, FILTER_VALIDATE_EMAIL))) {
                $_SESSION['error'] = $isTeamMode
                    ? "The workspace owner must configure their PayPal Payout Email first."
                    : "A valid PayPal Email address is required for paid mailing lists using PayPal.";
                header('Location: /mailinglists');
                exit;
            }

            if (!$isTeamMode) {
                $db = Database::getInstance();
                if ($paymentGateway === 'stripe') {
                    $stmt = $db->prepare("UPDATE users SET creator_stripe_account_id = ? WHERE id = ?");
                    $stmt->execute([$creatorStripeId, $userId]);
                } elseif ($paymentGateway === 'paypal') {
                    $stmt = $db->prepare("UPDATE users SET creator_paypal_email = ? WHERE id = ?");
                    $stmt->execute([$creatorPaypalEmail, $userId]);
                }
            }
        }

        MailingList::update($listId, $userId, $name, $requireConfirmation, $isPaid, $paymentGateway, $paymentType, $billingPeriod, $price, $currency, $allowSubscriberLanguage);
        $_SESSION['success'] = "Mailing list updated successfully!";

        header('Location: /mailinglists');
        exit;
    }

    public function delete(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /mailinglists');
            exit;
        }

        Workspace::requirePermission('manage_mailing_lists');
        $userId = Workspace::getWorkspaceUserId();
        $listId = (int)($_POST['list_id'] ?? 0);

        if ($listId > 0) {
            MailingList::delete($listId, $userId);
            $_SESSION['success'] = "Mailing list deleted.";
        }

        header('Location: /mailinglists');
        exit;
    }

    public function publicSubscribe(string $hash): void {
        $list = MailingList::getByPublicHash($hash);

        if (!$list) {
            http_response_code(404);
            die("Mailing list not found.");
        }

        $installedLanguages = Language::getInstalledLanguages();

        // Apply optional language override from querystring without altering logged-in session/cookie
        $embedLang = '';
        $requestedLang = trim((string)($_GET['lang'] ?? ''));
        if ($requestedLang !== '' && in_array($requestedLang, $installedLanguages, true)) {
            if (class_exists('TranslatorInstance')) {
                TranslatorInstance::setLanguage($requestedLang);
            }
            $embedLang = $requestedLang;
        }

        // Detect embed mode, theme preference, and unique embed instance ID
        $isEmbed = isset($_GET['embed']) && $_GET['embed'] === '1';
        $embedTheme = in_array($_GET['theme'] ?? '', ['light', 'dark', 'auto'], true) ? $_GET['theme'] : 'auto';
        $embedId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['embed_id'] ?? ''));

        $message = '';
        $error = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->verifyTurnstileIfEnabled()) {
                $error = "CAPTCHA verification failed. Please try again.";
            }

            if (empty($error)) {
                $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);

                if ($email) {
                    $db = Database::getInstance();
                    $ownerId = (int)$list['user_id'];
                    $userPlan = Plan::getByUserId($ownerId);
                    $maxSubscribers = (int)($userPlan['max_subscribers_per_list'] ?? 0);

                    $countStmt = $db->prepare("SELECT COUNT(*) FROM mailing_list_subscribers WHERE list_id = ?");
                    $countStmt->execute([$list['id']]);
                    $currentSubscribers = (int)$countStmt->fetchColumn();

                    if ($maxSubscribers > 0 && $currentSubscribers >= $maxSubscribers) {
                        $error = "This mailing list has reached its maximum subscriber limit.";
                    } else {
                        $subscriberLanguage = 'en';
                        if (!empty($list['allow_subscriber_language'])) {
                            $postedLang = strtolower(trim((string)($_POST['subscriber_language'] ?? 'en')));
                            if ($postedLang !== '' && in_array($postedLang, $installedLanguages, true)) {
                                $subscriberLanguage = $postedLang;
                            }
                        }

                        if (!empty($list['is_paid'])) {
                            $listOwner = User::findById($ownerId);
                            $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http");
                            $baseUrl = $scheme . "://" . $_SERVER['HTTP_HOST'];

                            try {
                                if ($list['payment_gateway'] === 'stripe') {
                                    $checkoutUrl = MailingListPaymentService::createStripeSession($list, $listOwner, $email, $baseUrl);
                                    header('Location: ' . $checkoutUrl);
                                    exit;
                                } elseif ($list['payment_gateway'] === 'paypal') {
                                    $checkoutUrl = MailingListPaymentService::createPayPalOrder($list, $listOwner, $email, $baseUrl);
                                    header('Location: ' . $checkoutUrl);
                                    exit;
                                }
                            } catch (\Exception $e) {
                                $error = "Payment Error: " . $e->getMessage();
                            }
                        } else {
                            $requireConfirmation = (bool)($list['require_confirmation'] ?? false);
                            $result = MailingList::addSubscriber((int)$list['id'], $email, $requireConfirmation, 'free', null, null, $subscriberLanguage);

                            if (is_string($result)) {
                                $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http");
                                $confirmUrl = $scheme . "://" . $_SERVER['HTTP_HOST'] . "/subscribe/confirm/" . $result;
                                if ($embedLang !== '') {
                                    $confirmUrl .= '?lang=' . rawurlencode($embedLang);
                                }
                                $subject = "Confirm your subscription to " . $list['name'];

                                $htmlBody = "
                                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px;'>
                                        <h2>Confirm your subscription</h2>
                                        <p>Hello,</p>
                                        <p>Thank you for subscribing to <strong>" . htmlspecialchars($list['name']) . "</strong>.</p>
                                        <p>Please click the button below to confirm your subscription:</p>
                                        <p style='margin: 25px 0;'>
                                            <a href='" . $confirmUrl . "' style='background-color: #0d6efd; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 5px; font-weight: bold; display: inline-block;'>Confirm Subscription</a>
                                        </p>
                                    </div>
                                ";
                                Mailer::send($email, $subject, $htmlBody);
                                $message = "A confirmation link has been sent to " . htmlspecialchars($email) . ". Please check your inbox.";
                            } else {
                                $message = "Thank you! You have been successfully subscribed to " . htmlspecialchars($list['name']);
                            }
                        }
                    }
                } else {
                    $error = "Please enter a valid email address.";
                }
            }
        }

        require_once __DIR__ . '/../Views/mailing_lists/subscribe.php';
    }

    /**
     * Public mailing list unsubscribe flow supporting both email footer links and manual public requests.
     * Uses ephemeral 10-minute signed tokens for confirmation and sends email confirmation if double opt-in is enabled.
     */
    public function publicUnsubscribe(string $hash): void {
        $list = MailingList::getByPublicHash($hash);

        if (!$list) {
            http_response_code(404);
            die("Mailing list not found.");
        }

        $installedLanguages = Language::getInstalledLanguages();

        $embedLang = '';
        $requestedLang = trim((string)($_GET['lang'] ?? ''));
        if ($requestedLang !== '' && in_array($requestedLang, $installedLanguages, true)) {
            if (class_exists('TranslatorInstance')) {
                TranslatorInstance::setLanguage($requestedLang);
            }
            $embedLang = $requestedLang;
        }

        $isEmbed = isset($_GET['embed']) && $_GET['embed'] === '1';
        $embedTheme = in_array($_GET['theme'] ?? '', ['light', 'dark', 'auto'], true) ? $_GET['theme'] : 'auto';
        $embedId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['embed_id'] ?? ''));

        $message = '';
        $error = '';
        $confirmEmailToken = '';
        $maskedEmail = '';
        $formChallengeToken = '';
        $listId = (int)$list['id'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $postedConfirmToken = trim((string)($_POST['unsub_token'] ?? ''));

            if ($postedConfirmToken !== '') {
                // Step 2 from outbound email link: verify temporary 10-minute confirmation token
                $tokenData = MailingList::verifyTempUnsubscribeToken($postedConfirmToken, 'unsub_confirm', $listId);

                if (!$tokenData || empty($tokenData['em'])) {
                    $error = __('unsubscribe_token_expired_retry');
                    $formChallengeToken = MailingList::createTempUnsubscribeToken($listId, null, 'unsub_form', 600);
                } else {
                    $targetEmail = (string)$tokenData['em'];

                    if (!MailingList::isSubscribed($listId, $targetEmail)) {
                        $message = __('unsubscribe_already_removed');
                    } elseif (!empty($list['require_confirmation'])) {
                        $emailConfirmToken = MailingList::createTempUnsubscribeToken($listId, $targetEmail, 'unsub_email_confirm', 600);
                        if ($this->sendUnsubscribeConfirmationEmail($list, $targetEmail, $emailConfirmToken, $embedLang)) {
                            $message = __('unsubscribe_confirmation_email_sent');
                        } else {
                            $error = __('unsubscribe_email_send_failed');
                        }
                    } else {
                        MailingList::unsubscribeByEmail($listId, $targetEmail);
                        $message = __('unsubscribe_success');
                    }
                }
            } else {
                // Manual public unsubscribe request: verify Turnstile + 10-minute form challenge token
                if (!$this->verifyTurnstileIfEnabled()) {
                    $error = "CAPTCHA verification failed. Please try again.";
                }

                if ($error === '') {
                    $formToken = trim((string)($_POST['form_token'] ?? ''));
                    $formTokenData = MailingList::verifyTempUnsubscribeToken($formToken, 'unsub_form', $listId);
                    if (!$formTokenData) {
                        $error = __('unsubscribe_token_expired_retry');
                    }
                }

                if ($error === '') {
                    $email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
                    if (!$email) {
                        $error = __('unsubscribe_invalid_email');
                    } else {
                        $normalizedEmail = strtolower($email);
                        $isSubscribed = MailingList::isSubscribed($listId, $normalizedEmail);

                        if (!empty($list['require_confirmation'])) {
                            if ($isSubscribed) {
                                $emailConfirmToken = MailingList::createTempUnsubscribeToken($listId, $normalizedEmail, 'unsub_email_confirm', 600);
                                if ($this->sendUnsubscribeConfirmationEmail($list, $normalizedEmail, $emailConfirmToken, $embedLang)) {
                                    $message = __('unsubscribe_confirmation_email_sent');
                                } else {
                                    $error = __('unsubscribe_email_send_failed');
                                }
                            } else {
                                // Use generic message to prevent subscriber email enumeration
                                $message = __('unsubscribe_confirmation_email_sent');
                            }
                        } else {
                            if ($isSubscribed) {
                                MailingList::unsubscribeByEmail($listId, $normalizedEmail);
                            }
                            $message = __('unsubscribe_success');
                        }
                    }
                }

                if ($message === '') {
                    $formChallengeToken = MailingList::createTempUnsubscribeToken($listId, null, 'unsub_form', 600);
                }
            }
        } else {
            $emailToken = trim((string)($_GET['t'] ?? ''));
            if ($emailToken !== '') {
                $verifiedEmail = MailingList::verifyUnsubscribeEmailToken($emailToken, $listId);
                if ($verifiedEmail !== null) {
                    if (MailingList::isSubscribed($listId, $verifiedEmail)) {
                        // Generate an ephemeral 10-minute confirmation token for the POST action
                        $confirmEmailToken = MailingList::createTempUnsubscribeToken($listId, $verifiedEmail, 'unsub_confirm', 600);
                        $maskedEmail = MailingList::maskEmail($verifiedEmail);
                    } else {
                        $message = __('unsubscribe_already_removed');
                    }
                } else {
                    $error = __('unsubscribe_invalid_or_expired_token');
                    $formChallengeToken = MailingList::createTempUnsubscribeToken($listId, null, 'unsub_form', 600);
                }
            } else {
                // Generate an ephemeral 10-minute challenge token for the public form
                $formChallengeToken = MailingList::createTempUnsubscribeToken($listId, null, 'unsub_form', 600);
            }
        }

        require_once __DIR__ . '/../Views/mailing_lists/unsubscribe.php';
    }

    /**
     * Finalize unsubscription when the user clicks the 10-minute email confirmation link
     */
    public function confirmUnsubscribe(string $token): void {
        $installedLanguages = Language::getInstalledLanguages();

        $embedLang = '';
        $requestedLang = trim((string)($_GET['lang'] ?? ''));
        if ($requestedLang !== '' && in_array($requestedLang, $installedLanguages, true)) {
            if (class_exists('TranslatorInstance')) {
                TranslatorInstance::setLanguage($requestedLang);
            }
            $embedLang = $requestedLang;
        }

        $isEmbed = isset($_GET['embed']) && $_GET['embed'] === '1';
        $embedTheme = in_array($_GET['theme'] ?? '', ['light', 'dark', 'auto'], true) ? $_GET['theme'] : 'auto';
        $embedId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['embed_id'] ?? ''));

        $message = '';
        $error = '';
        $confirmEmailToken = '';
        $maskedEmail = '';
        $formChallengeToken = '';
        $list = null;

        $tokenData = MailingList::verifyTempUnsubscribeToken($token, 'unsub_email_confirm');

        if ($tokenData && !empty($tokenData['lid']) && !empty($tokenData['em'])) {
            $listId = (int)$tokenData['lid'];
            $email = (string)$tokenData['em'];

            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT * FROM mailing_lists WHERE id = ?");
            $stmt->execute([$listId]);
            $list = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

            if ($list) {
                if (MailingList::isSubscribed($listId, $email)) {
                    MailingList::unsubscribeByEmail($listId, $email);
                    $message = __('unsubscribe_success');
                } else {
                    $message = __('unsubscribe_already_removed');
                }
            } else {
                $error = __('unsubscribe_invalid_or_expired_token');
            }
        } else {
            $error = __('unsubscribe_invalid_or_expired_token');
        }

        require_once __DIR__ . '/../Views/mailing_lists/unsubscribe.php';
    }

    /**
     * Verify Cloudflare Turnstile CAPTCHA response if enabled in system settings
     */
    private function verifyTurnstileIfEnabled(): bool {
        $settings = \SystemSetting::getAll();
        $turnstileEnabled = ($settings['enable_turnstile'] ?? '0') === '1';
        $turnstileSecretKey = $settings['turnstile_secret_key'] ?? '';

        if (!$turnstileEnabled || empty($turnstileSecretKey)) {
            return true;
        }

        $turnstileResponse = $_POST['cf-turnstile-response'] ?? '';
        $verifyUrl = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
        $verifyData = http_build_query([
            'secret'   => $turnstileSecretKey,
            'response' => $turnstileResponse,
            'remoteip' => $_SERVER['REMOTE_ADDR'] ?? ''
        ]);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $verifyUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $verifyData);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $result = curl_exec($ch);
        curl_close($ch);

        $responseData = json_decode((string)$result, true);
        return (bool)($responseData['success'] ?? false);
    }

    /**
     * Send an unsubscribe confirmation email containing a 10-minute temporary confirmation link
     */
    private function sendUnsubscribeConfirmationEmail(array $list, string $email, string $confirmToken, string $lang = ''): bool {
        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $baseUrl = !empty($_SERVER['HTTP_HOST'])
            ? ($scheme . '://' . $_SERVER['HTTP_HOST'])
            : rtrim(Config::APP_URL, '/');

        $confirmUrl = $baseUrl . '/unsubscribe/confirm/' . rawurlencode($confirmToken);
        if ($lang !== '') {
            $confirmUrl .= '?lang=' . rawurlencode($lang);
        }

        $listName = htmlspecialchars((string)$list['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $safeConfirmUrl = htmlspecialchars($confirmUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $subject = str_replace('{list}', (string)$list['name'], __('unsubscribe_confirm_email_subject'));
        $heading = __('unsubscribe_confirm_email_heading');
        $bodyIntro = str_replace('{list}', "<strong>{$listName}</strong>", __('unsubscribe_confirm_email_body'));
        $expiryNote = __('unsubscribe_confirm_email_expiry');
        $btnText = __('unsubscribe_confirm_btn');

        $htmlBody = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; color: #333;'>
                <h2>" . htmlspecialchars($heading, ENT_QUOTES | ENT_HTML5, 'UTF-8') . "</h2>
                <p>" . $bodyIntro . "</p>
                <p style='margin: 25px 0;'>
                    <a href='{$safeConfirmUrl}' style='background-color: #dc3545; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 5px; font-weight: bold; display: inline-block;'>"
                    . htmlspecialchars($btnText, ENT_QUOTES | ENT_HTML5, 'UTF-8')
                    . "</a>
                </p>
                <p style='font-size: 13px; color: #6c757d;'>" . htmlspecialchars($expiryNote, ENT_QUOTES | ENT_HTML5, 'UTF-8') . "</p>
            </div>
        ";

        return Mailer::send($email, $subject, $htmlBody);
    }

    /**
     * Serve a self-contained auto-resizing JavaScript embed widget for a mailing list
     */
    public function embedScript(string $hash): void {
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: public, max-age=300');

        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT id, name, public_hash FROM mailing_lists WHERE public_hash = ?");
        $stmt->execute([$hash]);
        $list = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$list) {
            http_response_code(404);
            echo "console.error('Mailing list embed not found.');";
            exit;
        }

        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http");
        $baseUrl = $scheme . "://" . $_SERVER['HTTP_HOST'];
        $defaultTheme = in_array($_GET['theme'] ?? '', ['light', 'dark', 'auto'], true) ? $_GET['theme'] : 'auto';

        $requestedLang = trim((string)($_GET['lang'] ?? ''));
        $defaultLang = ($requestedLang !== '' && in_array($requestedLang, Language::getInstalledLanguages(), true)) ? $requestedLang : '';

        $jsBaseUrl = json_encode($baseUrl, JSON_UNESCAPED_SLASHES);
        $jsHash = json_encode($list['public_hash']);
        $jsDefaultTheme = json_encode($defaultTheme);
        $jsDefaultLang = json_encode($defaultLang);
        $jsTitle = json_encode('Subscribe to ' . $list['name']);

        echo <<<JS
(function() {
    var baseUrl = {$jsBaseUrl};
    var hash = {$jsHash};
    var defaultTheme = {$jsDefaultTheme};
    var defaultLang = {$jsDefaultLang};
    var iframeTitle = {$jsTitle};

    var scriptEl = document.currentScript;
    if (!scriptEl) {
        var candidates = document.querySelectorAll('script[src*="/subscribe/' + hash + '/embed.js"]:not([data-msm-init])');
        if (candidates.length > 0) {
            scriptEl = candidates[candidates.length - 1];
        }
    }
    if (!scriptEl) {
        return;
    }
    scriptEl.setAttribute('data-msm-init', '1');

    var theme = scriptEl.getAttribute('data-theme') || defaultTheme || 'auto';
    if (theme !== 'light' && theme !== 'dark' && theme !== 'auto') {
        theme = 'auto';
    }

    var lang = scriptEl.getAttribute('data-lang') || defaultLang || '';

    var embedId = 'msm_' + Math.random().toString(36).slice(2, 10);
    var iframeSrc = baseUrl + '/subscribe/' + encodeURIComponent(hash) + '?embed=1&theme=' + encodeURIComponent(theme) + '&embed_id=' + encodeURIComponent(embedId);
    if (lang) {
        iframeSrc += '&lang=' + encodeURIComponent(lang);
    }

    var iframe = document.createElement('iframe');
    iframe.src = iframeSrc;
    iframe.title = iframeTitle;
    iframe.setAttribute('scrolling', 'no');
    iframe.setAttribute('allowtransparency', 'true');
    iframe.loading = 'lazy';
    iframe.style.width = '100%';
    iframe.style.border = '0';
    iframe.style.overflow = 'hidden';
    iframe.style.display = 'block';
    iframe.style.background = 'transparent';
    iframe.style.minHeight = '220px';
    iframe.style.height = '260px';
    iframe.style.transition = 'height 0.15s ease';

    var containerSelector = scriptEl.getAttribute('data-container');
    var containerEl = containerSelector ? document.querySelector(containerSelector) : null;
    if (containerEl) {
        containerEl.appendChild(iframe);
    } else if (scriptEl.parentNode) {
        scriptEl.parentNode.insertBefore(iframe, scriptEl);
    }

    window.addEventListener('message', function(event) {
        if (event.origin !== baseUrl || !event.data || event.data.type !== 'msm-embed-resize') {
            return;
        }
        if (event.data.embedId === embedId && typeof event.data.height === 'number') {
            iframe.style.height = Math.max(120, Math.ceil(event.data.height)) + 'px';
        }
    });
})();
JS;
        exit;
    }

    public function paymentSuccess(string $hash): void {
        $message = "Payment completed successfully! You are now subscribed to the mailing list.";
        require_once __DIR__ . '/../Views/mailing_lists/confirm.php';
    }

    public function stripeWebhook(): void {
        $payload = file_get_contents('php://input');
        $event = json_decode($payload, true);

        if (!$event) {
            http_response_code(400);
            exit;
        }

        if ($event['type'] === 'checkout.session.completed') {
            $session = $event['data']['object'];
            $ref = explode('|', $session['client_reference_id'] ?? '');

            if (count($ref) === 2) {
                $listId = (int)$ref[0];
                $email = $ref[1];
                $subId = $session['subscription'] ?? $session['payment_intent'] ?? 'PAYMENT_OK';

                $expiresAt = date('Y-m-d H:i:s', strtotime('+1 month'));
                MailingList::addSubscriber($listId, $email, false, 'paid', $subId, $expiresAt);
            }
        } elseif ($event['type'] === 'customer.subscription.deleted') {
            $subscription = $event['data']['object'];
            MailingList::setSubscriberPaymentStatus($subscription['id'], 'expired');
        }

        http_response_code(200);
    }

    public function confirm(string $token): void {
        $requestedLang = trim((string)($_GET['lang'] ?? ''));
        if ($requestedLang !== '' && in_array($requestedLang, Language::getInstalledLanguages(), true)) {
            if (class_exists('TranslatorInstance')) {
                TranslatorInstance::setLanguage($requestedLang);
            }
        }

        $confirmed = MailingList::confirmSubscriber($token);
        $message = $confirmed ? "Your email address has been successfully confirmed!" : "Invalid or expired confirmation token.";

        require_once __DIR__ . '/../Views/mailing_lists/confirm.php';
    }
}
