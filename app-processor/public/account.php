<?php
declare(strict_types=1);
require dirname(__DIR__) . '/shared/Auth.php';
$db = connect_database();
start_auth_session($db);
$userId = require_user();
header('Cache-Control: no-store');
$passwordMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $currentPassword = $_POST['current_password'] ?? null;
    $newPassword = $_POST['new_password'] ?? null;
    $confirmation = $_POST['confirm_password'] ?? null;
    if (!is_string($currentPassword) || !is_string($newPassword) || !is_string($confirmation) || strlen($currentPassword) > 4096 || strlen($newPassword) < 12 || strlen($newPassword) > 4096 || $newPassword !== $confirmation) {
        $passwordMessage = 'Enter your current password and matching new passwords of at least 12 characters.';
    } else {
        try {
            $db->beginTransaction();
            $passwordQuery = $db->prepare('SELECT password_hash FROM users WHERE id = ? FOR UPDATE');
            $passwordQuery->execute([$userId]); $hash = $passwordQuery->fetchColumn();
            if (!is_string($hash) || !password_verify($currentPassword, $hash)) {
                $db->rollBack(); $passwordMessage = 'Your current password is incorrect.';
            } else {
                $db->prepare('UPDATE users SET password_hash = ?, reset_token_hash = NULL, reset_expires_at = NULL WHERE id = ?')->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
                $db->commit(); session_regenerate_id(true); $passwordMessage = 'Your password has been changed.';
            }
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack(); error_log($e->getMessage()); http_response_code(500); $passwordMessage = 'Could not change your password. Please try again.';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') { header('Allow: GET, POST'); http_response_code(405); exit; }
$query = $db->prepare('SELECT email, role, tier, email_verified_at, totp_confirmed_at, created_at, last_login_at FROM users WHERE id = ?');
$query->execute([$userId]);
$account = $query->fetch();
if (!$account) { http_response_code(404); exit('Account not found.'); }
function account_escape(?string $value): string { return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$tiers = ['tier_1' => ['Tier 1', '1 GB'], 'tier_2' => ['Tier 2', '5 GB'], 'tier_3' => ['Tier 3', '10 GB']];
[$tierName, $storage] = $tiers[$account['tier']] ?? ['Unknown', 'Unknown'];
require __DIR__ . '/layout.php';
page_start('Account', true, user_is_admin($db, $userId));
?>
<section class="card border-0 shadow-sm workspace-card"><div class="card-body p-4 p-md-5">
    <h1>Account</h1><p class="text-secondary">Your account details and security settings.</p>
    <div class="row g-4"><div class="col-lg-6"><section class="border rounded-3 p-4 h-100" aria-labelledby="account-details">
        <h2 class="h4" id="account-details">Account details</h2><dl class="row mb-0">
            <dt class="col-sm-5">Email</dt><dd class="col-sm-7"><?= account_escape($account['email']) ?></dd>
            <dt class="col-sm-5">Account tier</dt><dd class="col-sm-7"><?= account_escape($tierName) ?> &nbsp; <a href="plans.php">View plans</a></dd>
            <dt class="col-sm-5">Storage allowance</dt><dd class="col-sm-7"><?= account_escape($storage) ?></dd>
            <dt class="col-sm-5">Role</dt><dd class="col-sm-7"><?= $account['role'] === 'admin' ? 'Administrator' : 'User' ?></dd>
            <dt class="col-sm-5">Member since</dt><dd class="col-sm-7"><?= account_escape($account['created_at']) ?></dd>
            <dt class="col-sm-5">Last sign-in</dt><dd class="col-sm-7"><?= account_escape($account['last_login_at'] ?? 'Not recorded') ?></dd>
        </dl><p class="text-secondary small mb-0">Timestamps are shown in the database time zone.</p>
    </section></div><div class="col-lg-6"><section class="border rounded-3 p-4 h-100" aria-labelledby="account-security">
        <h2 class="h4" id="account-security">Security</h2><dl class="row">
            <dt class="col-sm-6">Email verification</dt><dd class="col-sm-6"><?= $account['email_verified_at'] ? 'Verified' : 'Not verified' ?></dd>
            <dt class="col-sm-6">Authenticator</dt><dd class="col-sm-6"><?= $account['totp_confirmed_at'] ? 'Enabled' : 'Not set up' ?></dd>
        </dl><h3>Change password</h3><p class="text-secondary small">Enter your current password and a new password of at least 12 characters.</p>
        <?php if ($passwordMessage !== ''): ?><div class="alert alert-info" role="status"><?= account_escape($passwordMessage) ?></div><?php endif; ?>
        <form method="post" action="account.php"><input type="hidden" name="csrf" value="<?= account_escape($_SESSION['csrf']) ?>">
            <label for="current-password" class="form-label">Current password</label><input class="form-control mb-2" id="current-password" name="current_password" type="password" autocomplete="current-password" required maxlength="4096">
            <label for="new-password" class="form-label">New password</label><input class="form-control mb-2" id="new-password" name="new_password" type="password" autocomplete="new-password" required minlength="12" maxlength="4096">
            <label for="confirm-password" class="form-label">Confirm new password</label><input class="form-control mb-2" id="confirm-password" name="confirm_password" type="password" autocomplete="new-password" required minlength="12" maxlength="4096">
            <button type="submit" class="btn btn-outline-primary">Change password</button>
        </form>
    </section></div></div>
</div></section><?php page_end(); ?>
