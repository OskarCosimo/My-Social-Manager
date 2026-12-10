<?php
// app/Views/billing/receipt.php
if (!isset($_SESSION['user_id']) || !isset($tx)) {
    exit;
}

require_once __DIR__ . '/../../Models/SystemSetting.php';
$customLogo = SystemSetting::get('app_logo');
$appLogoUrl = !empty($customLogo) ? $customLogo : '/public/assets/images/mysocialmanager_logo.png';
$isAdmin = ($_SESSION['user_role'] ?? 'user') === 'admin';
$backUrl = $isAdmin ? '/admin/billing#transactions' : '/settings';

$currency = htmlspecialchars($tx['currency'] ?? 'EUR');
$amount = number_format((float)($tx['amount'] ?? 0), 2);
$paidDate = !empty($tx['created_at']) ? date('M d, Y H:i', strtotime($tx['created_at'])) : date('M d, Y H:i');
?>
<?php require_once __DIR__ . '/../partials/header.php'; ?>

<style>
    .receipt-container {
        max-width: 720px;
        margin: 40px auto;
    }
    @media print {
        body, html {
            background: #ffffff !important;
            color: #000000 !important;
        }
        .no-print {
            display: none !important;
        }
        .receipt-card {
            border: none !important;
            box-shadow: none !important;
            background: #ffffff !important;
            color: #000000 !important;
        }
        .receipt-card .text-body-secondary,
        .receipt-card .text-body-emphasis {
            color: #212529 !important;
        }
        .receipt-summary-box {
            background-color: #f8f9fa !important;
            border-color: #dee2e6 !important;
        }
    }
</style>

<div class="container receipt-container px-3">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i> <?= __('back') ?? 'Back' ?>
        </a>
        <button type="button" onclick="window.print()" class="btn btn-primary btn-sm fw-bold d-inline-flex align-items-center gap-1">
            <i class="bi bi-printer"></i> <?= __('print_save_pdf') ?? 'Print / Save PDF' ?>
        </button>
    </div>

    <div class="card shadow-sm border receipt-card bg-body">
        <div class="card-body p-4 p-md-5">
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 pb-4 mb-4 border-bottom">
                <div>
                    <div class="p-2 rounded bg-dark d-inline-block mb-2 no-print">
                        <img src="<?= htmlspecialchars($appLogoUrl) ?>" alt="Logo" style="max-height: 36px; object-fit: contain;">
                    </div>
                    <h3 class="fw-bold mb-1 text-body-emphasis"><?= htmlspecialchars(__('app_title') ?: 'My Social Manager') ?></h3>
                    <p class="text-body-secondary small mb-0">
                        <?= __('payment_receipt_non_fiscal') ?? 'Payment Receipt (Non-Fiscal Confirmation)' ?>
                    </p>
                </div>
                <div class="text-md-end">
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 text-uppercase mb-2 d-inline-block">
                        <i class="bi bi-check-circle-fill me-1"></i> <?= strtoupper(htmlspecialchars($tx['status'] ?? 'paid')) ?>
                    </span>
                    <div class="font-monospace fw-bold fs-5 text-body-emphasis">
                        <?= htmlspecialchars($tx['receipt_number']) ?>
                    </div>
                    <small class="text-body-secondary"><?= $paidDate ?></small>
                </div>
            </div>

            <!-- Customer & Gateway Meta -->
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div class="p-3 rounded border bg-body-tertiary receipt-summary-box h-100">
                        <small class="text-uppercase text-body-secondary fw-bold d-block mb-1" style="font-size: 0.72rem;">
                            <?= __('billed_to') ?? 'Customer Account' ?>
                        </small>
                        <div class="fw-bold text-body-emphasis"><?= htmlspecialchars($tx['user_email'] ?? '') ?></div>
                        <small class="text-body-secondary">User ID: #<?= (int)$tx['user_id'] ?></small>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 rounded border bg-body-tertiary receipt-summary-box h-100">
                        <small class="text-uppercase text-body-secondary fw-bold d-block mb-1" style="font-size: 0.72rem;">
                            <?= __('payment_method_details') ?? 'Payment Details' ?>
                        </small>
                        <div class="fw-bold text-body-emphasis text-uppercase"><?= htmlspecialchars($tx['gateway'] ?? 'stripe') ?></div>
                        <small class="text-body-secondary font-monospace text-break">
                            Ref: <?= htmlspecialchars($tx['gateway_transaction_id'] ?: '-') ?>
                        </small>
                    </div>
                </div>
            </div>

            <!-- Line Items Table -->
            <div class="table-responsive mb-4">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="bg-body-tertiary">
                        <tr>
                            <th><?= __('description_header') ?? 'Description' ?></th>
                            <th><?= __('cycle_header') ?? 'Cycle / Type' ?></th>
                            <th class="text-end"><?= __('amount_header') ?? 'Amount' ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                <div class="fw-semibold text-body-emphasis"><?= htmlspecialchars($tx['description']) ?></div>
                                <?php if (!empty($tx['period_end'])): ?>
                                    <small class="text-body-secondary d-block">
                                        <?= __('valid_until') ?? 'Valid until:' ?> <?= date('M d, Y', strtotime($tx['period_end'])) ?>
                                    </small>
                                <?php endif; ?>
                                <?php if (!empty($tx['credits_added'])): ?>
                                    <small class="text-body-secondary d-block">
                                        <?= __('credits_added_label') ?? 'AI Credits added:' ?> +<?= (int)$tx['credits_added'] ?>
                                    </small>
                                <?php endif; ?>
                            </td>
                            <td class="text-capitalize">
                                <?= htmlspecialchars($tx['billing_cycle'] ?: ($tx['transaction_type'] ?? 'one-time')) ?>
                            </td>
                            <td class="text-end fw-bold"><?= $currency ?> <?= $amount ?></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="2" class="text-end fs-5"><?= __('total_paid') ?? 'Total Paid' ?></th>
                            <th class="text-end fs-5 text-success"><?= $currency ?> <?= $amount ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="border-top pt-3 text-body-secondary small">
                <p class="mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    <?= __('receipt_footer_note') ?? 'This document confirms payment recorded on the platform. Official tax invoices, where applicable, are issued directly by the payment processor (Stripe / PayPal).' ?>
                </p>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
