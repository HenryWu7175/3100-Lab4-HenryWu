<?php
declare(strict_types=1);

require dirname(__DIR__) . '/shared/Auth.php';
$db = connect_database();
start_auth_session($db);
$actorId = require_admin($db);
header('Cache-Control: no-store');
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (($_POST['action'] ?? '') === 'tier') {
        $target = $_POST['user_id'] ?? '';
        $tier = $_POST['tier'] ?? '';
        if (!is_string($target) || !preg_match('/\A[0-9a-f-]{36}\z/i', $target) || !in_array($tier, ['tier_1', 'tier_2', 'tier_3'], true)) {
            $message = 'Invalid account or tier.';
        } else {
            try {
                $db->beginTransaction();
                $query = $db->prepare('SELECT tier FROM users WHERE id = ? FOR UPDATE');
                $query->execute([$target]);
                $old = $query->fetchColumn();
                if ($old === false) {
                    $message = 'Account not found.';
                } elseif ($old === $tier) {
                    $message = 'The account already has that tier.';
                } else {
                    if ($tier === 'tier_1') { $db->prepare('DELETE FROM asset_shares WHERE owner_id = ?')->execute([$target]); }
                    $db->prepare('UPDATE users SET tier = ? WHERE id = ?')->execute([$tier, $target]);
                    $db->prepare('INSERT INTO tier_change_history (user_id, actor_id, old_tier, new_tier) VALUES (?, ?, ?, ?)')->execute([$target, $actorId, $old, $tier]);
                    $message = 'Tier updated.';
                }
                $db->commit();
            } catch (Throwable $exception) {
                if ($db->inTransaction()) { $db->rollBack(); }
                error_log($exception->getMessage());
                $message = 'Could not update the tier.';
            }
        }
    } else {
    $email = $_POST['email'] ?? '';
    if (!is_string($email) || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
        $message = 'Enter a valid email address.';
    } else {
        $query = $db->prepare("UPDATE users SET role = 'admin' WHERE lower(email) = lower(?) AND email_verified_at IS NOT NULL AND role = 'user'");
        $query->execute([trim($email)]);
        $message = $query->rowCount() === 1 ? 'Administrator access granted.' : 'No eligible account found. The user must register and verify their email first and must not already be an admin.';
    }
    }
}
$accountStats = $db->query("SELECT count(*) AS total, count(*) FILTER (WHERE email_verified_at IS NOT NULL) AS verified, count(*) FILTER (WHERE tier = 'tier_1') AS tier_1, count(*) FILTER (WHERE tier = 'tier_2') AS tier_2, count(*) FILTER (WHERE tier = 'tier_3') AS tier_3 FROM users")->fetch();
$assetStats = $db->query("SELECT count(*) AS uploads, count(*) FILTER (WHERE status = 'FAILED') AS failed, COALESCE(sum(size_bytes) FILTER (WHERE storage_accounting_state = 'stored'), 0) AS stored, COALESCE(sum(size_bytes) FILTER (WHERE storage_accounting_state = 'reserved'), 0) AS reserved, count(*) FILTER (WHERE storage_accounting_state = 'unknown') AS unknown FROM assets")->fetch();
$uploadTrend = $db->query("SELECT (created_at AT TIME ZONE 'UTC')::date AS day, count(*) AS uploads, count(*) FILTER (WHERE status = 'FAILED') AS failed FROM assets WHERE created_at >= now() - interval '30 days' GROUP BY 1 ORDER BY 1 DESC")->fetchAll();
$users = $db->query('SELECT id, email, role, tier, email_verified_at, totp_confirmed_at, created_at, last_login_at, last_logout_at FROM users ORDER BY created_at DESC')->fetchAll();
function admin_escape(?string $value): string { return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
require __DIR__ . '/layout.php';
page_start('Admin console', true, true);
?>
<section class="card border-0 shadow-sm workspace-card"><div class="card-body p-4 p-md-5">
    <div class="header"><div><h1>Account administration</h1><p>Account overview: registration, verification, and sign-in activity.</p></div><a href="admin.php" class="btn btn-outline-primary">Refresh</a></div>
    <h2 class="h4">Platform overview</h2>
    <div class="row g-3 mb-4"><div class="col-md-4"><div class="border rounded-3 p-3 h-100"><h3 class="mt-0">Accounts</h3><p class="mb-1"><?= (int) $accountStats['total'] ?> total &middot; <?= (int) $accountStats['verified'] ?> verified</p><p class="mb-0">Tier 1: <?= (int) $accountStats['tier_1'] ?> &middot; Tier 2: <?= (int) $accountStats['tier_2'] ?> &middot; Tier 3: <?= (int) $accountStats['tier_3'] ?></p></div></div>
    <div class="col-md-4"><div class="border rounded-3 p-3 h-100"><h3 class="mt-0">Uploads</h3><p class="mb-1"><?= (int) $assetStats['uploads'] ?> records</p><p class="mb-0"><?= (int) $assetStats['failed'] ?> currently failed</p></div></div>
    <div class="col-md-4"><div class="border rounded-3 p-3 h-100"><h3 class="mt-0">Storage</h3><p class="mb-1"><?= number_format((int) $assetStats['stored']) ?> bytes stored</p><p class="mb-0"><?= number_format((int) $assetStats['reserved']) ?> bytes reserved</p><?php if ((int) $assetStats['unknown']): ?><p class="text-warning-emphasis mb-0">Incomplete: <?= (int) $assetStats['unknown'] ?> asset sizes need reconciliation.</p><?php endif; ?></div></div></div>
    <h3>Uploads in the last 30 days</h3><p class="text-secondary small">Dates are UTC. Failures reflect current status, not historical failure events.</p><div class="table-responsive mb-4"><table class="table table-sm"><thead><tr><th>Date</th><th>Uploads</th><th>Currently failed</th></tr></thead><tbody><?php foreach ($uploadTrend as $day): ?><tr><td><?= admin_escape($day['day']) ?></td><td><?= (int) $day['uploads'] ?></td><td><?= (int) $day['failed'] ?></td></tr><?php endforeach; ?><?php if (!$uploadTrend): ?><tr><td colspan="3">No uploads in the last 30 days.</td></tr><?php endif; ?></tbody></table></div>
    <h3>Grant administrator access</h3>
    <p>New administrators must register normally and verify their email before you promote them.</p>
    <?php if ($message !== ''): ?><div class="alert alert-info" role="status"><?= admin_escape($message) ?></div><?php endif; ?>
    <form method="post" class="bg-light border rounded-3 p-3 mb-4">
        <input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>">
        <label for="admin-email" class="form-label">Registered user's email</label>
        <input id="admin-email" type="email" name="email" required class="form-control mb-3">
        <button type="submit" class="btn btn-primary">Grant admin access</button>
    </form>
    <h3>Account registry</h3>
    <div class="table-responsive"><table class="table table-hover align-middle"><thead><tr>
        <th scope="col">User ID</th><th scope="col">Email address</th><th scope="col">Role</th><th scope="col">Tier</th><th scope="col">Email</th><th scope="col">2FA setup</th><th scope="col">Registered</th><th scope="col">Last login</th><th scope="col">Last logout</th>
    </tr></thead><tbody>
    <?php foreach ($users as $user): ?><tr>
        <td><code><?= admin_escape($user['id']) ?></code></td><td><?= admin_escape($user['email']) ?></td><td><?= admin_escape($user['role']) ?></td>
        <td><form method="post" class="d-flex gap-1"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="tier"><input type="hidden" name="user_id" value="<?= admin_escape($user['id']) ?>"><select name="tier" aria-label="Tier for <?= admin_escape($user['email']) ?>" class="form-select form-select-sm"><?php foreach (['tier_1' => 'Tier 1', 'tier_2' => 'Tier 2', 'tier_3' => 'Tier 3'] as $value => $label): ?><option value="<?= $value ?>" <?= $user['tier'] === $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select><button class="btn btn-sm btn-outline-primary">Save</button></form></td>
        <td><span class="status-badge <?= $user['email_verified_at'] ? 'status-online' : 'status-offline' ?>"><?= $user['email_verified_at'] ? 'Verified' : 'Pending' ?></span></td>
        <td><?= $user['totp_confirmed_at'] ? 'Configured' : 'Inactive' ?></td><td><?= admin_escape($user['created_at']) ?></td><td><?= admin_escape($user['last_login_at'] ?? 'Never') ?></td><td><?= admin_escape($user['last_logout_at'] ?? 'Never') ?></td>
    </tr><?php endforeach; ?>
    <?php if (!$users): ?><tr><td colspan="9">No accounts found.</td></tr><?php endif; ?>
    </tbody></table></div>
</div></section><?php page_end(); ?>
