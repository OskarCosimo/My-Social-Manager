<?php
// app/Views/mailing_lists/subscribe.php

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

$allowSubscriberLanguage = !empty($list['allow_subscriber_language']);
$subscriberLangOptions = [];
$defaultSubscriberLang = 'en';
if ($allowSubscriberLanguage) {
    $subscriberLangOptions = Language::getEnabledLanguages();
    if (!in_array('en', $subscriberLangOptions, true)) {
        array_unshift($subscriberLangOptions, 'en');
    }
    $defaultSubscriberLang = ($embedLang !== '' && in_array($embedLang, $subscriberLangOptions, true)) ? $embedLang : 'en';
}

$langDisplayNames = [
    'en' => 'English',
    'it' => 'Italiano',
    'es' => 'Español',
    'fr' => 'Français',
    'de' => 'Deutsch',
    'pt' => 'Português',
    'nl' => 'Nederlands',
    'pl' => 'Polski',
    'ru' => 'Русский',
    'uk' => 'Українська',
    'ro' => 'Română',
    'tr' => 'Türkçe',
    'ar' => 'العربية',
    'zh' => '中文',
    'ja' => '日本語',
    'ko' => '한국어'
];

// Determine form action and target so paid checkouts escape the iframe cleanly
$isPaidList = !empty($list['is_paid']);
$formAction = '';
$formTarget = '';
if ($isEmbed && $isPaidList) {
    $formAction = '/subscribe/' . rawurlencode($list['public_hash']);
    if ($embedLang !== '') {
        $formAction .= '?lang=' . rawurlencode($embedLang);
    }
    $formTarget = ' target="_top"';
}

// Build public unsubscribe link preserving embed and language parameters
$unsubscribeParams = [];
if ($isEmbed) {
    $unsubscribeParams['embed'] = '1';
    $unsubscribeParams['theme'] = $embedTheme;
    if ($embedId !== '') {
        $unsubscribeParams['embed_id'] = $embedId;
    }
}
if ($embedLang !== '') {
    $unsubscribeParams['lang'] = $embedLang;
}
$unsubscribeUrl = '/unsubscribe/' . rawurlencode((string)$list['public_hash']);
if (!empty($unsubscribeParams)) {
    $unsubscribeUrl .= '?' . http_build_query($unsubscribeParams);
}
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
    <title><?= htmlspecialchars($list['name']) ?></title>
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

<?php if ($turnstileEnabled && !empty($turnstileSiteKey)): ?>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
<?php endif; ?>

<div id="msm-subscribe-wrapper" class="<?= $isEmbed ? 'p-2 w-100' : 'container py-5' ?>" style="<?= $isEmbed ? 'max-width: 100%;' : 'max-width: 450px;' ?>">
    <div class="card shadow-sm border bg-body">
        <div class="card-body p-4 text-center">
            <h3 class="fw-bold mb-1 text-body-emphasis d-inline-flex align-items-center justify-content-center gap-2">
                <i class="bi bi-envelope-paper text-primary"></i> <?= __('subscribe_title') ?>
            </h3>
            <p class="text-body-secondary mb-3"><?= htmlspecialchars($list['name']) ?></p>

            <?php if ($isPaidList): ?>
                <div class="alert alert-info py-2 fw-bold mb-3 d-inline-flex align-items-center justify-content-center gap-1 w-100">
                    <i class="bi bi-credit-card"></i>
                    Price: <?= number_format((float)$list['price'], 2) ?> <?= htmlspecialchars($list['currency']) ?>
                    <?= $list['payment_type'] === 'subscription' ? '/ ' . htmlspecialchars($list['billing_period']) : '(' . __('one_time_fee') . ')' ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($message)): ?>
                <div class="alert alert-success shadow-sm mb-0"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger shadow-sm"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <?php if (empty($message)): ?>
                <form action="<?= htmlspecialchars($formAction) ?>" method="POST"<?= $formTarget ?>>
                    <div class="mb-3">
                        <input type="email" name="email" class="form-control form-control-lg" placeholder="<?= htmlspecialchars(__('enter_email_address'), ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <?php if ($allowSubscriberLanguage): ?>
                        <div class="mb-3 text-start">
                            <label for="subscriber-language-select" class="form-label small fw-semibold text-body-secondary mb-1 d-inline-flex align-items-center gap-1">
                                <i class="bi bi-translate"></i> <?= __('preferred_email_language') ?>
                            </label>
                            <select name="subscriber_language" id="subscriber-language-select" class="form-select">
                                <?php foreach ($subscriberLangOptions as $langOpt):
                                    $codeLower = strtolower((string)$langOpt);
                                    $label = strtoupper($codeLower);
                                    if (isset($langDisplayNames[$codeLower])) {
                                        $label .= ' — ' . $langDisplayNames[$codeLower];
                                    }
                                ?>
                                    <option value="<?= htmlspecialchars($codeLower) ?>" <?= $codeLower === $defaultSubscriberLang ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <?php if ($turnstileEnabled && !empty($turnstileSiteKey)): ?>
                        <div
                            class="cf-turnstile mb-3 d-flex justify-content-center"
                            data-sitekey="<?= htmlspecialchars($turnstileSiteKey) ?>"
                            data-theme="<?= htmlspecialchars($turnstileTheme) ?>"
                            <?= $embedLang !== '' ? 'data-language="' . htmlspecialchars($embedLang) . '"' : '' ?>
                        ></div>
                    <?php endif; ?>

                    <button type="submit" class="btn btn-primary btn-lg w-100 d-inline-flex align-items-center justify-content-center gap-2">
                        <?php if ($isPaidList): ?>
                            <i class="bi bi-credit-card-2-front"></i> <?= __('proceed_to_payment') ?>
                        <?php else: ?>
                            <i class="bi bi-check2-circle"></i> <?= __('subscribe_now_btn') ?>
                        <?php endif; ?>
                    </button>
                </form>
            <?php endif; ?>

            <div class="mt-3 pt-2 border-top">
                <a href="<?= htmlspecialchars($unsubscribeUrl) ?>" class="small text-body-secondary text-decoration-none d-inline-flex align-items-center gap-1">
                    <i class="bi bi-box-arrow-right"></i> <?= __('unsubscribe_link_label') ?>
                </a>
            </div>
        </div>
    </div>
</div>

<?php if ($isEmbed): ?>
    <script>
        (function() {
            var embedId = <?= json_encode($embedId) ?>;
            var wrapper = document.getElementById('msm-subscribe-wrapper');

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
