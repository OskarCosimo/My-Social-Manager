<?php
// app/Controllers/TeamController.php

require_once __DIR__ . '/../Core/Config.php';
require_once __DIR__ . '/../Core/Workspace.php';
require_once __DIR__ . '/../Core/Mailer.php';
require_once __DIR__ . '/../Models/Team.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/UsageManager.php';

class TeamController {

    /**
     * Render the Team management, workspace switcher, invitations, and team communication view
     */
    public function index(): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $workspaceContext = Workspace::getContext();
        $workspaceUserId = (int)$workspaceContext['workspace_user_id'];

        $authUser = User::findById($authUserId);
        if (!$authUser) {
            header('Location: /logout');
            exit;
        }

        // Link any email-only invitations to this authenticated user
        Team::linkPendingInvitesToUser($authUserId, (string)$authUser['email']);

        // Workspaces this user can switch into
        $myWorkspaces = Team::getWorkspacesForMember($authUserId);

        // Pending invitations addressed to this user
        $pendingInvites = Team::getPendingInvitesForUser($authUserId, (string)$authUser['email']);

        // Personal team ownership data (always scoped to the logged-in user's own plan)
        $ownLimits = UsageManager::getUserLimits($authUserId);
        $ownTeamMembers = Team::getMembersByOwner($authUserId);
        $maxTeamMembers = (int)($ownLimits['max_team_members'] ?? 0);
        $currentTeamCount = (int)($ownLimits['current_team_members'] ?? count($ownTeamMembers));

        // Internal communication scoped to the currently active workspace
        $communicableUsers = Team::getCommunicableUsers($workspaceUserId);
        $teamMessages = Team::getMessages($workspaceUserId, $authUserId, 50);

        require_once __DIR__ . '/../Views/team/index.php';
    }

    /**
     * Switch active working session (personal or accepted team owner's workspace)
     */
    public function switchWorkspace(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /login');
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $targetOwnerId = (int)($_POST['workspace_owner_id'] ?? $authUserId);

        if (Workspace::switchWorkspace($targetOwnerId)) {
            if ($targetOwnerId === $authUserId) {
                $_SESSION['success'] = __('team_switched_personal') ?: 'Switched back to your personal workspace.';
            } else {
                $ctx = Workspace::getContext();
                $_SESSION['success'] = str_replace(
                    ['{owner}', '{role}'],
                    [$ctx['owner_email'], Workspace::getRoleLabel($ctx['role'])],
                    __('team_switched_workspace') ?: 'Switched to {owner}\'s workspace ({role}).'
                );
            }
        } else {
            $_SESSION['error'] = __('team_switch_failed') ?: 'Unable to switch to the selected workspace.';
        }

        header('Location: /team');
        exit;
    }

    /**
     * Invite a user by email to collaborate in the authenticated user's own workspace
     */
    public function invite(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /login');
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $email = trim((string)($_POST['email'] ?? ''));
        $role = trim((string)($_POST['role'] ?? 'content_provider'));
        $requiresApproval = isset($_POST['requires_approval']) && $_POST['requires_approval'] === '1';

        $result = Team::invite($authUserId, $email, $role, $requiresApproval);

        if (empty($result['success'])) {
            $_SESSION['error'] = $result['error'] ?? 'Failed to send invitation.';
            header('Location: /team');
            exit;
        }

        // Send invitation email with direct accept link
        $acceptUrl = rtrim(Config::APP_URL, '/') . '/team/accept?token=' . urlencode($result['token']);
        $roleLabel = Workspace::getRoleLabel($role);
        $ownerEmailEsc = htmlspecialchars($result['owner_email']);
        $safeRoleLabel = htmlspecialchars($roleLabel);

        $subject = "Team Invitation - My Social Manager";
        $html = "
            <div style='font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8f9fa;border-radius:8px;'>
                <div style='background:#ffffff;padding:24px;border-radius:8px;border:1px solid #dee2e6;'>
                    <h3 style='margin:0 0 12px 0;color:#0d6efd;'>Team Collaboration Invitation</h3>
                    <p style='font-size:15px;line-height:1.6;color:#212529;'>
                        <strong>{$ownerEmailEsc}</strong> has invited you to join their workspace on <strong>My Social Manager</strong> as <strong>{$safeRoleLabel}</strong>.
                    </p>
                    <p style='margin:24px 0;'>
                        <a href='{$acceptUrl}' style='background:#0d6efd;color:#ffffff;padding:12px 24px;text-decoration:none;border-radius:6px;font-weight:bold;display:inline-block;'>
                            Accept Invitation
                        </a>
                    </p>
                    <p style='font-size:13px;color:#6c757d;margin-bottom:0;'>
                        You can also accept or decline this invitation directly inside the <strong>Team</strong> section after signing in.
                    </p>
                </div>
            </div>
        ";

        $mailSent = Mailer::send($result['email'], $subject, $html);

        $_SESSION['success'] = $mailSent
            ? (__('team_invite_sent_email') ?: 'Invitation created and sent via email.')
            : (__('team_invite_created_no_email') ?: 'Invitation created! The user will see it in their Team section upon login.');

        header('Location: /team');
        exit;
    }

    /**
     * Accept a pending team invitation (via POST invite_id or GET token link)
     */
    public function acceptInvite(): void {
        $token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));

        if (!isset($_SESSION['user_id'])) {
            if ($token !== '') {
                $_SESSION['pending_team_invite_token'] = $token;
                $_SESSION['success'] = __('team_login_to_accept') ?: 'Please log in or register with the invited email address to accept your team invitation.';
            }
            header('Location: /login');
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $user = User::findById($authUserId);
        if (!$user) {
            header('Location: /login');
            exit;
        }

        $accepted = false;
        if ($token !== '') {
            $accepted = Team::acceptInviteByToken($token, $authUserId, (string)$user['email']);
        } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $inviteId = (int)($_POST['invite_id'] ?? 0);
            if ($inviteId > 0) {
                $accepted = Team::acceptInvite($inviteId, $authUserId, (string)$user['email']);
            }
        }

        if ($accepted) {
            $_SESSION['success'] = __('team_invite_accepted') ?: 'Team invitation accepted! You can now switch into this workspace below.';
        } else {
            $_SESSION['error'] = __('team_invite_invalid') ?: 'Invitation not found, expired, or addressed to a different email.';
        }

        header('Location: /team');
        exit;
    }

    /**
     * Decline a pending team invitation
     */
    public function declineInvite(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /login');
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $user = User::findById($authUserId);
        $inviteId = (int)($_POST['invite_id'] ?? 0);

        if ($user && $inviteId > 0 && Team::declineInvite($inviteId, $authUserId, (string)$user['email'])) {
            $_SESSION['success'] = __('team_invite_declined') ?: 'Invitation declined.';
        } else {
            $_SESSION['error'] = __('team_invite_invalid') ?: 'Unable to decline invitation.';
        }

        header('Location: /team');
        exit;
    }

    /**
     * Update a team member's role and approval flag (Owner only)
     */
    public function updateMember(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /login');
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $memberId = (int)($_POST['member_id'] ?? 0);
        $role = trim((string)($_POST['role'] ?? 'content_provider'));
        $requiresApproval = isset($_POST['requires_approval']) && $_POST['requires_approval'] === '1';

        if ($memberId > 0 && Team::updateMemberRole($memberId, $authUserId, $role, $requiresApproval)) {
            $_SESSION['success'] = __('team_member_updated') ?: 'Team member permissions updated successfully.';
        } else {
            $_SESSION['error'] = __('team_member_update_failed') ?: 'Failed to update team member.';
        }

        header('Location: /team');
        exit;
    }

    /**
     * Remove a member or revoke a pending invite from the owner's team
     */
    public function removeMember(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /login');
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $memberId = (int)($_POST['member_id'] ?? 0);

        if ($memberId > 0 && Team::removeMember($memberId, $authUserId)) {
            $_SESSION['success'] = __('team_member_removed') ?: 'Team member removed successfully.';
        } else {
            $_SESSION['error'] = __('team_member_remove_failed') ?: 'Unable to remove team member.';
        }

        header('Location: /team');
        exit;
    }

    /**
     * Leave another user's team workspace voluntarily
     */
    public function leaveWorkspace(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /login');
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $ownerUserId = (int)($_POST['owner_user_id'] ?? 0);

        if ($ownerUserId > 0 && $ownerUserId !== $authUserId && Team::leaveWorkspace($ownerUserId, $authUserId)) {
            if (Workspace::getWorkspaceUserId() === $ownerUserId) {
                Workspace::switchWorkspace($authUserId);
            }
            $_SESSION['success'] = __('team_left_workspace') ?: 'You have left the team workspace.';
        } else {
            $_SESSION['error'] = __('team_leave_failed') ?: 'Unable to leave workspace.';
        }

        header('Location: /team');
        exit;
    }

    /**
     * Post an internal message to the active team workspace noticeboard or to a specific member
     */
    public function sendMessage(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /login');
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $workspaceUserId = Workspace::getWorkspaceUserId();
        $recipientUserId = !empty($_POST['recipient_user_id']) ? (int)$_POST['recipient_user_id'] : null;
        $message = trim((string)($_POST['message'] ?? ''));

        if ($message === '') {
            $_SESSION['error'] = __('team_message_empty') ?: 'Message cannot be empty.';
            header('Location: /team');
            exit;
        }

        if (Team::addMessage($workspaceUserId, $authUserId, $recipientUserId, $message)) {
            $_SESSION['success'] = __('team_message_sent') ?: 'Message posted to team.';
        } else {
            $_SESSION['error'] = __('team_message_failed') ?: 'Failed to post message.';
        }

        header('Location: /team');
        exit;
    }

    /**
     * Delete an internal team message
     */
    public function deleteMessage(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /login');
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $workspaceUserId = Workspace::getWorkspaceUserId();
        $messageId = (int)($_POST['message_id'] ?? 0);

        if ($messageId > 0 && Team::deleteMessage($messageId, $workspaceUserId, $authUserId)) {
            $_SESSION['success'] = __('team_message_deleted') ?: 'Message deleted.';
        } else {
            $_SESSION['error'] = __('team_message_delete_failed') ?: 'Unable to delete message.';
        }

        header('Location: /team');
        exit;
    }

    /**
     * Send an email to one or all members of the active workspace
     */
    public function sendEmail(): void {
        if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /login');
            exit;
        }

        $authUserId = Workspace::getAuthUserId();
        $workspaceUserId = Workspace::getWorkspaceUserId();
        $authUser = User::findById($authUserId);

        if (!$authUser || !Team::isMemberOrOwner($workspaceUserId, $authUserId)) {
            $_SESSION['error'] = __('team_permission_denied') ?: 'Permission denied.';
            header('Location: /team');
            exit;
        }

        $recipientUserId = (int)($_POST['recipient_user_id'] ?? 0);
        $subject = trim((string)($_POST['subject'] ?? ''));
        $body = trim((string)($_POST['message'] ?? ''));

        if ($subject === '' || $body === '') {
            $_SESSION['error'] = __('team_email_fields_required') ?: 'Subject and message are required.';
            header('Location: /team');
            exit;
        }

        $communicableUsers = Team::getCommunicableUsers($workspaceUserId);
        $targets = [];

        foreach ($communicableUsers as $u) {
            if ((int)$u['user_id'] === $authUserId) {
                continue;
            }
            if ($recipientUserId === 0 || (int)$u['user_id'] === $recipientUserId) {
                if (!empty($u['email'])) {
                    $targets[] = $u['email'];
                }
            }
        }

        if (empty($targets)) {
            $_SESSION['error'] = __('team_no_email_recipients') ?: 'No valid team recipients found.';
            header('Location: /team');
            exit;
        }

        $senderSafe = htmlspecialchars((string)$authUser['email']);
        $subjectSafe = htmlspecialchars($subject);
        $bodySafe = nl2br(htmlspecialchars($body));

        $htmlBody = "
            <div style='font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#f8f9fa;border-radius:8px;'>
                <div style='background:#ffffff;padding:24px;border-radius:8px;border:1px solid #dee2e6;'>
                    <h3 style='margin:0 0 8px 0;color:#0d6efd;'>{$subjectSafe}</h3>
                    <p style='font-size:12px;color:#6c757d;margin-top:0;'>From team member: <strong>{$senderSafe}</strong></p>
                    <hr style='border:none;border-top:1px solid #e9ecef;margin:16px 0;'>
                    <div style='font-size:15px;line-height:1.6;color:#212529;'>{$bodySafe}</div>
                </div>
            </div>
        ";

        $sent = 0;
        foreach ($targets as $targetEmail) {
            if (Mailer::send($targetEmail, "[Team] " . $subject, $htmlBody)) {
                $sent++;
            }
        }

        if ($sent > 0) {
            $_SESSION['success'] = str_replace('{count}', (string)$sent, __('team_emails_sent_count') ?: 'Email sent to {count} team member(s).');
        } else {
            $_SESSION['error'] = __('team_emails_failed') ?: 'Failed to send email. Please verify platform mail settings.';
        }

        header('Location: /team');
        exit;
    }
}
