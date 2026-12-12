<?php
// plugins/Youtube/YoutubePlugin.php

require_once __DIR__ . '/../../app/Models/PluginSetting.php';
require_once __DIR__ . '/../../app/Core/Config.php';

class YoutubePlugin implements SocialPluginInterface {
    
    private const API_TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const API_YT_CHANNELS = 'https://www.googleapis.com/youtube/v3/channels';
    private const API_YT_UPLOAD = 'https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status';

    public function getId(): string {
        return 'youtube';
    }

    public function getName(): string {
        return 'YouTube Channel';
    }

    /**
     * Get official brand color hex code for YouTube
     */
    public function getColor(): string {
        return '#FF0000';
    }

    public function getSettingsFields(): array {
        return [
            'client_id' => [
                'type' => 'text',
                'label' => 'Google Client ID',
                'placeholder' => 'Enter Client ID'
            ],
            'client_secret' => [
                'type' => 'password',
                'label' => 'Google Client Secret',
                'placeholder' => 'Enter Client Secret'
            ],
            'default_video' => [
                'type' => 'text',
                'label' => 'Default Fallback Video URL / Path (for text/link posts)',
                'placeholder' => 'https://example.com/default.mp4 or /public/assets/My-File-Manager/files/...'
            ]
        ];
    }

    private function getCallbackUrl(): string {
        return Config::APP_URL . '/plugin/callback';
    }

    /**
     * Always route through the BYOK setup screen so the user can choose
     * between custom API credentials or leaving them blank to use system keys.
     */
    public function getAuthUrl(): string {
        return '/accounts/manual-setup?platform=' . $this->getId();
    }

    /**
     * Display the BYOK form to the user with explicit instructions
     */
    public function getManualSetupHtml(): string {
        $callbackUrl = Config::APP_URL . '/plugin/callback';
        
        return '
        <div class="alert alert-info small mb-4">
            <strong>BYOK (Bring Your Own Key) Setup:</strong><br>
            YouTube API quotas for video uploads are very strict. Add your own Google Cloud Client ID to bypass shared limits.<br><br>
            1. Go to the <a href="https://console.cloud.google.com/" target="_blank">Google Cloud Console</a> and create a project.<br>
            2. Enable the <strong>YouTube Data API v3</strong> in the Library.<br>
            3. Go to Credentials and create an <strong>OAuth 2.0 Client ID (Web application)</strong>.<br>
            4. Add the following to <strong>Authorized redirect URIs</strong>:<br>
               <code>' . $callbackUrl . '</code><br>
            5. Ensure your app has access to the <code>youtube.upload</code> and <code>youtube.readonly</code> scopes.
        </div>
        
        <input type="hidden" name="byok_submit" value="1">
        
        <div class="mb-3">
            <label class="form-label fw-bold">Custom Google Client ID</label>
            <input type="text" name="custom_client_id" class="form-control" placeholder="Leave blank to use System App">
        </div>
        
        <div class="mb-4">
            <label class="form-label fw-bold">Custom Google Client Secret</label>
            <input type="password" name="custom_client_secret" class="form-control" placeholder="Leave blank to use System App">
        </div>
        ';
    }

    public function handleCallback(array $requestData): array {
        if (isset($requestData['byok_submit'])) {
            $clientId = trim($requestData['custom_client_id'] ?? '');
            $clientSecret = trim($requestData['custom_client_secret'] ?? '');
            $isCustom = true;

            // If left blank by the user, pull the global credentials configured in Admin
            if (empty($clientId) || empty($clientSecret)) {
                $settings = PluginSetting::getForPlugin($this->getId());
                $clientId = trim($settings['client_id'] ?? '');
                $clientSecret = trim($settings['client_secret'] ?? '');
                $isCustom = false;
            }

            if (empty($clientId) || empty($clientSecret)) {
                throw new Exception("Google Client ID or Client Secret missing. Please configure system keys in the Admin panel or provide custom BYOK keys.");
            }

            $_SESSION['byok_' . $this->getId()] = [
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
                'is_custom'     => $isCustom
            ];

            $redirectUri = urlencode($this->getCallbackUrl());
            $scopes = urlencode('https://www.googleapis.com/auth/youtube.upload https://www.googleapis.com/auth/youtube.readonly'); 
            $state = urlencode($this->getId());
            
            $oauthUrl = "https://accounts.google.com/o/oauth2/v2/auth?client_id={$clientId}&redirect_uri={$redirectUri}&response_type=code&scope={$scopes}&state={$state}&access_type=offline&prompt=consent";
            header("Location: " . $oauthUrl);
            exit;
        }

        if (isset($requestData['error'])) {
            throw new Exception("YouTube Error: " . ($requestData['error_description'] ?? 'Unknown error'));
        }

        $code = $requestData['code'] ?? '';
        $byok = $_SESSION['byok_' . $this->getId()] ?? [];
        $clientId = $byok['client_id'] ?? '';
        $clientSecret = $byok['client_secret'] ?? '';
        
        $postData = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $this->getCallbackUrl()
        ];

        $ch = curl_init(self::API_TOKEN_URL);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        $responseRaw = curl_exec($ch);
        curl_close($ch);
        $response = json_decode($responseRaw, true);

        if (isset($response['error']) || empty($response['access_token'])) {
            throw new Exception("Token Error: " . ($response['error_description'] ?? 'Failed to obtain token.'));
        }
        
        $accessToken = $response['access_token'];
        $expiresIn = $response['expires_in'] ?? null;
        $refreshToken = $response['refresh_token'] ?? null;
        
        $ch2 = curl_init(self::API_YT_CHANNELS . '?part=snippet&mine=true');
        curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch2, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$accessToken}"]);
        $channelRaw = curl_exec($ch2);
        curl_close($ch2);
        
        $channelData = json_decode($channelRaw, true);

        if (empty($channelData['items'])) {
            throw new Exception("No YouTube Channel found for this Google Account.");
        }

        $channel = $channelData['items'][0];
        
        $finalToken = json_encode([
            'token' => $accessToken,
            'refresh_token' => $refreshToken,
            'client_id' => $clientId,
            'client_secret' => $clientSecret
        ]);
        
        unset($_SESSION['byok_' . $this->getId()]);

        return [
            'access_token' => $finalToken,
            'platform_user_id' => $channel['id'],
            'platform_name' => $channel['snippet']['title'] ?? 'YouTube Channel',
            'expires_in' => $expiresIn,
            'refresh_token' => $refreshToken
        ];
    }

    /**
     * Live verification of YouTube/Google access token
     */
    public function checkTokenStatus(string $accessToken): array {
        $decoded = json_decode($accessToken, true);
        $tokenData = is_array($decoded) ? $decoded : ['token' => $accessToken];
        $realToken = $this->getValidAccessToken($tokenData);

        $ch = curl_init(self::API_YT_CHANNELS . '?part=snippet&mine=true');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$realToken}"]);
        $channelRaw = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $channelData = json_decode($channelRaw, true) ?? [];

        if ($httpCode === 200 && !empty($channelData['items'][0]['snippet']['title'])) {
            $channelTitle = $channelData['items'][0]['snippet']['title'];
            return [
                'valid' => true,
                'message' => "YouTube active ({$channelTitle})"
            ];
        }

        $errorMsg = $channelData['error']['message'] ?? "Google access token expired or invalid (HTTP {$httpCode}). Please reconnect.";
        return [
            'valid' => false,
            'message' => $errorMsg
        ];
    }

    /**
     * Merge explicit hidden post tags with text hashtags for YouTube snippet.tags within the 500-char total limit
     */
    private function extractHashtags(string $text, array $explicitTags = []): array {
        $tags = [];
        $totalLength = 0;

        $addTag = static function (string $rawTag) use (&$tags, &$totalLength): bool {
            // Strip leading '#' and forbidden '<' / '>' characters
            $cleanTag = trim(str_replace(['<', '>'], '', ltrim(trim($rawTag), '#')));
            if ($cleanTag === '') {
                return true;
            }

            $lowerKey = mb_strtolower($cleanTag, 'UTF-8');
            if (isset($tags[$lowerKey])) {
                return true;
            }

            // YouTube limits total tag characters (including separators) to 500
            $tagLen = mb_strlen($cleanTag, 'UTF-8');
            $projectedLength = $totalLength + $tagLen + ($totalLength > 0 ? 1 : 0);
            if ($projectedLength > 480) {
                return false;
            }

            $tags[$lowerKey] = $cleanTag;
            $totalLength = $projectedLength;
            return true;
        };

        // 1. Add explicit tags passed from compose/worker first
        foreach ($explicitTags as $rawTag) {
            if (!$addTag((string)$rawTag)) {
                return array_values($tags);
            }
        }

        // 2. Strip URLs and extract inline hashtags from text
        $textWithoutUrls = preg_replace('/https?:\/\/[^\s<>"\'\)]+/u', ' ', $text);
        if (preg_match_all('/(?:^|\s)#([\p{L}\p{N}_\-]+)/u', $textWithoutUrls, $matches)) {
            foreach ($matches[1] as $rawTag) {
                if (!$addTag((string)$rawTag)) {
                    break;
                }
            }
        }

        return array_values($tags);
    }

    public function publishPost(string $content, array $mediaUrls, string $accessToken): array {
        return $this->publishPostWithLink($content, $mediaUrls, $accessToken, null, []);
    }

    /**
     * Publish video to YouTube via official Resumable Upload protocol
     */
    public function publishPostWithLink(
        string $content,
        array $mediaUrls,
        string $accessToken,
        ?string $sourceLink = null,
        array $platformSettings = []
    ): array {
        $decoded = json_decode($accessToken, true);
        $tokenData = is_array($decoded) ? $decoded : ['token' => $accessToken];
        $realToken = $this->getValidAccessToken($tokenData);

        if (empty($mediaUrls) || empty($mediaUrls[0])) {
            return ['success' => false, 'error' => 'YouTube requires a video file.'];
        }

        $videoTarget = $mediaUrls[0];
        $localFilePath = $this->resolveLocalFilePath($videoTarget);

        if (!$localFilePath || !file_exists($localFilePath)) {
            return ['success' => false, 'error' => "Video file not accessible on server: {$videoTarget}"];
        }

        $fileSize = filesize($localFilePath);
        if ($fileSize <= 0) {
            return ['success' => false, 'error' => "Video file is empty (0 bytes)."];
        }

        // Prepare video metadata
        $rawPlainText = trim(strip_tags(html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $cleanLines = array_values(array_filter(array_map('trim', explode("\n", $rawPlainText))));

        $explicitTitle = isset($platformSettings['post_title'])
            ? trim(str_replace(['<', '>'], '', strip_tags((string)$platformSettings['post_title'])))
            : '';
        if ($explicitTitle !== '') {
            $title = mb_strimwidth($explicitTitle, 0, 100, '...');
        } else {
            $title = !empty($cleanLines[0]) ? mb_strimwidth($cleanLines[0], 0, 95, '...') : 'New Video';
        }

        $explicitTags = isset($platformSettings['post_tags']) && is_array($platformSettings['post_tags'])
            ? $platformSettings['post_tags']
            : [];
        $tags = $this->extractHashtags($rawPlainText, $explicitTags);
        
        $description = $rawPlainText;
        if (!empty($sourceLink) && !str_contains($description, $sourceLink)) {
            $description .= "\n\n" . $sourceLink;
        }

        // STEP 1: Initialize Resumable Upload Session
        $snippet = [
            'title'       => $title,
            'description' => $description,
            'categoryId'  => '22'
        ];

        if (!empty($tags)) {
            $snippet['tags'] = $tags;
        }

        $metadata = json_encode([
            'snippet' => $snippet,
            'status' => [
                'privacyStatus'           => 'public',
                'selfDeclaredMadeForKids' => false
            ]
        ]);

        $chInit = curl_init(self::API_YT_UPLOAD);
        curl_setopt($chInit, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($chInit, CURLOPT_POST, true);
        curl_setopt($chInit, CURLOPT_POSTFIELDS, $metadata);
        curl_setopt($chInit, CURLOPT_HEADER, true);
        curl_setopt($chInit, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer {$realToken}",
            "Content-Type: application/json; charset=UTF-8",
            "X-Upload-Content-Length: {$fileSize}",
            "X-Upload-Content-Type: video/mp4"
        ]);

        $responseRaw = curl_exec($chInit);
        $httpCode = curl_getinfo($chInit, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($chInit, CURLINFO_HEADER_SIZE);
        curl_close($chInit);

        if ($httpCode !== 200) {
            return ['success' => false, 'error' => "YouTube upload initialization failed (HTTP {$httpCode})."];
        }

        $headers = substr($responseRaw, 0, $headerSize);
        if (!preg_match('/^location:\s*(.*)$/mi', $headers, $matches)) {
            return ['success' => false, 'error' => 'YouTube did not return a valid upload location URL.'];
        }

        $uploadUrl = trim($matches[1]);

        // STEP 2: Stream video binary content to the Resumable Location
        $fp = fopen($localFilePath, 'rb');
        if (!$fp) {
            return ['success' => false, 'error' => "Unable to read video file for upload."];
        }

        $chUpload = curl_init($uploadUrl);
        curl_setopt($chUpload, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($chUpload, CURLOPT_PUT, true);
        curl_setopt($chUpload, CURLOPT_INFILE, $fp);
        curl_setopt($chUpload, CURLOPT_INFILESIZE, $fileSize);
        curl_setopt($chUpload, CURLOPT_TIMEOUT, 600);
        curl_setopt($chUpload, CURLOPT_HTTPHEADER, [
            "Content-Type: video/mp4",
            "Content-Length: {$fileSize}"
        ]);

        $uploadRes = curl_exec($chUpload);
        $uploadHttp = curl_getinfo($chUpload, CURLINFO_HTTP_CODE);
        curl_close($chUpload);
        fclose($fp);

        $resultData = json_decode($uploadRes, true) ?? [];

        if (in_array($uploadHttp, [200, 201]) && !empty($resultData['id'])) {
            return ['success' => true, 'post_id' => $resultData['id']];
        }

        $errorMsg = $resultData['error']['message'] ?? "Upload failed with HTTP code {$uploadHttp}";
        return ['success' => false, 'error' => "YouTube upload error: {$errorMsg}"];
    }

    /**
     * Resolve a web URL or relative path to a local filesystem path on the server
     */
    private function resolveLocalFilePath(string $target): ?string {
        if (file_exists($target) && is_file($target)) {
            return $target;
        }

        $basePath = defined('BASE_PATH') ? BASE_PATH : (dirname(__DIR__, 2) . '/');
        $parsedPath = parse_url($target, PHP_URL_PATH);

        if (!empty($parsedPath)) {
            $relativePath = ltrim($parsedPath, '/');
            $fileName = basename($parsedPath);

            $candidates = [
                $basePath . $relativePath,
                $basePath . 'public/' . $relativePath,
                $basePath . preg_replace('#^public/#', '', $relativePath),
            ];

            if (!empty($_SERVER['DOCUMENT_ROOT'])) {
                $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/';
                $candidates[] = $docRoot . $relativePath;
                $candidates[] = $docRoot . preg_replace('#^public/#', '', $relativePath);
            }

            // Auto-heal missing user folder or wrong domain: search inside user folders
            $filesDir = $basePath . 'public/assets/My-File-Manager/files/';
            if (is_dir($filesDir)) {
                $candidates[] = $filesDir . $fileName;
                $userDirs = glob($filesDir . 'user_*', GLOB_ONLYDIR);
                if (!empty($userDirs)) {
                    foreach ($userDirs as $uDir) {
                        $candidates[] = $uDir . '/' . $fileName;
                    }
                }
            }

            foreach ($candidates as $candidate) {
                if (file_exists($candidate) && is_file($candidate)) {
                    return $candidate;
                }
            }
        }

        // External remote download fallback
        if (filter_var($target, FILTER_VALIDATE_URL)) {
            $tmpFile = sys_get_temp_dir() . '/yt_upload_' . uniqid() . '.mp4';
            $fp = @fopen($tmpFile, 'w+');
            if ($fp) {
                $ch = curl_init($target);
                curl_setopt($ch, CURLOPT_FILE, $fp);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 90);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
                curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                fclose($fp);

                if (file_exists($tmpFile) && filesize($tmpFile) > 1024 && $httpCode === 200) {
                    return $tmpFile;
                }
                @unlink($tmpFile);
            }
        }

        return null;
    }

    /**
     * Helper to retrieve a valid YouTube access token with automatic refresh
     */
    private function getValidAccessToken(array $tokenData): string {
        $token = $tokenData['token'] ?? '';
        $refreshToken = $tokenData['refresh_token'] ?? '';
        $clientId = $tokenData['client_id'] ?? '';
        $clientSecret = $tokenData['client_secret'] ?? '';

        if (empty($clientId) || empty($clientSecret)) {
            $settings = PluginSetting::getForPlugin($this->getId());
            $clientId = $settings['client_id'] ?? '';
            $clientSecret = $settings['client_secret'] ?? '';
        }

        if (!empty($refreshToken) && !empty($clientId) && !empty($clientSecret)) {
            $ch = curl_init(self::API_TOKEN_URL);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
                'refresh_token' => $refreshToken,
                'grant_type'    => 'refresh_token'
            ]));
            $refreshRes = json_decode(curl_exec($ch), true);
            curl_close($ch);

            if (!empty($refreshRes['access_token'])) {
                return $refreshRes['access_token'];
            }
        }

        return $token;
    }

    /**
     * Instructions displayed to the administrator in the Admin Plugins Config tab
     */
    public function getAdminInstructionsHtml(): string {
        $callbackUrl = Config::APP_URL . '/plugin/callback';

        return '
        <div class="mb-3">
            <h6 class="fw-bold text-primary mb-1">Step 1: Create Google Cloud Project</h6>
            <p class="text-muted small mb-0">
                Go to <a href="https://console.cloud.google.com/" target="_blank" class="fw-bold">Google Cloud Console</a> and create or select a project.
            </p>
        </div>

        <hr class="my-3 text-muted">

        <div class="mb-3">
            <h6 class="fw-bold text-primary mb-1">Step 2: Enable YouTube Data API v3</h6>
            <p class="text-muted small mb-0">
                Go to <strong>APIs & Services &rarr; Library</strong>, search for <strong>YouTube Data API v3</strong>, and click <strong>Enable</strong>.
            </p>
        </div>

        <hr class="my-3 text-muted">

        <div class="mb-3">
            <h6 class="fw-bold text-primary mb-1">Step 3: Configure Consent Screen & Scopes</h6>
            <p class="text-muted small mb-0">
                Under <strong>OAuth consent screen</strong>, select External and add scopes:<br>
                <code>https://www.googleapis.com/auth/youtube.upload</code> and <code>https://www.googleapis.com/auth/youtube.readonly</code>.<br>
                While in testing, add your Google account to <strong>Test Users</strong>.
            </p>
        </div>

        <hr class="my-3 text-muted">

        <div class="mb-3">
            <h6 class="fw-bold text-primary mb-1">Step 4: Create OAuth Client ID</h6>
            <p class="text-muted small mb-1">
                Go to <strong>Credentials &rarr; Create Credentials &rarr; OAuth client ID</strong> (Web application) and add this Authorized redirect URI:
            </p>
            <div class="input-group input-group-sm mb-2">
                <input type="text" class="form-control font-monospace" id="adminYtRedirect" value="' . htmlspecialchars($callbackUrl) . '" readonly>
                <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById(\'adminYtRedirect\').value); this.innerText=\'Copied!\';">Copy URI</button>
            </div>
        </div>

        <hr class="my-3 text-muted">

        <div>
            <h6 class="fw-bold text-primary mb-1">Step 5: Copy Keys</h6>
            <p class="text-muted small mb-0">
                Copy the generated <strong>Client ID</strong> and <strong>Client Secret</strong> and paste them below.
            </p>
        </div>
        ';
    }
}
