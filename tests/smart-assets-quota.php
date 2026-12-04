<?php
declare(strict_types=1);
require '/var/www/html/shared/Database.php';
require '/var/www/html/shared/StorageAdapter.php';
require '/var/www/html/shared/Quota.php';
$db = connect_database();
$insert = $db->prepare("INSERT INTO users (email, password_hash) VALUES (?, 'test') RETURNING id, tier");
$insert->execute(['quota-' . bin2hex(random_bytes(8)) . '@example.invalid']);
$user = $insert->fetch();
if ($user['tier'] !== 'tier_1') { throw new RuntimeException('Wrong default tier'); }
$id = fn() => $db->query('SELECT gen_random_uuid()')->fetchColumn();
$reserve = fn(int $size) => reserve_asset($db, $id(), 'test.jpg', 'image/jpeg', '/test/' . bin2hex(random_bytes(8)), $user['id'], $size);
$reject = function (int $size, int $status) use ($reserve): void {
    try { $reserve($size); } catch (QuotaException $e) { if ($e->httpStatus === $status) { return; } throw $e; }
    throw new RuntimeException('Reservation unexpectedly succeeded');
};
$reserve(999999999);
$reserve(1);
$reject(1, 413);
$db->prepare("UPDATE users SET tier = 'tier_2' WHERE id = ?")->execute([$user['id']]);
$reserve(4000000000);
$reject(1, 413);
$db->prepare("UPDATE users SET tier = 'tier_1' WHERE id = ?")->execute([$user['id']]);
$reject(1, 413);
$db->prepare("UPDATE assets SET storage_accounting_state = 'absent' WHERE user_id = ?")->execute([$user['id']]);
$reserve(1);
$db->prepare("INSERT INTO assets (id, filename, mime_type, storage_uri, user_id) VALUES (?, 'old', 'image/jpeg', '/old', ?)")->execute([$id(), $user['id']]);
$reject(1, 409);
// Two independent connections race for a single remaining allowance.
$insert->execute(['quota-race-' . bin2hex(random_bytes(8)) . '@example.invalid']);
$raceUser = $insert->fetch()['id'];
$child = <<<'PHP'
require '/var/www/html/shared/Database.php';
require '/var/www/html/shared/StorageAdapter.php';
require '/var/www/html/shared/Quota.php';
$db = connect_database();
$id = $db->query('SELECT gen_random_uuid()')->fetchColumn();
try { reserve_asset($db, $id, 'race', 'image/jpeg', '/race/' . $id, $argv[1], 600000000); exit(0); }
catch (QuotaException $e) { exit($e->httpStatus === 413 ? 2 : 3); }
PHP;
$processes = [];
for ($i = 0; $i < 2; $i++) {
    $processes[] = proc_open(['php', '-r', $child, $raceUser], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
}
$codes = [];
foreach ($processes as $i => $process) {
    if (!is_resource($process)) { throw new RuntimeException('Could not start race test'); }
    fclose($pipes[$i][0]);
    $output = stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2]);
    fclose($pipes[$i][1]); fclose($pipes[$i][2]);
    $codes[] = proc_close($process);
    if ($output !== '') { fwrite(STDERR, $output); }
}
sort($codes);
if ($codes !== [0, 2]) { throw new RuntimeException('Concurrent reservations bypassed the limit: ' . json_encode($codes)); }
echo "Passed tier defaults, exact quotas, reservations, downgrade, absent storage, and unknown-size and concurrent reservation checks.\n";
