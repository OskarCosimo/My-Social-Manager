<?php // app/Views/settings/index.php
if (!isset($_SESSION['user_id'])) exit;
$userPlan = $userPlan ?? null;
$userLimits = $userLimits ?? [];
$userReceipts = $userReceipts ?? [];
?>
<?php require_once __DIR__ . '/../partials/header.php'; ?>

<div class="d-flex main-wrapper bg-body-tertiary min-vh-100">
    
    <?php 
    $activeMenu = 'settings'; 
    require __DIR__ . '/../partials/sidebar.php'; 
    ?>

    <main class="content-area w-100 p-4">
        <h1 class="h2 mb-4 fw-bold text-body-emphasis d-inline-flex align-items-center gap-2">
            <i class="bi bi-gear-fill text-primary"></i> <?= __('settings') ?>
        </h1>
        
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success shadow-sm border-0"><?= htmlspecialchars($_SESSION['success']) ?></div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger shadow-sm border-0"><?= htmlspecialchars($_SESSION['error']) ?></div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Left Column: Preferences, Password & 2FA -->
            <div class="col-lg-6">
                <!-- Preferences Card -->
                <div class="card shadow-sm border mb-4 bg-body">
                    <div class="card-body p-4">
                        <form action="/settings/save" method="POST">
                            <div class="mb-3">
                                <label class="form-label fw-bold text-body d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-translate"></i> <?= __('interface_language') ?>
                                </label>
                                <select name="language" class="form-select">
                                    <?php foreach ($availableLanguages as $lang): ?>
                                        <option value="<?= $lang ?>" <?= $currentLang === $lang ? 'selected' : '' ?>>
                                            <?= strtoupper($lang) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-4">
                                <label class="form-label fw-bold text-body d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-globe"></i> <?= __('timezone') ?>
                                </label>
                                <select name="timezone" class="form-select">
                                    <?php 
                                    $userTz = $_SESSION['user_timezone'] ?? ($user['timezone'] ?? 'UTC');
                                    $timezones = timezone_identifiers_list();
                                    foreach ($timezones as $tz): 
                                        $selected = ($tz === $userTz) ? 'selected' : '';
                                    ?>
                                        <option value="<?= htmlspecialchars($tz) ?>" <?= $selected ?>>
                                            <?= htmlspecialchars($tz) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text text-body-secondary small mt-1">
                                    <i class="bi bi-info-circle me-1"></i><?= __('timezone_help') ?>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-1">
                                <i class="bi bi-floppy"></i> <?= __('save_preferences') ?>
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Account & Security (Password) Card -->
                <div class="card shadow-sm border mb-4 bg-body">
                    <div class="card-header bg-body-tertiary fw-bold border-bottom d-inline-flex align-items-center gap-2 text-body-emphasis">
                        <i class="bi bi-shield-lock text-primary"></i> <?= __('account_security') ?>
                    </div>
                    <div class="card-body p-4">
                        <form action="/settings/password" method="POST">
                            <?php if (!empty($user['password'])): ?>
                                <!-- Only require current password when the account already has a local password -->
                                <div class="mb-3">
                                    <label class="form-label small fw-bold text-body"><?= __('current_password') ?></label>
                                    <input type="password" name="current_password" class="form-control" required>
                                </div>
                            <?php endif; ?>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-body"><?= __('new_password') ?></label>
                                <input type="password" name="new_password" class="form-control" minlength="8" required>
                            </div>
                            <button type="submit" class="btn btn-sm btn-danger d-inline-flex align-items-center gap-1">
                                <i class="bi bi-key"></i> <?= __('change_password') ?>
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Two-Factor Authentication (2FA) Card -->
                <div class="card border shadow-sm bg-body">
                    <div class="card-body p-4">
                        <h4 class="fw-bold fs-5 mb-3 d-inline-flex align-items-center gap-2 text-body-emphasis">
                            <i class="bi bi-shield-check text-success"></i> <?= __('two_factor_authentication') ?>
                        </h4>

                        <?php if (!empty($user['two_factor_enabled'])): ?>
                            <p class="text-success fw-semibold d-inline-flex align-items-center gap-1 mb-3">
                                <i class="bi bi-check-circle-fill"></i> <?= __('status_label') ?> <strong><?= __('enabled') ?></strong>
                            </p>
                            <form action="/auth/2fa/toggle" method="POST" class="m-0">
                                <input type="hidden" name="action" value="disable">
                                <button type="submit" class="btn btn-danger btn-sm d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-shield-x"></i> <?= __('disable_2fa') ?>
                                </button>
                            </form>
                        <?php else: ?>
                            <p class="text-body-secondary mb-3 d-inline-flex align-items-center gap-1">
                                <i class="bi bi-circle"></i> <?= __('status_label') ?> <strong><?= __('disabled') ?></strong>
                            </p>
                            
                            <?php
                            require_once __DIR__ . '/../../Core/TwoFactor.php';
                            
                            if (empty($_SESSION['temp_2fa_secret'])) {
                                $_SESSION['temp_2fa_secret'] = TwoFactor::generateSecret();
                            }
                            $secret = $_SESSION['temp_2fa_secret'];
                            
                            $userEmail = !empty($user['email']) ? $user['email'] : ($_SESSION['user_email'] ?? 'user@mysocialmanager.com');
                            $qrAuthUri = "otpauth://totp/MySocialManager:" . urlencode($userEmail) . "?secret=" . $secret . "&issuer=MySocialManager";
                            ?>
                            
                            <div class="mb-3 bg-body-tertiary p-3 rounded border">
                                <p class="small mb-2 text-body fw-semibold"><?= __('scan_qr_code_instruction') ?></p>
                                
                                <!-- White quiet zone preserved around QR code so scanners can reliably read it in dark mode -->
                                <div class="d-flex justify-content-center align-items-center mb-2 bg-white p-3 border rounded shadow-sm" style="width: fit-content; min-width: 192px; min-height: 192px; margin: 0 auto;">
                                    <div id="qrcode-container"></div>
                                </div>
                                
                                <p class="small mb-0 text-center text-body-secondary">
                                    <?= __('secret_key') ?>: <code class="fs-6 text-body-emphasis fw-bold"><?= htmlspecialchars($secret) ?></code>
                                </p>
                            </div>
                            
                            <form action="/auth/2fa/toggle" method="POST">
                                <input type="hidden" name="action" value="enable">
                                <div class="input-group">
                                    <input type="text" name="code" class="form-control" placeholder="<?= __('enter_6_digit_code') ?>" required autocomplete="off" maxlength="6">
                                    <button type="submit" class="btn btn-success d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-shield-check"></i> <?= __('activate_2fa') ?>
                                    </button>
                                </div>
                            </form>

                            <!-- qrcode.js library from CDNJS with integrity -->
                            <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" integrity="sha512-CNgIRecGo7nphbeZ04Sc13ka07paqdeTu0WR1IM4kNcpmBAUSHSQX0FslNhTDadL4O5SAGapGt4FodqL8My0mA==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
                            
                            <script>
                                document.addEventListener("DOMContentLoaded", function() {
                                    var qrContainer = document.getElementById("qrcode-container");
                                    if (qrContainer) {
                                        if (typeof QRCode !== 'undefined') {
                                            try {
                                                // json_encode prevents any JS syntax errors
                                                new QRCode(qrContainer, {
                                                    text: <?= json_encode($qrAuthUri) ?>,
                                                    width: 160,
                                                    height: 160,
                                                    colorDark : "#000000",
                                                    colorLight : "#ffffff",
                                                    correctLevel : QRCode.CorrectLevel.M
                                                });
                                            } catch (err) {
                                                console.error("Error creating QR code:", err);
                                            }
                                        } else {
                                            console.error("QRCode library failed to load properly.");
                                        }
                                    }
                                });
                            </script>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Column: Subscription Overview & Payment Receipts -->
            <div class="col-lg-6">
                <!-- Current Subscription Card -->
                <div class="card shadow-sm border mb-4 bg-body">
                    <div class="card-header bg-body-tertiary fw-bold border-bottom d-flex justify-content-between align-items-center text-body-emphasis">
                        <span class="d-inline-flex align-items-center gap-2">
                            <i class="bi bi-credit-card-2-front text-primary"></i> <?= __('subscription_billing_overview') ?? 'Subscription & Billing' ?>
                        </span>
                        <a href="/dashboard" class="btn btn-xs btn-outline-primary py-0 px-2 small">
                            <?= __('manage') ?? 'Manage' ?>
                        </a>
                    </div>
                    <div class="card-body p-4">
                        <?php
                            $planName = $userLimits['plan_name'] ?? ($userPlan['name'] ?? 'Free Plan');
                            $planPrice = (float)($userLimits['price'] ?? ($userPlan['price'] ?? 0));
                            $billingCycle = ucfirst((string)($userLimits['billing_cycle'] ?? ($userPlan['billing_cycle'] ?? 'monthly')));
                            $rawExpiry = $userLimits['current_period_end'] ?? $userLimits['premium_expires_at'] ?? null;
                            $extraCredits = (int)($userLimits['extra_ai_credits'] ?? 0);
                        ?>
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 pb-3 border-bottom">
                            <div>
                                <small class="text-body-secondary d-block"><?= __('table_plan') ?? 'Plan' ?></small>
                                <h4 class="fw-bold mb-0 text-body-emphasis"><?= htmlspecialchars($planName) ?></h4>
                            </div>
                            <div class="text-end">
                                <span class="badge <?= $planPrice > 0 ? 'bg-warning text-dark' : 'bg-success' ?> px-3 py-2">
                                    <?= $planPrice > 0 ? ('€' . number_format($planPrice, 2) . ' / ' . htmlspecialchars($billingCycle)) : (__('free_plan_badge') ?? 'FREE PLAN') ?>
                                </span>
                            </div>
                        </div>

                        <div class="row g-2 small">
                            <div class="col-6">
                                <span class="text-body-secondary d-block"><?= __('expiration_date_header') ?? 'Expiration Date' ?></span>
                                <strong class="text-body-emphasis">
                                    <?= (!empty($rawExpiry) && $rawExpiry !== '0000-00-00 00:00:00') ? date('M d, Y', strtotime($rawExpiry)) : (($planPrice > 0) ? __('active_plan') : '-') ?>
                                </strong>
                            </div>
                            <div class="col-6">
                                <span class="text-body-secondary d-block"><?= __('extra_ai_credits_label') ?? 'Purchased AI Credits' ?></span>
                                <strong class="text-body-emphasis"><?= number_format($extraCredits) ?></strong>
                            </div>
                        </div>

                        <?php if (!empty($userLimits['has_pending_downgrade'])): ?>
                            <div class="alert alert-warning small mt-3 mb-0">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                <?= str_replace(
                                    ['{current}', '{pending}', '{date}'],
                                    [htmlspecialchars($planName), htmlspecialchars($userLimits['pending_plan_name'] ?? 'Free'), (!empty($rawExpiry) ? date('M d, Y', strtotime($rawExpiry)) : 'period end')],
                                    __('downgrade_notice_text')
                                ) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Payment Receipts Card -->
                <div class="card shadow-sm border bg-body">
                    <div class="card-header bg-body-tertiary fw-bold border-bottom d-flex justify-content-between align-items-center text-body-emphasis">
                        <span class="d-inline-flex align-items-center gap-2">
                            <i class="bi bi-receipt text-success"></i> <?= __('payment_receipts_title') ?? 'Payment Receipts' ?>
                        </span>
                        <span class="badge bg-secondary"><?= count($userReceipts) ?></span>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($userReceipts)): ?>
                            <div class="p-4 text-center text-body-secondary small">
                                <i class="bi bi-receipt-cutoff fs-3 d-block mb-2 opacity-50"></i>
                                <?= __('no_payment_receipts_yet') ?? 'No payment receipts available in your profile yet.' ?>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 small">
                                    <thead class="bg-body-tertiary">
                                        <tr>
                                            <th><?= __('receipt_number_header') ?? 'Receipt #' ?></th>
                                            <th><?= __('description_header') ?? 'Description' ?></th>
                                            <th><?= __('gateway_header') ?? 'Gateway' ?></th>
                                            <th><?= __('amount_header') ?? 'Amount' ?></th>
                                            <th class="text-end"><?= __('actions') ?? 'Actions' ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($userReceipts as $rcp): ?>
                                            <tr>
                                                <td>
                                                    <span class="fw-bold font-monospace d-block text-body-emphasis"><?= htmlspecialchars($rcp['receipt_number']) ?></span>
                                                    <small class="text-body-secondary"><?= date('M d, Y', strtotime($rcp['created_at'])) ?></small>
                                                </td>
                                                <td><?= htmlspecialchars($rcp['description']) ?></td>
                                                <td><span class="badge bg-body-secondary text-body border text-uppercase"><?= htmlspecialchars($rcp['gateway']) ?></span></td>
                                                <td class="fw-bold text-success">€<?= number_format((float)$rcp['amount'], 2) ?></td>
                                                <td class="text-end">
                                                    <a href="/billing/receipt/<?= (int)$rcp['id'] ?>" target="_blank" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1">
                                                        <i class="bi bi-printer"></i> <?= __('view_receipt') ?? 'View' ?>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

    </main>
</div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
