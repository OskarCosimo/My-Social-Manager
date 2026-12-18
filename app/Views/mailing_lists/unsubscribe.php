<?php
// app/Views/mailing_lists/unsubscribe.php

require_once __DIR__ . '/../../Core/Language.php';

$isEmbed = $isEmbed ?? (isset($_GET['embed']) && $_GET['embed'] === '1');
$embedTheme = $embedTheme ?? (in_array($_GET['theme'] ?? '', ['light', 'dark', 'auto'], true) ? $_GET['theme'] : 'auto');
$embedId = $embedId ?? preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['embed_id'] ?? ''));
$embedLang = $embedLang ?? '';
$htmlLang = $embedLang !== '' ? $embedLang : 'en';

if (file_exists(__DIR__ . '/../../Models/SystemSetting.php')) {
    require_once __DIR__ . '/../../Models/SystemSetting.php';
}

if (class_exists('SystemSetting')) {
    $settings = $settings ?? SystemSetting::getAll();
} elseif (class_exists('App\Models\SystemSetting')) {
    $settings = $settings ?? \App\Models\SystemSetting::getAll();
} else {
    $settings = $settings ?? [];
}

$turnstileEnabled = ($settings['enable_turnstile'] ?? '0') === '1';
$turnstileSiteKey = $settings['turnstile_site_key'] ?? '';
$turnstileTheme = ($embedTheme === 'dark' || $embedTheme === 'light') ? $embedTheme : 'auto';

$listHash = (string)($list['public_hash'] ?? '');
$listName = (string)($list['name'] ?? '');
$requireConfirmation = !empty($list['require_confirmation']);

$confirmEmailToken = (string)($confirmEmailToken ?? '');
$maskedEmail = (string)($maskedEmail ?? '');
$formChallengeToken = (string)($formChallengeToken ?? '');

$queryParams = [];
if ($isEmbed) {
    $queryParams['embed'] = '1';
    $queryParams['theme'] = $embedTheme;
    if ($embedId !== '') {
        $queryParams['embed_id'] = $embedId;
    }
}
if ($embedLang !== '') {
    $queryParams['lang'] = $embedLang;
}
$queryString = !empty($queryParams) ? ('?' . http_build_query($queryParams)) : '';

$formAction = $listHash !== '' ? ('/unsubscribe/' . rawurlencode($listHash) . $queryString) : '';
$subscribeUrl = $listHash !== '' ? ('/subscribe/' . rawurlencode($listHash) . $queryString) : '';
?>
<?php if (!$isEmbed): ?>
    <?php require_once __DIR__ . '/../partials/header.php'; ?>
<?php else: ?>
    <?php $initialThemeAttr = ($embedTheme === 'dark' || $embedTheme === 'light') ? $embedTheme : 'light'; ?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($htmlLang) ?>" data-bs-theme="<?= htmlspecialchars($initialThemeAttr) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars(__('unsubscribe_title')) ?><?= $listName !== '' ? ' - ' . htmlspecialchars($listName) : '' ?></title>
    <script>
        (function() {
            var requestedTheme = <?= json_encode($embedTheme) ?>;
            function applyEmbedTheme() {
                var resolved = requestedTheme;
                if (resolved !== 'light' && resolved !== 'dark') {
                    resolved = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
                }
                document.documentElement.setAttribute('data-bs-theme', resolved);
            }
            applyEmbedTheme();
            if (requestedTheme === 'auto' && window.matchMedia) {
                var mq = window.matchMedia('(prefers-color-scheme: dark)');
                if (typeof mq.addEventListener === 'function') {
                    mq.addEventListener('change', applyEmbedTheme);
                }
            }
        })();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        html, body {
            background: transparent !important;
            margin: 0;
            padding: 0;
            overflow-x: hidden;
        }
    </style>
</head>
<body>
<?php endif; ?>

<?php if (!$isEmbed && ($embedTheme === 'light' || $embedTheme === 'dark')): ?>
    <script>
        document.documentElement.setAttribute('data-bs-theme', <?= json_encode($embedTheme) ?>);
    </script>
<?php endif; ?>

<?php if ($turnstileEnabled && !empty($turnstileSiteKey) && $confirmEmailToken === '' && $formChallengeToken !== ''): ?>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
<?php endif; ?>

<div id="msm-unsubscribe-wrapper" class="<?= $isEmbed ? 'p-2 w-100' : 'container py-5' ?>" style="<?= $isEmbed ? 'max-width: 100%;' : 'max-width: 470px;' ?>">
    <div class="card shadow-sm border bg-body">
        <div class="card-body p-4 text-center">
            <h3 class="fw-bold mb-1 text-body-emphasis d-inline-flex align-items-center justify-content-center gap-2">
                <i class="bi bi-envelope-x text-danger"></i> <?= __('unsubscribe_title') ?>
            </h3>
            <?php if ($listName !== ''): ?>
                <p class="text-body-secondary mb-3"><?= htmlspecialchars($listName) ?></p>
            <?php else: ?>
                <div class="mb-3"></div>
            <?php endif; ?>

            <?php if (!empty($message)): ?>
                <div class="alert alert-success shadow-sm mb-0"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger shadow-sm"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <?php if (empty($message)): ?>
                <?php if ($confirmEmailToken !== ''): ?>
                    <p class="small text-body-secondary mb-3">
                        <?= str_replace('{email}', '<strong>' . htmlspecialchars($maskedEmail) . '</strong>', __('unsubscribe_confirm_prompt')) ?>
                    </p>
                    <form action="<?= htmlspecialchars($formAction) ?>" method="POST">
                        <input type="hidden" name="unsub_token" value="<?= htmlspecialchars($confirmEmailToken) ?>">
                        <button type="submit" class="btn btn-danger btn-lg w-100 d-inline-flex align-items-center justify-content-center gap-2">
                            <i class="bi bi-x-circle"></i> <?= __('unsubscribe_confirm_btn') ?>
                        </button>
                    </form>
                    <p class="small text-body-secondary mt-2 mb-0">
                        <i class="bi bi-clock me-1"></i> <?= __('unsubscribe_10min_notice') ?>
                    </p>
                <?php elseif ($formChallengeToken !== ''): ?>
                    <p class="small text-body-secondary mb-3">
                        <?= $requireConfirmation ? __('unsubscribe_public_optin_desc') : __('unsubscribe_public_desc') ?>
                    </p>
                    <form action="<?= htmlspecialchars($formAction) ?>" method="POST">
                        <input type="hidden" name="form_token" value="<?= htmlspecialchars($formChallengeToken) ?>">
                        <div class="mb-3">
                            <input
                                type="email"
                                name="email"
                                class="form-control form-control-lg"
                                placeholder="<?= htmlspecialchars(__('enter_email_address'), ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >
                        </div>

                        <?php if ($turnstileEnabled && !empty($turnstileSiteKey)): ?>
                            <div
                                class="cf-turnstile mb-3 d-flex justify-content-center"
                                data-sitekey="<?= htmlspecialchars($turnstileSiteKey) ?>"
                                data-theme="<?= htmlspecialchars($turnstileTheme) ?>"
                                <?= $embedLang !== '' ? 'data-language="' . htmlspecialchars($embedLang) . '"' : '' ?>
                            ></div>
                        <?php endif; ?>

                        <button type="submit" class="btn btn-danger btn-lg w-100 d-inline-flex align-items-center justify-content-center gap-2">
                            <i class="bi bi-box-arrow-right"></i> <?= __('unsubscribe_submit_btn') ?>
                        </button>
                    </form>
                    <p class="small text-body-secondary mt-2 mb-0">
                        <i class="bi bi-clock me-1"></i> <?= __('unsubscribe_10min_notice') ?>
                    </p>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($subscribeUrl !== ''): ?>
                <div class="mt-3 pt-2 border-top">
                    <a href="<?= htmlspecialchars($subscribeUrl) ?>" class="small text-body-secondary text-decoration-none d-inline-flex align-items-center gap-1">
                        <i class="bi bi-arrow-left"></i> <?= __('back_to_subscribe') ?>
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($isEmbed): ?>
    <script>
        (function() {
            var embedId = <?= json_encode($embedId) ?>;
            var wrapper = document.getElementById('msm-unsubscribe-wrapper');

            function notifyHeight() {
                if (!window.parent || window.parent === window || !wrapper) {
                    return;
                }
                var height = Math.ceil(wrapper.getBoundingClientRect().height);
                if (height > 0) {
                    window.parent.postMessage({
                        type: 'msm-embed-resize',
                        embedId: embedId,
                        height: height
                    }, '*');
                }
            }

            if (typeof ResizeObserver === 'function' && wrapper) {
                var ro = new ResizeObserver(notifyHeight);
                ro.observe(wrapper);
            }

            if (typeof MutationObserver === 'function' && wrapper) {
                var mo = new MutationObserver(notifyHeight);
                mo.observe(wrapper, { childList: true, subtree: true, attributes: true });
            }

            window.addEventListener('load', function() {
                notifyHeight();
                setTimeout(notifyHeight, 300);
                setTimeout(notifyHeight, 1000);
            });
            window.addEventListener('resize', notifyHeight);
            notifyHeight();
        })();
    </script>
</body>
</html>
<?php else: ?>
    <?php require_once __DIR__ . '/../partials/footer.php'; ?>
<?php endif; ?>
