<?php
declare(strict_types=1);
require dirname(__DIR__) . '/shared/Auth.php';
$db = connect_database(); start_auth_session($db); $userId = require_user();
header('Cache-Control: no-store');
$plans = ['tier_1' => ['Tier 1', 'Free', 1], 'tier_2' => ['Tier 2', '$5/month', 2], 'tier_3' => ['Tier 3', '$10/month', 3]];
$rank = ['tier_1' => 1, 'tier_2' => 2, 'tier_3' => 3];
$plan = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['plan'] ?? '') : ($_GET['plan'] ?? '');
if (!is_string($plan) || !isset($plans[$plan])) { http_response_code(400); exit('Choose an available plan.'); }
$success = false; $message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        $db->beginTransaction();
        $q = $db->prepare('SELECT tier FROM users WHERE id = ? FOR UPDATE'); $q->execute([$userId]); $current = $q->fetchColumn();
        if (!is_string($current) || !isset($rank[$current])) throw new RuntimeException('Account not found.');
        if ($plan === $current) {
            $db->rollBack(); $message = 'This is already your current plan.';
        } else {
            if ($plan === 'tier_1') { $db->prepare('DELETE FROM asset_shares WHERE owner_id = ?')->execute([$userId]); }
            $db->prepare('UPDATE users SET tier = ? WHERE id = ?')->execute([$plan, $userId]);
            $db->prepare('INSERT INTO tier_change_history (user_id, actor_id, old_tier, new_tier) VALUES (?, ?, ?, ?)')->execute([$userId, $userId, $current, $plan]);
            $db->commit(); $success = true;
        }
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack(); error_log($e->getMessage()); http_response_code(500); $message = 'The simulated checkout could not be completed. Please try again.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') { header('Allow: GET, POST'); http_response_code(405); exit; }
require __DIR__ . '/layout.php'; page_start('Simulated checkout', true, user_is_admin($db, $userId));
function checkout_escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<section class="card border-0 shadow-sm account-card mx-auto"><div class="card-body p-4 p-md-5">
    <span class="eyebrow">SIMULATED CHECKOUT</span><h1 class="mt-2"><?= $success ? 'Plan activated' : 'Review your plan' ?></h1>
    <div class="alert alert-info" role="status">This is a simulation. No payment details are collected and no charges will be made.</div>
    <?php if ($message !== ''): ?><p role="status"><?= checkout_escape($message) ?></p><?php endif; ?>
    <?php if ($plan === 'tier_1' && !$success): ?><p class="text-warning-emphasis">Switching to Tier 1 revokes all shares you created. Your files stay in your account, but uploads may be blocked if your storage exceeds the new limit.</p><?php elseif ($plan === 'tier_2' && !$success): ?><p class="text-secondary">Switching to Tier 2 removes access to Tier 3 reports. Your files stay in your account; uploads may be blocked if you exceed the new storage limit.</p><?php endif; ?>
    <dl class="row"><dt class="col-6">Plan</dt><dd class="col-6"><?= checkout_escape($plans[$plan][0]) ?></dd><dt class="col-6">Simulated price</dt><dd class="col-6"><?= checkout_escape($plans[$plan][1]) ?></dd></dl>
    <?php if ($success): ?><p>Your account is now on <?= checkout_escape($plans[$plan][0]) ?>.</p><a class="btn btn-primary" href="index.php">Return to dashboard</a>
    <?php elseif ($message === ''): ?><form method="post"><input type="hidden" name="csrf" value="<?= checkout_escape($_SESSION['csrf']) ?>"><input type="hidden" name="plan" value="<?= checkout_escape($plan) ?>"><button class="btn btn-primary" type="submit">Confirm simulated plan change</button></form><?php endif; ?>
    <p class="mt-3 mb-0"><a href="plans.php">Back to plans</a></p>
</div></section><?php page_end(); ?>
