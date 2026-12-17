<?php // app/Views/channel_automations/index.php
if (!isset($_SESSION['user_id'])) exit;

if (!function_exists('getProgressPercent')) {
    function getProgressPercent(int $used, int $max): int {
        if ($max <= 0) return 100;
        return (int)min(100, round(($used / $max) * 100));
    }
}

// Configured Channel Automations limits
$currentAutomationCount   = (int)($limits['current_channel_automations'] ?? count($automations ?? []));
$maxChannelAutomations    = (int)($limits['max_channel_automations'] ?? 5);
$isAutomationLimitReached = ($maxChannelAutomations > 0 && $currentAutomationCount >= $maxChannelAutomations);

// Dynamic Channel Posts limits & Period Label
$channelPostsUsed    = (int)($limits['channel_posts_used'] ?? 0);
$maxChannelPosts     = (int)($limits['max_channel_posts'] ?? 50);
$channelPostsPercent = getProgressPercent($channelPostsUsed, $maxChannelPosts);

$postPeriodLabel     = ucfirst(htmlspecialchars($limits['post_period'] ?? 'monthly'));
$postPeriodLower     = strtolower($postPeriodLabel);

// Filter connected accounts: only platforms that support reading source feeds (X.com available as target only)
$supportedSourcePlugins = [
    'youtube', 
    'facebook', 
    'instagram', 
    'linkedin_pages', 
    'tumblr', 
    'wordpress', 
    'twitch', 
    'medium', 
    'myetv', 
    'threads', 
    'devto'
];

$sourceAccounts = array_filter($connectedAccounts ?? [], function($acc) use ($supportedSourcePlugins) {
    return in_array($acc['plugin_id'], $supportedSourcePlugins, true);
});

require_once __DIR__ . '/../partials/header.php';
?>

<style>
    .stat-card { transition: transform 0.2s ease; border-radius: 12px; }
    .stat-card:hover { transform: translateY(-3px); }
    .progress { height: 8px; border-radius: 4px; }
    .cursor-pointer { cursor: pointer; }
</style>

<div class="d-flex main-wrapper bg-body-tertiary min-vh-100">
    
    <?php 
    $activeMenu = 'channel_automations'; 
    require __DIR__ . '/../partials/sidebar.php'; 
    ?>

    <main class="content-area w-100 p-4">
        
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h1 class="h2 m-0 fw-bold text-body-emphasis d-inline-flex align-items-center gap-2">
                <i class="bi bi-broadcast-pin text-primary"></i> <?= __('channel_automations_title') ?? 'Channel & Social Automations' ?>
            </h1>
            
            <div class="shadow-sm border rounded bg-body px-3 py-2 fs-6 fw-semibold d-inline-flex align-items-center gap-2">
                <span>
                    <i class="bi bi-tag-fill text-body-secondary me-1"></i>
                    <strong><?= htmlspecialchars($limits['plan_name'] ?? 'Free') ?></strong>
                </span>
                <span class="text-primary ms-2 border-start ps-3 d-inline-flex align-items-center gap-1">
                    <i class="bi bi-broadcast-pin"></i>
                    <strong><?= $currentAutomationCount ?> / <?= $maxChannelAutomations ?></strong>
                </span>
            </div>
        </div>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger shadow-sm border-0"><?= htmlspecialchars($_SESSION['error']) ?></div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success shadow-sm border-0"><?= htmlspecialchars($_SESSION['success']) ?></div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <!-- FULL WIDTH CHANNEL AUTOMATIONS POSTS STAT CARD -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card stat-card shadow-sm border-0 position-relative overflow-hidden bg-body">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="text-uppercase fw-bold text-body-secondary mb-0 small">
                                <?= str_replace('{period}', $postPeriodLabel, __('channel_automation_posts_title') ?? "{$postPeriodLabel} Channel Automation Posts") ?>
                            </h6>
                            <div class="bg-primary-subtle text-primary-emphasis p-2 rounded d-inline-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                <i class="bi bi-broadcast fs-5"></i>
                            </div>
                        </div>
                        <div class="d-flex align-items-end mb-2">
                            <h2 class="display-6 fw-bold mb-0 text-body-emphasis"><?= $channelPostsUsed ?></h2>
                            <span class="text-body-secondary ms-2">/ <?= $maxChannelPosts ?></span>
                        </div>
                        <div class="progress mb-2">
                            <div class="progress-bar bg-primary" role="progressbar" style="width: <?= $channelPostsPercent ?>%"></div>
                        </div>
                        <small class="text-body-secondary">
                            <?= str_replace(
                                ['{percent}', '{period}'], 
                                [$channelPostsPercent, $postPeriodLower], 
                                __('channel_posts_usage_stat') ?? "You used {$channelPostsPercent}% of your allowed channel posts for this {$postPeriodLower}."
                            ) ?>
                        </small>
                    </div>
                    <div class="position-absolute bottom-0 start-0 w-100" style="height: 4px; background-color: #0d6efd;"></div>
                </div>
            </div>
        </div>

        <?php if ($isAutomationLimitReached): ?>
            <div class="alert alert-warning mb-4 border-warning shadow-sm d-flex align-items-center gap-2">
                <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0"></i>
                <div>
                    <?= str_replace(
                        '{max}', 
                        '<strong>' . $maxChannelAutomations . '</strong>', 
                        __('channel_limit_reached_message') ?? "You have reached your plan limit of {$maxChannelAutomations} channel automations. Please upgrade your plan to add more."
                    ) ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Collapsible Add New Automation Card -->
        <div class="accordion mb-4 shadow-sm" id="addAutomationAccordion">
            <div class="accordion-item border-0 bg-body">
                <h2 class="accordion-header" id="headingAddAutomation">
                    <button class="accordion-button <?= $isAutomationLimitReached ? 'collapsed' : '' ?> fw-bold d-flex align-items-center gap-2" type="button" data-bs-toggle="collapse" data-bs-target="#collapseAddAutomation" aria-expanded="<?= $isAutomationLimitReached ? 'false' : 'true' ?>" aria-controls="collapseAddAutomation">
                        <i class="bi bi-plus-circle text-primary"></i> <?= __('add_new_channel_automation') ?? 'Add New Channel Automation' ?>
                    </button>
                </h2>
                <div id="collapseAddAutomation" class="accordion-collapse collapse <?= $isAutomationLimitReached ? '' : 'show' ?>" aria-labelledby="headingAddAutomation" data-bs-parent="#addAutomationAccordion">
                    <div class="accordion-body bg-body p-4">
                        
                        <form action="/channel-automations/add" method="POST" id="add-automation-form">
                            
                            <!-- Source Selection -->
                            <div class="row g-3 mb-4">
                                <div class="col-md-5">
                                    <label class="form-label fw-bold text-body"><?= __('source_type') ?? 'Source Type' ?></label>
                                    <select name="source_type" id="source_type_select" class="form-select form-select-lg shadow-sm" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                        <option value="connected_account"><?= __('connected_account_extended') ?? 'Connected Account (FB, IG, YouTube, LinkedIn, Tumblr, WP, Twitch, Medium, MYETV, Threads, Dev.to)' ?></option>
                                        <option value="youtube_url"><?= __('public_youtube_channel') ?? 'Public YouTube Channel (URL or Handle)' ?></option>
                                    </select>
                                </div>

                                <!-- Option A: Connected Account Dropdown -->
                                <div class="col-md-7" id="source_account_wrapper">
                                    <label class="form-label fw-bold text-body"><?= __('select_source_account') ?? 'Select Source Account to Monitor' ?></label>
                                    <select name="source_account_id" id="source_account_id" class="form-select form-select-lg shadow-sm" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                        <?php if (empty($sourceAccounts)): ?>
                                            <option value="" data-plugin=""><?= __('no_accounts_available') ?? 'No compatible accounts connected' ?></option>
                                        <?php else: ?>
                                            <?php foreach ($sourceAccounts as $acc): ?>
                                                <option value="<?= (int)$acc['id'] ?>" data-plugin="<?= htmlspecialchars($acc['plugin_id']) ?>">
                                                    <?= htmlspecialchars($acc['platform_name']) ?> (<?= htmlspecialchars(ucfirst(str_replace('_', ' ', $acc['plugin_id']))) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                    <small class="text-body-secondary"><?= __('only_source_platforms_hint') ?? 'Only platforms that allow automatic reading of new posts are shown.' ?></small>
                                </div>

                                <!-- Option B: YouTube URL Input -->
                                <div class="col-md-7 d-none" id="youtube_url_wrapper">
                                    <label class="form-label fw-bold text-body"><?= __('youtube_channel_url') ?? 'YouTube Channel URL or @Handle' ?></label>
                                    <input type="text" name="youtube_url" id="youtube_url" class="form-control form-control-lg shadow-sm" placeholder="https://www.youtube.com/@ChannelName or Channel ID" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                    <small class="text-body-secondary"><?= __('youtube_url_hint') ?? 'Accepts channel URLs, custom handles, or channel IDs.' ?></small>
                                </div>
                            </div>

                            <!-- Interval & Content Filters Box -->
                            <div class="row g-3 mb-4">
                                <div class="col-md-4">
                                    <label for="post_interval_hours" class="form-label fw-bold text-body d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-clock"></i> <?= __('check_interval') ?? 'Check Frequency' ?>
                                    </label>
                                    <select name="post_interval_hours" id="post_interval_hours" class="form-select shadow-sm" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                        <?php for ($i = 1; $i <= 24; $i++): ?>
                                            <option value="<?= $i ?>">
                                                <?= $i === 1 ? (__('every_hour') ?? 'Every hour') : str_replace('{count}', $i, __('every_x_hours') ?? "Every {$i} hours") ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>

                                <!-- Filter Keywords / Tags -->
                                <div class="col-md-5" id="keywords_wrapper">
                                    <label for="filter_keywords" class="form-label fw-bold text-body d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-funnel"></i> <?= __('filter_keywords_label') ?? 'Filter Words (Optional)' ?>
                                    </label>
                                    <input type="text" name="filter_keywords" id="filter_keywords" class="form-control shadow-sm" placeholder="e.g. podcast, update, promo" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                    <small class="text-body-secondary"><?= __('filter_keywords_hint') ?? 'Comma-separated words.' ?></small>
                                </div>

                                <div class="col-md-3">
                                    <label for="filter_match_mode" class="form-label fw-bold text-body d-inline-flex align-items-center gap-1">
                                        <?= __('filter_match_mode_label') ?? 'Match Mode' ?>
                                    </label>
                                    <select name="filter_match_mode" id="filter_match_mode" class="form-select shadow-sm" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                        <option value="any" selected><?= __('match_any') ?? 'Match ANY' ?></option>
                                        <option value="all"><?= __('match_all') ?? 'Match ALL' ?></option>
                                    </select>
                                </div>
                            </div>

                            <!-- YouTube Specific Filters (Content Type, Duration Presets / Custom & Playlist) -->
                            <div class="p-3 border rounded bg-body mb-4 d-none" id="youtube_filters_row">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <i class="bi bi-youtube text-danger fs-5"></i>
                                    <strong class="text-body"><?= __('youtube_filters_title') ?? 'YouTube Content & Duration Filters' ?></strong>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6" id="youtube_content_type_wrapper">
                                        <label for="youtube_content_type" class="form-label fw-bold text-body small text-uppercase">
                                            <?= __('youtube_content_type_label') ?? 'Video Format' ?>
                                        </label>
                                        <select name="youtube_content_type" id="youtube_content_type" class="form-select shadow-sm" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                            <option value="all"><?= __('youtube_content_all') ?? 'All Videos (Long Videos & Shorts)' ?></option>
                                            <option value="videos" selected><?= __('youtube_content_videos_only') ?? 'Long Videos Only (Enables duration filters)' ?></option>
                                            <option value="shorts"><?= __('youtube_content_shorts_only') ?? 'YouTube Shorts Only (≤60s)' ?></option>
                                        </select>
                                        <small class="text-body-secondary"><?= __('youtube_content_type_hint') ?? 'Shorts are always short vertical format; duration filters apply to long videos.' ?></small>
                                    </div>

                                    <div class="col-md-6" id="playlist_wrapper">
                                        <label for="filter_playlist_id" class="form-label fw-bold text-body small text-uppercase">
                                            <?= __('youtube_playlist_filter') ?? 'Playlist (Optional)' ?>
                                        </label>
                                        <input type="text" name="filter_playlist_id" id="filter_playlist_id" class="form-control shadow-sm" placeholder="https://www.youtube.com/playlist?list=PL... or PL ID" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                        <small class="text-body-secondary"><?= __('youtube_playlist_hint') ?? 'Only import videos from this playlist.' ?></small>
                                    </div>

                                    <!-- YouTube Duration Filter Box (Presets or Free Min/Max Minutes) -->
                                    <div class="col-12" id="yt_duration_box">
                                        <div class="p-3 border rounded bg-body-tertiary">
                                            <label class="form-label small fw-bold text-body text-uppercase d-flex align-items-center gap-1 mb-2">
                                                <i class="bi bi-stopwatch text-primary"></i> <?= __('yt_video_duration_filter') ?? 'Video Duration Filter' ?>
                                            </label>
                                            <div class="row g-2 align-items-center">
                                                <div class="col-md-6">
                                                    <select name="yt_duration_preset" id="yt_duration_preset" class="form-select shadow-sm" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                                        <option value="any" selected><?= __('yt_dur_any') ?? 'Any duration (no limit)' ?></option>
                                                        <option value="up_to_3"><?= __('yt_dur_up_to_3') ?? 'Up to 3 minutes' ?></option>
                                                        <option value="3_to_5"><?= __('yt_dur_3_to_5') ?? 'From 3 to 5 minutes' ?></option>
                                                        <option value="5_to_30"><?= __('yt_dur_5_to_30') ?? 'From 5 to 30 minutes' ?></option>
                                                        <option value="30_to_120"><?= __('yt_dur_30_to_120') ?? 'From 30 minutes to 2 hours' ?></option>
                                                        <option value="over_120"><?= __('yt_dur_over_120') ?? 'Over 2 hours' ?></option>
                                                        <option value="custom"><?= __('yt_dur_custom') ?? 'Custom minutes range...' ?></option>
                                                    </select>
                                                </div>
                                                <div class="col-md-6 d-none" id="yt_custom_minutes_wrapper">
                                                    <div class="input-group shadow-sm">
                                                        <span class="input-group-text small fw-bold">Min min.</span>
                                                        <input type="number" name="yt_min_minutes" id="yt_min_minutes" class="form-control" value="0" min="0" max="600" placeholder="0" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                                        <span class="input-group-text small fw-bold">Max min.</span>
                                                        <input type="number" name="yt_max_minutes" id="yt_max_minutes" class="form-control" value="0" min="0" max="600" placeholder="0 = no cap" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Facebook & Instagram Specific Filters (Media Type & Hashtags) -->
                            <div class="p-3 border rounded bg-body mb-4 d-none" id="social_filters_row">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <i class="bi bi-funnel text-primary fs-5"></i>
                                    <strong class="text-body"><?= __('social_filters_title') ?? 'Social Post Filters (Facebook & Instagram)' ?></strong>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="social_media_filter" class="form-label fw-bold text-body small text-uppercase">
                                            <?= __('media_type_filter') ?? 'Post Media Type' ?>
                                        </label>
                                        <select name="social_media_filter" id="social_media_filter" class="form-select shadow-sm" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                            <option value="all" selected><?= __('media_filter_all') ?? 'All Posts (Media and Text)' ?></option>
                                            <option value="images_only"><?= __('media_filter_images_only') ?? 'Images Only' ?></option>
                                            <option value="videos_only"><?= __('media_filter_videos_only') ?? 'Videos Only' ?></option>
                                            <option value="media_only"><?= __('media_filter_media_only') ?? 'Images or Videos (Exclude text-only)' ?></option>
                                            <option value="text_only"><?= __('media_filter_text_only') ?? 'Text Only (Exclude media)' ?></option>
                                        </select>
                                    </div>

                                    <div class="col-md-6">
                                        <label for="filter_hashtags" class="form-label fw-bold text-body small text-uppercase">
                                            <?= __('filter_hashtags_label') ?? 'Filter by Hashtags' ?>
                                        </label>
                                        <input type="text" name="filter_hashtags" id="filter_hashtags" class="form-control shadow-sm" placeholder="#news, #promo, #update" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                        <small class="text-body-secondary"><?= __('comma_separated_hint') ?? 'Comma-separated tags (with or without #)' ?></small>
                                    </div>
                                </div>
                            </div>

                            <!-- Rules Box -->
                            <div class="bg-body-tertiary p-3 rounded border mb-4">
                                <h6 class="fw-bold text-body-secondary mb-3 d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-gear-wide-connected"></i> <?= __('automation_rules') ?? 'Automation Rules' ?>
                                </h6>
                                
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" name="only_new_items" id="only_new_items" value="1" checked <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                    <label class="form-check-label fw-semibold text-body" for="only_new_items">
                                        <?= __('post_only_new_items_desc') ?>
                                    </label>
                                </div>

                                <div class="row align-items-center g-2">
                                    <div class="col-auto">
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input" type="checkbox" name="random_repost_enabled" id="random_repost_enabled" value="1" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                            <label class="form-check-label fw-semibold text-body d-inline-flex align-items-center gap-1" for="random_repost_enabled">
                                                <i class="bi bi-shuffle"></i> <?= __('endless_random_repost') ?? 'Random Repost from recent items' ?>
                                            </label>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <select name="random_repost_limit" id="random_repost_limit" class="form-select form-select-sm fw-bold" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                            <?php foreach ([10, 20, 30, 40, 50] as $num): ?>
                                                <option value="<?= $num ?>"><?= str_replace('{count}', $num, __('pool_of_x_items') ?? "Pool of {$num} items") ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- AI Captioning Section -->
                            <div class="p-3 rounded border border-primary-subtle bg-primary-subtle mb-4">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input ai-toggle-switch" type="checkbox" name="ai_enabled" id="ch_ai_enabled" value="1" data-target="#ch_ai_options" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                    <label class="form-check-label fw-bold text-body-emphasis cursor-pointer d-inline-flex align-items-center gap-2" for="ch_ai_enabled">
                                        <span>✨</span> <?= __('ai_automation_enable_label') ?? 'Use AI to analyze link content and write engaging social captions' ?>
                                    </label>
                                    <div class="form-text text-body-secondary small mt-1">
                                        <?= __('ai_automation_enable_hint') ?? 'Uses 1 AI credit per generated item. The AI analyzes the video/article link and creates a compelling caption before appending the link.' ?>
                                    </div>
                                </div>

                                <div id="ch_ai_options" class="mt-3 pt-3 border-top border-primary-subtle d-none">
                                    <div class="mb-3">
                                        <label class="form-label fw-bold text-body">
                                            <?= __('ai_automation_prompt_label') ?? 'AI Caption Instructions' ?>
                                        </label>
                                        <textarea name="ai_prompt" class="form-control shadow-sm" rows="3" placeholder="<?= htmlspecialchars(__('ai_automation_prompt_placeholder') ?? 'e.g. Write an engaging hook summarizing this video or post, mention key takeaways, and invite users to watch/read.') ?>" <?= $isAutomationLimitReached ? 'disabled' : '' ?>></textarea>
                                    </div>

                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label fw-bold small text-body-secondary text-uppercase">
                                                <?= __('ai_detail_level_label') ?? 'Detail / Reasoning Level' ?>
                                            </label>
                                            <select name="ai_detail_level" class="form-select shadow-sm ai-detail-select" data-token-input="#ch_ai_max_tokens" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                                <option value="light"><?= __('ai_level_light') ?? 'Light (Brief & Punchy)' ?></option>
                                                <option value="medium" selected><?= __('ai_level_medium') ?? 'Medium (Balanced)' ?></option>
                                                <option value="detailed"><?= __('ai_level_detailed') ?? 'Detailed (In-Depth)' ?></option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label fw-bold small text-body-secondary text-uppercase">
                                                <?= __('ai_max_tokens_label') ?? 'Max Tokens (Manual)' ?>
                                            </label>
                                            <input type="number" name="ai_max_tokens" id="ch_ai_max_tokens" class="form-control shadow-sm" value="350" min="50" max="4096" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                            <div class="form-text small text-body-secondary"><?= __('ai_max_tokens_hint') ?? 'Suggested: 150 / 350 / 750' ?></div>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label fw-bold small text-body-secondary text-uppercase">
                                                <?= __('ai_max_chars_label') ?? 'Max Characters (Social Limit)' ?>
                                            </label>
                                            <input type="number" name="ai_max_chars" class="form-control shadow-sm" value="0" min="0" max="10000" placeholder="0 = Unlimited" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                            <div class="form-text small text-body-secondary"><?= __('ai_max_chars_hint') ?? 'e.g. 280 for X, 0 = no cap' ?></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Target Social Accounts & Mailing Lists -->
                            <div class="border-top pt-4">
                                <div class="d-flex justify-content-between align-items-end mb-3 flex-wrap gap-2">
                                    <label class="form-label fw-bold text-body-secondary small text-uppercase mb-0 d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-share"></i> <?= __('target_social_accounts') ?? 'Target Social Accounts' ?>
                                    </label>
                                    
                                    <?php if (!empty($groups)): ?>
                                        <div class="input-group input-group-sm w-auto shadow-sm">
                                            <span class="input-group-text bg-body-tertiary fw-bold text-body-secondary">
                                                <i class="bi bi-folder2 me-1"></i> <?= __('quick_group') ?? 'Quick Group' ?>
                                            </span>
                                            <select class="form-select" id="group-select" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                                <option value=""><?= __('select_group') ?? 'Select Group' ?></option>
                                                <?php foreach ($groups as $group): ?>
                                                    <?php 
                                                        $jsonValue = isset($group['account_ids']) ? json_encode($group['account_ids']) : ($group['account_ids_json'] ?? '[]'); 
                                                    ?>
                                                    <option value="<?= htmlspecialchars($jsonValue, ENT_QUOTES, 'UTF-8') ?>">
                                                        <?= htmlspecialchars($group['name']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button class="btn btn-outline-danger" type="button" id="clear-accounts-btn" title="<?= __('clear_selections') ?? 'Clear Selections' ?>" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($connectedAccounts)): ?>
                                    <div class="table-responsive bg-body-tertiary border rounded p-2 shadow-sm mb-4">
                                        <table class="table table-hover align-middle mb-0 dt-table w-100" id="automations-accounts-table">
                                            <thead>
                                                <tr>
                                                    <th style="width: 40px;" class="text-center">✓</th>
                                                    <th><?= __('account_details') ?? 'Account Details' ?></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($connectedAccounts as $account): ?>
                                                    <tr>
                                                        <td class="text-center">
                                                            <input class="form-check-input m-0" type="checkbox" name="target_accounts[]" value="<?= (int)$account['id'] ?>" id="acc_<?= (int)$account['id'] ?>" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                                        </td>
                                                        <td>
                                                            <label class="form-check-label w-100 cursor-pointer d-flex flex-column" for="acc_<?= (int)$account['id'] ?>">
                                                                <span class="fw-bold text-body"><?= htmlspecialchars($account['platform_name'] ?? 'Account') ?></span>
                                                                <span class="badge bg-secondary w-auto align-self-start mt-1" style="font-size: 0.7em;">
                                                                    <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $account['plugin_id'] ?? 'Social'))) ?>
                                                                </span>
                                                            </label>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($mailingLists)): ?>
                                    <hr class="text-body-secondary opacity-25">
                                    <div class="mb-4">
                                        <label class="form-label fw-semibold text-body-secondary d-inline-flex align-items-center gap-1">
                                            <i class="bi bi-envelope-paper"></i> <?= __('mailing_lists') ?>
                                        </label>
                                        <div class="d-flex flex-wrap gap-2">
                                            <?php foreach ($mailingLists as $list): ?>
                                                <div class="form-check border rounded px-3 py-2 bg-body shadow-sm">
                                                    <input class="form-check-input" type="checkbox" 
                                                           name="target_mailing_lists[]" 
                                                           value="<?= (int)$list['id'] ?>" 
                                                           id="ml_<?= (int)$list['id'] ?>"
                                                           <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                                    <label class="form-check-label d-flex align-items-center gap-2 cursor-pointer" for="ml_<?= (int)$list['id'] ?>">
                                                        <span class="badge bg-warning text-dark">Mailing List</span>
                                                        <span class="text-body-emphasis"><?= htmlspecialchars($list['name']) ?></span>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <button type="submit" class="btn btn-primary btn-lg w-100 fw-bold shadow d-inline-flex align-items-center justify-content-center gap-2" <?= $isAutomationLimitReached ? 'disabled' : '' ?>>
                                    <i class="bi bi-floppy"></i> <?= __('save_channel_automation') ?? 'Save Automation Rule' ?>
                                </button>
                            </div>

                        </form>

                    </div>
                </div>
            </div>
        </div>

        <!-- Configured Automations Table -->
        <div class="card shadow-sm border-0 bg-body">
            <div class="card-header bg-transparent border-bottom-0 pt-4 pb-0 fw-bold d-flex justify-content-between align-items-center">
                <h5 class="fw-bold text-body-secondary mb-0 d-inline-flex align-items-center gap-2">
                    <i class="bi bi-list-task text-primary"></i> <?= __('active_automations') ?? 'Configured Automations' ?>
                </h5>
            </div>
            <div class="card-body">
                <?php if (empty($automations)): ?>
                    <div class="p-5 text-center text-body-secondary bg-body-tertiary rounded border">
                        <h4><?= __('no_channel_automations_yet') ?? 'No channel automations configured yet.' ?></h4>
                        <p class="mb-0"><?= __('no_channel_automations_yet_sub') ?? 'Connect a YouTube channel or social page above to automatically broadcast new content.' ?></p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 dt-table w-100">
                            <thead>
                                <tr>
                                    <th style="width: 25%;"><?= __('monitored_source_header') ?? 'Monitored Source' ?></th>
                                    <th style="width: 25%;"><?= __('interval_rules_header') ?? 'Interval & Rules' ?></th>
                                    <th style="width: 30%;"><?= __('target_accounts_header') ?? 'Target Accounts' ?></th>
                                    <th style="width: 10%;"><?= __('last_checked_header') ?? 'Last Checked' ?></th>
                                    <th class="text-end" style="width: 10%;"><?= __('actions') ?? 'Actions' ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($automations as $auto): ?>
                                    <?php 
                                        $isAutoYoutube = ($auto['source_type'] === 'youtube_url' || ($auto['source_plugin_id'] ?? '') === 'youtube');
                                        $isAutoSocial  = in_array($auto['source_plugin_id'] ?? '', ['facebook', 'instagram'], true);
                                        $ytContentType = $auto['youtube_content_type'] ?? 'all';
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="fw-bold text-body d-block">
                                                <?= htmlspecialchars($auto['source_title']) ?>
                                            </span>
                                            <span class="badge bg-secondary text-uppercase" style="font-size: 0.7em;">
                                                <?= htmlspecialchars($auto['source_type'] === 'youtube_url' ? (__('youtube_public') ?? 'YouTube Public') : str_replace('_', ' ', $auto['source_plugin_id'] ?? 'Social')) ?>
                                            </span>
                                            
                                            <!-- YouTube Content Type & Duration Badge -->
                                            <?php if ($isAutoYoutube): ?>
                                                <?php if ($ytContentType === 'shorts'): ?>
                                                    <span class="badge bg-danger text-white d-inline-flex align-items-center gap-1 mt-1" style="font-size: 0.7em;">
                                                        <i class="bi bi-lightning-charge-fill"></i> <?= __('youtube_shorts_badge') ?? 'Shorts Only' ?>
                                                    </span>
                                                <?php elseif ($ytContentType === 'videos'): ?>
                                                    <span class="badge bg-primary text-white d-inline-flex align-items-center gap-1 mt-1" style="font-size: 0.7em;">
                                                        <i class="bi bi-film"></i> <?= __('youtube_videos_badge') ?? 'Long Videos' ?>
                                                    </span>
                                                    <?php if (!empty($auto['yt_duration_preset']) && $auto['yt_duration_preset'] !== 'any'): ?>
                                                        <span class="badge bg-body-secondary text-body border d-inline-flex align-items-center gap-1 mt-1" style="font-size: 0.7em;">
                                                            <i class="bi bi-stopwatch"></i> <?= htmlspecialchars($auto['yt_duration_preset']) ?><?= $auto['yt_duration_preset'] === 'custom' ? ' (' . (int)$auto['yt_min_minutes'] . '-' . (int)$auto['yt_max_minutes'] . 'm)' : '' ?>
                                                        </span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary-emphasis border d-inline-flex align-items-center gap-1 mt-1" style="font-size: 0.7em;">
                                                        <i class="bi bi-youtube"></i> <?= __('youtube_all_badge') ?? 'Videos & Shorts' ?>
                                                    </span>
                                                <?php endif; ?>

                                                <?php if (!empty($auto['filter_playlist_id'])): ?>
                                                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle d-inline-block mt-1" style="font-size: 0.7em;">
                                                        <i class="bi bi-collection-play me-1"></i>PL: <?= htmlspecialchars($auto['filter_playlist_id']) ?>
                                                    </span>
                                                <?php endif; ?>
                                            <?php endif; ?>

                                            <!-- Social Media Type & Hashtag Badges -->
                                            <?php if ($isAutoSocial): ?>
                                                <?php if (!empty($auto['social_media_filter']) && $auto['social_media_filter'] !== 'all'): ?>
                                                    <span class="badge bg-info text-dark d-inline-block mt-1" style="font-size: 0.7em;">
                                                        <i class="bi bi-images me-1"></i><?= htmlspecialchars($auto['social_media_filter']) ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if (!empty($auto['filter_hashtags'])): ?>
                                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle d-inline-block mt-1" style="font-size: 0.7em;">
                                                        <i class="bi bi-hash"></i><?= htmlspecialchars(mb_strimwidth($auto['filter_hashtags'], 0, 20, '...')) ?>
                                                    </span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle fw-bold mb-1 d-inline-flex align-items-center gap-1">
                                                <i class="bi bi-clock"></i> <?= str_replace('{count}', (int)$auto['post_interval_hours'], __('every_hours_badge') ?? "Every " . (int)$auto['post_interval_hours'] . "h") ?>
                                            </span>
                                            <div class="d-flex flex-wrap gap-1 mb-1">
                                                <?php if (!empty($auto['only_new_items'])): ?>
                                                    <span class="badge bg-success text-white"><?= __('only_new_badge') ?? 'Only New' ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($auto['random_repost_enabled'])): ?>
                                                    <span class="badge bg-warning text-dark"><?= __('repost') ?? 'Repost' ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($auto['ai_enabled'])): ?>
                                                    <span class="badge text-white d-inline-flex align-items-center gap-1" style="background-color: #6f42c1;" title="<?= htmlspecialchars($auto['ai_prompt'] ?? '') ?>">
                                                        <i class="bi bi-stars"></i> AI (<?= htmlspecialchars(ucfirst($auto['ai_detail_level'] ?? 'medium')) ?> • <?= (int)($auto['ai_max_tokens'] ?? 350) ?>t<?= !empty($auto['ai_max_chars']) ? ' / ' . (int)$auto['ai_max_chars'] . 'c' : '' ?>)
                                                    </span>
                                                <?php endif; ?>
                                            </div>

                                            <?php if (!empty($auto['filter_keywords'])): ?>
                                                <div class="mt-1">
                                                    <span class="badge bg-info text-dark" title="<?= htmlspecialchars($auto['filter_keywords']) ?>">
                                                        <i class="bi bi-funnel"></i> <?= htmlspecialchars(mb_strimwidth($auto['filter_keywords'], 0, 25, '...')) ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-wrap gap-1">
                                                <?php 
                                                $targets = json_decode($auto['target_accounts'] ?? '[]', true) ?? [];
                                                $targetLists = json_decode($auto['target_mailing_lists'] ?? '[]', true) ?? [];
                                                if (!empty($targets) || !empty($targetLists)):
                                                    foreach ($targets as $targetId):
                                                        $accName = "ID: " . $targetId;
                                                        $accPlugin = "";
                                                        foreach ($connectedAccounts as $acc) {
                                                            if ($acc['id'] == $targetId) {
                                                                $accName = $acc['platform_name'];
                                                                $accPlugin = $acc['plugin_id'];
                                                                break;
                                                            }
                                                        }
                                                ?>
                                                    <span class="badge bg-body-secondary text-body border d-flex align-items-center shadow-sm py-1">
                                                        <span class="text-truncate d-inline-block" style="max-width: 100px;">
                                                            <?= htmlspecialchars($accName) ?>
                                                        </span>
                                                        <?php if ($accPlugin): ?>
                                                            <span class="badge bg-secondary ms-1" style="font-size: 0.65em;"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $accPlugin))) ?></span>
                                                        <?php endif; ?>
                                                    </span>
                                                <?php 
                                                    endforeach;
                                                    foreach ($targetLists as $listId):
                                                        $listName = "Mailing List #" . (int)$listId;
                                                        if (!empty($mailingLists)) {
                                                            foreach ($mailingLists as $ml) {
                                                                if ((int)$ml['id'] === (int)$listId) {
                                                                    $listName = $ml['name'];
                                                                    break;
                                                                }
                                                            }
                                                        }
                                                ?>
                                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle d-flex align-items-center shadow-sm py-1">
                                                        <i class="bi bi-envelope-paper me-1"></i>
                                                        <span class="text-truncate d-inline-block" style="max-width: 110px;">
                                                            <?= htmlspecialchars($listName) ?>
                                                        </span>
                                                        <span class="badge bg-warning text-dark ms-1" style="font-size: 0.65em;">Mailing List</span>
                                                    </span>
                                                <?php endforeach; else: ?>
                                                    <span class="text-body-secondary small"><?= __('no_target_accounts') ?? 'No target accounts' ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <small class="text-body-secondary fw-semibold">
                                                <?= !empty($auto['last_checked']) ? htmlspecialchars($auto['last_checked']) : (__('never') ?? 'Never') ?>
                                            </small>
                                        </td>
                                        <td class="text-end">
                                            <div class="d-flex justify-content-end gap-1">
                                                <button type="button" class="btn btn-sm btn-outline-primary shadow-sm d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#editAutomationModal_<?= (int)$auto['id'] ?>" title="<?= __('edit') ?? 'Edit' ?>">
                                                    <i class="bi bi-pencil"></i> <?= __('edit') ?? 'Edit' ?>
                                                </button>

                                                <form action="/channel-automations/delete" method="POST" onsubmit="return confirm('<?= addslashes(__('confirm_delete_channel_automation') ?? 'Delete this automation rule?') ?>');" class="m-0">
                                                    <input type="hidden" name="automation_id" value="<?= (int)$auto['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger shadow-sm">
                                                        <i class="bi bi-trash3"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>

                                    <!-- EDIT MODAL FOR AUTOMATION #<?= $auto['id'] ?> -->
                                    <div class="modal fade" id="editAutomationModal_<?= (int)$auto['id'] ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content text-start">
                                                <form action="/channel-automations/update" method="POST">
                                                    <input type="hidden" name="automation_id" value="<?= (int)$auto['id'] ?>">
                                                    
                                                    <div class="modal-header">
                                                        <h5 class="modal-title fw-bold d-inline-flex align-items-center gap-2">
                                                            <i class="bi bi-pencil-square text-primary"></i> <?= __('edit') ?? 'Edit' ?>: <?= htmlspecialchars($auto['source_title']) ?>
                                                        </h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('close') ?? 'Close' ?>"></button>
                                                    </div>
                                                    
                                                    <div class="modal-body">
                                                        <div class="bg-body-tertiary p-3 rounded border mb-3">
                                                            <small class="text-body-secondary text-uppercase fw-bold d-block mb-1"><?= __('monitored_source_header') ?? 'Monitored Source' ?></small>
                                                            <strong class="text-body fs-6"><?= htmlspecialchars($auto['source_title']) ?></strong>
                                                            <span class="badge bg-secondary ms-2 text-uppercase"><?= htmlspecialchars($auto['source_type'] === 'youtube_url' ? (__('youtube_public') ?? 'YouTube Public') : str_replace('_', ' ', $auto['source_plugin_id'] ?? 'Social')) ?></span>
                                                        </div>

                                                        <div class="row g-2 mb-3">
                                                            <div class="col-md-6">
                                                                <label class="form-label fw-bold text-body small text-uppercase"><?= __('check_interval') ?? 'Frequency' ?></label>
                                                                <select name="post_interval_hours" class="form-select">
                                                                    <?php for ($i = 1; $i <= 24; $i++): ?>
                                                                        <option value="<?= $i ?>" <?= ((int)($auto['post_interval_hours'] ?? 1) === $i) ? 'selected' : '' ?>>
                                                                            <?= $i === 1 ? (__('every_hour') ?? 'Every hour') : str_replace('{count}', $i, __('every_x_hours') ?? "Every {$i} hours") ?>
                                                                        </option>
                                                                    <?php endfor; ?>
                                                                </select>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label fw-bold text-body small text-uppercase"><?= __('filter_match_mode_label') ?? 'Match Mode' ?></label>
                                                                <select name="filter_match_mode" class="form-select">
                                                                    <option value="any" <?= ($auto['filter_match_mode'] ?? 'any') === 'any' ? 'selected' : '' ?>><?= __('match_any') ?? 'Match ANY' ?></option>
                                                                    <option value="all" <?= ($auto['filter_match_mode'] ?? 'any') === 'all' ? 'selected' : '' ?>><?= __('match_all') ?? 'Match ALL' ?></option>
                                                                </select>
                                                            </div>
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label fw-bold text-body d-inline-flex align-items-center gap-1">
                                                                <i class="bi bi-funnel"></i> <?= __('filter_keywords_label') ?? 'Filter Words' ?>
                                                            </label>
                                                            <input type="text" name="filter_keywords" class="form-control" value="<?= htmlspecialchars($auto['filter_keywords'] ?? '') ?>" placeholder="e.g. podcast, update, promo">
                                                        </div>
                                                        
                                                        <?php if ($isAutoYoutube): ?>
                                                            <div class="p-3 border rounded bg-body mb-3">
                                                                <label class="form-label fw-bold text-danger d-inline-flex align-items-center gap-1 mb-2">
                                                                    <i class="bi bi-youtube"></i> YouTube Filters
                                                                </label>
                                                                <div class="row g-2">
                                                                    <div class="col-md-6">
                                                                        <label class="form-label small fw-bold text-body-secondary"><?= __('youtube_content_type_label') ?? 'Video Format' ?></label>
                                                                        <select name="youtube_content_type" class="form-select edit-yt-content-type">
                                                                            <option value="all" <?= $ytContentType === 'all' ? 'selected' : '' ?>><?= __('youtube_content_all') ?? 'All Videos' ?></option>
                                                                            <option value="videos" <?= $ytContentType === 'videos' ? 'selected' : '' ?>><?= __('youtube_content_videos_only') ?? 'Long Videos Only' ?></option>
                                                                            <option value="shorts" <?= $ytContentType === 'shorts' ? 'selected' : '' ?>><?= __('youtube_content_shorts_only') ?? 'Shorts Only' ?></option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label small fw-bold text-body-secondary"><?= __('youtube_playlist_filter') ?? 'Playlist (Optional)' ?></label>
                                                                        <input type="text" name="filter_playlist_id" class="form-control" value="<?= htmlspecialchars($auto['filter_playlist_id'] ?? '') ?>" placeholder="PL ID">
                                                                    </div>
                                                                    <div class="col-12 edit-yt-dur-box <?= $ytContentType === 'videos' ? '' : 'd-none' ?>">
                                                                        <label class="form-label small fw-bold text-body-secondary"><?= __('yt_video_duration_filter') ?? 'Duration' ?></label>
                                                                        <div class="row g-2">
                                                                            <div class="col-md-6">
                                                                                <select name="yt_duration_preset" class="form-select edit-yt-preset">
                                                                                    <?php $pVal = $auto['yt_duration_preset'] ?? 'any'; ?>
                                                                                    <option value="any" <?= $pVal === 'any' ? 'selected' : '' ?>><?= __('yt_dur_any') ?? 'Any duration' ?></option>
                                                                                    <option value="up_to_3" <?= $pVal === 'up_to_3' ? 'selected' : '' ?>><?= __('yt_dur_up_to_3') ?? 'Up to 3 minutes' ?></option>
                                                                                    <option value="3_to_5" <?= $pVal === '3_to_5' ? 'selected' : '' ?>><?= __('yt_dur_3_to_5') ?? 'From 3 to 5 minutes' ?></option>
                                                                                    <option value="5_to_30" <?= $pVal === '5_to_30' ? 'selected' : '' ?>><?= __('yt_dur_5_to_30') ?? 'From 5 to 30 minutes' ?></option>
                                                                                    <option value="30_to_120" <?= $pVal === '30_to_120' ? 'selected' : '' ?>><?= __('yt_dur_30_to_120') ?? 'From 30 minutes to 2 hours' ?></option>
                                                                                    <option value="over_120" <?= $pVal === 'over_120' ? 'selected' : '' ?>><?= __('yt_dur_over_120') ?? 'Over 2 hours' ?></option>
                                                                                    <option value="custom" <?= $pVal === 'custom' ? 'selected' : '' ?>><?= __('yt_dur_custom') ?? 'Custom range...' ?></option>
                                                                                </select>
                                                                            </div>
                                                                            <div class="col-md-6 edit-yt-custom-wrap <?= $pVal === 'custom' ? '' : 'd-none' ?>">
                                                                                <div class="input-group input-group-sm">
                                                                                    <span class="input-group-text">Min</span>
                                                                                    <input type="number" name="yt_min_minutes" class="form-control" value="<?= (int)($auto['yt_min_minutes'] ?? 0) ?>" min="0">
                                                                                    <span class="input-group-text">Max</span>
                                                                                    <input type="number" name="yt_max_minutes" class="form-control" value="<?= (int)($auto['yt_max_minutes'] ?? 0) ?>" min="0">
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        <?php endif; ?>

                                                        <?php if ($isAutoSocial): ?>
                                                            <div class="p-3 border rounded bg-body mb-3">
                                                                <label class="form-label fw-bold text-primary d-inline-flex align-items-center gap-1 mb-2">
                                                                    <i class="bi bi-funnel"></i> Social Filters
                                                                </label>
                                                                <div class="row g-2">
                                                                    <div class="col-md-6">
                                                                        <label class="form-label small fw-bold text-body-secondary"><?= __('media_type_filter') ?? 'Media Type' ?></label>
                                                                        <select name="social_media_filter" class="form-select">
                                                                            <?php $mVal = $auto['social_media_filter'] ?? 'all'; ?>
                                                                            <option value="all" <?= $mVal === 'all' ? 'selected' : '' ?>><?= __('media_filter_all') ?? 'All Posts' ?></option>
                                                                            <option value="images_only" <?= $mVal === 'images_only' ? 'selected' : '' ?>><?= __('media_filter_images_only') ?? 'Images Only' ?></option>
                                                                            <option value="videos_only" <?= $mVal === 'videos_only' ? 'selected' : '' ?>><?= __('media_filter_videos_only') ?? 'Videos Only' ?></option>
                                                                            <option value="media_only" <?= $mVal === 'media_only' ? 'selected' : '' ?>><?= __('media_filter_media_only') ?? 'Images or Videos' ?></option>
                                                                            <option value="text_only" <?= $mVal === 'text_only' ? 'selected' : '' ?>><?= __('media_filter_text_only') ?? 'Text Only' ?></option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-md-6">
                                                                        <label class="form-label small fw-bold text-body-secondary"><?= __('filter_hashtags_label') ?? 'Hashtags' ?></label>
                                                                        <input type="text" name="filter_hashtags" class="form-control" value="<?= htmlspecialchars($auto['filter_hashtags'] ?? '') ?>" placeholder="#news, #promo">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        <?php endif; ?>

                                                        <!-- Automation Rules -->
                                                        <div class="bg-body-tertiary p-3 rounded border mb-3">
                                                            <h6 class="fw-bold text-body-secondary mb-3 d-inline-flex align-items-center gap-1">
                                                                <i class="bi bi-gear-wide-connected"></i> <?= __('automation_rules') ?? 'Automation Rules' ?>
                                                            </h6>
                                                            
                                                            <div class="form-check form-switch mb-3">
                                                                <input class="form-check-input" type="checkbox" name="only_new_items" id="edit_only_new_<?= $auto['id'] ?>" value="1" <?= !empty($auto['only_new_items']) ? 'checked' : '' ?>>
                                                                <label class="form-check-label fw-semibold text-body" for="edit_only_new_<?= $auto['id'] ?>">
                                                                    <?= __('post_only_new_items_desc') ?>
                                                                </label>
                                                            </div>

                                                            <div class="row align-items-center g-2">
                                                                <div class="col-auto">
                                                                    <div class="form-check form-switch m-0">
                                                                        <input class="form-check-input" type="checkbox" name="random_repost_enabled" id="edit_random_repost_<?= $auto['id'] ?>" value="1" <?= !empty($auto['random_repost_enabled']) ? 'checked' : '' ?>>
                                                                        <label class="form-check-label fw-semibold text-body d-inline-flex align-items-center gap-1" for="edit_random_repost_<?= $auto['id'] ?>">
                                                                            <i class="bi bi-shuffle"></i> <?= __('endless_random_repost') ?? 'Random Repost from recent items' ?>
                                                                        </label>
                                                                    </div>
                                                                </div>
                                                                <div class="col-auto">
                                                                    <select name="random_repost_limit" class="form-select form-select-sm fw-bold">
                                                                        <?php foreach ([10, 20, 30, 40, 50] as $num): ?>
                                                                            <option value="<?= $num ?>" <?= ((int)($auto['random_repost_limit'] ?? 10) === $num) ? 'selected' : '' ?>>
                                                                                <?= str_replace('{count}', $num, __('pool_of_x_items') ?? "Pool of {$num} items") ?>
                                                                            </option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <!-- AI Captioning Options (Edit Modal) -->
                                                        <?php $autoAiActive = !empty($auto['ai_enabled']); ?>
                                                        <div class="p-3 rounded border border-primary-subtle bg-primary-subtle mb-3">
                                                            <div class="form-check form-switch mb-0">
                                                                <input class="form-check-input ai-toggle-switch" type="checkbox" name="ai_enabled" id="edit_ch_ai_enabled_<?= $auto['id'] ?>" value="1" data-target="#edit_ch_ai_options_<?= $auto['id'] ?>" <?= $autoAiActive ? 'checked' : '' ?>>
                                                                <label class="form-check-label fw-bold text-body-emphasis cursor-pointer" for="edit_ch_ai_enabled_<?= $auto['id'] ?>">
                                                                    ✨ <?= __('ai_automation_enable_label') ?? 'Use AI to analyze link content and write engaging social captions' ?>
                                                                </label>
                                                            </div>

                                                            <div id="edit_ch_ai_options_<?= $auto['id'] ?>" class="mt-3 pt-3 border-top border-primary-subtle <?= $autoAiActive ? '' : 'd-none' ?>">
                                                                <div class="mb-3">
                                                                    <label class="form-label fw-bold text-body">
                                                                        <?= __('ai_automation_prompt_label') ?? 'AI Caption Instructions' ?>
                                                                    </label>
                                                                    <textarea name="ai_prompt" class="form-control" rows="3" placeholder="<?= htmlspecialchars(__('ai_automation_prompt_placeholder') ?? 'e.g. Explain this link or video clearly...') ?>"><?= htmlspecialchars($auto['ai_prompt'] ?? '') ?></textarea>
                                                                </div>

                                                                <div class="row g-2">
                                                                    <div class="col-md-4">
                                                                        <label class="form-label fw-bold small text-uppercase text-body-secondary"><?= __('ai_detail_level_label') ?? 'Detail Level' ?></label>
                                                                        <select name="ai_detail_level" class="form-select ai-detail-select" data-token-input="#edit_ch_ai_tokens_<?= $auto['id'] ?>">
                                                                            <?php $currLvl = $auto['ai_detail_level'] ?? 'medium'; ?>
                                                                            <option value="light" <?= $currLvl === 'light' ? 'selected' : '' ?>><?= __('ai_level_light') ?? 'Light (Brief)' ?></option>
                                                                            <option value="medium" <?= $currLvl === 'medium' ? 'selected' : '' ?>><?= __('ai_level_medium') ?? 'Medium (Balanced)' ?></option>
                                                                            <option value="detailed" <?= $currLvl === 'detailed' ? 'selected' : '' ?>><?= __('ai_level_detailed') ?? 'Detailed (In-Depth)' ?></option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="col-md-4">
                                                                        <label class="form-label fw-bold small text-uppercase text-body-secondary"><?= __('ai_max_tokens_label') ?? 'Max Tokens' ?></label>
                                                                        <input type="number" name="ai_max_tokens" id="edit_ch_ai_tokens_<?= $auto['id'] ?>" class="form-control" value="<?= (int)($auto['ai_max_tokens'] ?? 350) ?>" min="50" max="4096">
                                                                    </div>
                                                                    <div class="col-md-4">
                                                                        <label class="form-label fw-bold small text-uppercase text-body-secondary"><?= __('ai_max_chars_label') ?? 'Max Characters' ?></label>
                                                                        <input type="number" name="ai_max_chars" class="form-control" value="<?= (int)($auto['ai_max_chars'] ?? 0) ?>" min="0" max="10000">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <!-- Target Accounts Selection -->
                                                        <div class="mb-3">
                                                            <label class="form-label fw-bold text-body d-inline-flex align-items-center gap-1">
                                                                <i class="bi bi-share"></i> <?= __('target_social_accounts') ?? 'Target Social Accounts' ?>
                                                            </label>
                                                            <div class="border rounded p-2 bg-body-tertiary" style="max-height: 220px; overflow-y: auto;">
                                                                <?php 
                                                                $selectedTargets = json_decode($auto['target_accounts'] ?? '[]', true) ?? [];
                                                                foreach ($connectedAccounts as $account): 
                                                                    if (!empty($auto['source_account_id']) && (int)$account['id'] === (int)$auto['source_account_id']) continue;
                                                                    $isChecked = in_array((int)$account['id'], array_map('intval', $selectedTargets), true);
                                                                ?>
                                                                    <div class="form-check mb-1">
                                                                        <input class="form-check-input" type="checkbox" name="target_accounts[]" value="<?= (int)$account['id'] ?>" id="edit_acc_<?= $auto['id'] ?>_<?= $account['id'] ?>" <?= $isChecked ? 'checked' : '' ?>>
                                                                        <label class="form-check-label cursor-pointer text-body" for="edit_acc_<?= $auto['id'] ?>_<?= $account['id'] ?>">
                                                                            <strong><?= htmlspecialchars($account['platform_name']) ?></strong> (<?= htmlspecialchars(ucfirst(str_replace('_', ' ', $account['plugin_id']))) ?>)
                                                                        </label>
                                                                    </div>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        </div>

                                                        <!-- Target Mailing Lists Selection -->
                                                        <?php if (!empty($mailingLists)): ?>
                                                            <div class="mb-3">
                                                                <label class="form-label fw-bold text-body d-inline-flex align-items-center gap-1">
                                                                    <i class="bi bi-envelope-paper"></i> <?= __('mailing_lists') ?>
                                                                </label>
                                                                <div class="border rounded p-2 bg-body-tertiary" style="max-height: 180px; overflow-y: auto;">
                                                                    <?php 
                                                                    $selectedLists = json_decode($auto['target_mailing_lists'] ?? '[]', true) ?? [];
                                                                    $selectedListInts = array_map('intval', is_array($selectedLists) ? $selectedLists : []);
                                                                    foreach ($mailingLists as $list): 
                                                                        $isListChecked = in_array((int)$list['id'], $selectedListInts, true);
                                                                    ?>
                                                                        <div class="form-check mb-1">
                                                                            <input class="form-check-input" type="checkbox" name="target_mailing_lists[]" value="<?= (int)$list['id'] ?>" id="edit_ml_<?= (int)$auto['id'] ?>_<?= (int)$list['id'] ?>" <?= $isListChecked ? 'checked' : '' ?>>
                                                                            <label class="form-check-label cursor-pointer text-body d-inline-flex align-items-center gap-2" for="edit_ml_<?= (int)$auto['id'] ?>_<?= (int)$list['id'] ?>">
                                                                                <span class="badge bg-warning text-dark">Mailing List</span>
                                                                                <strong><?= htmlspecialchars($list['name']) ?></strong>
                                                                            </label>
                                                                        </div>
                                                                    <?php endforeach; ?>
                                                                </div>
                                                            </div>
                                                        <?php endif; ?>

                                                    </div>

                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('cancel') ?? 'Cancel' ?></button>
                                                        <button type="submit" class="btn btn-primary fw-bold"><?= __('save_changes') ?? 'Save Changes' ?></button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>

                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {

    const detailTokenDefaults = { light: 150, medium: 350, detailed: 750 };

    // Toggle AI options panel visibility
    document.querySelectorAll('.ai-toggle-switch').forEach(sw => {
        sw.addEventListener('change', function() {
            const target = document.querySelector(this.dataset.target);
            if (target) {
                target.classList.toggle('d-none', !this.checked);
            }
        });
    });

    // Update suggested max_tokens when detail level changes
    document.querySelectorAll('.ai-detail-select').forEach(sel => {
        sel.addEventListener('change', function() {
            const tokenInput = document.querySelector(this.dataset.tokenInput);
            if (tokenInput) {
                tokenInput.value = detailTokenDefaults[this.value] || 350;
            }
        });
    });

    const sourceTypeSelect = document.getElementById('source_type_select');
    const sourceAccountWrapper = document.getElementById('source_account_wrapper');
    const youtubeUrlWrapper = document.getElementById('youtube_url_wrapper');
    const sourceAccountId = document.getElementById('source_account_id');
    const youtubeFiltersRow = document.getElementById('youtube_filters_row');
    const socialFiltersRow = document.getElementById('social_filters_row');
    const youtubeContentType = document.getElementById('youtube_content_type');
    const ytDurationBox = document.getElementById('yt_duration_box');
    const ytDurationPreset = document.getElementById('yt_duration_preset');
    const ytCustomMinutesWrapper = document.getElementById('yt_custom_minutes_wrapper');

    /**
     * Updates visibility of platform-specific filters (YouTube duration vs Social media/hashtags)
     */
    function updatePlatformFiltersVisibility() {
        let isYoutube = false;
        let isSocial = false;

        if (sourceTypeSelect && sourceTypeSelect.value === 'youtube_url') {
            isYoutube = true;
        } else if (sourceAccountId && sourceAccountId.selectedOptions.length > 0) {
            const plugin = sourceAccountId.selectedOptions[0].getAttribute('data-plugin') || '';
            if (plugin === 'youtube') {
                isYoutube = true;
            } else if (plugin === 'facebook' || plugin === 'instagram') {
                isSocial = true;
            }
        }

        if (youtubeFiltersRow) {
            youtubeFiltersRow.classList.toggle('d-none', !isYoutube);
        }

        if (socialFiltersRow) {
            socialFiltersRow.classList.toggle('d-none', !isSocial);
        }

        if (ytDurationBox && youtubeContentType) {
            const isLongVideos = (youtubeContentType.value === 'videos');
            ytDurationBox.classList.toggle('d-none', !isLongVideos);
        }

        if (ytDurationPreset && ytCustomMinutesWrapper) {
            ytCustomMinutesWrapper.classList.toggle('d-none', ytDurationPreset.value !== 'custom');
        }
    }

    if (sourceTypeSelect) {
        sourceTypeSelect.addEventListener('change', function() {
            if (this.value === 'youtube_url') {
                sourceAccountWrapper.classList.add('d-none');
                youtubeUrlWrapper.classList.remove('d-none');
            } else {
                sourceAccountWrapper.classList.remove('d-none');
                youtubeUrlWrapper.classList.add('d-none');
            }
            updatePlatformFiltersVisibility();
        });
    }

    if (sourceAccountId) {
        sourceAccountId.addEventListener('change', updatePlatformFiltersVisibility);
    }

    if (youtubeContentType) {
        youtubeContentType.addEventListener('change', updatePlatformFiltersVisibility);
    }

    if (ytDurationPreset) {
        ytDurationPreset.addEventListener('change', updatePlatformFiltersVisibility);
    }

    // Modal delegated change listener for YouTube format and duration preset
    document.addEventListener('change', function(e) {
        if (e.target.classList.contains('edit-yt-content-type')) {
            const modal = e.target.closest('.modal-body');
            const durBox = modal ? modal.querySelector('.edit-yt-dur-box') : null;
            if (durBox) {
                durBox.classList.toggle('d-none', e.target.value !== 'videos');
            }
        }
        if (e.target.classList.contains('edit-yt-preset')) {
            const modal = e.target.closest('.modal-body');
            const customWrap = modal ? modal.querySelector('.edit-yt-custom-wrap') : null;
            if (customWrap) {
                customWrap.classList.toggle('d-none', e.target.value !== 'custom');
            }
        }
    });

    updatePlatformFiltersVisibility();

    const groupSelect = document.getElementById('group-select');
    if (groupSelect) {
        groupSelect.addEventListener('change', function() {
            if (!this.value) return; 
            
            let accountIds = [];
            try {
                let parsed = JSON.parse(this.value);
                if (typeof parsed === 'string') parsed = parsed.split(','); 
                accountIds = Array.isArray(parsed) ? parsed.map(id => String(id).trim()) : [String(parsed).trim()];
            } catch(e) {
                return;
            }

            document.querySelectorAll('#add-automation-form input[name="target_accounts[]"]').forEach(cb => {
                if (accountIds.includes(String(cb.value))) {
                    cb.checked = true;
                }
            });

            this.value = ""; 
        });
    }

    const clearBtn = document.getElementById('clear-accounts-btn');
    if (clearBtn) {
        clearBtn.addEventListener('click', function() {
            document.querySelectorAll('#add-automation-form input[name="target_accounts[]"], #add-automation-form input[name="target_mailing_lists[]"]').forEach(cb => {
                cb.checked = false;
            });
        });
    }
});
</script>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
