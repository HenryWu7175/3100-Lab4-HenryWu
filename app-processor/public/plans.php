<?php
declare(strict_types=1);
require dirname(__DIR__) . '/shared/Auth.php';
$db = connect_database(); start_auth_session($db); $userId = require_user();
header('Cache-Control: no-store');
$q = $db->prepare('SELECT tier FROM users WHERE id = ?'); $q->execute([$userId]); $tier = $q->fetchColumn();
if ($tier === false) { http_response_code(404); exit('Account not found.'); }
require __DIR__ . '/layout.php'; page_start('Plans', true, user_is_admin($db, $userId));
$rank = ['tier_1' => 1, 'tier_2' => 2, 'tier_3' => 3];
$plans = [
    'tier_1' => ['name' => 'Tier 1', 'price' => 'Free', 'storage' => '1 GB', 'features' => ['Personal asset library', 'Collections, favorites, and tags', 'Search and usage dashboard']],
    'tier_2' => ['name' => 'Tier 2', 'price' => '$5 / month', 'storage' => '5 GB', 'features' => ['Everything in Tier 1', 'View-only sharing with registered users']],
    'tier_3' => ['name' => 'Tier 3', 'price' => '$10 / month', 'storage' => '10 GB', 'features' => ['Everything in Tier 2', 'CSV and JSON reports']],
];
?>
<section class="card border-0 shadow-sm workspace-card"><div class="card-body p-4 p-md-5">
    <h1>Choose your plan</h1><p class="text-secondary">Compare storage and features to find the right fit for your library.</p>
    <div class="row g-3 mt-2"><?php foreach ($plans as $key => $plan): ?><div class="col-md-4"><section class="card h-100 <?= $key === $tier ? 'border-primary' : '' ?>"><div class="card-body d-flex flex-column p-4">
        <div class="d-flex justify-content-between align-items-start gap-2"><h2 class="h4 mb-2"><?= htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8') ?></h2><?php if ($key === $tier): ?><span class="badge text-bg-primary">Current plan</span><?php endif; ?></div>
        <p class="fs-5 fw-bold mb-1"><?= htmlspecialchars($plan['price'], ENT_QUOTES, 'UTF-8') ?></p><p class="fw-semibold"><?= htmlspecialchars($plan['storage'], ENT_QUOTES, 'UTF-8') ?> storage</p><ul class="ps-3 flex-grow-1"><?php foreach ($plan['features'] as $feature): ?><li class="mb-2"><?= htmlspecialchars($feature, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul>
        <?php if ($key === $tier): ?><span class="text-secondary small">Your current plan</span><?php elseif ($rank[$key] > $rank[$tier]): ?><a class="btn btn-primary" href="checkout.php?plan=<?= urlencode($key) ?>">Choose <?= htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8') ?></a><?php else: ?><span class="text-secondary small">Included in your current plan</span><?php endif; ?>
    </div></section></div><?php endforeach; ?></div>
    <p class="text-secondary mt-4 mb-0">Checkout is simulated. No payment information is collected and no charges are made.</p>
</div></section><?php page_end(); ?>
