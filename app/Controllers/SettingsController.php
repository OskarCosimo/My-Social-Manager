<?php // app/Controllers/SettingsController.php

require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/TwoFactor.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/Plan.php';
require_once __DIR__ . '/../Models/UsageManager.php';
require_once __DIR__ . '/../Models/PaymentTransaction.php';

class SettingsController {

    public function index(): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        // Fetch current logged in user from database
        $userId = (int)$_SESSION['user_id'];
        $user = User::findById($userId);

        // Clear any stale pending password change when returning to settings
        unset($_SESSION['pending_password_change']);

        // Get available languages from the lang directory
        $langDir = __DIR__ . '/../../lang/';
        $availableLanguages = [];
        if (is_dir($langDir)) {
            $files = scandir($langDir);
            foreach ($files as $file) {
                if (pathinfo($file, PATHINFO_EXTENSION) === 'json') {
                    $availableLanguages[] = basename($file, '.json');
                }
            }
        }

        // Fetch current preferences from session or fallback to user model / defaults
        $currentLang = $_SESSION['app_language'] ?? ($user['language'] ?? Config::DEFAULT_LANG);
        $userTz = $_SESSION['user_timezone'] ?? ($user['timezone'] ?? 'UTC');

        // Fetch user's current subscription details and visible payment receipts
        $userPlan = Plan::getByUserId($userId);
        $userLimits = UsageManager::getUserLimits($userId);
        $userReceipts = PaymentTransaction::getByUserId($userId, true);

        require_once __DIR__ . '/../Views/settings/index.php';
    }

    /**
     * Save user preferences including language and timezone
     */
    public function save(): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        $userId = (int)$_SESSION['user_id'];
        $newLang = $_POST['language'] ?? 'en';
        $timezone = $_POST['timezone'] ?? 'UTC';

        // Sanitize language input to prevent directory traversal or injection
        $newLang = preg_replace('/[^a-z]/', '', $newLang);

        // Validate timezone against native PHP timezone identifiers
        if (!in_array($timezone, timezone_identifiers_list())) {
            $timezone = 'UTC';
        }

        // 1. Set global cookie valid for the entire platform (365 days) across all paths
        setcookie('lang', $newLang, time() + (86400 * 365), '/');

        // 2. Persist the new settings to the database
        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE users SET language = ?, timezone = ? WHERE id = ?");
        
        if ($stmt->execute([$newLang, $timezone, $userId])) {
            // Update session variables so the UI reflects changes immediately
            $_SESSION['app_language'] = $newLang;
            $_SESSION['user_timezone'] = $timezone;
            $_SESSION['success'] = "Settings updated successfully.";
        } else {
            $_SESSION['error'] = "Failed to update settings.";
        }

        // Redirect back to settings page
        header('Location: /settings');
        exit;
    }

    /**
     * Handle password change request (supports SSO accounts without initial password and 2FA challenge)
     */
    public function changePassword(): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        $userId = (int)$_SESSION['user_id'];
        $user = User::findById($userId);

        if (!$user) {
            header('Location: /login');
            exit;
        }

        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';

        // Verify current password only if the user already has a password set
        if (!empty($user['password'])) {
            if (empty($currentPassword) || !password_verify($currentPassword, $user['password'])) {
                $_SESSION['error'] = "Current password is incorrect.";
                header('Location: /settings');
                exit;
            }
        }

        // Validate new password length
        if (empty($newPassword) || strlen($newPassword) < 8) {
            $_SESSION['error'] = "Password must be at least 8 characters long.";
            header('Location: /settings');
            exit;
        }

        $newPasswordHash = password_hash($newPassword, PASSWORD_ARGON2ID);

        // Require 2FA verification before applying the password change if 2FA is active
        if (!empty($user['two_factor_enabled']) && !empty($user['two_factor_secret'])) {
            $_SESSION['pending_password_change'] = [
                'user_id' => $userId,
                'password_hash' => $newPasswordHash,
                'expires_at' => time() + 300
            ];
            header('Location: /settings/password/2fa');
            exit;
        }

        if (User::updatePassword($userId, $newPasswordHash)) {
            $_SESSION['success'] = "Password updated successfully.";
        } else {
            $_SESSION['error'] = "Failed to update password.";
        }

        header('Location: /settings');
        exit;
    }

    /**
     * Render 2FA verification form for pending password change
     */
    public function showPassword2fa(): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        $userId = (int)$_SESSION['user_id'];
        $pending = $_SESSION['pending_password_change'] ?? null;

        if (!$pending || (int)($pending['user_id'] ?? 0) !== $userId || (int)($pending['expires_at'] ?? 0) < time()) {
            unset($_SESSION['pending_password_change']);
            $_SESSION['error'] = "Password change session expired. Please try again.";
            header('Location: /settings');
            exit;
        }

        $user = User::findById($userId);
        if (!$user || empty($user['two_factor_enabled']) || empty($user['two_factor_secret'])) {
            unset($_SESSION['pending_password_change']);
            header('Location: /settings');
            exit;
        }

        require_once __DIR__ . '/../Views/settings/password-2fa.php';
    }

    /**
     * Verify 2FA code and finalize the pending password change
     */
    public function verifyPassword2fa(): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        $userId = (int)$_SESSION['user_id'];
        $pending = $_SESSION['pending_password_change'] ?? null;

        if (!$pending || (int)($pending['user_id'] ?? 0) !== $userId || (int)($pending['expires_at'] ?? 0) < time()) {
            unset($_SESSION['pending_password_change']);
            $_SESSION['error'] = "Password change session expired. Please try again.";
            header('Location: /settings');
            exit;
        }

        $user = User::findById($userId);
        if (!$user || empty($user['two_factor_enabled']) || empty($user['two_factor_secret'])) {
            unset($_SESSION['pending_password_change']);
            header('Location: /settings');
            exit;
        }

        $code = trim($_POST['code'] ?? '');

        if (TwoFactor::verifyCode($user['two_factor_secret'], $code)) {
            $newPasswordHash = $pending['password_hash'];
            unset($_SESSION['pending_password_change']);

            if (User::updatePassword($userId, $newPasswordHash)) {
                $_SESSION['success'] = "Password updated successfully.";
            } else {
                $_SESSION['error'] = "Failed to update password.";
            }

            header('Location: /settings');
            exit;
        }

        $_SESSION['error'] = "Invalid 2FA verification code.";
        header('Location: /settings/password/2fa');
        exit;
    }
}
