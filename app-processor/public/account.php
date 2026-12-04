<?php
declare(strict_types=1);
require dirname(__DIR__) . '/shared/Auth.php';
$db = connect_database();
start_auth_session($db);
$userId = require_user();
header('Cache-Control: no-store');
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
            <dt class="col-sm-5">Account tier</dt><dd class="col-sm-7"><?= account_escape($tierName) ?></dd>
            <dt class="col-sm-5">Storage allowance</dt><dd class="col-sm-7"><?= account_escape($storage) ?></dd>
            <dt class="col-sm-5">Role</dt><dd class="col-sm-7"><?= $account['role'] === 'admin' ? 'Administrator' : 'User' ?></dd>
            <dt class="col-sm-5">Member since</dt><dd class="col-sm-7"><?= account_escape($account['created_at']) ?></dd>
            <dt class="col-sm-5">Last sign-in</dt><dd class="col-sm-7"><?= account_escape($account['last_login_at'] ?? 'Not recorded') ?></dd>
        </dl><p class="text-secondary small mb-0">Timestamps are shown in the database time zone.</p>
    </section></div><div class="col-lg-6"><section class="border rounded-3 p-4 h-100" aria-labelledby="account-security">
        <h2 class="h4" id="account-security">Security</h2><dl class="row">
            <dt class="col-sm-6">Email verification</dt><dd class="col-sm-6"><?= $account['email_verified_at'] ? 'Verified' : 'Not verified' ?></dd>
            <dt class="col-sm-6">Authenticator</dt><dd class="col-sm-6"><?= $account['totp_confirmed_at'] ? 'Enabled' : 'Not set up' ?></dd>
        </dl><p>Request a password reset link by email.</p><a class="btn btn-outline-primary" href="login.php?page=forgot">Reset password</a>
    </section></div></div>
</div></section><?php page_end(); ?>
