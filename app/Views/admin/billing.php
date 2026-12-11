<?php
// app/Views/admin/billing.php
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') exit;

require_once __DIR__ . '/../../Models/Plan.php';
require_once __DIR__ . '/../../Models/SystemSetting.php';

$plans = $plans ?? Plan::getAll();
$payingUsers = $payingUsers ?? [];
$transactions = $transactions ?? [];
$paidPlans = $paidPlans ?? array_values(array_filter($plans, fn($p) => (float)($p['price'] ?? 0) > 0));
$hasPaidPlans = $hasPaidPlans ?? !empty($paidPlans);
$planNamesMap = $planNamesMap ?? [];
$planFilterId = $planFilterId ?? null;
$totalPayingUsers = $totalPayingUsers ?? count($payingUsers);
$activeSubscriptionsCount = $activeSubscriptionsCount ?? 0;
$totalRevenue = $totalRevenue ?? 0.00;

$rawPacks = SystemSetting::get('ai_credit_packs');
$aiPacks = $aiPacks ?? (!empty($rawPacks) ? json_decode($rawPacks, true) : [
    ['credits' => 100,  'price' => 5.00],
    ['credits' => 500,  'price' => 20.00],
    ['credits' => 1000, 'price' => 35.00]
]);

// Index transactions by user_id for fast lookup in the user details modal
$transactionsByUser = [];
foreach ($transactions as $txItem) {
    $uid = (int)$txItem['user_id'];
    $transactionsByUser[$uid][] = $txItem;
}
?>
<?php require_once __DIR__ . '/../partials/header.php'; ?>

<script>
window.showBillingTab = function(tabId, buttonElement) {
    var allButtons = document.querySelectorAll('#billingAdminTabs button');
    allButtons.forEach(function(btn) {
        btn.classList.remove('active');
        btn.setAttribute('aria-selected', 'false');
    });

    if (buttonElement) {
        buttonElement.classList.add('active');
        buttonElement.setAttribute('aria-selected', 'true');
    } else {
        var matchingBtn = document.querySelector('#billingAdminTabs button[data-tab-id="' + tabId + '"]');
        if (matchingBtn) {
            matchingBtn.classList.add('active');
            matchingBtn.setAttribute('aria-selected', 'true');
        }
    }

    var allPanes = document.querySelectorAll('#billingAdminTabsContent > .tab-pane');
    allPanes.forEach(function(pane) {
        pane.classList.remove('show', 'active');
        pane.style.display = 'none';
    });

    var targetPane = document.getElementById(tabId);
    if (targetPane) {
        targetPane.classList.add('show', 'active');
        targetPane.style.display = 'block';
    }

    if (history.replaceState) {
        history.replaceState(null, null, window.location.pathname + window.location.search + '#' + tabId);
    }

    // Adjust DataTables column widths when switching tabs
    if (typeof jQuery !== 'undefined' && jQuery.fn.DataTable) {
        jQuery.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
    }
};

window.checkBillingHash = function() {
    var rawHash = (window.location.hash || '').replace('#', '');
    if (rawHash && document.getElementById(rawHash)) {
        var btn = document.querySelector('#billingAdminTabs button[data-tab-id="' + rawHash + '"]');
        window.showBillingTab(rawHash, btn);
    }
};

window.addEventListener('hashchange', window.checkBillingHash);
document.addEventListener('DOMContentLoaded', window.checkBillingHash);
setTimeout(window.checkBillingHash, 50);
</script>

<div class="d-flex main-wrapper bg-body-tertiary min-vh-100">
    <?php 
        $activeMenu = 'billing'; 
        require __DIR__ . '/../partials/sidebar.php'; 
    ?>

    <main class="content-area w-100 p-4">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="m-0 fw-bold text-body-emphasis d-inline-flex align-items-center gap-2">
                    <i class="bi bi-credit-card-2-front text-primary"></i> <?= __('billing_and_plans_mgmt') ?? 'Billing & Plans Management' ?>
                </h2>
                <p class="text-body-secondary small mb-0 mt-1">
                    <?= __('billing_mgmt_subtitle') ?? 'Manage subscription plans, AI credit top-ups, paying subscribers, limits, and payment receipts.' ?>
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if ($hasPaidPlans || $totalPayingUsers > 0): ?>
                    <button type="button" class="btn btn-outline-primary shadow-sm d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#contactPremiumModal">
                        <i class="bi bi-envelope-paper-heart"></i> <?= __('contact_premium_users') ?? 'Contact Premium Users' ?>
                    </button>
                <?php endif; ?>
                <button type="button" class="btn btn-primary shadow-sm d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#createPlanModal">
                    <i class="bi bi-plus-circle"></i> <?= __('create_new_plan') ?? 'Create New Plan' ?>
                </button>
            </div>
        </div>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success shadow-sm border-0"><?= htmlspecialchars($_SESSION['success']) ?></div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger shadow-sm border-0"><?= htmlspecialchars($_SESSION['error']) ?></div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <!-- KPI Summary Row -->
        <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-4">
            <div class="col">
                <div class="card shadow-sm border bg-body h-100">
                    <div class="card-body d-flex align-items-center justify-content-between">
                        <div>
                            <small class="text-uppercase fw-bold text-body-secondary"><?= __('paid_plans_configured') ?? 'Paid Plans' ?></small>
                            <h3 class="fw-bold mb-0 text-body-emphasis"><?= count($paidPlans) ?></h3>
                        </div>
                        <div class="p-3 rounded bg-primary bg-opacity-10 text-primary">
                            <i class="bi bi-layers fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card shadow-sm border bg-body h-100">
                    <div class="card-body d-flex align-items-center justify-content-between">
                        <div>
                            <small class="text-uppercase fw-bold text-body-secondary"><?= __('paying_users_count') ?? 'Paying Users' ?></small>
                            <h3 class="fw-bold mb-0 text-body-emphasis"><?= (int)$totalPayingUsers ?></h3>
                        </div>
                        <div class="p-3 rounded bg-success bg-opacity-10 text-success">
                            <i class="bi bi-person-check-fill fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card shadow-sm border bg-body h-100">
                    <div class="card-body d-flex align-items-center justify-content-between">
                        <div>
                            <small class="text-uppercase fw-bold text-body-secondary"><?= __('active_paid_subs') ?? 'Active Paid Subs' ?></small>
                            <h3 class="fw-bold mb-0 text-body-emphasis"><?= (int)$activeSubscriptionsCount ?></h3>
                        </div>
                        <div class="p-3 rounded bg-warning bg-opacity-10 text-warning">
                            <i class="bi bi-star-fill fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="card shadow-sm border bg-body h-100">
                    <div class="card-body d-flex align-items-center justify-content-between">
                        <div>
                            <small class="text-uppercase fw-bold text-body-secondary"><?= __('recorded_revenue') ?? 'Recorded Revenue' ?></small>
                            <h3 class="fw-bold mb-0 text-success">€<?= number_format($totalRevenue, 2) ?></h3>
                        </div>
                        <div class="p-3 rounded bg-info bg-opacity-10 text-info">
                            <i class="bi bi-cash-coin fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <ul class="nav nav-tabs mb-4" id="billingAdminTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link active fw-bold d-inline-flex align-items-center gap-2" id="plans-tab" data-tab-id="plans" onclick="showBillingTab('plans', this)">
                    <i class="bi bi-card-checklist text-primary"></i> <?= __('existing_subscription_plans') ?? 'Subscription Plans & AI Packs' ?>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link fw-bold d-inline-flex align-items-center gap-2" id="paying-users-tab" data-tab-id="paying-users" onclick="showBillingTab('paying-users', this)">
                    <i class="bi bi-people-fill text-success"></i> <?= __('paying_users_tab') ?? 'Paying Users & Limits' ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle"><?= (int)$totalPayingUsers ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button type="button" class="nav-link fw-bold d-inline-flex align-items-center gap-2" id="transactions-tab" data-tab-id="transactions" onclick="showBillingTab('transactions', this)">
                    <i class="bi bi-receipt text-info"></i> <?= __('payment_history_receipts_tab') ?? 'Payment History & Receipts' ?>
                    <span class="badge bg-info-subtle text-info border border-info-subtle"><?= count($transactions) ?></span>
                </button>
            </li>
        </ul>

        <div class="tab-content" id="billingAdminTabsContent">

            <!-- TAB 1: SUBSCRIPTION PLANS & AI CREDIT PACKAGES -->
            <div class="tab-pane fade show active" id="plans" role="tabpanel" style="display: block;">
                <!-- PLANS TABLE -->
                <div class="card mb-4 shadow-sm border bg-body">
                    <div class="card-header bg-body-tertiary border-bottom fw-bold py-3">
                        <h5 class="mb-0 text-body-emphasis d-inline-flex align-items-center gap-2">
                            <i class="bi bi-card-checklist text-primary"></i> <?= __('existing_subscription_plans') ?? 'Existing Subscription Plans' ?>
                        </h5>
                    </div>
                    <div class="card-body p-4">
                        <div class="table-responsive">
                            <table id="plansTable" class="table table-striped table-hover align-middle dt-table w-100">
                                <thead>
                                    <tr>
                                        <th><?= __('table_id') ?? 'ID' ?></th>
                                        <th><?= __('plan_name_header') ?? 'Plan Name' ?></th>
                                        <th><?= __('group_code_header') ?? 'Group Code' ?></th>
                                        <th><?= __('price_header') ?? 'Price' ?></th>
                                        <th><?= __('cycle_header') ?? 'Cycle' ?></th>
                                        <th><?= __('team_members_header') ?? 'Team Limit' ?></th>
                                        <th><?= __('table_status') ?? 'Status' ?></th>
                                        <th class="text-end"><?= __('actions') ?? 'Actions' ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($plans as $plan): ?>
                                        <tr>
                                            <td><?= (int)$plan['id'] ?></td>
                                            <td>
                                                <strong class="text-body-emphasis"><?= htmlspecialchars($plan['name']) ?></strong>
                                                <?php if (!empty($plan['is_default'])): ?>
                                                    <span class="badge bg-success ms-1"><?= __('default_badge') ?? 'Default' ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($plan['is_hidden'])): ?>
                                                    <span class="badge bg-secondary ms-1"><?= __('status_hidden') ?? 'Hidden' ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td><code><?= htmlspecialchars($plan['plan_code'] ?? '-') ?></code></td>
                                            <td class="fw-bold">€<?= number_format((float)$plan['price'], 2) ?></td>
                                            <td>
                                                <span class="badge bg-info-subtle text-info border border-info-subtle">
                                                    <?= htmlspecialchars(__($plan['billing_cycle']) ?: ucfirst($plan['billing_cycle'])) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                    <?= (int)($plan['max_team_members'] ?? 0) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if (!empty($plan['is_hidden'])): ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle"><?= __('status_hidden') ?? 'Hidden' ?></span>
                                                <?php else: ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle"><?= __('status_visible') ?? 'Visible' ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                                <div class="d-flex justify-content-end gap-1">
                                                    <button class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" onclick='editPlan(<?= json_encode($plan) ?>)' data-bs-toggle="modal" data-bs-target="#editPlanModal" title="<?= __('edit') ?? 'Edit' ?>">
                                                        <i class="bi bi-pencil"></i> <?= __('edit') ?? 'Edit' ?>
                                                    </button>
                                                    <form action="/admin/plans/delete" method="POST" class="d-inline m-0" onsubmit="return confirm('<?= addslashes(__('confirm_delete_plan') ?? 'Are you sure you want to delete this plan?') ?>');">
                                                        <input type="hidden" name="id" value="<?= (int)$plan['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="<?= __('delete') ?? 'Delete' ?>">
                                                            <i class="bi bi-trash3"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- AI CREDITS TOP-UP PACKAGES SECTION -->
                <div class="card mb-5 shadow-sm border bg-body">
                    <div class="card-header bg-body-tertiary border-bottom fw-bold py-3">
                        <h5 class="mb-0 text-body-emphasis d-inline-flex align-items-center gap-2">
                            <i class="bi bi-stars text-primary"></i> <?= __('ai_credit_topup_packages') ?? 'AI Credit Top-Up Packages (One-Time Purchases)' ?>
                        </h5>
                    </div>
                    <div class="card-body p-4">
                        <p class="text-body-secondary small mb-4">
                            <?= __('ai_credit_topup_desc') ?? 'Configure available credit packages that users can purchase using Stripe or PayPal to top up their account balance.' ?>
                        </p>

                        <form action="/admin/billing/ai-packs" method="POST">
                            <div id="ai-packs-container">
                                <?php foreach ($aiPacks as $idx => $pack): ?>
                                    <div class="row g-3 align-items-end mb-3 pack-row">
                                        <div class="col-md-5">
                                            <label class="form-label small fw-bold"><?= __('credits_amount') ?? 'AI Credits' ?></label>
                                            <input type="number" name="pack_credits[]" class="form-control" value="<?= (int)$pack['credits'] ?>" required min="10">
                                        </div>
                                        <div class="col-md-5">
                                            <label class="form-label small fw-bold"><?= __('price_eur') ?? 'Price (€)' ?></label>
                                            <input type="number" step="0.01" name="pack_prices[]" class="form-control" value="<?= number_format((float)$pack['price'], 2, '.', '') ?>" required min="0.50">
                                        </div>
                                        <div class="col-md-2">
                                            <button type="button" class="btn btn-outline-danger w-100 remove-pack-btn">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top">
                                <button type="button" class="btn btn-outline-primary btn-sm" id="add-pack-btn">
                                    <i class="bi bi-plus-circle me-1"></i> <?= __('add_package') ?? 'Add Package' ?>
                                </button>
                                <button type="submit" class="btn btn-success fw-bold px-4">
                                    <?= __('save_packages') ?? 'Save Packages' ?>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- TAB 2: PAYING USERS & ACTIVE SUBSCRIPTIONS -->
            <div class="tab-pane fade" id="paying-users" role="tabpanel" style="display: none;">
                <?php if (!$hasPaidPlans && empty($payingUsers)): ?>
                    <div class="alert alert-info border shadow-sm d-flex align-items-center gap-3 p-4">
                        <i class="bi bi-info-circle-fill fs-3 flex-shrink-0"></i>
                        <div>
                            <h6 class="fw-bold mb-1"><?= __('no_paid_plans_set_title') ?? 'No Paid Plans Configured Yet' ?></h6>
                            <p class="mb-0 small">
                                <?= __('no_paid_plans_set_desc') ?? 'You currently have no subscription plans with a price greater than €0.00. Create a paid plan in the Plans tab to start tracking paying subscribers here.' ?>
                            </p>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card shadow-sm border bg-body mb-4">
                        <div class="card-header bg-body-tertiary border-bottom py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h5 class="mb-0 fw-bold text-body-emphasis d-inline-flex align-items-center gap-2">
                                <i class="bi bi-people-fill text-success"></i> <?= __('paying_users_directory') ?? 'Paying Users & Subscription Status' ?>
                            </h5>

                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <!-- Filter by Active Plan -->
                                <form action="/admin/billing#paying-users" method="GET" class="d-flex align-items-center gap-2 m-0">
                                    <select name="plan_filter" class="form-select form-select-sm" onchange="this.form.action='/admin/billing#paying-users'; this.form.submit();">
                                        <option value="0"><?= __('all_paid_and_payers') ?? 'All Paying Users' ?></option>
                                        <?php foreach ($plans as $p): ?>
                                            <?php if ((float)$p['price'] > 0 || (int)$p['id'] === (int)$planFilterId): ?>
                                                <option value="<?= (int)$p['id'] ?>" <?= (int)$planFilterId === (int)$p['id'] ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($p['name']) ?> (€<?= number_format((float)$p['price'], 2) ?>)
                                                </option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select>
                                </form>

                                <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#contactPremiumModal">
                                    <i class="bi bi-megaphone"></i> <?= __('contact_by_plan') ?? 'Email by Plan' ?>
                                </button>
                            </div>
                        </div>

                        <div class="card-body p-4">
                            <?php if (empty($payingUsers)): ?>
                                <div class="text-center py-5 text-body-secondary">
                                    <i class="bi bi-person-x fs-1 d-block mb-2 opacity-50"></i>
                                    <p class="mb-0"><?= __('no_paying_users_found') ?? 'No paying users or paid transactions found for the current filter.' ?></p>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table id="payingUsersTable" class="table table-striped table-hover align-middle dt-table w-100">
                                        <thead>
                                            <tr>
                                                <th><?= __('user_header') ?? 'User' ?></th>
                                                <th><?= __('active_subscription_header') ?? 'Plan & Price' ?></th>
                                                <th><?= __('gateway_revenue_header') ?? 'Gateway & Total Paid' ?></th>
                                                <th><?= __('duration_expiry_header') ?? 'Duration & Expiration' ?></th>
                                                <th><?= __('limits_usage_header') ?? 'Limits Used / Left' ?></th>
                                                <th class="text-end"><?= __('actions') ?? 'Actions' ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($payingUsers as $pu): ?>
                                                <?php
                                                    $uid = (int)$pu['id'];
                                                    $planPrice = (float)($pu['plan_price'] ?? 0);
                                                    $cycle = strtolower((string)($pu['billing_cycle'] ?? 'monthly'));
                                                    $rawExpiry = $pu['current_period_end'] ?: $pu['premium_expires_at'];
                                                    $hasExpiry = !empty($rawExpiry) && $rawExpiry !== '0000-00-00 00:00:00';
                                                    $expiryTs = $hasExpiry ? strtotime($rawExpiry) : null;
                                                    $daysLeft = $expiryTs !== null ? (int)ceil(($expiryTs - time()) / 86400) : null;

                                                    $aiTotal = (int)($pu['ai_credits_month'] ?? 0) + (int)($pu['extra_ai_credits'] ?? 0);
                                                    $aiUsed = (int)($pu['ai_credits_used'] ?? 0);
                                                    $aiRemaining = max(0, $aiTotal - $aiUsed);

                                                    $accountsUsed = (int)($pu['current_accounts'] ?? 0);
                                                    $accountsMax = (int)($pu['max_accounts'] ?? 0);
                                                    $postsUsed = (int)($pu['posts_used'] ?? 0);
                                                    $postsMax = (int)($pu['max_posts'] ?? 0);

                                                    $userTxs = $transactionsByUser[$uid] ?? [];
                                                ?>
                                                <tr>
                                                    <td>
                                                        <div class="fw-bold text-body-emphasis"><?= htmlspecialchars($pu['email']) ?></div>
                                                        <small class="text-body-secondary">
                                                            ID #<?= $uid ?>
                                                            <?php if (($pu['status'] ?? 'active') !== 'active'): ?>
                                                                <span class="badge bg-danger ms-1"><?= strtoupper(htmlspecialchars($pu['status'])) ?></span>
                                                            <?php endif; ?>
                                                        </small>
                                                    </td>
                                                    <td>
                                                        <span class="badge <?= $planPrice > 0 ? 'bg-primary' : 'bg-secondary' ?> mb-1">
                                                            <?= htmlspecialchars($pu['plan_name']) ?>
                                                        </span>
                                                        <div class="small fw-semibold">
                                                            €<?= number_format($planPrice, 2) ?> / <?= htmlspecialchars(ucfirst($cycle)) ?>
                                                        </div>
                                                        <?php if (!empty($pu['pending_downgrade_plan_id'])): ?>
                                                            <span class="badge bg-warning text-dark mt-1" style="font-size: 0.7rem;">
                                                                <i class="bi bi-arrow-down-circle"></i>
                                                                <?= __('downgrading_to') ?? 'Downgrading to' ?> <?= htmlspecialchars($planNamesMap[(int)$pu['pending_downgrade_plan_id']] ?? 'Free') ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-body-secondary text-body border text-uppercase mb-1">
                                                            <?= htmlspecialchars($pu['last_gateway'] ?? '-') ?>
                                                        </span>
                                                        <div class="small fw-bold text-success">
                                                            <?= __('total_paid_short') ?? 'Total:' ?> €<?= number_format((float)($pu['total_paid'] ?? 0), 2) ?>
                                                        </div>
                                                        <?php if (!empty($pu['stripe_subscription_id'])): ?>
                                                            <small class="text-body-secondary font-monospace d-block text-truncate" style="max-width: 150px;" title="<?= htmlspecialchars($pu['stripe_subscription_id']) ?>">
                                                                <?= htmlspecialchars($pu['stripe_subscription_id']) ?>
                                                            </small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($hasExpiry): ?>
                                                            <div class="fw-semibold font-monospace small text-body-emphasis">
                                                                <?= date('M d, Y', $expiryTs) ?>
                                                            </div>
                                                            <?php if ($daysLeft < 0): ?>
                                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                                    <?= __('status_expired') ?? 'Expired' ?>
                                                                </span>
                                                            <?php elseif ($daysLeft <= 5): ?>
                                                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle">
                                                                    <?= $daysLeft ?>d left
                                                                </span>
                                                            <?php else: ?>
                                                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                                    <?= $daysLeft ?>d left
                                                                </span>
                                                            <?php endif; ?>
                                                        <?php elseif ($planPrice > 0 && $cycle === 'lifetime'): ?>
                                                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                                <?= __('lifetime') ?? 'Lifetime' ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="text-body-secondary small">-</span>
                                                        <?php endif; ?>
                                                        <?php if (!empty($pu['last_payment_at'])): ?>
                                                            <small class="text-body-secondary d-block mt-1">
                                                                <?= __('last_paid') ?? 'Last:' ?> <?= date('M d, Y', strtotime($pu['last_payment_at'])) ?>
                                                            </small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td style="min-width: 190px;">
                                                        <div class="small">
                                                            <div class="d-flex justify-content-between">
                                                                <span class="text-body-secondary">Social:</span>
                                                                <strong class="text-body-emphasis"><?= $accountsUsed ?>/<?= $accountsMax ?></strong>
                                                            </div>
                                                            <div class="d-flex justify-content-between">
                                                                <span class="text-body-secondary">Posts:</span>
                                                                <strong class="text-body-emphasis"><?= $postsUsed ?>/<?= $postsMax ?></strong>
                                                            </div>
                                                            <div class="d-flex justify-content-between">
                                                                <span class="text-body-secondary">AI Credits:</span>
                                                                <strong class="text-body-emphasis"><?= $aiRemaining ?> left</strong>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="text-end">
                                                        <div class="d-flex justify-content-end flex-wrap gap-1">
                                                            <button type="button"
                                                                class="btn btn-sm btn-outline-info d-inline-flex align-items-center gap-1"
                                                                onclick='openUserBillingDetailsModal(<?= json_encode($pu) ?>, <?= json_encode($userTxs) ?>, <?= json_encode($planNamesMap) ?>)'
                                                                title="<?= __('view_limits_and_history') ?? 'Limits & History' ?>">
                                                                <i class="bi bi-bar-chart-line"></i> <?= __('limits_btn') ?? 'Limits' ?>
                                                            </button>
                                                            <button type="button"
                                                                class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1"
                                                                onclick='openManualReceiptModal(<?= $uid ?>, <?= json_encode($pu["email"]) ?>, <?= (int)$pu["plan_id"] ?>, <?= json_encode(number_format($planPrice, 2, ".", "")) ?>, <?= json_encode($pu["plan_name"]) ?>)'
                                                                title="<?= __('issue_send_receipt') ?? 'Issue / Send Receipt' ?>">
                                                                <i class="bi bi-receipt"></i>
                                                            </button>
                                                            <button type="button"
                                                                class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                                                                onclick='openContactSingleUserModal(<?= $uid ?>, <?= json_encode($pu["email"]) ?>, <?= json_encode($pu["plan_name"]) ?>)'
                                                                title="<?= __('contact_user') ?? 'Contact User' ?>">
                                                                <i class="bi bi-envelope"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- TAB 3: PAYMENT HISTORY & RECEIPTS -->
            <div class="tab-pane fade" id="transactions" role="tabpanel" style="display: none;">
                <div class="card shadow-sm border bg-body mb-4">
                    <div class="card-header bg-body-tertiary border-bottom py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h5 class="mb-0 fw-bold text-body-emphasis d-inline-flex align-items-center gap-2">
                            <i class="bi bi-receipt text-info"></i> <?= __('payment_history_receipts_tab') ?? 'Payment History & Receipts' ?>
                        </h5>
                        <button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#manualReceiptModal">
                            <i class="bi bi-plus-circle"></i> <?= __('create_manual_receipt') ?? 'Create Manual Receipt' ?>
                        </button>
                    </div>
                    <div class="card-body p-4">
                        <?php if (empty($transactions)): ?>
                            <div class="text-center py-5 text-body-secondary">
                                <i class="bi bi-receipt-cutoff fs-1 d-block mb-2 opacity-50"></i>
                                <p class="mb-0"><?= __('no_transactions_recorded_yet') ?? 'No payment transactions recorded yet. New Stripe/PayPal payments and manual receipts will appear here.' ?></p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table id="transactionsTable" class="table table-striped table-hover align-middle dt-table w-100">
                                    <thead>
                                        <tr>
                                            <th><?= __('receipt_number_header') ?? 'Receipt #' ?></th>
                                            <th><?= __('user_header') ?? 'User' ?></th>
                                            <th><?= __('description_header') ?? 'Description' ?></th>
                                            <th><?= __('gateway_header') ?? 'Gateway' ?></th>
                                            <th><?= __('amount_header') ?? 'Amount' ?></th>
                                            <th><?= __('delivery_status_header') ?? 'Profile / Email' ?></th>
                                            <th class="text-end"><?= __('actions') ?? 'Actions' ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($transactions as $tx): ?>
                                            <?php
                                                $inProfile = (int)($tx['receipt_sent_to_profile'] ?? 0) === 1;
                                                $emailedAt = $tx['receipt_emailed_at'] ?? null;
                                            ?>
                                            <tr>
                                                <td>
                                                    <span class="fw-bold font-monospace text-body-emphasis d-block">
                                                        <?= htmlspecialchars($tx['receipt_number']) ?>
                                                    </span>
                                                    <small class="text-body-secondary"><?= date('M d, Y H:i', strtotime($tx['created_at'])) ?></small>
                                                </td>
                                                <td>
                                                    <div class="fw-semibold text-body-emphasis"><?= htmlspecialchars($tx['user_email'] ?? '') ?></div>
                                                    <small class="text-body-secondary">ID #<?= (int)$tx['user_id'] ?></small>
                                                </td>
                                                <td>
                                                    <div class="fw-semibold"><?= htmlspecialchars($tx['description']) ?></div>
                                                    <span class="badge bg-body-secondary text-body border text-uppercase" style="font-size: 0.68rem;">
                                                        <?= htmlspecialchars($tx['transaction_type']) ?>
                                                    </span>
                                                    <?php if (!empty($tx['period_end'])): ?>
                                                        <small class="text-body-secondary ms-1">
                                                            Exp: <?= date('M d, Y', strtotime($tx['period_end'])) ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info-subtle text-info border border-info-subtle text-uppercase">
                                                        <?= htmlspecialchars($tx['gateway']) ?>
                                                    </span>
                                                    <?php if (!empty($tx['gateway_transaction_id'])): ?>
                                                        <small class="text-body-secondary font-monospace d-block text-truncate" style="max-width: 140px;" title="<?= htmlspecialchars($tx['gateway_transaction_id']) ?>">
                                                            <?= htmlspecialchars($tx['gateway_transaction_id']) ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="fw-bold text-success">
                                                    <?= htmlspecialchars($tx['currency'] ?? 'EUR') ?> <?= number_format((float)$tx['amount'], 2) ?>
                                                </td>
                                                <td>
                                                    <div class="d-flex flex-column gap-1">
                                                        <?php if ($inProfile): ?>
                                                            <span class="badge bg-success-subtle text-success border border-success-subtle w-auto align-self-start">
                                                                <i class="bi bi-person-check"></i> <?= __('visible_in_profile') ?? 'In User Profile' ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle w-auto align-self-start">
                                                                <i class="bi bi-eye-slash"></i> <?= __('hidden_in_profile') ?? 'Hidden in Profile' ?>
                                                            </span>
                                                        <?php endif; ?>

                                                        <?php if (!empty($emailedAt)): ?>
                                                            <small class="text-success">
                                                                <i class="bi bi-envelope-check"></i> <?= date('M d, Y', strtotime($emailedAt)) ?>
                                                            </small>
                                                        <?php else: ?>
                                                            <small class="text-body-secondary">
                                                                <i class="bi bi-envelope"></i> <?= __('not_emailed') ?? 'Not emailed' ?>
                                                            </small>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td class="text-end">
                                                    <div class="d-flex justify-content-end flex-wrap gap-1">
                                                        <a href="/billing/receipt/<?= (int)$tx['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="<?= __('view_receipt') ?? 'View / Print Receipt' ?>">
                                                            <i class="bi bi-printer"></i>
                                                        </a>
                                                        <form action="/admin/billing/receipt/toggle-profile" method="POST" class="d-inline m-0">
                                                            <input type="hidden" name="transaction_id" value="<?= (int)$tx['id'] ?>">
                                                            <input type="hidden" name="visible" value="<?= $inProfile ? '0' : '1' ?>">
                                                            <button type="submit" class="btn btn-sm <?= $inProfile ? 'btn-outline-warning' : 'btn-outline-success' ?>" title="<?= $inProfile ? (__('hide_from_profile') ?? 'Hide from Profile') : (__('send_to_profile') ?? 'Send to Profile') ?>">
                                                                <i class="bi <?= $inProfile ? 'bi-eye-slash' : 'bi-person-plus' ?>"></i>
                                                            </button>
                                                        </form>
                                                        <form action="/admin/billing/receipt/email" method="POST" class="d-inline m-0" onsubmit="return confirm('<?= addslashes(__('confirm_email_receipt') ?? 'Send this receipt via email to the user?') ?>');">
                                                            <input type="hidden" name="transaction_id" value="<?= (int)$tx['id'] ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-primary" title="<?= __('send_via_email') ?? 'Send via Email' ?>">
                                                                <i class="bi bi-envelope-arrow-up"></i>
                                                            </button>
                                                        </form>
                                                    </div>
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

<!-- MODAL: USER FULL LIMITS & TRANSACTIONS DETAILS -->
<div class="modal fade" id="userBillingDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border shadow bg-body">
            <div class="modal-header bg-body-tertiary border-bottom">
                <h5 class="modal-title fw-bold d-inline-flex align-items-center gap-2 text-body-emphasis">
                    <i class="bi bi-bar-chart-line text-info"></i>
                    <span id="detail_modal_title">User Quotas & Billing Details</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="p-3 rounded border bg-body-tertiary mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <div class="fw-bold fs-5 text-body-emphasis" id="detail_user_email">-</div>
                        <small class="text-body-secondary" id="detail_user_meta">-</small>
                    </div>
                    <div class="text-md-end">
                        <span class="badge bg-primary fs-6" id="detail_plan_badge">-</span>
                        <div class="small text-body-secondary mt-1" id="detail_expiry_text">-</div>
                    </div>
                </div>

                <h6 class="fw-bold text-body-emphasis mb-3">
                    <i class="bi bi-speedometer2 text-primary me-1"></i> <?= __('plan_limits_usage_remaining') ?? 'Plan Limits (Used / Remaining)' ?>
                </h6>
                <div class="row g-3 mb-4" id="detail_limits_grid"></div>

                <h6 class="fw-bold text-body-emphasis mb-2">
                    <i class="bi bi-receipt text-success me-1"></i> <?= __('user_transactions_history') ?? 'Payment History' ?>
                </h6>
                <div class="table-responsive border rounded">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="bg-body-tertiary">
                            <tr>
                                <th><?= __('receipt_number_header') ?? 'Receipt #' ?></th>
                                <th><?= __('description_header') ?? 'Description' ?></th>
                                <th><?= __('gateway_header') ?? 'Gateway' ?></th>
                                <th><?= __('amount_header') ?? 'Amount' ?></th>
                                <th class="text-end"><?= __('actions') ?? 'Actions' ?></th>
                            </tr>
                        </thead>
                        <tbody id="detail_transactions_tbody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-body-tertiary border-top">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('close') ?? 'Close' ?></button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: ISSUE MANUAL RECEIPT / SEND TO PROFILE & EMAIL -->
<div class="modal fade" id="manualReceiptModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="/admin/billing/receipt/create" method="POST" class="modal-content border shadow bg-body">
            <div class="modal-header bg-body-tertiary border-bottom">
                <h5 class="modal-title fw-bold d-inline-flex align-items-center gap-2 text-body-emphasis">
                    <i class="bi bi-receipt text-success"></i> <?= __('issue_payment_receipt') ?? 'Issue Payment Receipt' ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold"><?= __('select_user') ?? 'User' ?></label>
                    <select name="user_id" id="receipt_user_id" class="form-select" required>
                        <?php foreach ($payingUsers as $pu): ?>
                            <option value="<?= (int)$pu['id'] ?>">
                                #<?= (int)$pu['id'] ?> — <?= htmlspecialchars($pu['email']) ?> (<?= htmlspecialchars($pu['plan_name']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold"><?= __('transaction_type_label') ?? 'Type' ?></label>
                        <select name="transaction_type" class="form-select">
                            <option value="subscription"><?= __('subscription_type') ?? 'Subscription' ?></option>
                            <option value="ai_credits"><?= __('ai_credits_title') ?? 'AI Credits' ?></option>
                            <option value="manual"><?= __('manual') ?? 'Manual' ?></option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold"><?= __('gateway_header') ?? 'Gateway' ?></label>
                        <select name="gateway" class="form-select">
                            <option value="stripe">Stripe</option>
                            <option value="paypal">PayPal</option>
                            <option value="admin">Admin / Manual</option>
                        </select>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-md-7">
                        <label class="form-label small fw-bold"><?= __('table_plan') ?? 'Plan (Optional)' ?></label>
                        <select name="plan_id" id="receipt_plan_id" class="form-select">
                            <option value="0">-- None / Custom --</option>
                            <?php foreach ($plans as $pl): ?>
                                <option value="<?= (int)$pl['id'] ?>">
                                    <?= htmlspecialchars($pl['name']) ?> (€<?= number_format((float)$pl['price'], 2) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-bold"><?= __('price_eur') ?? 'Amount (€)' ?></label>
                        <input type="number" step="0.01" min="0" name="amount" id="receipt_amount" class="form-control" value="0.00" required>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold"><?= __('description_header') ?? 'Description' ?></label>
                    <input type="text" name="description" id="receipt_description" class="form-control" placeholder="e.g. Pro Plan (Monthly)">
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold"><?= __('gateway_reference_optional') ?? 'Gateway Reference ID (Optional)' ?></label>
                    <input type="text" name="gateway_transaction_id" class="form-control" placeholder="Auto-generated if left blank">
                </div>

                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="send_to_profile" id="receipt_send_to_profile" value="1" checked>
                    <label class="form-check-label small fw-bold" for="receipt_send_to_profile">
                        <?= __('publish_receipt_in_user_profile') ?? 'Show receipt in user Settings / Profile' ?>
                    </label>
                </div>

                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="send_email" id="receipt_send_email" value="1">
                    <label class="form-check-label small fw-bold" for="receipt_send_email">
                        <?= __('also_send_receipt_via_email') ?? 'Also send receipt immediately via Email' ?>
                    </label>
                </div>
            </div>
            <div class="modal-footer bg-body-tertiary border-top">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('cancel') ?? 'Cancel' ?></button>
                <button type="submit" class="btn btn-success fw-bold">
                    <i class="bi bi-check2-circle me-1"></i> <?= __('create_receipt_btn') ?? 'Generate Receipt' ?>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: CONTACT SINGLE PAYING USER -->
<div class="modal fade" id="contactSingleUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="contactSingleUserForm" action="/admin/billing/contact-user" method="POST" class="modal-content border shadow bg-body">
            <input type="hidden" name="user_id" id="contact_single_user_id">
            <div class="modal-header bg-body-tertiary border-bottom">
                <h5 class="modal-title fw-bold d-inline-flex align-items-center gap-2 text-body-emphasis">
                    <i class="bi bi-envelope text-primary"></i> <?= __('contact_paying_user') ?? 'Contact Paying User' ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-secondary small py-2 mb-3">
                    <strong><?= __('recipient_label') ?? 'Recipient:' ?></strong> <span id="contact_single_recipient_label">-</span>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold"><?= __('email_subject') ?? 'Email Subject' ?></label>
                    <input type="text" name="subject" class="form-control" required placeholder="e.g. Regarding your subscription">
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-bold"><?= __('message_body') ?? 'Message' ?></label>
                    <textarea name="message" class="form-control" rows="6" required placeholder="Write your message here..."></textarea>
                </div>
            </div>
            <div class="modal-footer bg-body-tertiary border-top">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('cancel') ?? 'Cancel' ?></button>
                <button type="submit" class="btn btn-primary fw-bold">
                    <i class="bi bi-send me-1"></i> <?= __('send_email_btn') ?? 'Send Email' ?>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: CONTACT PREMIUM / PAYING USERS BY PLAN -->
<div class="modal fade" id="contactPremiumModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form id="contactPremiumUsersForm" action="/admin/billing/contact-premium" method="POST" class="modal-content border shadow bg-body">
            <div class="modal-header bg-body-tertiary border-bottom">
                <h5 class="modal-title fw-bold d-inline-flex align-items-center gap-2 text-body-emphasis">
                    <i class="bi bi-envelope-paper-heart text-primary"></i> <?= __('contact_premium_users') ?? 'Contact Premium Users' ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold"><?= __('target_audience') ?? 'Target Audience' ?></label>
                        <select name="target_scope" id="broadcast_target_scope" class="form-select">
                            <option value="all_paid"><?= __('audience_all_paid_plans') ?? 'All Active Paid Plan Subscribers' ?></option>
                            <option value="specific_plan"><?= __('audience_specific_plan') ?? 'Users on a Specific Plan' ?></option>
                            <option value="all_payers"><?= __('audience_all_payers') ?? 'All Paying Customers (Incl. AI Credits)' ?></option>
                        </select>
                    </div>
                    <div class="col-md-6" id="broadcast_plan_select_box" style="display: none;">
                        <label class="form-label small fw-bold"><?= __('select_plan') ?? 'Select Plan' ?></label>
                        <select name="target_plan_id" class="form-select">
                            <?php foreach ($plans as $pl): ?>
                                <?php if ((float)$pl['price'] > 0): ?>
                                    <option value="<?= (int)$pl['id'] ?>">
                                        <?= htmlspecialchars($pl['name']) ?> (€<?= number_format((float)$pl['price'], 2) ?>/<?= htmlspecialchars($pl['billing_cycle']) ?>)
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold"><?= __('email_subject') ?? 'Email Subject' ?></label>
                    <input type="text" name="subject" class="form-control" required placeholder="e.g. Exclusive update for our Premium members">
                </div>

                <div class="mb-2">
                    <label class="form-label small fw-bold"><?= __('message_body') ?? 'Message' ?></label>
                    <textarea name="message" class="form-control" rows="7" required placeholder="Write your announcement here... You can use {plan} to insert the user's plan name."></textarea>
                    <div class="form-text small">
                        <?= __('broadcast_placeholder_hint') ?? 'Tip: Use {plan} inside your message to personalize it with each subscriber\'s active plan name.' ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-body-tertiary border-top">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('cancel') ?? 'Cancel' ?></button>
                <button type="submit" class="btn btn-primary fw-bold">
                    <i class="bi bi-send me-1"></i> <?= __('send_to_selected_users') ?? 'Send Email' ?>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Create Plan -->
<div class="modal fade" id="createPlanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="/admin/billing/plans/create" method="POST" class="modal-content text-start bg-body border shadow">
            <div class="modal-header bg-body-tertiary border-bottom">
                <h5 class="modal-title fw-bold d-inline-flex align-items-center gap-2 text-body-emphasis">
                    <i class="bi bi-plus-circle text-primary"></i> <?= __('create_new_subscription_plan') ?? 'Create New Subscription Plan' ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('close') ?? 'Close' ?>"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-bold"><?= __('plan_name_label') ?? 'Plan Name' ?></label>
                        <input type="text" name="name" class="form-control" required placeholder="e.g. Pro Plan">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold"><?= __('plan_group_code') ?? 'Plan Group Code' ?></label>
                        <input type="text" name="plan_code" class="form-control" placeholder="e.g. free, pro, ultra">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold"><?= __('stripe_price_id') ?? 'Stripe Price ID' ?></label>
                        <input type="text" name="stripe_price_id" class="form-control" placeholder="e.g. price_1Nxxx...">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-bold"><?= __('price_currency') ?? 'Price (€)' ?></label>
                        <input type="number" step="0.01" name="price" class="form-control" required value="0.00">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold"><?= __('billing_cycle') ?? 'Billing Cycle' ?></label>
                        <select name="billing_cycle" class="form-select">
                            <option value="monthly"><?= __('monthly') ?? 'Monthly' ?></option>
                            <option value="yearly"><?= __('yearly') ?? 'Yearly' ?></option>
                            <option value="lifetime"><?= __('lifetime') ?? 'Lifetime' ?></option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="is_default" id="create_is_default" value="1">
                            <label class="form-check-label fw-bold" for="create_is_default">
                                🌟 <?= __('set_as_default') ?? 'Set as Default' ?>
                            </label>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="is_hidden" id="create_is_hidden" value="1">
                            <label class="form-check-label fw-bold" for="create_is_hidden">
                                🙈 <?= __('hide_from_public_views') ?? 'Hide from Public Views' ?>
                            </label>
                        </div>
                    </div>

                    <hr class="my-3">
                    <h6 class="fw-bold text-body-secondary">📌 <?= __('section_social_limits') ?? 'Social Posting & Feed Limits' ?></h6>

                    <div class="col-md-3">
                        <label class="form-label small fw-bold"><?= __('max_social_accounts') ?? 'Max Social Accounts' ?></label>
                        <input type="number" name="max_accounts" class="form-control form-control-sm" value="5" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold"><?= __('max_posts') ?? 'Max Posts' ?></label>
                        <input type="number" name="max_posts" class="form-control form-control-sm" value="100" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold"><?= __('post_period') ?? 'Post Period' ?></label>
                        <select name="post_period" class="form-select form-select-sm">
                            <option value="daily"><?= __('daily') ?? 'Daily' ?></option>
                            <option value="monthly" selected><?= __('monthly') ?? 'Monthly' ?></option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold"><?= __('max_rss_feeds') ?? 'Max RSS Feeds' ?></label>
                        <input type="number" name="max_rss_feeds" class="form-control form-control-sm" value="5" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold"><?= __('max_rss_posts') ?? 'Max RSS Posts' ?></label>
                        <input type="number" name="max_rss_posts" class="form-control form-control-sm" value="50" required>
                    </div>

                    <div class="col-md-4 mt-3">
                        <label class="form-label small fw-bold text-primary"><?= __('max_channel_automations') ?? 'Max Channel Automations' ?></label>
                        <input type="number" name="max_channel_automations" class="form-control form-control-sm" value="5" required>
                    </div>
                    <div class="col-md-4 mt-3">
                        <label class="form-label small fw-bold text-primary"><?= __('max_channel_posts_label') ?? 'Max Channel Automation Posts' ?></label>
                        <input type="number" name="max_channel_posts" class="form-control form-control-sm" value="50" required>
                    </div>
                    <div class="col-md-4 mt-3">
                        <label class="form-label small fw-bold text-success"><?= __('max_team_members_label') ?? 'Max Team Members (0 = Disabled)' ?></label>
                        <input type="number" min="0" name="max_team_members" class="form-control form-control-sm" value="0" required>
                    </div>

                    <hr class="my-3">
                    <h6 class="fw-bold text-body-secondary">📧 <?= __('section_mailing_limits') ?? 'Mailing List Limits' ?></h6>

                    <div class="col-md-4">
                        <label class="form-label small fw-bold"><?= __('max_mailing_lists') ?? 'Max Mailing Lists' ?></label>
                        <input type="number" name="max_mailing_lists" class="form-control form-control-sm" value="1" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold"><?= __('max_subscribers_per_list_label') ?? 'Max Subscribers / List' ?></label>
                        <input type="number" name="max_subscribers_per_list" class="form-control form-control-sm" value="500" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold"><?= __('max_emails_per_month') ?? 'Max Emails / Month' ?></label>
                        <input type="number" name="max_emails_per_month" class="form-control form-control-sm" value="1000" required>
                    </div>

                    <hr class="my-3">
                    <h6 class="fw-bold text-body-secondary">🤖 <?= __('section_ai_limits') ?? 'AI Studio Limits' ?></h6>

                    <div class="col-md-3">
                        <label class="form-label small fw-bold"><?= __('ai_monthly_credits') ?? 'AI Credits Allowance' ?></label>
                        <input type="number" name="ai_credits_month" class="form-control form-control-sm" value="50" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold"><?= __('ai_credits_period') ?? 'Credits Period' ?></label>
                        <select name="ai_credits_period" class="form-select form-select-sm">
                            <option value="monthly" selected><?= __('monthly') ?? 'Monthly' ?></option>
                            <option value="daily"><?= __('daily') ?? 'Daily' ?></option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold"><?= __('ai_max_campaign_posts') ?? 'AI Max Campaign Posts' ?></label>
                        <input type="number" name="ai_max_campaign_posts" class="form-control form-control-sm" value="10" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold"><?= __('ai_max_daily_posts') ?? 'AI Max Daily Posts' ?></label>
                        <input type="number" name="ai_max_daily_posts" class="form-control form-control-sm" value="2" required>
                    </div>

                    <hr class="my-3">
                    <h6 class="fw-bold text-body-secondary">📁 <?= __('section_storage_limits') ?? 'Storage & Upload Limits' ?></h6>

                    <div class="col-md-6">
                        <label class="form-label small fw-bold"><?= __('max_storage_size') ?? 'Max Storage Size (e.g. 1GB, 500MB)' ?></label>
                        <input type="text" name="max_storage_size" class="form-control form-control-sm" value="1GB" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold"><?= __('max_upload_size') ?? 'Max Upload Size (e.g. 50MB, 10MB)' ?></label>
                        <input type="text" name="max_upload_size" class="form-control form-control-sm" value="50MB" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-body-tertiary border-top">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('cancel') ?? 'Cancel' ?></button>
                <button type="submit" class="btn btn-primary fw-bold"><?= __('save_plan') ?? 'Save Plan' ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Plan -->
<div class="modal fade" id="editPlanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="/admin/billing/plans/update" method="POST" class="modal-content text-start bg-body border shadow">
            <input type="hidden" name="id" id="edit_plan_id">
            <div class="modal-header bg-body-tertiary border-bottom">
                <h5 class="modal-title fw-bold d-inline-flex align-items-center gap-2 text-body-emphasis">
                    <i class="bi bi-pencil-square text-primary"></i> <?= __('edit_subscription_plan') ?? 'Edit Subscription Plan' ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('close') ?? 'Close' ?>"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-bold"><?= __('plan_name_label') ?? 'Plan Name' ?></label>
                        <input type="text" name="name" id="edit_name" class="form-control" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold"><?= __('plan_group_code') ?? 'Plan Group Code' ?></label>
                        <input type="text" name="plan_code" id="edit_plan_code" class="form-control" placeholder="e.g. free, pro, ultra">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold"><?= __('stripe_price_id') ?? 'Stripe Price ID' ?></label>
                        <input type="text" name="stripe_price_id" id="edit_stripe_price_id" class="form-control" placeholder="e.g. price_1Nxxx...">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-bold"><?= __('price_currency') ?? 'Price (€)' ?></label>
                        <input type="number" step="0.01" name="price" id="edit_price" class="form-control" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold"><?= __('billing_cycle') ?? 'Billing Cycle' ?></label>
                        <select name="billing_cycle" id="edit_billing_cycle" class="form-select">
                            <option value="monthly"><?= __('monthly') ?? 'Monthly' ?></option>
                            <option value="yearly"><?= __('yearly') ?? 'Yearly' ?></option>
                            <option value="lifetime"><?= __('lifetime') ?? 'Lifetime' ?></option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="is_default" id="edit_is_default" value="1">
                            <label class="form-check-label fw-bold" for="edit_is_default">
                                🌟 <?= __('set_as_default') ?? 'Set as Default' ?>
                            </label>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="is_hidden" id="edit_is_hidden" value="1">
                            <label class="form-check-label fw-bold" for="edit_is_hidden">
                                🙈 <?= __('hide_from_public_views') ?? 'Hide from Public Views' ?>
                            </label>
                        </div>
                    </div>

                    <hr class="my-3">
                    <h6 class="fw-bold text-body-secondary">📌 <?= __('section_social_limits') ?? 'Social Posting & Feed Limits' ?></h6>

                    <div class="col-md-3">
                        <label class="form-label small fw-bold"><?= __('max_social_accounts') ?? 'Max Social Accounts' ?></label>
                        <input type="number" name="max_accounts" id="edit_max_accounts" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold"><?= __('max_posts') ?? 'Max Posts' ?></label>
                        <input type="number" name="max_posts" id="edit_max_posts" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold"><?= __('post_period') ?? 'Post Period' ?></label>
                        <select name="post_period" id="edit_post_period" class="form-select form-select-sm">
                            <option value="daily"><?= __('daily') ?? 'Daily' ?></option>
                            <option value="monthly"><?= __('monthly') ?? 'Monthly' ?></option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold"><?= __('max_rss_feeds') ?? 'Max RSS Feeds' ?></label>
                        <input type="number" name="max_rss_feeds" id="edit_max_rss_feeds" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold"><?= __('max_rss_posts') ?? 'Max RSS Posts' ?></label>
                        <input type="number" name="max_rss_posts" id="edit_max_rss_posts" class="form-control form-control-sm" required>
                    </div>

                    <div class="col-md-4 mt-3">
                        <label class="form-label small fw-bold text-primary"><?= __('max_channel_automations') ?? 'Max Channel Automations' ?></label>
                        <input type="number" name="max_channel_automations" id="edit_max_channel_automations" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4 mt-3">
                        <label class="form-label small fw-bold text-primary"><?= __('max_channel_posts_label') ?? 'Max Channel Automation Posts' ?></label>
                        <input type="number" name="max_channel_posts" id="edit_max_channel_posts" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4 mt-3">
                        <label class="form-label small fw-bold text-success"><?= __('max_team_members_label') ?? 'Max Team Members (0 = Disabled)' ?></label>
                        <input type="number" min="0" name="max_team_members" id="edit_max_team_members" class="form-control form-control-sm" required>
                    </div>

                    <hr class="my-3">
                    <h6 class="fw-bold text-body-secondary">📧 <?= __('section_mailing_limits') ?? 'Mailing List Limits' ?></h6>

                    <div class="col-md-4">
                        <label class="form-label small fw-bold"><?= __('max_mailing_lists') ?? 'Max Mailing Lists' ?></label>
                        <input type="number" name="max_mailing_lists" id="edit_max_mailing_lists" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold"><?= __('max_subscribers_per_list_label') ?? 'Max Subscribers / List' ?></label>
                        <input type="number" name="max_subscribers_per_list" id="edit_max_subscribers_per_list" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold"><?= __('max_emails_per_month') ?? 'Max Emails / Month' ?></label>
                        <input type="number" name="max_emails_per_month" id="edit_max_emails_per_month" class="form-control form-control-sm" required>
                    </div>

                    <hr class="my-3">
                    <h6 class="fw-bold text-body-secondary">🤖 <?= __('section_ai_limits') ?? 'AI Studio Limits' ?></h6>

                    <div class="col-md-3">
                        <label class="form-label small fw-bold"><?= __('ai_monthly_credits') ?? 'AI Credits Allowance' ?></label>
                        <input type="number" name="ai_credits_month" id="edit_ai_credits_month" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold"><?= __('ai_credits_period') ?? 'Credits Period' ?></label>
                        <select name="ai_credits_period" id="edit_ai_credits_period" class="form-select form-select-sm">
                            <option value="monthly"><?= __('monthly') ?? 'Monthly' ?></option>
                            <option value="daily"><?= __('daily') ?? 'Daily' ?></option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold"><?= __('ai_max_campaign_posts') ?? 'AI Max Campaign Posts' ?></label>
                        <input type="number" name="ai_max_campaign_posts" id="edit_ai_max_campaign_posts" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold"><?= __('ai_max_daily_posts') ?? 'AI Max Daily Posts' ?></label>
                        <input type="number" name="ai_max_daily_posts" id="edit_ai_max_daily_posts" class="form-control form-control-sm" required>
                    </div>

                    <hr class="my-3">
                    <h6 class="fw-bold text-body-secondary">📁 <?= __('section_storage_limits') ?? 'Storage & Upload Limits' ?></h6>

                    <div class="col-md-6">
                        <label class="form-label small fw-bold"><?= __('max_storage_size') ?? 'Max Storage Size (e.g. 1GB, 500MB)' ?></label>
                        <input type="text" name="max_storage_size" id="edit_max_storage_size" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold"><?= __('max_upload_size') ?? 'Max Upload Size (e.g. 50MB, 10MB)' ?></label>
                        <input type="text" name="max_upload_size" id="edit_max_upload_size" class="form-control form-control-sm" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-body-tertiary border-top">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('cancel') ?? 'Cancel' ?></button>
                <button type="submit" class="btn btn-primary fw-bold"><?= __('update_plan') ?? 'Update Plan' ?></button>
            </div>
        </form>
    </div>
</div>

<script>
    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function editPlan(plan) {
        document.getElementById('edit_plan_id').value = plan.id || '';
        document.getElementById('edit_name').value = plan.name || '';
        document.getElementById('edit_plan_code').value = plan.plan_code || '';
        document.getElementById('edit_stripe_price_id').value = plan.stripe_price_id || '';
        document.getElementById('edit_price').value = plan.price || 0;
        document.getElementById('edit_billing_cycle').value = plan.billing_cycle || 'monthly';
        document.getElementById('edit_max_accounts').value = plan.max_accounts || 1;
        document.getElementById('edit_max_posts').value = plan.max_posts || 10;
        document.getElementById('edit_post_period').value = plan.post_period || 'monthly';
        document.getElementById('edit_max_rss_feeds').value = plan.max_rss_feeds !== undefined ? plan.max_rss_feeds : 5;
        document.getElementById('edit_max_rss_posts').value = plan.max_rss_posts !== undefined ? plan.max_rss_posts : 50;
        document.getElementById('edit_max_channel_automations').value = plan.max_channel_automations !== undefined ? plan.max_channel_automations : 5;
        document.getElementById('edit_max_channel_posts').value = plan.max_channel_posts !== undefined ? plan.max_channel_posts : 50;
        document.getElementById('edit_max_team_members').value = plan.max_team_members !== undefined ? plan.max_team_members : 0;
        document.getElementById('edit_ai_credits_month').value = plan.ai_credits_month || 0;
        document.getElementById('edit_ai_credits_period').value = plan.ai_credits_period || 'monthly';
        document.getElementById('edit_ai_max_campaign_posts').value = plan.ai_max_campaign_posts || 0;
        document.getElementById('edit_ai_max_daily_posts').value = plan.ai_max_daily_posts || 0;
        document.getElementById('edit_max_storage_size').value = plan.max_storage_size || '1GB';
        document.getElementById('edit_max_upload_size').value = plan.max_upload_size || '50MB';

        document.getElementById('edit_max_mailing_lists').value = plan.max_mailing_lists || 0;
        document.getElementById('edit_max_subscribers_per_list').value = plan.max_subscribers_per_list || 0;
        document.getElementById('edit_max_emails_per_month').value = plan.max_emails_per_month || 0;

        document.getElementById('edit_is_default').checked = parseInt(plan.is_default || 0) === 1;
        document.getElementById('edit_is_hidden').checked = parseInt(plan.is_hidden || 0) === 1;
    }

    function openUserBillingDetailsModal(user, transactions, planNamesMap) {
        document.getElementById('detail_user_email').textContent = user.email || '';
        document.getElementById('detail_user_meta').textContent = 'User #' + user.id + ' • Gateway: ' + (user.last_gateway || '-').toUpperCase() + ' • Total Paid: €' + parseFloat(user.total_paid || 0).toFixed(2);
        document.getElementById('detail_plan_badge').textContent = (user.plan_name || 'Plan') + ' (€' + parseFloat(user.plan_price || 0).toFixed(2) + '/' + (user.billing_cycle || 'monthly') + ')';

        var expiryStr = user.current_period_end || user.premium_expires_at || '';
        var expiryText = expiryStr ? ('Expires: ' + expiryStr) : 'No expiration date';
        if (user.pending_downgrade_plan_id && planNamesMap[user.pending_downgrade_plan_id]) {
            expiryText += ' (Scheduled downgrade to ' + planNamesMap[user.pending_downgrade_plan_id] + ')';
        }
        document.getElementById('detail_expiry_text').textContent = expiryText;

        var aiTotal = parseInt(user.ai_credits_month || 0) + parseInt(user.extra_ai_credits || 0);
        var quotas = [
            { label: 'Social Accounts', used: parseInt(user.current_accounts || 0), max: parseInt(user.max_accounts || 0), color: 'primary' },
            { label: 'Posts (' + (user.post_period || 'monthly') + ')', used: parseInt(user.posts_used || 0), max: parseInt(user.max_posts || 0), color: 'success' },
            { label: 'RSS Feeds', used: parseInt(user.current_rss_feeds || 0), max: parseInt(user.max_rss_feeds || 0), color: 'info' },
            { label: 'RSS Posts', used: parseInt(user.rss_posts_used || 0), max: parseInt(user.max_rss_posts || 0), color: 'info' },
            { label: 'Channel Automations', used: parseInt(user.current_channel_automations || 0), max: parseInt(user.max_channel_automations || 0), color: 'primary' },
            { label: 'Channel Posts', used: parseInt(user.channel_posts_used || 0), max: parseInt(user.max_channel_posts || 0), color: 'primary' },
            { label: 'AI Credits (Plan + Extra: ' + parseInt(user.extra_ai_credits || 0) + ')', used: parseInt(user.ai_credits_used || 0), max: aiTotal, color: 'warning' },
            { label: 'Mailing Lists', used: parseInt(user.current_mailing_lists || 0), max: parseInt(user.max_mailing_lists || 0), color: 'danger' },
            { label: 'Monthly Emails', used: parseInt(user.emails_sent_month || 0), max: parseInt(user.max_emails_per_month || 0), color: 'danger' }
        ];

        var gridHtml = '';
        quotas.forEach(function(q) {
            var remaining = Math.max(0, q.max - q.used);
            var pct = q.max > 0 ? Math.min(100, Math.round((q.used / q.max) * 100)) : 0;
            gridHtml += '<div class="col-md-6">' +
                '<div class="p-2 border rounded bg-body-tertiary">' +
                    '<div class="d-flex justify-content-between small mb-1">' +
                        '<span class="fw-semibold text-body-emphasis">' + escapeHtml(q.label) + '</span>' +
                        '<span><strong>' + q.used + '</strong> / ' + q.max + ' <span class="text-success">(' + remaining + ' left)</span></span>' +
                    '</div>' +
                    '<div class="progress" style="height: 6px;">' +
                        '<div class="progress-bar bg-' + q.color + '" style="width: ' + pct + '%"></div>' +
                    '</div>' +
                '</div>' +
            '</div>';
        });

        gridHtml += '<div class="col-12"><div class="p-2 border rounded bg-body-tertiary small d-flex flex-wrap justify-content-between gap-2">' +
            '<span><strong>Storage Limit:</strong> ' + escapeHtml(user.max_storage_size || '1GB') + '</span>' +
            '<span><strong>Max Upload Size:</strong> ' + escapeHtml(user.max_upload_size || '50MB') + '</span>' +
            '<span><strong>Max Subs / List:</strong> ' + parseInt(user.max_subscribers_per_list || 0) + '</span>' +
            '<span><strong>Max Team Members:</strong> ' + parseInt(user.max_team_members || 0) + '</span>' +
        '</div></div>';

        document.getElementById('detail_limits_grid').innerHTML = gridHtml;

        var tbody = document.getElementById('detail_transactions_tbody');
        if (!transactions || transactions.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-body-secondary py-3">No recorded transactions for this user yet.</td></tr>';
        } else {
            var rowsHtml = '';
            transactions.forEach(function(tx) {
                rowsHtml += '<tr>' +
                    '<td class="font-monospace fw-bold">' + escapeHtml(tx.receipt_number) + '</td>' +
                    '<td>' + escapeHtml(tx.description) + '</td>' +
                    '<td class="text-uppercase">' + escapeHtml(tx.gateway) + '</td>' +
                    '<td class="fw-bold text-success">' + escapeHtml(tx.currency || 'EUR') + ' ' + parseFloat(tx.amount || 0).toFixed(2) + '</td>' +
                    '<td class="text-end"><a href="/billing/receipt/' + parseInt(tx.id) + '" target="_blank" class="btn btn-xs btn-outline-primary py-0 px-2">View</a></td>' +
                '</tr>';
            });
            tbody.innerHTML = rowsHtml;
        }

        var modal = new bootstrap.Modal(document.getElementById('userBillingDetailsModal'));
        modal.show();
    }

    function openContactSingleUserModal(userId, email, planName) {
        document.getElementById('contact_single_user_id').value = userId;
        document.getElementById('contact_single_recipient_label').textContent = email + ' (' + (planName || 'Plan') + ')';
        var modal = new bootstrap.Modal(document.getElementById('contactSingleUserModal'));
        modal.show();
    }

    function openManualReceiptModal(userId, email, planId, planPrice, planName) {
        var userSelect = document.getElementById('receipt_user_id');
        if (userSelect) userSelect.value = userId;
        var planSelect = document.getElementById('receipt_plan_id');
        if (planSelect) planSelect.value = planId;
        var amountInput = document.getElementById('receipt_amount');
        if (amountInput) amountInput.value = planPrice || '0.00';
        var descInput = document.getElementById('receipt_description');
        if (descInput) descInput.value = planName ? (planName + ' Payment Receipt') : '';

        var modal = new bootstrap.Modal(document.getElementById('manualReceiptModal'));
        modal.show();
    }

    document.addEventListener('DOMContentLoaded', function() {
        // Dynamic Pack Adder
        var addPackBtn = document.getElementById('add-pack-btn');
        if (addPackBtn) {
            addPackBtn.addEventListener('click', function() {
                const container = document.getElementById('ai-packs-container');
                const row = document.createElement('div');
                row.className = 'row g-3 align-items-end mb-3 pack-row';
                row.innerHTML = `
                    <div class="col-md-5">
                        <input type="number" name="pack_credits[]" class="form-control" placeholder="100" required min="10">
                    </div>
                    <div class="col-md-5">
                        <input type="number" step="0.01" name="pack_prices[]" class="form-control" placeholder="5.00" required min="0.50">
                    </div>
                    <div class="col-md-2">
                        <button type="button" class="btn btn-outline-danger w-100 remove-pack-btn">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                `;
                container.appendChild(row);
            });
        }

        document.addEventListener('click', function(e) {
            if (e.target.closest('.remove-pack-btn')) {
                const rows = document.querySelectorAll('.pack-row');
                if (rows.length > 1) {
                    e.target.closest('.pack-row').remove();
                } else {
                    alert('At least one package is required.');
                }
            }
        });

        // Toggle specific plan dropdown in broadcast modal
        var scopeSelect = document.getElementById('broadcast_target_scope');
        var planBox = document.getElementById('broadcast_plan_select_box');
        if (scopeSelect && planBox) {
            scopeSelect.addEventListener('change', function() {
                planBox.style.display = (this.value === 'specific_plan') ? 'block' : 'none';
            });
        }

        // Encode email subjects/messages in base64 to prevent WAF false positives
        ['contactSingleUserForm', 'contactPremiumUsersForm'].forEach(function(formId) {
            var form = document.getElementById(formId);
            if (!form) return;
            form.addEventListener('submit', function() {
                ['subject', 'message'].forEach(function(fieldName) {
                    var input = form.querySelector('[name="' + fieldName + '"]');
                    if (input && !input.disabled) {
                        var hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = fieldName + '_b64';
                        hidden.value = btoa(unescape(encodeURIComponent(input.value)));
                        form.appendChild(hidden);
                        input.disabled = true;
                    }
                });
            });
        });
    });
</script>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
