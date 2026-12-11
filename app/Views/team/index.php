<?php
// app/Views/team/index.php
if (!isset($_SESSION['user_id'])) exit;

$authUserId        = (int)($workspaceContext['auth_user_id'] ?? $_SESSION['user_id']);
$workspaceUserId   = (int)($workspaceContext['workspace_user_id'] ?? $authUserId);
$isTeamWorkspace   = !empty($workspaceContext['is_team']);
$activeRole        = (string)($workspaceContext['role'] ?? 'administrator');
$activeOwnerEmail  = (string)($workspaceContext['owner_email'] ?? ($_SESSION['user_email'] ?? ''));

$maxTeamMembers    = (int)($maxTeamMembers ?? 0);
$currentTeamCount  = (int)($currentTeamCount ?? 0);
$teamPercent       = $maxTeamMembers > 0 ? (int)min(100, round(($currentTeamCount / $maxTeamMembers) * 100)) : 100;
$canInviteMore     = ($maxTeamMembers > 0 && $currentTeamCount < $maxTeamMembers);
?>
<?php require_once __DIR__ . '/../partials/header.php'; ?>

<div class="d-flex main-wrapper bg-body-tertiary min-vh-100">

    <?php
    $activeMenu = 'team';
    require __DIR__ . '/../partials/sidebar.php';
    ?>

    <main class="content-area w-100 p-4">

        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h1 class="h2 m-0 fw-bold text-body-emphasis d-inline-flex align-items-center gap-2">
                    <i class="bi bi-people-fill text-primary"></i> <?= __('team_title') ?? 'Team & Workspaces' ?>
                </h1>
                <p class="text-body-secondary small mb-0 mt-1">
                    <?= __('team_subtitle') ?? 'Switch between workspaces, manage your team collaborators, roles, and team messages.' ?>
                </p>
            </div>

            <?php if ($isTeamWorkspace): ?>
                <form action="/team/switch" method="POST" class="m-0">
                    <input type="hidden" name="workspace_owner_id" value="<?= $authUserId ?>">
                    <button type="submit" class="btn btn-warning text-dark fw-bold shadow-sm d-inline-flex align-items-center gap-2">
                        <i class="bi bi-arrow-return-left"></i> <?= __('team_return_personal') ?? 'Return to My Personal Account' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger shadow-sm border-0 mb-4"><?= htmlspecialchars($_SESSION['error']) ?></div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success shadow-sm border-0 mb-4"><?= htmlspecialchars($_SESSION['success']) ?></div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <!-- ROW 1: WORKSPACE SWITCHER & PENDING INVITATIONS -->
        <div class="row g-4 mb-4">

            <!-- Active Working Session Switcher -->
            <div class="col-lg-6">
                <div class="card shadow-sm border bg-body h-100">
                    <div class="card-header bg-body-tertiary border-bottom fw-bold py-3 d-flex justify-content-between align-items-center">
                        <span class="d-inline-flex align-items-center gap-2 text-body-emphasis">
                            <i class="bi bi-arrow-left-right text-primary"></i> <?= __('team_active_workspace') ?? 'Active Working Session' ?>
                        </span>
                        <span class="badge <?= $isTeamWorkspace ? 'bg-warning text-dark' : 'bg-success' ?>">
                            <?= htmlspecialchars(Workspace::getRoleLabel($activeRole)) ?>
                        </span>
                    </div>
                    <div class="card-body p-4">
                        <div class="p-3 rounded border bg-body-tertiary mb-3">
                            <small class="text-body-secondary d-block mb-1"><?= __('team_currently_operating_in') ?? 'Currently operating in:' ?></small>
                            <div class="fw-bold fs-5 text-body-emphasis d-flex align-items-center gap-2">
                                <i class="bi <?= $isTeamWorkspace ? 'bi-building text-warning' : 'bi-person-circle text-success' ?>"></i>
                                <span>
                                    <?= $isTeamWorkspace
                                        ? htmlspecialchars($activeOwnerEmail)
                                        : (htmlspecialchars((string)($authUser['email'] ?? '')) . ' (' . (__('team_personal_account') ?? 'Personal Account') . ')') ?>
                                </span>
                            </div>
                            <?php if ($isTeamWorkspace && !empty($workspaceContext['requires_approval'])): ?>
                                <div class="small text-warning-emphasis mt-2">
                                    <i class="bi bi-shield-exclamation me-1"></i>
                                    <?= __('team_approval_required_notice') ?? 'Your posts in this workspace require approval by a Moderator, Editor, or Administrator before publishing.' ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <form action="/team/switch" method="POST" class="row g-2 align-items-end">
                            <div class="col-sm-8">
                                <label class="form-label small fw-bold text-body-secondary"><?= __('team_select_workspace') ?? 'Switch Workspace' ?></label>
                                <select name="workspace_owner_id" class="form-select">
                                    <option value="<?= $authUserId ?>" <?= !$isTeamWorkspace ? 'selected' : '' ?>>
                                        <?= htmlspecialchars((string)($authUser['email'] ?? 'Me')) ?> — <?= __('team_personal_account') ?? 'My Personal Account' ?>
                                    </option>
                                    <?php foreach ($myWorkspaces as $ws): ?>
                                        <option value="<?= (int)$ws['owner_user_id'] ?>" <?= ($workspaceUserId === (int)$ws['owner_user_id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($ws['owner_email']) ?> (<?= htmlspecialchars(Workspace::getRoleLabel($ws['role'])) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-4">
                                <button type="submit" class="btn btn-primary w-100 fw-bold d-inline-flex align-items-center justify-content-center gap-1">
                                    <i class="bi bi-box-arrow-in-right"></i> <?= __('team_switch_btn') ?? 'Switch' ?>
                                </button>
                            </div>
                        </form>

                        <?php if (!empty($myWorkspaces)): ?>
                            <hr class="my-3">
                            <small class="text-uppercase fw-bold text-body-secondary d-block mb-2"><?= __('team_joined_teams') ?? 'Teams You Belong To' ?></small>
                            <div class="d-flex flex-column gap-2">
                                <?php foreach ($myWorkspaces as $ws): ?>
                                    <div class="d-flex justify-content-between align-items-center p-2 border rounded bg-body-tertiary small">
                                        <div>
                                            <strong class="text-body-emphasis"><?= htmlspecialchars($ws['owner_email']) ?></strong>
                                            <span class="badge bg-secondary ms-1"><?= htmlspecialchars(Workspace::getRoleLabel($ws['role'])) ?></span>
                                        </div>
                                        <form action="/team/leave" method="POST" class="m-0" onsubmit="return confirm('<?= addslashes(__('team_confirm_leave') ?? 'Are you sure you want to leave this team?') ?>');">
                                            <input type="hidden" name="owner_user_id" value="<?= (int)$ws['owner_user_id'] ?>">
                                            <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-2">
                                                <i class="bi bi-box-arrow-left"></i> <?= __('team_leave_btn') ?? 'Leave' ?>
                                            </button>
                                        </form>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Pending Team Invitations -->
            <div class="col-lg-6">
                <div class="card shadow-sm border bg-body h-100">
                    <div class="card-header bg-body-tertiary border-bottom fw-bold py-3 d-flex justify-content-between align-items-center">
                        <span class="d-inline-flex align-items-center gap-2 text-body-emphasis">
                            <i class="bi bi-envelope-check text-success"></i> <?= __('team_pending_invitations') ?? 'Pending Invitations' ?>
                        </span>
                        <span class="badge bg-primary"><?= count($pendingInvites) ?></span>
                    </div>
                    <div class="card-body p-4">
                        <?php if (empty($pendingInvites)): ?>
                            <div class="text-center text-body-secondary py-4">
                                <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                                <p class="mb-0 small"><?= __('team_no_pending_invites') ?? 'You have no pending team invitations at the moment.' ?></p>
                            </div>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-3">
                                <?php foreach ($pendingInvites as $inv): ?>
                                    <div class="p-3 border rounded bg-body-tertiary">
                                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                                            <div>
                                                <strong class="text-body-emphasis d-block"><?= htmlspecialchars($inv['owner_email']) ?></strong>
                                                <small class="text-body-secondary">
                                                    <?= __('team_invited_as') ?? 'Invited as:' ?>
                                                    <span class="badge bg-info text-dark"><?= htmlspecialchars(Workspace::getRoleLabel($inv['role'])) ?></span>
                                                    <?php if ($inv['role'] === 'content_provider' && (int)$inv['requires_approval'] === 1): ?>
                                                        <span class="badge bg-warning text-dark ms-1"><?= __('team_approval_required_badge') ?? 'Approval Required' ?></span>
                                                    <?php endif; ?>
                                                </small>
                                            </div>
                                            <small class="text-body-secondary"><?= date('M d, Y', strtotime($inv['created_at'])) ?></small>
                                        </div>
                                        <div class="d-flex gap-2 mt-2">
                                            <form action="/team/accept" method="POST" class="m-0">
                                                <input type="hidden" name="invite_id" value="<?= (int)$inv['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-success fw-bold d-inline-flex align-items-center gap-1">
                                                    <i class="bi bi-check-lg"></i> <?= __('team_accept_btn') ?? 'Accept' ?>
                                                </button>
                                            </form>
                                            <form action="/team/decline" method="POST" class="m-0">
                                                <input type="hidden" name="invite_id" value="<?= (int)$inv['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1">
                                                    <i class="bi bi-x-lg"></i> <?= __('team_decline_btn') ?? 'Decline' ?>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div>

        <!-- ROW 2: MANAGE MY OWN TEAM (ALWAYS SCOPED TO AUTHENTICATED USER'S PLAN) -->
        <div class="card shadow-sm border bg-body mb-4">
            <div class="card-header bg-body-tertiary border-bottom py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0 fw-bold text-body-emphasis d-inline-flex align-items-center gap-2">
                    <i class="bi bi-person-plus-fill text-primary"></i> <?= __('team_manage_my_team') ?? 'Manage My Team' ?>
                </h5>
                <div class="d-flex align-items-center gap-3">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2">
                        <?= __('team_members_quota') ?? 'Team Members:' ?> <strong><?= $currentTeamCount ?> / <?= $maxTeamMembers ?></strong>
                    </span>
                </div>
            </div>
            <div class="card-body p-4">

                <?php if ($maxTeamMembers <= 0): ?>
                    <div class="alert alert-info border-0 shadow-sm d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
                        <div>
                            <i class="bi bi-info-circle-fill me-2"></i>
                            <?= __('team_upgrade_required') ?? 'Your current plan does not include team members. Upgrade your plan to invite collaborators.' ?>
                        </div>
                        <?php if (!$isTeamWorkspace): ?>
                            <a href="/dashboard" class="btn btn-sm btn-primary fw-bold"><?= __('change_upgrade_plan_btn') ?? 'Upgrade Plan' ?></a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="progress mb-4" style="height: 8px;">
                        <div class="progress-bar bg-primary" style="width: <?= $teamPercent ?>%"></div>
                    </div>

                    <!-- Invite Form -->
                    <form action="/team/invite" method="POST" class="p-3 rounded border bg-body-tertiary mb-4">
                        <h6 class="fw-bold text-body-emphasis mb-3"><?= __('team_invite_member_title') ?? 'Invite a Team Member' ?></h6>
                        <div class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label small fw-bold"><?= __('email_address') ?? 'Email address' ?></label>
                                <input type="email" name="email" class="form-control" required placeholder="collaborator@example.com" <?= !$canInviteMore ? 'disabled' : '' ?>>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold"><?= __('table_role') ?? 'Role' ?></label>
                                <select name="role" id="invite_role_select" class="form-select" <?= !$canInviteMore ? 'disabled' : '' ?>>
                                    <option value="content_provider"><?= __('team_role_content_provider') ?? 'Content Provider' ?></option>
                                    <option value="moderator"><?= __('team_role_moderator') ?? 'Moderator' ?></option>
                                    <option value="editor"><?= __('team_role_editor') ?? 'Editor' ?></option>
                                </select>
                            </div>
                            <div class="col-md-3" id="invite_approval_wrapper">
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" name="requires_approval" id="invite_requires_approval" value="1" checked <?= !$canInviteMore ? 'disabled' : '' ?>>
                                    <label class="form-check-label small fw-bold" for="invite_requires_approval">
                                        <?= __('team_require_post_approval') ?? 'Require approval before publishing' ?>
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100 fw-bold" <?= !$canInviteMore ? 'disabled' : '' ?>>
                                    <i class="bi bi-send-plus me-1"></i> <?= __('team_invite_btn') ?? 'Invite' ?>
                                </button>
                            </div>
                        </div>
                        <?php if (!$canInviteMore): ?>
                            <div class="text-warning small mt-2 fw-semibold">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                <?= __('team_limit_reached_error') ?? 'You have reached the maximum number of team members allowed by your plan.' ?>
                            </div>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>

                <!-- Role Capabilities Summary -->
                <div class="row g-2 mb-4 small">
                    <div class="col-md-3">
                        <div class="p-2 border rounded bg-body-tertiary h-100">
                            <strong class="text-primary d-block"><i class="bi bi-shield-lock me-1"></i><?= __('team_role_administrator') ?? 'Administrator' ?></strong>
                            <span class="text-body-secondary"><?= __('team_role_admin_desc') ?? 'Full control (only you): accounts, billing, team, settings, and publishing.' ?></span>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="p-2 border rounded bg-body-tertiary h-100">
                            <strong class="text-success d-block"><i class="bi bi-pencil-square me-1"></i><?= __('team_role_editor') ?? 'Editor' ?></strong>
                            <span class="text-body-secondary"><?= __('team_role_editor_desc') ?? 'Can publish, approve, manage groups, AI Studio, RSS, automations, mailing lists & files. Cannot edit social accounts.' ?></span>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="p-2 border rounded bg-body-tertiary h-100">
                            <strong class="text-info d-block"><i class="bi bi-check2-square me-1"></i><?= __('team_role_moderator') ?? 'Moderator' ?></strong>
                            <span class="text-body-secondary"><?= __('team_role_moderator_desc') ?? 'Can compose, approve/reject, edit or delete posts in calendar, and manage media files.' ?></span>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="p-2 border rounded bg-body-tertiary h-100">
                            <strong class="text-warning-emphasis d-block"><i class="bi bi-file-earmark-plus me-1"></i><?= __('team_role_content_provider') ?? 'Content Provider' ?></strong>
                            <span class="text-body-secondary"><?= __('team_role_cp_desc') ?? 'Can compose posts and upload media. Owner chooses per member whether posts require approval or publish directly.' ?></span>
                        </div>
                    </div>
                </div>

                <!-- Members Table -->
                <?php if (empty($ownTeamMembers)): ?>
                    <p class="text-body-secondary text-center py-3 mb-0">
                        <?= __('team_no_members_yet') ?? 'No team members invited yet.' ?>
                    </p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle dt-table w-100">
                            <thead>
                                <tr>
                                    <th><?= __('table_email') ?? 'Email' ?></th>
                                    <th><?= __('table_status') ?? 'Status' ?></th>
                                    <th><?= __('table_role') ?? 'Role & Permissions' ?></th>
                                    <th class="text-end"><?= __('actions') ?? 'Actions' ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($ownTeamMembers as $member): ?>
                                    <?php $mId = (int)$member['id']; ?>
                                    <tr>
                                        <td>
                                            <strong class="text-body-emphasis d-block"><?= htmlspecialchars($member['member_email']) ?></strong>
                                            <small class="text-body-secondary">
                                                <?= !empty($member['accepted_at'])
                                                    ? ('Joined ' . date('M d, Y', strtotime($member['accepted_at'])))
                                                    : ('Invited ' . date('M d, Y', strtotime($member['created_at']))) ?>
                                            </small>
                                        </td>
                                        <td>
                                            <?php if ($member['status'] === 'accepted'): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                    <i class="bi bi-check-circle-fill me-1"></i><?= __('team_status_accepted') ?? 'Accepted' ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                    <i class="bi bi-hourglass-split me-1"></i><?= __('team_status_pending') ?? 'Pending' ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <form action="/team/member/update" method="POST" class="d-flex flex-wrap align-items-center gap-2 m-0">
                                                <input type="hidden" name="member_id" value="<?= $mId ?>">
                                                <select name="role" class="form-select form-select-sm member-role-select" data-target="approval_box_<?= $mId ?>" style="width: auto;">
                                                    <option value="content_provider" <?= $member['role'] === 'content_provider' ? 'selected' : '' ?>><?= __('team_role_content_provider') ?? 'Content Provider' ?></option>
                                                    <option value="moderator" <?= $member['role'] === 'moderator' ? 'selected' : '' ?>><?= __('team_role_moderator') ?? 'Moderator' ?></option>
                                                    <option value="editor" <?= $member['role'] === 'editor' ? 'selected' : '' ?>><?= __('team_role_editor') ?? 'Editor' ?></option>
                                                </select>

                                                <div id="approval_box_<?= $mId ?>" class="form-check form-switch m-0 <?= $member['role'] === 'content_provider' ? '' : 'd-none' ?>">
                                                    <input class="form-check-input" type="checkbox" name="requires_approval" value="1" id="req_app_<?= $mId ?>" <?= ((int)$member['requires_approval'] === 1) ? 'checked' : '' ?>>
                                                    <label class="form-check-label small" for="req_app_<?= $mId ?>"><?= __('team_approval_short') ?? 'Approval' ?></label>
                                                </div>

                                                <button type="submit" class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-floppy"></i> <?= __('save') ?? 'Save' ?>
                                                </button>
                                            </form>
                                        </td>
                                        <td class="text-end">
                                            <form action="/team/member/remove" method="POST" class="d-inline m-0" onsubmit="return confirm('<?= addslashes(__('team_confirm_remove') ?? 'Are you sure you want to remove this member from your team?') ?>');">
                                                <input type="hidden" name="member_id" value="<?= $mId ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="<?= __('delete') ?? 'Remove' ?>">
                                                    <i class="bi bi-trash3"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

            </div>
        </div>

        <!-- ROW 3: TEAM COMMUNICATION (INTERNAL MESSAGES & TEAM EMAILS FOR ACTIVE WORKSPACE) -->
        <div class="row g-4">
            <!-- Internal Team Messages -->
            <div class="col-lg-7">
                <div class="card shadow-sm border bg-body h-100">
                    <div class="card-header bg-body-tertiary border-bottom py-3 fw-bold d-flex justify-content-between align-items-center text-body-emphasis">
                        <span class="d-inline-flex align-items-center gap-2">
                            <i class="bi bi-chat-dots-fill text-primary"></i> <?= __('team_internal_messages') ?? 'Team Messages & Noticeboard' ?>
                        </span>
                        <span class="badge bg-secondary"><?= count($communicableUsers) ?> <?= __('team_members_short') ?? 'members' ?></span>
                    </div>
                    <div class="card-body p-4 d-flex flex-column">
                        <?php if (count($communicableUsers) <= 1): ?>
                            <div class="alert alert-secondary small mb-3">
                                <?= __('team_no_collaborators_in_workspace') ?? 'Invite and accept at least one collaborator in this workspace to exchange team messages.' ?>
                            </div>
                        <?php endif; ?>

                        <form action="/team/message" method="POST" class="mb-4">
                            <div class="row g-2 mb-2">
                                <div class="col-sm-6">
                                    <select name="recipient_user_id" class="form-select form-select-sm">
                                        <option value="0"><?= __('team_all_members') ?? 'All Team Members (Noticeboard)' ?></option>
                                        <?php foreach ($communicableUsers as $cu): ?>
                                            <?php if ((int)$cu['user_id'] === $authUserId) continue; ?>
                                            <option value="<?= (int)$cu['user_id'] ?>">
                                                <?= __('team_direct_to') ?? 'Direct to:' ?> <?= htmlspecialchars($cu['email']) ?> (<?= htmlspecialchars(Workspace::getRoleLabel($cu['role'])) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="input-group">
                                <textarea name="message" class="form-control" rows="2" required placeholder="<?= __('team_write_message_placeholder') ?? 'Write an instruction or message for your team...' ?>"></textarea>
                                <button type="submit" class="btn btn-primary fw-bold px-3">
                                    <i class="bi bi-send-fill"></i>
                                </button>
                            </div>
                        </form>

                        <div class="d-flex flex-column gap-2 overflow-auto" style="max-height: 360px;">
                            <?php if (empty($teamMessages)): ?>
                                <p class="text-body-secondary small text-center py-3 mb-0">
                                    <?= __('team_no_messages_yet') ?? 'No messages posted in this workspace yet.' ?>
                                </p>
                            <?php else: ?>
                                <?php foreach ($teamMessages as $msg): ?>
                                    <?php
                                        $isMine = ((int)$msg['sender_user_id'] === $authUserId);
                                        $canDeleteMsg = ($isMine || $authUserId === $workspaceUserId);
                                    ?>
                                    <div class="p-3 rounded border bg-body-tertiary">
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                            <div class="small">
                                                <strong class="text-body-emphasis"><?= htmlspecialchars($msg['sender_email']) ?></strong>
                                                <?php if (!empty($msg['recipient_email'])): ?>
                                                    <span class="badge bg-info-subtle text-info border border-info-subtle ms-1">
                                                        <i class="bi bi-arrow-right"></i> <?= htmlspecialchars($msg['recipient_email']) ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle ms-1">
                                                        <?= __('team_everyone_badge') ?? 'Everyone' ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="d-flex align-items-center gap-2">
                                                <small class="text-body-secondary"><?= date('M d, H:i', strtotime($msg['created_at'])) ?></small>
                                                <?php if ($canDeleteMsg): ?>
                                                    <form action="/team/message/delete" method="POST" class="m-0">
                                                        <input type="hidden" name="message_id" value="<?= (int)$msg['id'] ?>">
                                                        <button type="submit" class="btn btn-link btn-sm text-danger p-0" title="<?= __('delete') ?? 'Delete' ?>">
                                                            <i class="bi bi-x-circle"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="small text-body" style="white-space: pre-wrap;"><?= htmlspecialchars($msg['message']) ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Send Email to Team -->
            <div class="col-lg-5">
                <div class="card shadow-sm border bg-body h-100">
                    <div class="card-header bg-body-tertiary border-bottom py-3 fw-bold text-body-emphasis d-inline-flex align-items-center gap-2">
                        <i class="bi bi-envelope-paper-fill text-success"></i> <?= __('team_send_email_title') ?? 'Send Email to Team' ?>
                    </div>
                    <div class="card-body p-4">
                        <form action="/team/email" method="POST">
                            <div class="mb-3">
                                <label class="form-label small fw-bold"><?= __('recipient_label') ?? 'Recipient' ?></label>
                                <select name="recipient_user_id" class="form-select" <?= count($communicableUsers) <= 1 ? 'disabled' : '' ?>>
                                    <option value="0"><?= __('team_all_members') ?? 'All Team Members' ?></option>
                                    <?php foreach ($communicableUsers as $cu): ?>
                                        <?php if ((int)$cu['user_id'] === $authUserId) continue; ?>
                                        <option value="<?= (int)$cu['user_id'] ?>">
                                            <?= htmlspecialchars($cu['email']) ?> (<?= htmlspecialchars(Workspace::getRoleLabel($cu['role'])) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold"><?= __('email_subject') ?? 'Email Subject' ?></label>
                                <input type="text" name="subject" class="form-control" required placeholder="e.g. Weekly content schedule" <?= count($communicableUsers) <= 1 ? 'disabled' : '' ?>>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold"><?= __('message_body') ?? 'Message' ?></label>
                                <textarea name="message" class="form-control" rows="5" required placeholder="Write your email message..." <?= count($communicableUsers) <= 1 ? 'disabled' : '' ?>></textarea>
                            </div>
                            <button type="submit" class="btn btn-success w-100 fw-bold d-inline-flex align-items-center justify-content-center gap-2" <?= count($communicableUsers) <= 1 ? 'disabled' : '' ?>>
                                <i class="bi bi-envelope-arrow-up"></i> <?= __('send_email_btn') ?? 'Send Email' ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Toggle 'Requires Approval' switch visibility on Invite form
    const inviteRoleSelect = document.getElementById('invite_role_select');
    const inviteApprovalWrap = document.getElementById('invite_approval_wrapper');
    if (inviteRoleSelect && inviteApprovalWrap) {
        function syncInviteApproval() {
            inviteApprovalWrap.style.display = (inviteRoleSelect.value === 'content_provider') ? 'block' : 'none';
        }
        inviteRoleSelect.addEventListener('change', syncInviteApproval);
        syncInviteApproval();
    }

    // Toggle 'Approval' switch visibility on Members table rows
    document.querySelectorAll('.member-role-select').forEach(function(selectEl) {
        selectEl.addEventListener('change', function() {
            const targetId = this.getAttribute('data-target');
            const box = document.getElementById(targetId);
            if (!box) return;
            if (this.value === 'content_provider') {
                box.classList.remove('d-none');
            } else {
                box.classList.add('d-none');
            }
        });
    });
});
</script>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
