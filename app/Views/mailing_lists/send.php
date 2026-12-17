<?php // app/Views/mailing_lists/send.php
if (!isset($_SESSION['user_id'])) exit;

require_once __DIR__ . '/../../Core/Workspace.php';
require_once __DIR__ . '/../../Core/Config.php';

$workspaceUserId = Workspace::getWorkspaceUserId();
$canUseAiCompose = Workspace::can('use_ai_compose');
$canReadFiles    = Workspace::can('filemanager_read');

$activeCount     = (int)($activeSubscribersCount ?? 0);
$emailsSent      = (int)($limits['emails_sent_month'] ?? 0);
$maxEmails       = (int)($limits['max_emails_per_month'] ?? 0);
$quotaExceeded   = ($maxEmails <= 0 || ($emailsSent + $activeCount) > $maxEmails);
$canSend         = ($activeCount > 0 && !$quotaExceeded);

$allowSubscriberLanguage = !empty($list['allow_subscriber_language']);
$langBreakdown = $subscriberLanguageBreakdown ?? [];
$aiCreditsBalance = (int)($aiLimits['ai_credits_balance'] ?? 0);

require_once __DIR__ . '/../partials/header.php';
?>

<div class="d-flex main-wrapper">
    <?php
    $activeMenu = 'mailinglists';
    require __DIR__ . '/../partials/sidebar.php';
    ?>

    <main class="content-area w-100 p-4">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <a href="/mailinglists" class="text-decoration-none small d-inline-flex align-items-center gap-1 mb-1">
                    <i class="bi bi-arrow-left"></i> <?= __('back_to_lists') ?>
                </a>
                <div>
                    <h1 class="h2 m-0 fw-bold text-body-emphasis d-inline-flex align-items-center gap-2">
                        <i class="bi bi-send text-primary"></i> <?= __('send_email_btn') ?>: <?= htmlspecialchars($list['name']) ?>
                    </h1>
                </div>
            </div>

            <div class="shadow-sm border rounded bg-body px-3 py-2 fs-6 fw-semibold d-inline-flex align-items-center gap-3 flex-wrap">
                <span class="text-body-emphasis d-inline-flex align-items-center gap-1">
                    <i class="bi bi-people-fill text-primary"></i>
                    <span><?= __('status_active') ?>:</span>
                    <strong><?= number_format($activeCount) ?></strong>
                </span>
                <span class="text-body-secondary border-start ps-3 d-inline-flex align-items-center gap-1">
                    <i class="bi bi-envelope-check"></i>
                    <span><?= __('monthly_emails_sent_title') ?>:</span>
                    <strong><?= number_format($emailsSent) ?> / <?= number_format($maxEmails) ?></strong>
                </span>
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

        <?php if ($activeCount === 0): ?>
            <div class="alert alert-warning shadow-sm border-warning d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0"></i>
                    <span><?= __('no_subscribers_found') ?></span>
                </div>
                <a href="/mailinglists/<?= (int)$list['id'] ?>/subscribers" class="btn btn-sm btn-outline-dark fw-semibold">
                    <i class="bi bi-people"></i> <?= __('view_subscribers') ?>
                </a>
            </div>
        <?php elseif ($quotaExceeded): ?>
            <div class="alert alert-warning shadow-sm border-warning d-flex align-items-center gap-2 mb-4">
                <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0"></i>
                <span><?= __('monthly_emails_sent_title') ?>: <?= number_format($emailsSent) ?> / <?= number_format($maxEmails) ?></span>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm border mb-4">
            <div class="card-body p-4">
                <form action="/mailinglists/<?= (int)$list['id'] ?>/send" method="POST" id="send-mailinglist-form">
                    <div class="mb-4">
                        <label for="ml-email-subject" class="form-label fw-bold text-body-emphasis">
                            <?= __('email_subject') ?> <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            name="subject"
                            id="ml-email-subject"
                            class="form-control form-control-lg"
                            placeholder="<?= htmlspecialchars(__('email_subject_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                            required
                            <?= !$canSend ? 'disabled' : '' ?>
                        >
                    </div>

                    <?php if ($canUseAiCompose): ?>
                        <div class="mb-4">
                            <div class="input-group shadow-sm rounded">
                                <span class="input-group-text bg-body border-end-0 text-primary fs-5">
                                    <i class="bi bi-robot"></i>
                                </span>
                                <input
                                    type="text"
                                    id="ai-prompt"
                                    class="form-control border-start-0 border-end-0 py-2"
                                    placeholder="<?= htmlspecialchars(__('ai_prompt_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                                    <?= !$canSend ? 'disabled' : '' ?>
                                >
                                <button
                                    class="btn btn-primary px-4 fw-bold d-inline-flex align-items-center gap-1"
                                    type="button"
                                    id="btn-ai-generate"
                                    <?= !$canSend ? 'disabled' : '' ?>
                                >
                                    <i class="bi bi-stars"></i> <?= __('generate') ?>
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                            <label for="mailinglist-wysiwyg-editor" class="form-label fw-bold text-body-emphasis mb-0">
                                <?= __('email_body_html') ?> <span class="text-danger">*</span>
                            </label>
                            <?php if ($canReadFiles): ?>
                                <button
                                    type="button"
                                    class="btn btn-outline-primary btn-sm fw-bold shadow-sm d-inline-flex align-items-center gap-1"
                                    data-bs-toggle="modal"
                                    data-bs-target="#fileManagerModal"
                                    <?= !$canSend ? 'disabled' : '' ?>
                                >
                                    <i class="bi bi-images"></i> <?= __('select_media') ?>
                                </button>
                            <?php endif; ?>
                        </div>

                        <textarea
                            id="mailinglist-wysiwyg-editor"
                            name="content"
                            class="form-control"
                            rows="12"
                            placeholder="<?= htmlspecialchars(__('email_body_placeholder'), ENT_QUOTES, 'UTF-8') ?>"
                        ></textarea>
                    </div>

                    <?php if ($allowSubscriberLanguage && $canUseAiCompose): ?>
                        <div class="border rounded p-3 bg-body-tertiary mb-4">
                            <div class="form-check">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    name="ai_translate_by_language"
                                    value="1"
                                    id="ai-translate-by-language"
                                    <?= (!$canSend || $aiCreditsBalance <= 0) ? 'disabled' : '' ?>
                                >
                                <label class="form-check-label fw-bold text-body-emphasis d-inline-flex align-items-center gap-1" for="ai-translate-by-language">
                                    <i class="bi bi-translate text-primary"></i> <?= __('ai_translate_subscriber_language') ?>
                                </label>
                            </div>
                            <div class="form-text small text-body-secondary mt-1">
                                <?= __('ai_translate_subscriber_language_hint') ?>
                            </div>

                            <?php if (!empty($langBreakdown)): ?>
                                <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                                    <span class="small fw-semibold text-body-secondary"><?= __('subscriber_languages_detected') ?>:</span>
                                    <?php foreach ($langBreakdown as $langCode => $langCount): ?>
                                        <span class="badge bg-body-secondary text-body border">
                                            <?= strtoupper(htmlspecialchars((string)$langCode)) ?>: <?= (int)$langCount ?>
                                        </span>
                                    <?php endforeach; ?>
                                    <span class="small text-body-secondary ms-auto">
                                        <?= __('ai_credits_title') ?>: <strong><?= number_format($aiCreditsBalance) ?></strong>
                                    </span>
                                </div>
                            <?php endif; ?>

                            <?php if ($aiCreditsBalance <= 0): ?>
                                <div class="text-danger small fw-semibold mt-2">
                                    <i class="bi bi-exclamation-circle me-1"></i><?= __('ai_credit_exhausted_alert') ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="d-flex justify-content-end align-items-center gap-2">
                        <a href="/mailinglists" class="btn btn-outline-secondary">
                            <?= __('cancel') ?>
                        </a>
                        <button
                            type="submit"
                            class="btn btn-success btn-lg fw-bold shadow-sm d-inline-flex align-items-center gap-2"
                            <?= !$canSend ? 'disabled' : '' ?>
                        >
                            <i class="bi bi-send-fill"></i> <?= __('send_email_btn') ?> (<?= number_format($activeCount) ?>)
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>
</div>

<?php if ($canReadFiles): ?>
<!-- Modal for File Manager Iframe -->
<div class="modal fade" id="fileManagerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" style="height: 85vh;">
        <div class="modal-content h-100 shadow-lg border-0">
            <div class="modal-header bg-dark text-white border-0">
                <h5 class="modal-title fw-bold d-inline-flex align-items-center gap-2">
                    <i class="bi bi-folder2-open text-warning"></i> <?= __('file_manager') ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0 h-100 bg-body-tertiary">
                <iframe src="/filemanager/standalone" style="width:100%; height:100%; border:none;"></iframe>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="/public/assets/My-WYSIWYG/my_wysiwyg.min.js?v=11"></script>
<script src="/public/assets/My-WYSIWYG/my_wysiwyg_i18n.min.js?v=11"></script>
<link rel="stylesheet" href="/public/assets/My-WYSIWYG/my_wysiwyg.min.css?v=11" />

<script>
document.addEventListener('DOMContentLoaded', function() {
    let editor = null;
    const textarea = document.getElementById('mailinglist-wysiwyg-editor');
    const appLanguage = "<?= htmlspecialchars($_SESSION['app_language'] ?? 'en', ENT_QUOTES, 'UTF-8') ?>";
    const editorPlaceholder = "<?= addslashes(__('email_body_placeholder')) ?>";
    const initialTheme = document.documentElement.getAttribute('data-bs-theme') || 'light';
    const isReadOnly = <?= !$canSend ? 'true' : 'false' ?>;

    if (typeof MyWysiwyg === 'function' && textarea) {
        try {
            // Initialize MyWysiwyg with all toolbar features enabled for HTML email composition
            editor = new MyWysiwyg('#mailinglist-wysiwyg-editor', {
                lang: appLanguage,
                theme: initialTheme,
                minHeight: '340px',
                maxHeight: '650px',
                placeholder: editorPlaceholder,
                readOnly: isReadOnly,
                toolbar: [
                    'heading', 'fontName', 'fontSize', 'foreColor', 'hiliteColor', '|',
                    'bold', 'italic', 'underline', 'strikeThrough', 'removeFormat', '|',
                    'alignLeft', 'alignCenter', 'alignRight', 'alignJustify', '|',
                    'ul', 'ol', 'blockquote', '|',
                    'link', 'image', 'video', 'emoji', '|',
                    'code', 'hr', '|',
                    'undo', 'redo', '|',
                    'fullscreen', 'html'
                ]
            });

            // Sync WYSIWYG theme live when the user toggles Dark/Light mode in the sidebar
            const themeObserver = new MutationObserver(function(mutations) {
                mutations.forEach(function(mutation) {
                    if (mutation.attributeName === 'data-bs-theme' && editor) {
                        const updatedTheme = document.documentElement.getAttribute('data-bs-theme') || 'light';
                        editor.setTheme(updatedTheme);
                    }
                });
            });
            themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
        } catch (e) {
            console.error('My-WYSIWYG initialization failed:', e);
        }
    }

    // Sync HTML content and validate non-empty body on form submission
    const form = document.getElementById('send-mailinglist-form');
    if (form) {
        form.addEventListener('submit', function(e) {
            if (editor && textarea) {
                const html = editor.getHtml();
                textarea.value = html;

                const hasText = editor.getText().trim().length > 0;
                const hasRichMedia = /<(img|iframe|hr)\b/i.test(html);
                if (!hasText && !hasRichMedia) {
                    e.preventDefault();
                    alert("<?= addslashes(__('content_cannot_be_empty')) ?>");
                }
            }
        });
    }

    // Insert selected media from File Manager modal directly into the HTML editor
    const appBaseUrl = "<?= rtrim(Config::APP_URL, '/') ?>";
    const currentUserId = <?= (int)$workspaceUserId ?>;

    function normalizeMediaUrl(fileUrl) {
        let finalUrl = fileUrl;

        if (finalUrl.includes('mysocialmanager')) {
            finalUrl = finalUrl.replace(/https?:\/\/[^\/]+/, appBaseUrl);
        }

        if (currentUserId > 0 && !finalUrl.includes('/user_' + currentUserId + '/')) {
            const userFolder = 'user_' + currentUserId;
            if (finalUrl.includes('/files/')) {
                finalUrl = finalUrl.replace('/files/', '/files/' + userFolder + '/');
            }
        }

        if (!finalUrl.startsWith('http')) {
            finalUrl = appBaseUrl + '/' + finalUrl.replace(/^\/+/, '');
        }

        return finalUrl;
    }

    window.addEventListener('message', function(event) {
        if (event.data && event.data.type === 'file_selected' && event.data.url && editor) {
            const finalUrl = normalizeMediaUrl(event.data.url);
            const safeUrl = finalUrl.replace(/"/g, '&quot;');
            let snippet = '';

            if (/\.(jpeg|jpg|gif|png|webp|svg)$/i.test(finalUrl)) {
                snippet = '<p><img src="' + safeUrl + '" alt="Media" style="max-width:100%;height:auto;"></p>';
            } else {
                const fileName = finalUrl.split('/').pop() || finalUrl;
                snippet = '<p><a href="' + safeUrl + '" target="_blank" rel="noopener noreferrer">' + fileName + '</a></p>';
            }

            editor.setHtml((editor.getHtml() || '') + snippet);

            const fmModalEl = document.getElementById('fileManagerModal');
            if (fmModalEl && typeof bootstrap !== 'undefined') {
                const modalInstance = bootstrap.Modal.getInstance(fmModalEl) || new bootstrap.Modal(fmModalEl);
                if (modalInstance) modalInstance.hide();
            }
        }
    });

    // AI generation helper
    const btnAi = document.getElementById('btn-ai-generate');
    const promptInput = document.getElementById('ai-prompt');

    if (btnAi && promptInput && editor) {
        btnAi.addEventListener('click', async function() {
            const prompt = promptInput.value.trim();
            if (!prompt) {
                alert("<?= addslashes(__('please_enter_prompt')) ?>");
                return;
            }

            const originalHtml = btnAi.innerHTML;
            btnAi.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> <?= addslashes(__("generating_wait")) ?>';
            btnAi.disabled = true;

            try {
                const response = await fetch('/api/ai/generate', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ prompt: prompt })
                });

                const data = await response.json();

                if (data.success) {
                    editor.setHtml(data.text);
                    promptInput.value = '';
                } else {
                    alert('AI Error: ' + data.error);
                }
            } catch (error) {
                console.error('Fetch error:', error);
                alert('Failed to connect to the internal AI API.');
            } finally {
                btnAi.innerHTML = originalHtml;
                btnAi.disabled = false;
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
