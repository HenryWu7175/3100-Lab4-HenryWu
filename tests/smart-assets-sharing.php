<?php
declare(strict_types=1);
require '/var/www/html/shared/Database.php';
$server = proc_open(['php', '-S', '127.0.0.1:18081', '-t', '/var/www/html/public'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
if (!is_resource($server)) throw new RuntimeException('Could not start test server');
register_shutdown_function(function () use ($server): void { proc_terminate($server); proc_close($server); });
for ($i = 0; $i < 50; $i++) { $socket = @fsockopen('127.0.0.1', 18081); if ($socket) { fclose($socket); break; } usleep(100000); }
$db = connect_database();
$users = [];
for ($i = 0; $i < 2; $i++) {
    $q = $db->prepare("INSERT INTO users (email, password_hash) VALUES (?, 'test') RETURNING id"); $q->execute(['library-' . bin2hex(random_bytes(8)) . '@example.invalid']); $users[] = $q->fetchColumn();
}
$id = $db->query('SELECT gen_random_uuid()')->fetchColumn();
$db->prepare("INSERT INTO assets (id, user_id, filename, mime_type, storage_uri) VALUES (?, ?, 'private.jpg', 'image/jpeg', '/test')")->execute([$id, $users[0]]);
$token = bin2hex(random_bytes(32)); $sessions = [];
foreach ($users as $user) { $sid = bin2hex(random_bytes(24)); $sessions[] = $sid; $data = 'csrf|' . serialize($token) . 'user_id|' . serialize($user); $db->prepare("INSERT INTO auth_sessions (id_hash, data, expires_at) VALUES (?, ?, now() + interval '1 hour')")->execute([hash('sha256', $sid), $data]); }
function request(string $path, string $sid, ?array $data = null): array {
    $headers = "Cookie: smart_assets_session=$sid\r\n";
    $opts = ['method' => $data === null ? 'GET' : 'POST', 'ignore_errors' => true, 'header' => $headers . ($data === null ? '' : "Content-Type: application/x-www-form-urlencoded\r\n")];
    if ($data !== null) $opts['content'] = http_build_query($data);
    $body = file_get_contents('http://127.0.0.1:18081/' . $path, false, stream_context_create(['http' => $opts]));
    if ($body === false) throw new RuntimeException('HTTP request failed');
    preg_match('/ (\d{3}) /', $http_response_header[0], $match); return [(int)$match[1], json_decode($body, true)];
}
$db->prepare("UPDATE users SET email_verified_at = now() WHERE id IN (?, ?)")->execute($users);
$db->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$users[0]]);
$headers = ['http' => ['ignore_errors' => true, 'header' => 'Cookie: smart_assets_session=' . $sessions[1] . "\r\n"]];
file_get_contents('http://127.0.0.1:18081/admin.php', false, stream_context_create($headers));
if (!str_contains($http_response_header[0], '403')) throw new RuntimeException('Non-admin accessed reports');
$headers['http']['header'] = 'Cookie: smart_assets_session=' . $sessions[0] . "\r\n";
$html = file_get_contents('http://127.0.0.1:18081/admin.php', false, stream_context_create($headers));
if (!str_contains($http_response_header[0], '200') || !str_contains($html, 'Platform overview') || !str_contains($html, 'need reconciliation')) throw new RuntimeException('Admin overview incomplete');
$recipientEmail = $db->prepare('SELECT email FROM users WHERE id = ?'); $recipientEmail->execute([$users[1]]); $email = $recipientEmail->fetchColumn();
$share = ['csrf' => $token, 'action' => 'create', 'asset_id' => $id, 'email' => $email];
[$status] = request('shares.php', $sessions[0], $share); if ($status !== 403) throw new RuntimeException('Tier 1 sharing allowed');
$db->prepare("UPDATE users SET tier = 'tier_2', role = 'admin' WHERE id = ?")->execute([$users[0]]);
[$status] = request('shares.php', $sessions[0], $share); if ($status !== 200) throw new RuntimeException('Share creation failed');
[$status] = request('shares.php', $sessions[0], $share); if ($status !== 200) throw new RuntimeException('Duplicate share failed');
[$status, $items] = request('shares.php?view=received', $sessions[1]);
if ($status !== 200 || count($items) !== 1 || $items[0]['id'] !== $id || isset($items[0]['notes']) || isset($items[0]['storage_uri'])) throw new RuntimeException('Recipient view incorrect');
[$status, $items] = request('status.php', $sessions[1]); if ($status !== 200 || count($items) !== 0) throw new RuntimeException('Recipient received private library data');
[$status] = request('library.php', $sessions[1], ['csrf' => $token, 'action' => 'save', 'id' => $id]); if ($status !== 404) throw new RuntimeException('Recipient edited shared asset');
[$status] = request('shares.php', $sessions[1], ['csrf' => $token, 'action' => 'create', 'asset_id' => $id, 'email' => $email]); if ($status !== 403) throw new RuntimeException('Recipient reshared asset');
[$status, $outgoing] = request('shares.php?view=outgoing&asset_id=' . $id, $sessions[0]); if (count($outgoing) !== 1) throw new RuntimeException('Duplicate shares created');
$shareId = $outgoing[0]['id'];
[$status] = request('shares.php', $sessions[1], ['csrf' => $token, 'action' => 'revoke', 'id' => $shareId]); if ($status !== 404) throw new RuntimeException('Non-owner revoked share');
[$status] = request('shares.php', $sessions[0], ['csrf' => $token, 'action' => 'revoke', 'id' => $shareId]); if ($status !== 200) throw new RuntimeException('Owner could not revoke share');
[$status, $items] = request('shares.php?view=received', $sessions[1]); if (count($items) !== 0) throw new RuntimeException('Revoked share still visible');
[$status] = request('shares.php', $sessions[0], $share); if ($status !== 200) throw new RuntimeException('Reshare failed');
[$status] = request('admin.php', $sessions[0], ['csrf' => $token, 'action' => 'tier', 'user_id' => $users[0], 'tier' => 'tier_1']); if ($status !== 200) throw new RuntimeException('Downgrade failed');
[$status, $items] = request('shares.php?view=received', $sessions[1]); if (count($items) !== 0) throw new RuntimeException('Downgrade did not revoke share');
$db->prepare("UPDATE users SET tier = 'tier_2' WHERE id = ?")->execute([$users[0]]);
[$status, $items] = request('shares.php?view=received', $sessions[1]); if (count($items) !== 0) throw new RuntimeException('Upgrade restored share');
// Hold the same owner lock used by tier changes while another request tries to share.
$db->beginTransaction();
$db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$users[0]]);
$child = <<<'PHP'
$payload = http_build_query(['csrf' => $argv[1], 'action' => 'create', 'asset_id' => $argv[2], 'email' => $argv[3]]);
$context = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'header' => "Cookie: smart_assets_session=$argv[4]\r\nContent-Type: application/x-www-form-urlencoded\r\n", 'content' => $payload]]);
file_get_contents('http://127.0.0.1:18081/shares.php', false, $context);
preg_match('/ (\d{3}) /', $http_response_header[0], $match); echo $match[1] ?? 'missing';
PHP;
$childProcess = proc_open(['php', '-r', $child, $token, $id, $email, $sessions[0]], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($childProcess)) throw new RuntimeException('Could not start concurrent share');
fclose($pipes[0]); usleep(500000);
$db->prepare('DELETE FROM asset_shares WHERE owner_id = ?')->execute([$users[0]]);
$db->prepare("UPDATE users SET tier = 'tier_1' WHERE id = ?")->execute([$users[0]]);
$db->commit();
$childStatus = stream_get_contents($pipes[1]); $childError = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
if (proc_close($childProcess) !== 0 || $childStatus !== '403') throw new RuntimeException('Concurrent share bypassed downgrade: ' . $childStatus . ' ' . $childError);
echo "Passed sharing tiers, ownership, recipient privacy, revoke, downgrade, and concurrent downgrade checks.\n";
