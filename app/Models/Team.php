<?php
// app/Models/Team.php

require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/Crypto.php';
require_once __DIR__ . '/User.php';
require_once __DIR__ . '/UsageManager.php';

class Team {

    public const ALLOWED_ROLES = ['editor', 'moderator', 'content_provider'];

    /**
     * Get all pending and accepted members for a workspace owner
     */
    public static function getMembersByOwner(int $ownerUserId): array {
        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT tm.*, u.status AS user_status
            FROM team_members tm
            LEFT JOIN users u ON u.id = tm.member_user_id
            WHERE tm.owner_user_id = ?
              AND tm.status IN ('pending', 'accepted')
            ORDER BY FIELD(tm.status, 'accepted', 'pending'), tm.created_at DESC
        ");
        $stmt->execute([$ownerUserId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['member_email'] = !empty($row['member_email'])
                ? (Crypto::decrypt((string)$row['member_email']) ?? '')
                : '';
        }
        unset($row);

        return $rows;
    }

    /**
     * Count active (accepted) and pending invitations for quota enforcement
     */
    public static function countActiveAndPendingByOwner(int $ownerUserId): int {
        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT COUNT(*) 
            FROM team_members 
            WHERE owner_user_id = ? 
              AND status IN ('pending', 'accepted')
        ");
        $stmt->execute([$ownerUserId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Get all accepted team workspaces that a user belongs to
     */
    public static function getWorkspacesForMember(int $memberUserId): array {
        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT tm.id, tm.owner_user_id, tm.role, tm.requires_approval, tm.accepted_at,
                   u.email AS owner_email, u.timezone AS owner_timezone
            FROM team_members tm
            JOIN users u ON u.id = tm.owner_user_id
            WHERE tm.member_user_id = ?
              AND tm.status = 'accepted'
              AND u.status = 'active'
            ORDER BY tm.accepted_at DESC, tm.id DESC
        ");
        $stmt->execute([$memberUserId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['owner_email'] = !empty($row['owner_email'])
                ? (Crypto::decrypt((string)$row['owner_email']) ?? '')
                : '';
        }
        unset($row);

        return $rows;
    }

    /**
     * Get pending team invitations addressed to a user (by user ID or email hash)
     */
    public static function getPendingInvitesForUser(int $userId, string $userEmail): array {
        $db = Database::getInstance();
        $emailHash = Crypto::hashEmail($userEmail);

        $stmt = $db->prepare("
            SELECT tm.id, tm.owner_user_id, tm.role, tm.requires_approval, tm.invite_token, tm.created_at,
                   u.email AS owner_email
            FROM team_members tm
            JOIN users u ON u.id = tm.owner_user_id
            WHERE tm.status = 'pending'
              AND (tm.member_user_id = ? OR tm.member_email_hash = ?)
              AND u.status = 'active'
            ORDER BY tm.created_at DESC
        ");
        $stmt->execute([$userId, $emailHash]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['owner_email'] = !empty($row['owner_email'])
                ? (Crypto::decrypt((string)$row['owner_email']) ?? '')
                : '';
        }
        unset($row);

        return $rows;
    }

    /**
     * Link any pending invitations sent to an email before registration to the newly created user ID
     */
    public static function linkPendingInvitesToUser(int $userId, string $email): void {
        if ($userId <= 0 || trim($email) === '') {
            return;
        }
        try {
            $db = Database::getInstance();
            $emailHash = Crypto::hashEmail($email);
            $stmt = $db->prepare("
                UPDATE team_members 
                SET member_user_id = ? 
                WHERE member_email_hash = ? 
                  AND member_user_id IS NULL 
                  AND status = 'pending'
            ");
            $stmt->execute([$userId, $emailHash]);
        } catch (\Throwable $e) {
            error_log("Team linkPendingInvitesToUser error: " . $e->getMessage());
        }
    }

    /**
     * Create or resend a team invitation
     */
    public static function invite(int $ownerUserId, string $email, string $role, bool $requiresApproval = true): array {
        $normalizedEmail = strtolower(trim($email));
        if (!filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => __('team_invalid_email') ?: 'Please enter a valid email address.'];
        }

        if (!in_array($role, self::ALLOWED_ROLES, true)) {
            return ['success' => false, 'error' => __('team_invalid_role') ?: 'Invalid team role selected.'];
        }

        $owner = User::findById($ownerUserId);
        if (!$owner) {
            return ['success' => false, 'error' => 'Owner account not found.'];
        }

        $ownerEmailHash = Crypto::hashEmail((string)$owner['email']);
        $targetEmailHash = Crypto::hashEmail($normalizedEmail);

        if (hash_equals($ownerEmailHash, $targetEmailHash)) {
            return ['success' => false, 'error' => __('team_cannot_invite_self') ?: 'You cannot invite yourself to your own team.'];
        }

        if (!UsageManager::canAddTeamMember($ownerUserId)) {
            return ['success' => false, 'error' => __('team_limit_reached_error') ?: 'You have reached the maximum number of team members allowed by your plan.'];
        }

        $db = Database::getInstance();

        // Check existing membership row for this owner + target email hash
        $checkStmt = $db->prepare("
            SELECT id, status 
            FROM team_members 
            WHERE owner_user_id = ? AND member_email_hash = ? 
            LIMIT 1
        ");
        $checkStmt->execute([$ownerUserId, $targetEmailHash]);
        $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

        if ($existing && in_array($existing['status'], ['pending', 'accepted'], true)) {
            return ['success' => false, 'error' => __('team_already_invited_or_member') ?: 'This user is already a team member or has a pending invitation.'];
        }

        $targetUser = User::findByEmail($normalizedEmail);
        $targetUserId = $targetUser ? (int)$targetUser['id'] : null;
        $encryptedEmail = Crypto::encrypt($normalizedEmail);
        $inviteToken = bin2hex(random_bytes(32));
        $approvalFlag = ($role === 'content_provider' && $requiresApproval) ? 1 : 0;

        if ($existing) {
            $updateStmt = $db->prepare("
                UPDATE team_members
                SET member_user_id = ?,
                    member_email = ?,
                    role = ?,
                    requires_approval = ?,
                    status = 'pending',
                    invite_token = ?,
                    invited_by_user_id = ?,
                    accepted_at = NULL,
                    created_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            $updateStmt->execute([
                $targetUserId,
                $encryptedEmail,
                $role,
                $approvalFlag,
                $inviteToken,
                $ownerUserId,
                (int)$existing['id']
            ]);
            $inviteId = (int)$existing['id'];
        } else {
            $insertStmt = $db->prepare("
                INSERT INTO team_members (
                    owner_user_id, member_user_id, member_email, member_email_hash,
                    role, requires_approval, status, invite_token, invited_by_user_id
                ) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?)
            ");
            $insertStmt->execute([
                $ownerUserId,
                $targetUserId,
                $encryptedEmail,
                $targetEmailHash,
                $role,
                $approvalFlag,
                $inviteToken,
                $ownerUserId
            ]);
            $inviteId = (int)$db->lastInsertId();
        }

        return [
            'success'       => true,
            'invite_id'     => $inviteId,
            'token'         => $inviteToken,
            'email'         => $normalizedEmail,
            'is_registered' => ($targetUserId !== null),
            'owner_email'   => (string)$owner['email']
        ];
    }

    /**
     * Accept a pending team invitation by row ID
     */
    public static function acceptInvite(int $inviteId, int $userId, string $userEmail): bool {
        $db = Database::getInstance();
        $emailHash = Crypto::hashEmail($userEmail);

        $stmt = $db->prepare("
            SELECT id, owner_user_id
            FROM team_members
            WHERE id = ?
              AND status = 'pending'
              AND (member_user_id = ? OR member_email_hash = ?)
            LIMIT 1
        ");
        $stmt->execute([$inviteId, $userId, $emailHash]);
        $invite = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$invite) {
            return false;
        }

        $updateStmt = $db->prepare("
            UPDATE team_members
            SET member_user_id = ?,
                status = 'accepted',
                accepted_at = NOW(),
                invite_token = NULL
            WHERE id = ?
        ");
        return $updateStmt->execute([$userId, (int)$invite['id']]);
    }

    /**
     * Accept a pending team invitation by secure token
     */
    public static function acceptInviteByToken(string $token, int $userId, string $userEmail): bool {
        if (trim($token) === '') {
            return false;
        }

        $db = Database::getInstance();
        $emailHash = Crypto::hashEmail($userEmail);

        $stmt = $db->prepare("
            SELECT id
            FROM team_members
            WHERE invite_token = ?
              AND status = 'pending'
              AND (member_user_id = ? OR member_email_hash = ?)
            LIMIT 1
        ");
        $stmt->execute([$token, $userId, $emailHash]);
        $invite = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$invite) {
            return false;
        }

        return self::acceptInvite((int)$invite['id'], $userId, $userEmail);
    }

    /**
     * Decline a pending team invitation
     */
    public static function declineInvite(int $inviteId, int $userId, string $userEmail): bool {
        $db = Database::getInstance();
        $emailHash = Crypto::hashEmail($userEmail);

        $stmt = $db->prepare("
            UPDATE team_members
            SET status = 'declined',
                invite_token = NULL
            WHERE id = ?
              AND status = 'pending'
              AND (member_user_id = ? OR member_email_hash = ?)
        ");
        $stmt->execute([$inviteId, $userId, $emailHash]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Update a team member's role and per-provider approval policy
     */
    public static function updateMemberRole(int $memberRowId, int $ownerUserId, string $role, bool $requiresApproval): bool {
        if (!in_array($role, self::ALLOWED_ROLES, true)) {
            return false;
        }

        $approvalFlag = ($role === 'content_provider' && $requiresApproval) ? 1 : 0;
        $db = Database::getInstance();
        $stmt = $db->prepare("
            UPDATE team_members
            SET role = ?, requires_approval = ?
            WHERE id = ? AND owner_user_id = ? AND status IN ('pending', 'accepted')
        ");
        return $stmt->execute([$role, $approvalFlag, $memberRowId, $ownerUserId]);
    }

    /**
     * Remove a member or cancel a pending invitation
     */
    public static function removeMember(int $memberRowId, int $ownerUserId): bool {
        $db = Database::getInstance();
        $stmt = $db->prepare("DELETE FROM team_members WHERE id = ? AND owner_user_id = ?");
        $stmt->execute([$memberRowId, $ownerUserId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Allow a collaborator to leave a team voluntarily
     */
    public static function leaveWorkspace(int $ownerUserId, int $memberUserId): bool {
        $db = Database::getInstance();
        $stmt = $db->prepare("DELETE FROM team_members WHERE owner_user_id = ? AND member_user_id = ?");
        $stmt->execute([$ownerUserId, $memberUserId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Check if a user belongs to a workspace (as owner or accepted member)
     */
    public static function isMemberOrOwner(int $ownerUserId, int $userId): bool {
        if ($ownerUserId <= 0 || $userId <= 0) {
            return false;
        }
        if ($ownerUserId === $userId) {
            return true;
        }
        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT id 
            FROM team_members 
            WHERE owner_user_id = ? AND member_user_id = ? AND status = 'accepted' 
            LIMIT 1
        ");
        $stmt->execute([$ownerUserId, $userId]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Get list of accepted users (owner + members) in a workspace for communication features
     */
    public static function getCommunicableUsers(int $ownerUserId): array {
        $db = Database::getInstance();
        $owner = User::findById($ownerUserId);
        if (!$owner) {
            return [];
        }

        $users = [[
            'user_id' => (int)$owner['id'],
            'email'   => (string)$owner['email'],
            'role'    => 'administrator'
        ]];

        $stmt = $db->prepare("
            SELECT tm.member_user_id AS user_id, tm.role, u.email
            FROM team_members tm
            JOIN users u ON u.id = tm.member_user_id
            WHERE tm.owner_user_id = ?
              AND tm.status = 'accepted'
              AND tm.member_user_id IS NOT NULL
              AND u.status = 'active'
            ORDER BY tm.accepted_at ASC
        ");
        $stmt->execute([$ownerUserId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $users[] = [
                'user_id' => (int)$row['user_id'],
                'email'   => !empty($row['email']) ? (Crypto::decrypt((string)$row['email']) ?? '') : '',
                'role'    => (string)$row['role']
            ];
        }

        return $users;
    }

    /**
     * Get internal messages visible to the viewer inside a workspace
     */
    public static function getMessages(int $ownerUserId, int $viewerUserId, int $limit = 50): array {
        if (!self::isMemberOrOwner($ownerUserId, $viewerUserId)) {
            return [];
        }

        $db = Database::getInstance();
        $limit = max(1, min(200, $limit));

        $stmt = $db->prepare("
            SELECT m.*, su.email AS sender_email, ru.email AS recipient_email
            FROM team_messages m
            JOIN users su ON su.id = m.sender_user_id
            LEFT JOIN users ru ON ru.id = m.recipient_user_id
            WHERE m.owner_user_id = ?
              AND (m.recipient_user_id IS NULL OR m.recipient_user_id = ? OR m.sender_user_id = ?)
            ORDER BY m.created_at DESC, m.id DESC
            LIMIT {$limit}
        ");
        $stmt->execute([$ownerUserId, $viewerUserId, $viewerUserId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['sender_email'] = !empty($row['sender_email'])
                ? (Crypto::decrypt((string)$row['sender_email']) ?? '')
                : '';
            $row['recipient_email'] = !empty($row['recipient_email'])
                ? (Crypto::decrypt((string)$row['recipient_email']) ?? '')
                : null;
        }
        unset($row);

        return $rows;
    }

    /**
     * Store a new internal team message (broadcast or direct to a team member)
     */
    public static function addMessage(int $ownerUserId, int $senderUserId, ?int $recipientUserId, string $message): bool {
        $cleanMessage = trim($message);
        if ($cleanMessage === '' || !self::isMemberOrOwner($ownerUserId, $senderUserId)) {
            return false;
        }

        if ($recipientUserId !== null && $recipientUserId > 0) {
            if (!self::isMemberOrOwner($ownerUserId, $recipientUserId)) {
                return false;
            }
        } else {
            $recipientUserId = null;
        }

        $db = Database::getInstance();
        $stmt = $db->prepare("
            INSERT INTO team_messages (owner_user_id, sender_user_id, recipient_user_id, message)
            VALUES (?, ?, ?, ?)
        ");
        return $stmt->execute([$ownerUserId, $senderUserId, $recipientUserId, $cleanMessage]);
    }

    /**
     * Delete an internal team message (allowed for workspace owner or original sender)
     */
    public static function deleteMessage(int $messageId, int $ownerUserId, int $actorUserId): bool {
        $db = Database::getInstance();
        if ($actorUserId === $ownerUserId) {
            $stmt = $db->prepare("DELETE FROM team_messages WHERE id = ? AND owner_user_id = ?");
            $stmt->execute([$messageId, $ownerUserId]);
        } else {
            $stmt = $db->prepare("DELETE FROM team_messages WHERE id = ? AND owner_user_id = ? AND sender_user_id = ?");
            $stmt->execute([$messageId, $ownerUserId, $actorUserId]);
        }
        return $stmt->rowCount() > 0;
    }
}
