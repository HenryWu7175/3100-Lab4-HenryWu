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
[$status] = request('report.php?format=json', $sessions[0]); if ($status !== 403) throw new RuntimeException('Tier 1 report allowed');
$db->prepare("UPDATE users SET tier = 'tier_2' WHERE id = ?")->execute([$users[0]]);
[$status] = request('report.php?format=json', $sessions[0]); if ($status !== 403) throw new RuntimeException('Tier 2 report allowed');
$db->prepare("UPDATE users SET tier = 'tier_3' WHERE id = ?")->execute([$users[0]]);
$db->prepare("UPDATE assets SET display_name = ?, notes = ?, extracted_metadata = CAST(? AS jsonb) WHERE id = ?")->execute(['=1+1', 'SECRET PRIVATE NOTE', json_encode(['summary' => "=SUM(1,2)", 'tags' => ['one', 'two'], 'storage_uri' => 'SECRET_STORAGE']), $id]);
$sharedId = $db->query('SELECT gen_random_uuid()')->fetchColumn();
$db->prepare("INSERT INTO assets (id, user_id, filename, mime_type, storage_uri, notes, extracted_metadata) VALUES (?, ?, ?, 'image/jpeg', '/secret-storage', 'SECRET OTHER NOTE', CAST(? AS jsonb))")->execute([$sharedId, $users[1], 'shared, photo.jpg', json_encode(['summary' => 'Shared summary', 'tags' => ['cat']])]);
$db->prepare('INSERT INTO asset_shares (asset_id, owner_id, recipient_id) VALUES (?, ?, ?)')->execute([$sharedId, $users[1], $users[0]]);
[$status, $rows] = request('report.php?format=json', $sessions[0]);
if ($status !== 200 || count($rows) !== 2) throw new RuntimeException('JSON does not contain owned and shared assets');
$encoded = json_encode($rows); if (str_contains($encoded, 'SECRET')) throw new RuntimeException('Private metadata leaked');
$byId = array_column($rows, null, 'id'); if ($byId[$id]['access'] !== 'owned' || $byId[$sharedId]['access'] !== 'shared' || $byId[$sharedId]['summary'] !== 'Shared summary') throw new RuntimeException('Report contents incorrect');
$ctx = stream_context_create(['http' => ['header' => 'Cookie: smart_assets_session=' . $sessions[0] . "\r\n", 'ignore_errors' => true]]);
$csv = file_get_contents('http://127.0.0.1:18081/report.php?format=csv', false, $ctx);
if ($csv === false || !str_contains($csv, "'=1+1") || !str_contains($csv, "'=SUM(1,2)") || !str_contains($csv, '"shared, photo.jpg"') || str_contains($csv, 'SECRET')) throw new RuntimeException('CSV safety or escaping failed: ' . $csv);
$db->prepare('DELETE FROM asset_shares WHERE asset_id = ?')->execute([$sharedId]);
[$status, $rows] = request('report.php?format=json', $sessions[0]); if (count($rows) !== 1 || $rows[0]['id'] !== $id) throw new RuntimeException('Revoked share remained in report');
echo "Passed report tier access, ownership, revocation, metadata privacy and CSV safety.\n";
