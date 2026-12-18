<?php // cron/publisher_worker.php

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__) . '/');
}

require_once BASE_PATH . 'app/Core/Config.php';
require_once BASE_PATH . 'app/Core/Database.php';
require_once BASE_PATH . 'app/Core/SocialPluginInterface.php';
require_once BASE_PATH . 'app/Models/SocialAccount.php';
require_once BASE_PATH . 'app/Models/UsageManager.php';
require_once BASE_PATH . 'app/Models/MailingList.php';
require_once BASE_PATH . 'app/Core/Mailer.php';
require_once BASE_PATH . 'app/Services/MediaFallbackService.php';
require_once BASE_PATH . 'app/Services/AiContentService.php';

// Allow execution either via CLI or via internal PHP cron runner
if (php_sapi_name() !== 'cli' && !defined('INTERNAL_CRON_EXEC')) {
    die("This script can only be run from the command line or internal runner.");
}

// Prevent PHP execution timeout during AI email translations and batch publishing
@set_time_limit(0);

date_default_timezone_set('UTC');

echo "[START] Publisher Worker started at " . date('Y-m-d H:i:s') . "\n";

// Ensure platform_settings column exists before querying social_accounts
SocialAccount::ensurePlatformSettingsColumn();

$db = Database::getInstance();

// Use LEFT JOIN to support posts with NULL social_account_id (Mailing List campaigns)
$stmt = $db->prepare("
    SELECT p.*, s.plugin_id AS network_type, s.access_token, s.refresh_token, s.platform_user_id, s.platform_name, s.platform_settings
    FROM posts p
    LEFT JOIN social_accounts s ON p.social_account_id = s.id
    WHERE p.status = 'scheduled' 
      AND p.scheduled_for <= NOW()
    ORDER BY p.scheduled_for ASC
    LIMIT 50
");
$stmt->execute();
$posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($posts)) {
    echo "No scheduled posts to publish.\n";
    return;
}

echo "Found " . count($posts) . " posts to process.\n";

foreach ($posts as $post) {

    // 1. Handle Mailing List Post
    if (empty($post['social_account_id']) && !empty($post['source_link']) && str_starts_with($post['source_link'], 'mailing_list:')) {
        $listId = (int)str_replace('mailing_list:', '', $post['source_link']);
        echo "Processing post ID [{$post['id']}] for Mailing List [{$listId}]\n";

        try {
            $subscribers = MailingList::getActiveSubscribersWithLanguage($listId);
            $listInfo = MailingList::getById($listId, (int)$post['user_id']);

            if (!empty($subscribers)) {
                if (!UsageManager::canSendEmails((int)$post['user_id'], count($subscribers))) {
                    $failStmt = $db->prepare("UPDATE posts SET status = 'failed', error_log = 'Email quota exceeded' WHERE id = ?");
                    $failStmt->execute([$post['id']]);
                    echo " - Error: Monthly email limit exceeded for user ID {$post['user_id']}.\n";
                    continue;
                }

                $postData = json_decode($post['content'], true);
                if (is_array($postData) && isset($postData['title'])) {
                    $itemTitle = $postData['title'];
                    $itemDesc = $postData['description'] ?? '';
                    $itemLink = $postData['link'] ?? '';
                } else {
                    $itemTitle = 'Update';
                    $itemDesc = $post['content'];
                    $itemLink = '';
                }

                // Decode any pre-encoded HTML entities (and malformed &39;) before rendering
                $itemTitle = str_replace('&39;', "'", html_entity_decode((string)$itemTitle, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $itemDesc  = str_replace('&39;', "'", html_entity_decode((string)$itemDesc, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                $listName = $listInfo ? $listInfo['name'] : 'Mailing List';
                $subject = $listName . ': ' . $itemTitle;

                $htmlBody = "<div style='font-family: Arial, Helvetica, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e1e8ed; border-radius: 8px;'>";
                $htmlBody .= "<h2 style='color: #111; margin-top: 0;'>" . htmlspecialchars($itemTitle, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</h2>";

                $mediaUrls = !empty($post['media_urls']) ? json_decode($post['media_urls'], true) : [];
                if (!empty($mediaUrls) && is_array($mediaUrls) && !empty($mediaUrls[0]) && !preg_match('/\.(mp4|webm|mov|avi)(\?|$)/i', (string)$mediaUrls[0])) {
                    $htmlBody .= "<p style='margin: 15px 0;'><img src='" . htmlspecialchars($mediaUrls[0], ENT_QUOTES | ENT_HTML5, 'UTF-8') . "' style='max-width: 100%; height: auto; border-radius: 6px; display: block;' /></p>";
                }

                if (!empty($itemDesc)) {
                    $htmlBody .= "<div style='margin: 15px 0; font-size: 15px; color: #444;'>" . nl2br(htmlspecialchars($itemDesc, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8')) . "</div>";
                }

                if (!empty($itemLink)) {
                    $htmlBody .= "<p style='margin-top: 25px;'><a href='" . htmlspecialchars($itemLink, ENT_QUOTES | ENT_HTML5, 'UTF-8') . "' target='_blank' rel='noopener noreferrer' style='background-color: #0d6efd; color: #ffffff; padding: 10px 18px; text-decoration: none; border-radius: 4px; display: inline-block; font-weight: bold;'>Read Article</a></p>";
                }

                $htmlBody .= "</div>";

                // Group recipients by preferred language when enabled on the mailing list
                $allowSubscriberLanguage = !empty($listInfo['allow_subscriber_language']);
                $groupedByLang = [];
                foreach ($subscribers as $sub) {
                    $subLang = (string)($sub['language'] ?? 'en');
                    $langKey = $allowSubscriberLanguage ? $subLang : 'default';
                    $groupedByLang[$langKey][] = [
                        'email' => $sub['email'],
                        'lang'  => $allowSubscriberLanguage ? $subLang : 'en'
                    ];
                }

                $appBaseUrl = rtrim(Config::APP_URL, '/');
                $sentCount = 0;

                foreach ($groupedByLang as $langCode => $recipientEntries) {
                    $sendSubject = $subject;
                    $sendHtmlBody = $htmlBody;

                    if ($allowSubscriberLanguage && $langCode !== 'default') {
                        if (UsageManager::canGenerateAi((int)$post['user_id'])) {
                            $translation = AiContentService::translateEmailContent($subject, $htmlBody, $langCode);
                            if (!empty($translation['success'])) {
                                $sendSubject = str_replace('&39;', "'", html_entity_decode((string)$translation['subject'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                                $sendHtmlBody = str_replace('&39;', "'", (string)$translation['html']);
                                UsageManager::incrementAiUsage((int)$post['user_id'], 1);
                                echo " - AI adapted email for language [{$langCode}] (" . count($recipientEntries) . " recipient(s)).\n";
                            } else {
                                $errMsg = "PublisherWorker AI translation fallback for post #{$post['id']} (list #{$listId}, lang {$langCode}): " . ($translation['error'] ?? 'Unknown error');
                                echo " - {$errMsg}\n";
                                error_log($errMsg);
                            }
                        } else {
                            $warnMsg = "PublisherWorker AI credits exhausted for user #{$post['user_id']} on post #{$post['id']} (lang {$langCode}); sending default language.";
                            echo " - {$warnMsg}\n";
                            error_log($warnMsg);
                        }
                    }

                    foreach ($recipientEntries as $entry) {
                        $subscriberEmail = trim((string)$entry['email']);
                        if ($subscriberEmail === '' || !filter_var($subscriberEmail, FILTER_VALIDATE_EMAIL)) {
                            continue;
                        }

                        $personalizedHtmlBody = $listInfo
                            ? MailingList::appendUnsubscribeFooter(
                                $sendHtmlBody,
                                $listInfo,
                                $subscriberEmail,
                                $appBaseUrl,
                                (string)($entry['lang'] ?? 'en')
                            )
                            : $sendHtmlBody;

                        if (Mailer::send($subscriberEmail, $sendSubject, $personalizedHtmlBody)) {
                            $sentCount++;
                        }
                    }
                }

                if ($sentCount > 0) {
                    UsageManager::incrementEmailUsage((int)$post['user_id'], $sentCount);
                }
            }

            $doneStmt = $db->prepare("UPDATE posts SET status = 'published', published_at = NOW(), error_log = NULL WHERE id = ?");
            $doneStmt->execute([$post['id']]);

            if (!empty($post['is_channel_automation']) && (int)$post['is_channel_automation'] === 1) {
                UsageManager::incrementChannelPostUsage($post['user_id']);
            } elseif (!empty($post['is_rss']) && (int)$post['is_rss'] === 1) {
                UsageManager::incrementRssPostUsage($post['user_id']);
            }

            echo " - Success: Post ID {$post['id']} sent to Mailing List #{$listId} successfully.\n";

        } catch (Exception $e) {
            $failStmt = $db->prepare("UPDATE posts SET status = 'failed', error_log = ? WHERE id = ?");
            $failStmt->execute([$e->getMessage(), $post['id']]);
            echo " - Exception: " . $e->getMessage() . "\n";
        }

        continue;
    }

    // 2. Handle Social Account Post
    echo "Processing post ID [{$post['id']}] for network plugin [{$post['network_type']}]\n";

    try {
        $rawNetwork = strtolower(trim($post['network_type'] ?? ''));
        if (empty($rawNetwork)) {
            throw new Exception("Missing network plugin type for post ID {$post['id']}");
        }

        $pascalNetwork = str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $rawNetwork)));
        $pluginClassName = $pascalNetwork . 'Plugin';
        
        $possiblePaths = [
            BASE_PATH . "plugins/{$pascalNetwork}/{$pluginClassName}.php",
            BASE_PATH . "plugins/" . ucfirst($rawNetwork) . "/{$pluginClassName}.php",
            BASE_PATH . "plugins/{$rawNetwork}/{$pluginClassName}.php",
            BASE_PATH . "plugins/" . strtolower($pascalNetwork) . "/{$pluginClassName}.php"
        ];

        $pluginFilePath = null;
        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                $pluginFilePath = $path;
                break;
            }
        }

        $publishedSuccessfully = false;
        $errorResponse = '';

        if ($pluginFilePath) {
            require_once $pluginFilePath;

            if (class_exists($pluginClassName)) {
                $pluginInstance = new $pluginClassName();

                $mediaUrlsArray = [];
                if (!empty($post['media_urls'])) {
                    $decoded = json_decode($post['media_urls'], true);
                    if (is_array($decoded)) {
                        $mediaUrlsArray = $decoded;
                    }
                }
                if (empty($mediaUrlsArray) && !empty($post['media_url'])) {
                    $mediaUrlsArray = [$post['media_url']];
                }

                // Automatic fallback for media-mandated networks (Images: Instagram, Pinterest | Videos: YouTube, TikTok)
                if (MediaFallbackService::isMediaRequired($rawNetwork)) {
                    $needsFallback = empty($mediaUrlsArray);

                    // For video networks (YouTube, TikTok), ensure the attached media is actually a video file
                    if (!$needsFallback && MediaFallbackService::isVideoRequired($rawNetwork)) {
                        if (!MediaFallbackService::isVideoUrl($mediaUrlsArray[0])) {
                            $needsFallback = true;
                        }
                    }

                    if ($needsFallback) {
                        $fallbackMedia = MediaFallbackService::resolvePostMedia($post, $rawNetwork);
                        if (!empty($fallbackMedia)) {
                            $mediaUrlsArray = $fallbackMedia;
                            $updStmt = $db->prepare("UPDATE posts SET media_urls = ? WHERE id = ?");
                            $updStmt->execute([json_encode($mediaUrlsArray), $post['id']]);
                            echo " - Applied fallback media attachment for post #{$post['id']}: {$mediaUrlsArray[0]}\n";
                        }
                    }
                }

                $platformSettings = [];
                if (!empty($post['platform_settings'])) {
                    $decodedSettings = json_decode((string)$post['platform_settings'], true);
                    if (is_array($decodedSettings)) {
                        $platformSettings = $decodedSettings;
                    }
                }

                // Pass post-level hidden tags (if any) to plugins via platformSettings['post_tags']
                if (!empty($post['tags'])) {
                    $rawTagsList = is_string($post['tags']) ? explode(',', $post['tags']) : (array)$post['tags'];
                    $cleanPostTags = [];
                    foreach ($rawTagsList as $t) {
                        $tag = trim(ltrim(trim((string)$t), '#'));
                        if ($tag !== '') {
                            $lowerKey = mb_strtolower($tag, 'UTF-8');
                            if (!isset($cleanPostTags[$lowerKey])) {
                                $cleanPostTags[$lowerKey] = $tag;
                            }
                        }
                    }
                    if (!empty($cleanPostTags)) {
                        $platformSettings['post_tags'] = array_values($cleanPostTags);
                    }
                }

                // Pass post-level title (if any) to plugins via platformSettings['post_title']
                if (!empty($post['title'])) {
                    $cleanPostTitle = trim(strip_tags((string)$post['title']));
                    if ($cleanPostTitle !== '') {
                        $platformSettings['post_title'] = $cleanPostTitle;
                    }
                }

                $cleanContent = $post['content'];
                $sourceLink = $post['source_link'] ?? null;
                $result = null;

                if (method_exists($pluginInstance, 'publishPostWithLink')) {
                    $result = $pluginInstance->publishPostWithLink(
                        $cleanContent, 
                        $mediaUrlsArray, 
                        $post['access_token'], 
                        $sourceLink,
                        $platformSettings
                    );
                } elseif (method_exists($pluginInstance, 'publishPost')) {
                    $result = $pluginInstance->publishPost(
                        $cleanContent, 
                        $mediaUrlsArray, 
                        $post['access_token'],
                        $sourceLink,
                        $platformSettings
                    );
                } else {
                    $publishMethod = null;
                    foreach (['publish', 'send', 'post', 'share', 'submit'] as $method) {
                        if (method_exists($pluginInstance, $method)) {
                            $publishMethod = $method;
                            break;
                        }
                    }

                    if ($publishMethod) {
                        $result = $pluginInstance->$publishMethod($post);
                    } else {
                        throw new Exception("No valid publish method found in class {$pluginClassName}");
                    }
                }

                if (is_array($result)) {
                    if (isset($result['success']) && $result['success'] === true) {
                        $publishedSuccessfully = true;
                    } else {
                        $errorResponse = $result['error'] ?? 'Unknown error returned by plugin method.';
                    }
                } elseif ($result === true) {
                    $publishedSuccessfully = true;
                } else {
                    $errorResponse = 'Plugin method returned unsuccessful response.';
                }
            } else {
                throw new Exception("Plugin class {$pluginClassName} not found in file {$pluginFilePath}");
            }
        } else {
            throw new Exception("Plugin file not found for network: {$rawNetwork}");
        }

        if ($publishedSuccessfully) {
            $doneStmt = $db->prepare("UPDATE posts SET status = 'published', published_at = NOW(), error_log = NULL WHERE id = ?");
            $doneStmt->execute([$post['id']]);

            if (!empty($post['is_channel_automation']) && (int)$post['is_channel_automation'] === 1) {
                UsageManager::incrementChannelPostUsage($post['user_id']);
            } elseif (!empty($post['is_rss']) && (int)$post['is_rss'] === 1) {
                UsageManager::incrementRssPostUsage($post['user_id']);
            }

            echo " - Success: Post ID {$post['id']} published successfully.\n";
        } else {
            $failStmt = $db->prepare("UPDATE posts SET status = 'failed', error_log = ? WHERE id = ?");
            $failStmt->execute([$errorResponse, $post['id']]);
            echo " - Error: {$errorResponse}\n";
        }

    } catch (Exception $e) {
        $failStmt = $db->prepare("UPDATE posts SET status = 'failed', error_log = ? WHERE id = ?");
        $failStmt->execute([$e->getMessage(), $post['id']]);
        echo " - Exception: " . $e->getMessage() . "\n";
    }
}

echo "[END] Publisher Worker finished successfully at " . date('Y-m-d H:i:s') . "\n";
