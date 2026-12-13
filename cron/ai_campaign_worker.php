<?php // cron/ai_campaign_worker.php
/**
 * AI Campaign Worker - Runs via CLI/Cronjob or Internal CronRunner
 * Processes active campaigns (prompt-only, custom link/topic lists, or channel sources with duration & social filters),
 * calls AiContentService, and schedules posts safely with concurrency locking.
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__) . '/');
}

// Allow execution either via CLI or via internal PHP cron runner
if (php_sapi_name() !== 'cli' && !defined('INTERNAL_CRON_EXEC')) {
    die("This script can only be run from the command line or internal runner.");
}

// Prevent timeout for batch processing
set_time_limit(0);

require_once BASE_PATH . 'app/Core/Config.php';
require_once BASE_PATH . 'app/Core/Database.php';
require_once BASE_PATH . 'app/Models/AiCampaign.php';
require_once BASE_PATH . 'app/Models/UsageManager.php';
require_once BASE_PATH . 'app/Models/SystemSetting.php';
require_once BASE_PATH . 'app/Services/AiContentService.php';
require_once BASE_PATH . 'app/Services/ChannelSourceService.php';

// Acquire an exclusive non-blocking file lock to prevent overlapping cron runs
$lockFilePath = sys_get_temp_dir() . '/msm_ai_campaign_worker.lock';
$lockHandle = @fopen($lockFilePath, 'c+');
if ($lockHandle === false) {
    echo "[ERROR] Unable to open lock file at {$lockFilePath}. Aborting.\n";
    return;
}

if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo "[SKIP] Another AI Campaign Worker instance is already running.\n";
    fclose($lockHandle);
    return;
}

try {
    echo "[START] AI Campaign Worker started at " . date('Y-m-d H:i:s') . "\n";

    $db = Database::getInstance();
    $activeCampaigns = AiCampaign::getActiveCampaigns();

    if (empty($activeCampaigns)) {
        echo "No active campaigns found. Exiting.\n";
        return;
    }

    $countSlotsStmt = $db->prepare("SELECT COUNT(DISTINCT scheduled_for) FROM posts WHERE campaign_id = ?");
    $statusCheckStmt = $db->prepare("SELECT status FROM ai_campaigns WHERE id = ? LIMIT 1");
    $existingSlotsStmt = $db->prepare("SELECT DISTINCT scheduled_for FROM posts WHERE campaign_id = ?");
    $usedLinkCountsStmt = $db->prepare("
        SELECT source_link, COUNT(DISTINCT scheduled_for) AS usage_count
        FROM posts
        WHERE campaign_id = ?
          AND source_link IS NOT NULL
          AND source_link NOT LIKE 'mailing_list:%'
        GROUP BY source_link
    ");
    $lastUsedLinkStmt = $db->prepare("
        SELECT source_link
        FROM posts
        WHERE campaign_id = ?
          AND source_link IS NOT NULL
          AND source_link NOT LIKE 'mailing_list:%'
        ORDER BY id DESC
        LIMIT 1
    ");

    $insertStmt = $db->prepare("
        INSERT INTO posts (user_id, campaign_id, social_account_id, content, media_url, media_urls, status, scheduled_for, source_link) 
        VALUES (?, ?, ?, ?, ?, ?, 'scheduled', ?, ?)
    ");

    foreach ($activeCampaigns as $campaign) {
        $campaignId = (int)$campaign['id'];
        $userId     = (int)$campaign['user_id'];
        echo "Processing Campaign ID: {$campaignId} for User: {$userId}...\n";

        $settings            = $campaign['schedule_settings'];
        $configuredTotal     = max(1, (int)($settings['total_posts'] ?? 1));
        $postsPerDay         = max(1, (int)($settings['posts_per_day'] ?? 1));
        $startTime           = !empty($settings['start_time']) ? $settings['start_time'] : '09:00';
        $endTime             = !empty($settings['end_time']) ? $settings['end_time'] : '18:00';
        $isUniqueContent     = !empty($settings['unique_posts']);
        $targetMailingLists  = $settings['target_mailing_lists'] ?? [];

        // Source & AI detail configuration
        $sourceMode            = $settings['source_mode'] ?? 'prompt_only';
        $linksDistributionMode = $settings['links_distribution_mode'] ?? 'total_campaign';
        if (!in_array($linksDistributionMode, ['total_campaign', 'per_item'], true)) {
            $linksDistributionMode = 'total_campaign';
        }

        $linksItems = $settings['links_items'] ?? [];
        if (empty($linksItems) && !empty($settings['links_list'])) {
            $linksItems = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$settings['links_list']))));
        }

        $selectionMode     = $settings['selection_mode'] ?? 'sequential';
        $includeSourceLink = isset($settings['include_source_link']) ? !empty($settings['include_source_link']) : true;
        $detailLevel       = $settings['ai_detail_level'] ?? 'medium';
        $maxTokens         = (int)($settings['ai_max_tokens'] ?? 0);
        $maxChars          = max(0, (int)($settings['ai_max_chars'] ?? 0));

        // Skip if there are no target accounts and no mailing lists
        if (empty($campaign['selected_accounts']) && empty($targetMailingLists)) {
            echo " - Campaign {$campaignId} has no target accounts or mailing lists. Skipping.\n";
            continue;
        }

        // Retrieve user timezone with system fallback
        $userTzString = 'UTC';
        try {
            $tzStmt = $db->prepare("SELECT timezone FROM users WHERE id = ?");
            $tzStmt->execute([$userId]);
            $fetchedTz = $tzStmt->fetchColumn();
            if (!empty($fetchedTz)) {
                $userTzString = $fetchedTz;
            }
        } catch (Exception $e) {
            // Fallback if column is missing
        }

        if ($userTzString === 'UTC') {
            $sysTz = SystemSetting::get('timezone');
            if (!empty($sysTz)) {
                $userTzString = $sysTz;
            }
        }

        try {
            $userTz = new DateTimeZone($userTzString);
        } catch (Exception $e) {
            $userTz = new DateTimeZone('UTC');
            $userTzString = 'UTC';
        }

        // Normalize start and end time strings (HH:MM:SS)
        $startTsTest = strtotime("1970-01-01 " . $startTime);
        $endTsTest   = strtotime("1970-01-01 " . $endTime);
        if (!$startTsTest || !$endTsTest || $endTsTest <= $startTsTest) {
            $startTimeFormatted = '09:00:00';
            $endTimeFormatted   = '18:00:00';
        } else {
            $startTimeFormatted = date('H:i:s', $startTsTest);
            $endTimeFormatted   = date('H:i:s', $endTsTest);
        }

        // Prepare source pool based on mode (links_list or channel_source)
        $sourcePool = [];

        if ($sourceMode === 'links_list') {
            foreach ($linksItems as $entry) {
                if (is_array($entry)) {
                    $target      = trim((string)($entry['target'] ?? ''));
                    $instruction = trim((string)($entry['instruction'] ?? ''));
                } else {
                    $target      = trim((string)$entry);
                    $instruction = '';
                }

                if ($target === '') {
                    continue;
                }

                if (filter_var($target, FILTER_VALIDATE_URL)) {
                    $sourcePool[] = [
                        'title'       => '',
                        'link'        => $target,
                        'description' => '',
                        'instruction' => $instruction,
                        'media_urls'  => []
                    ];
                } else {
                    $sourcePool[] = [
                        'title'       => $target,
                        'link'        => '',
                        'description' => '',
                        'instruction' => $instruction,
                        'media_urls'  => []
                    ];
                }
            }

            if (empty($sourcePool)) {
                echo " - Links/Topics list is empty for Campaign {$campaignId}. Skipping.\n";
                continue;
            }
        } elseif ($sourceMode === 'channel_source') {
            $channelItems = ChannelSourceService::fetchFilteredItems($settings, $userId, 50);

            foreach ($channelItems as $cItem) {
                $itemLink = trim((string)($cItem['link'] ?? ''));
                if ($itemLink === '') {
                    continue;
                }

                $sourcePool[] = [
                    'title'       => (string)($cItem['title'] ?? ''),
                    'link'        => $itemLink,
                    'description' => (string)($cItem['description'] ?? ''),
                    'instruction' => '',
                    'media_urls'  => (array)($cItem['media_urls'] ?? [])
                ];
            }

            if (empty($sourcePool)) {
                echo " - Channel source returned 0 items matching criteria for Campaign {$campaignId}. Skipping.\n";
                continue;
            }
        }

        // Determine effective total post slots based on distribution mode
        $targetTotalPosts = $configuredTotal;
        if ($sourceMode === 'links_list' && $linksDistributionMode === 'per_item') {
            $targetTotalPosts = $configuredTotal * count($sourcePool);
        }

        // Check authoritative slot count from DB
        $countSlotsStmt->execute([$campaignId]);
        $generatedCount = (int)$countSlotsStmt->fetchColumn();

        if ($generatedCount >= $targetTotalPosts) {
            echo "Campaign {$campaignId} reached its target ({$generatedCount}/{$targetTotalPosts}). Marking as completed.\n";
            AiCampaign::updateStatus($campaignId, 'completed');
            continue;
        }

        // Build existing local-date slot counts and UTC timestamp map for deterministic daily spacing
        $existingSlotsStmt->execute([$campaignId]);
        $existingUtcSlots = $existingSlotsStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $dailySlotCounts = [];
        $usedUtcTimestamps = [];
        $utcTz = new DateTimeZone('UTC');

        foreach ($existingUtcSlots as $utcSlotStr) {
            $usedUtcTimestamps[$utcSlotStr] = true;
            try {
                $dt = new DateTimeImmutable($utcSlotStr, $utcTz);
                $localDateKey = $dt->setTimezone($userTz)->format('Y-m-d');
                $dailySlotCounts[$localDateKey] = ($dailySlotCounts[$localDateKey] ?? 0) + 1;
            } catch (Exception $e) {
                // Ignore malformed timestamps
            }
        }

        // Initialize per-pool-item usage counts from DB so random selection remains balanced across runs
        $poolUsageCounts = [];
        $lastPickedIdx = null;
        if (!empty($sourcePool)) {
            $usedLinkCountsStmt->execute([$campaignId]);
            $dbLinkCounts = [];
            foreach ($usedLinkCountsStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $dbLinkCounts[$row['source_link']] = (int)$row['usage_count'];
            }

            $lastUsedLinkStmt->execute([$campaignId]);
            $lastDbLink = $lastUsedLinkStmt->fetchColumn();

            foreach ($sourcePool as $idx => $item) {
                $itemUrlKey = $item['link'] !== '' ? mb_substr($item['link'], 0, 255) : '';
                if ($itemUrlKey !== '') {
                    $poolUsageCounts[$idx] = $dbLinkCounts[$itemUrlKey] ?? 0;
                    if ($lastDbLink && $itemUrlKey === $lastDbLink) {
                        $lastPickedIdx = $idx;
                    }
                } else {
                    $poolCount = count($sourcePool);
                    $baseCount = intdiv($generatedCount, $poolCount);
                    $remainder = $generatedCount % $poolCount;
                    $poolUsageCounts[$idx] = $baseCount + ($idx < $remainder ? 1 : 0);
                }
            }
        }

        // Loop until all planned posts for this campaign are generated
        while (true) {
            // Re-verify campaign status in DB (user might have paused or deleted it during execution)
            $statusCheckStmt->execute([$campaignId]);
            $currentStatus = $statusCheckStmt->fetchColumn();
            if ($currentStatus !== 'active') {
                echo "Campaign {$campaignId} status changed to '{$currentStatus}'. Stopping loop.\n";
                break;
            }

            // Re-verify authoritative DB slot count before generating the next post
            $countSlotsStmt->execute([$campaignId]);
            $generatedCount = (int)$countSlotsStmt->fetchColumn();
            if ($generatedCount >= $targetTotalPosts) {
                break;
            }

            // Quota check
            if (!UsageManager::canGenerateAi($userId)) {
                echo "User {$userId} has exhausted AI credits. Pausing campaign {$campaignId}.\n";
                AiCampaign::updateStatus($campaignId, 'paused');
                break;
            }

            // Calculate next available scheduled_for strictly respecting posts_per_day in user's timezone
            $nowLocal = new DateTimeImmutable('now', $userTz);
            $scheduledDate = null;
            $localDateTimeStr = '';
            $dayOffset = 0;

            while ($dayOffset <= 3650) {
                $candidateDateObj = $nowLocal->modify("+{$dayOffset} days");
                $candidateDateStr = $candidateDateObj->format('Y-m-d');
                $countOnDay = $dailySlotCounts[$candidateDateStr] ?? 0;

                if ($countOnDay < $postsPerDay) {
                    $windowStart = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $candidateDateStr . ' ' . $startTimeFormatted, $userTz);
                    $windowEnd   = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $candidateDateStr . ' ' . $endTimeFormatted, $userTz);

                    if ($windowStart && $windowEnd) {
                        $effectiveStart = $windowStart;
                        if ($dayOffset === 0) {
                            $minFuture = $nowLocal->modify('+2 minutes');
                            if ($minFuture > $effectiveStart) {
                                $effectiveStart = $minFuture;
                            }
                        }

                        if ($effectiveStart <= $windowEnd) {
                            $minTs = $effectiveStart->getTimestamp();
                            $maxTs = $windowEnd->getTimestamp();

                            // Pick a unique timestamp not already used by this campaign
                            $pickedUtcStr = null;
                            $pickedLocalStr = '';
                            for ($attempt = 0; $attempt < 30; $attempt++) {
                                $randTs = ($maxTs > $minTs) ? random_int($minTs, $maxTs) : $minTs;
                                $localDt = (new DateTimeImmutable('@' . $randTs))->setTimezone($userTz);
                                $utcStr = $localDt->setTimezone($utcTz)->format('Y-m-d H:i:s');
                                if (!isset($usedUtcTimestamps[$utcStr])) {
                                    $pickedUtcStr = $utcStr;
                                    $pickedLocalStr = $localDt->format('Y-m-d H:i:s');
                                    break;
                                }
                            }

                            // Deterministic fallback if random attempts collided
                            if ($pickedUtcStr === null) {
                                for ($ts = $minTs; $ts <= $maxTs; $ts++) {
                                    $localDt = (new DateTimeImmutable('@' . $ts))->setTimezone($userTz);
                                    $utcStr = $localDt->setTimezone($utcTz)->format('Y-m-d H:i:s');
                                    if (!isset($usedUtcTimestamps[$utcStr])) {
                                        $pickedUtcStr = $utcStr;
                                        $pickedLocalStr = $localDt->format('Y-m-d H:i:s');
                                        break;
                                    }
                                }
                            }

                            if ($pickedUtcStr !== null) {
                                $scheduledDate = $pickedUtcStr;
                                $localDateTimeStr = $pickedLocalStr;
                                $dailySlotCounts[$candidateDateStr] = $countOnDay + 1;
                                $usedUtcTimestamps[$scheduledDate] = true;
                                break;
                            }
                        }
                    }
                }

                $dayOffset++;
            }

            if ($scheduledDate === null) {
                echo "Unable to find an available schedule slot for Campaign {$campaignId}. Stopping.\n";
                break;
            }

            // Select item when using custom links/topics list or channel source
            $selectedItem = ['title' => '', 'link' => '', 'description' => '', 'instruction' => '', 'media_urls' => []];
            $pickedIdx = null;

            if (!empty($sourcePool)) {
                $poolCount = count($sourcePool);

                if ($selectionMode === 'sequential') {
                    $pickedIdx = $generatedCount % $poolCount;
                    $selectedItem = $sourcePool[$pickedIdx];
                } else {
                    // Balanced random: pick randomly among items with the lowest usage count
                    $minUsage = min($poolUsageCounts);
                    $candidateIndices = [];
                    foreach ($poolUsageCounts as $idx => $cnt) {
                        if ($cnt === $minUsage) {
                            $candidateIndices[] = $idx;
                        }
                    }

                    // Avoid repeating the exact same item back-to-back when multiple options exist
                    if (count($candidateIndices) > 1 && $lastPickedIdx !== null) {
                        $filtered = array_values(array_filter($candidateIndices, fn($idx) => $idx !== $lastPickedIdx));
                        if (!empty($filtered)) {
                            $candidateIndices = $filtered;
                        }
                    }

                    $pickedIdx = $candidateIndices[array_rand($candidateIndices)];
                    $poolUsageCounts[$pickedIdx] = ($poolUsageCounts[$pickedIdx] ?? 0) + 1;
                    $lastPickedIdx = $pickedIdx;
                    $selectedItem = $sourcePool[$pickedIdx];
                }
            }

            // Build extra instructions combining item-specific note and uniqueness rules
            $extraInstructionsParts = [];

            if (!empty($selectedItem['instruction'])) {
                $extraInstructionsParts[] = "SPECIFIC INSTRUCTION FOR THIS ITEM:\n" . $selectedItem['instruction'];
            }

            if ($isUniqueContent) {
                $prevStmt = $db->prepare("
                    SELECT content 
                    FROM posts 
                    WHERE campaign_id = :campaign_id 
                    ORDER BY id DESC 
                    LIMIT 10
                ");
                $prevStmt->execute(['campaign_id' => $campaignId]);
                $rawPrevious = $prevStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
                $previousPosts = array_slice(array_unique($rawPrevious), 0, 5);

                $postNumber = $generatedCount + 1;
                $uniqueText = "This is post #{$postNumber} of a {$targetTotalPosts}-post series. Make this post completely UNIQUE and different in style, angle, and hooks.";

                if (!empty($previousPosts)) {
                    $uniqueText .= "\nDo NOT repeat or copy any of these previous posts from this same campaign:\n";
                    foreach ($previousPosts as $prev) {
                        $snippet = trim(preg_replace('/\s+/', ' ', substr($prev, 0, 140)));
                        $uniqueText .= "- " . $snippet . "...\n";
                    }
                }
                $extraInstructionsParts[] = $uniqueText;
            }

            $combinedExtraInstruction = implode("\n\n", $extraInstructionsParts);
            $itemLink = trim((string)($selectedItem['link'] ?? ''));
            $shouldAppendLink = ($includeSourceLink && $itemLink !== '');

            $aiResult = AiContentService::generateCaption([
                'user_prompt'       => $campaign['prompt'],
                'item_title'        => $selectedItem['title'] ?? '',
                'item_description'  => $selectedItem['description'] ?? '',
                'item_link'         => $itemLink,
                'detail_level'      => $detailLevel,
                'max_tokens'        => $maxTokens,
                'max_chars'         => $maxChars,
                'include_link'      => $shouldAppendLink,
                'temperature'       => $isUniqueContent ? 0.85 : 0.7,
                'extra_instruction' => $combinedExtraInstruction,
                'fetch_web_context' => ($itemLink !== '')
            ]);

            if (!$aiResult['success']) {
                echo "AI generation failed for campaign {$campaignId}: " . ($aiResult['error'] ?? 'Unknown error') . "\n";
                break;
            }

            $finalSocialText = $aiResult['text'] ?? '';
            $captionOnly     = $aiResult['caption'] ?? $finalSocialText;

            if (empty($finalSocialText)) {
                echo "AI returned empty text for campaign {$campaignId}. Stopping batch.\n";
                break;
            }

            // Safely bound source_link to 255 chars for DB column compatibility
            $dbSourceLink = $itemLink !== '' ? mb_substr($itemLink, 0, 255) : null;

            // Prepare attached media (from Facebook/Instagram source if available)
            $itemMediaUrls = !empty($selectedItem['media_urls']) && is_array($selectedItem['media_urls'])
                ? array_values(array_filter($selectedItem['media_urls']))
                : [];
            $mediaUrlPrimary = !empty($itemMediaUrls[0]) ? mb_substr($itemMediaUrls[0], 0, 255) : null;
            $mediaUrlsJson   = !empty($itemMediaUrls) ? json_encode($itemMediaUrls) : null;

            // Insert into database for each selected social account
            if (!empty($campaign['selected_accounts'])) {
                foreach ($campaign['selected_accounts'] as $accountId) {
                    $insertStmt->execute([
                        $userId,
                        $campaignId,
                        (int)$accountId,
                        $finalSocialText,
                        $mediaUrlPrimary,
                        $mediaUrlsJson,
                        $scheduledDate,
                        $dbSourceLink
                    ]);
                }
            }

            // Insert into database for each selected mailing list
            if (!empty($targetMailingLists)) {
                $mlContent = $captionOnly;
                if (!empty($selectedItem['title']) || $itemLink !== '') {
                    $mlContent = json_encode([
                        'title'       => !empty($selectedItem['title']) ? $selectedItem['title'] : 'Update',
                        'description' => $captionOnly,
                        'link'        => $itemLink
                    ], JSON_UNESCAPED_UNICODE);
                }

                foreach ($targetMailingLists as $mlId) {
                    $insertStmt->execute([
                        $userId,
                        $campaignId,
                        null,
                        $mlContent,
                        $mediaUrlPrimary,
                        $mediaUrlsJson,
                        $scheduledDate,
                        'mailing_list:' . (int)$mlId
                    ]);
                }
            }

            // Increment user AI credits usage
            UsageManager::incrementAiUsage($userId, 1);

            $countSlotsStmt->execute([$campaignId]);
            $generatedCount = (int)$countSlotsStmt->fetchColumn();

            echo "Generated post {$generatedCount}/{$targetTotalPosts} for Campaign {$campaignId} scheduled for {$scheduledDate} UTC (Local: {$localDateTimeStr} {$userTzString}).\n";
        }

        // Final DB check to mark completed if target reached
        $countSlotsStmt->execute([$campaignId]);
        $finalCount = (int)$countSlotsStmt->fetchColumn();
        if ($finalCount >= $targetTotalPosts) {
            AiCampaign::updateStatus($campaignId, 'completed');
            echo "Campaign {$campaignId} completed successfully ({$finalCount}/{$targetTotalPosts}).\n";
        }
    }

    echo "[END] AI Campaign Worker finished.\n";
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
