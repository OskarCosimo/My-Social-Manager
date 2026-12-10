<?php
// app/Core/Workspace.php

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Crypto.php';

class Workspace {

    private const COOKIE_NAME = 'msm_workspace_owner';
    private const COOKIE_TTL_SECONDS = 2592000; // 30 days

    private static ?array $cachedContext = null;
    private static ?int $cachedForAuthId = null;
    private static ?int $cachedForSessionTarget = null;

    /**
     * Get the real authenticated user ID
     */
    public static function getAuthUserId(): int {
        return (int)($_SESSION['user_id'] ?? 0);
    }

    /**
     * Reset cached workspace context (called after switching workspace)
     */
    public static function resetCache(): void {
        self::$cachedContext = null;
        self::$cachedForAuthId = null;
        self::$cachedForSessionTarget = null;
    }

    /**
     * Resolve and strictly validate the active workspace context against the database
     */
    public static function getContext(): array {
        $authUserId = self::getAuthUserId();
        if ($authUserId <= 0) {
            return [
                'auth_user_id'      => 0,
                'workspace_user_id' => 0,
                'is_team'           => false,
                'role'              => 'guest',
                'requires_approval' => false,
                'owner_email'       => '',
                'owner_timezone'    => 'UTC'
            ];
        }

        $requestedOwnerId = isset($_SESSION['active_workspace_owner_id'])
            ? (int)$_SESSION['active_workspace_owner_id']
            : (isset($_COOKIE[self::COOKIE_NAME]) ? (int)$_COOKIE[self::COOKIE_NAME] : $authUserId);

        if (
            self::$cachedContext !== null &&
            self::$cachedForAuthId === $authUserId &&
            self::$cachedForSessionTarget === $requestedOwnerId
        ) {
            return self::$cachedContext;
        }

        $defaultContext = [
            'auth_user_id'      => $authUserId,
            'workspace_user_id' => $authUserId,
            'is_team'           => false,
            'role'              => 'administrator',
            'requires_approval' => false,
            'owner_email'       => (string)($_SESSION['user_email'] ?? ''),
            'owner_timezone'    => (string)($_SESSION['user_timezone'] ?? 'UTC')
        ];

        if ($requestedOwnerId <= 0 || $requestedOwnerId === $authUserId) {
            $_SESSION['active_workspace_owner_id'] = $authUserId;
            self::$cachedContext = $defaultContext;
            self::$cachedForAuthId = $authUserId;
            self::$cachedForSessionTarget = $authUserId;
            return $defaultContext;
        }

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT tm.owner_user_id, tm.role, tm.requires_approval, u.email AS owner_email, u.timezone AS owner_timezone, u.status AS owner_status
                FROM team_members tm
                JOIN users u ON u.id = tm.owner_user_id
                WHERE tm.owner_user_id = ?
                  AND tm.member_user_id = ?
                  AND tm.status = 'accepted'
                LIMIT 1
            ");
            $stmt->execute([$requestedOwnerId, $authUserId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row && ($row['owner_status'] ?? 'active') === 'active') {
                $role = (string)$row['role'];
                $requiresApproval = ($role === 'content_provider') && ((int)$row['requires_approval'] === 1);
                $ownerEmail = !empty($row['owner_email']) ? (Crypto::decrypt((string)$row['owner_email']) ?? '') : '';

                $_SESSION['active_workspace_owner_id'] = (int)$row['owner_user_id'];

                $context = [
                    'auth_user_id'      => $authUserId,
                    'workspace_user_id' => (int)$row['owner_user_id'],
                    'is_team'           => true,
                    'role'              => $role,
                    'requires_approval' => $requiresApproval,
                    'owner_email'       => $ownerEmail,
                    'owner_timezone'    => !empty($row['owner_timezone']) ? (string)$row['owner_timezone'] : 'UTC'
                ];

                self::$cachedContext = $context;
                self::$cachedForAuthId = $authUserId;
                self::$cachedForSessionTarget = (int)$row['owner_user_id'];
                return $context;
            }
        } catch (\Throwable $e) {
            // Gracefully fallback to personal workspace if team schema is not yet migrated
        }

        // Membership invalid, revoked, or owner suspended: force fallback to personal workspace
        $_SESSION['active_workspace_owner_id'] = $authUserId;
        self::setWorkspaceCookie($authUserId);

        self::$cachedContext = $defaultContext;
        self::$cachedForAuthId = $authUserId;
        self::$cachedForSessionTarget = $authUserId;
        return $defaultContext;
    }

    /**
     * Get the active workspace owner user ID (personal or team owner)
     */
    public static function getWorkspaceUserId(): int {
        return (int)self::getContext()['workspace_user_id'];
    }

    /**
     * Determine whether the user is currently operating inside someone else's team workspace
     */
    public static function isTeamWorkspace(): bool {
        return (bool)self::getContext()['is_team'];
    }

    /**
     * Get the user's role in the active workspace
     */
    public static function getRole(): string {
        return (string)self::getContext()['role'];
    }

    /**
     * Determine whether posts created by the current user require approval before publishing
     */
    public static function requiresApproval(): bool {
        return (bool)self::getContext()['requires_approval'];
    }

    /**
     * Get effective timezone for the active workspace
     */
    public static function getTimezone(): string {
        $ctx = self::getContext();
        if ($ctx['is_team']) {
            return $ctx['owner_timezone'] ?: 'UTC';
        }
        return (string)($_SESSION['user_timezone'] ?? 'UTC');
    }

    /**
     * Switch active workspace to personal account or an accepted team owner's workspace
     */
    public static function switchWorkspace(int $ownerUserId): bool {
        $authUserId = self::getAuthUserId();
        if ($authUserId <= 0) {
            return false;
        }

        if ($ownerUserId <= 0 || $ownerUserId === $authUserId) {
            $_SESSION['active_workspace_owner_id'] = $authUserId;
            self::setWorkspaceCookie($authUserId);
            self::resetCache();
            return true;
        }

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT tm.id
                FROM team_members tm
                JOIN users u ON u.id = tm.owner_user_id
                WHERE tm.owner_user_id = ?
                  AND tm.member_user_id = ?
                  AND tm.status = 'accepted'
                  AND u.status = 'active'
                LIMIT 1
            ");
            $stmt->execute([$ownerUserId, $authUserId]);
            if (!$stmt->fetchColumn()) {
                return false;
            }

            $_SESSION['active_workspace_owner_id'] = $ownerUserId;
            self::setWorkspaceCookie($ownerUserId);
            self::resetCache();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Store workspace preference in a secure HTTP-only cookie
     */
    public static function setWorkspaceCookie(int $ownerUserId): void {
        if (headers_sent()) {
            return;
        }
        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        setcookie(self::COOKIE_NAME, (string)$ownerUserId, [
            'expires'  => time() + self::COOKIE_TTL_SECONDS,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    }

    /**
     * Clear workspace session and cookie (used on logout)
     */
    public static function clearWorkspaceCookie(): void {
        unset($_SESSION['active_workspace_owner_id']);
        self::resetCache();
        if (!headers_sent()) {
            $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            setcookie(self::COOKIE_NAME, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        }
    }

    /**
     * Role-Based Access Control (RBAC) permission check for the active workspace
     */
    public static function can(string $permission): bool {
        $role = self::getRole();

        if ($role === 'administrator') {
            return true;
        }

        $permissionsByRole = [
            'editor' => [
                'view_dashboard',
                'compose',
                'use_ai_compose',
                'view_calendar',
                'approve_posts',
                'edit_any_post',
                'delete_any_post',
                'edit_own_post',
                'delete_own_post',
                'manage_groups',
                'use_ai_studio',
                'manage_rss',
                'manage_channel_automations',
                'manage_mailing_lists',
                'filemanager_read',
                'filemanager_upload',
                'filemanager_delete',
            ],
            'moderator' => [
                'view_dashboard',
                'compose',
                'use_ai_compose',
                'view_calendar',
                'approve_posts',
                'edit_any_post',
                'delete_any_post',
                'edit_own_post',
                'delete_own_post',
                'filemanager_read',
                'filemanager_upload',
                'filemanager_delete',
            ],
            'content_provider' => [
                'view_dashboard',
                'compose',
                'use_ai_compose',
                'view_calendar',
                'edit_own_post',
                'delete_own_post',
                'filemanager_read',
                'filemanager_upload',
            ],
        ];

        return in_array($permission, $permissionsByRole[$role] ?? [], true);
    }

    /**
     * Enforce a permission check inside controllers
     */
    public static function requirePermission(string $permission, string $redirectUrl = '/dashboard', bool $jsonResponse = false): void {
        if (self::can($permission)) {
            return;
        }

        if ($jsonResponse) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error'   => __('team_permission_denied') ?: 'You do not have permission to perform this action in this team workspace.'
            ]);
            exit;
        }

        $_SESSION['error'] = __('team_permission_denied') ?: 'You do not have permission to access this section in the active team workspace.';
        header('Location: ' . $redirectUrl);
        exit;
    }

    /**
     * Human-readable label for a role key
     */
    public static function getRoleLabel(string $role): string {
        return match ($role) {
            'administrator'    => __('team_role_administrator') ?: 'Administrator',
            'editor'           => __('team_role_editor') ?: 'Editor',
            'moderator'        => __('team_role_moderator') ?: 'Moderator',
            'content_provider' => __('team_role_content_provider') ?: 'Content Provider',
            default            => ucfirst(str_replace('_', ' ', $role)),
        };
    }
}
