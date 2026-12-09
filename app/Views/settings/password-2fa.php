<?php // app/Views/settings/password-2fa.php
if (!isset($_SESSION['user_id'])) exit;
?>
<?php require_once __DIR__ . '/../partials/header.php'; ?>

<div class="d-flex main-wrapper bg-body-tertiary min-vh-100">

    <?php
    $activeMenu = 'settings';
    require __DIR__ . '/../partials/sidebar.php';
    ?>

    <main class="content-area w-100 p-4">
        <div class="card shadow-sm border-0 bg-body" style="max-width: 460px;">
            <div class="card-body p-4 text-center">
                <div class="mb-3">
                    <i class="bi bi-shield-lock-fill text-primary fs-1"></i>
                </div>
                <h3 class="h4 fw-bold mb-2 text-body-emphasis"><?= __('two_factor_authentication') ?></h3>
                <p class="text-body-secondary small mb-4"><?= __('enter_6_digit_code') ?></p>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger small border-0 shadow-sm"><?= htmlspecialchars($_SESSION['error']) ?></div>
                    <?php unset($_SESSION['error']); ?>
                <?php endif; ?>

                <form action="/settings/password/2fa" method="POST">
                    <!-- 6-digit TOTP verification code -->
                    <div class="mb-3">
                        <input type="text" name="code" class="form-control text-center fs-4" placeholder="000000" maxlength="6" required autofocus autocomplete="off">
                    </div>
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary d-inline-flex align-items-center justify-content-center gap-1">
                            <i class="bi bi-shield-check"></i> <?= __('change_password') ?>
                        </button>
                        <a href="/settings" class="btn btn-outline-secondary btn-sm"><?= __('cancel') ?></a>
                    </div>
                </form>
            </div>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
