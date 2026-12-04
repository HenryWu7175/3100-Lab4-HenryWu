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
$ownerEmail = $db->prepare('SELECT email FROM users WHERE id = ?'); $ownerEmail->execute([$users[0]]); $firstEmail = $ownerEmail->fetchColumn(); $ownerEmail->execute([$users[1]]); $secondEmail = $ownerEmail->fetchColumn();
$headers = ['http' => ['ignore_errors' => true, 'header' => 'Cookie: smart_assets_session=' . $sessions[0] . "\r\n"]];
$accountHtml = file_get_contents('http://127.0.0.1:18081/account.php?id=' . $users[1], false, stream_context_create($headers));
if (!str_contains($http_response_header[0], '200') || !str_contains($accountHtml, $firstEmail) || str_contains($accountHtml, $secondEmail) || !str_contains($accountHtml, 'Tier 1') || !str_contains($accountHtml, 'login.php?page=forgot')) throw new RuntimeException('Account page or isolation failed');
$ctx = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0]]);
file_get_contents('http://127.0.0.1:18081/account.php', false, $ctx);
if (!str_contains($http_response_header[0], '302')) throw new RuntimeException('Unauthenticated account access allowed');
$save = ['csrf' => $token, 'action' => 'save', 'id' => $id, 'display_name' => '<My photo>', 'notes' => 'private notes', 'favorite' => '1', 'collections' => 'Trips', 'tags' => 'Bike'];
[$status] = request('library.php', $sessions[0], $save); if ($status !== 200) throw new RuntimeException('Owner save failed: ' . $status);
[$status, $rows] = request('status.php?favorite=1&type=image%2Fjpeg', $sessions[0]);
if ($status !== 200 || count($rows) !== 1 || $rows[0]['display_name'] !== '<My photo>' || $rows[0]['notes'] !== 'private notes' || $rows[0]['collections'] !== ['Trips'] || $rows[0]['tags'] !== ['Bike']) throw new RuntimeException('Owner view or filters failed: ' . json_encode($rows));
[$status, $rows] = request('status.php', $sessions[1]); if ($status !== 200 || count($rows) !== 0) throw new RuntimeException('Private asset leaked');
[$status] = request('library.php', $sessions[1], $save); if ($status !== 404) throw new RuntimeException('Cross-owner update was accepted');
$lookup = $db->prepare("SELECT id FROM collections WHERE name = 'Trips' AND user_id = ?"); $lookup->execute([$users[0]]); $collection = $lookup->fetchColumn();
[$status, $rows] = request('status.php?collection=' . $collection, $sessions[0]); if ($status !== 200 || count($rows) !== 1) throw new RuntimeException('Collection filter failed');
$lookup = $db->prepare("SELECT id FROM personal_tags WHERE name = 'Bike' AND user_id = ?"); $lookup->execute([$users[0]]); $tag = $lookup->fetchColumn();
foreach (['tag=' . $tag, 'status=PENDING', 'from=' . gmdate('Y-m-d'), 'to=' . gmdate('Y-m-d')] as $filter) {
    [$status, $rows] = request('status.php?' . $filter, $sessions[0]); if ($status !== 200 || count($rows) !== 1) throw new RuntimeException('Filter failed: ' . $filter);
}
[$status, $rows] = request('status.php?type=application%2Fpdf', $sessions[0]); if ($status !== 200 || count($rows) !== 0) throw new RuntimeException('Type filter failed');
[$status] = request('library.php', $sessions[1], ['csrf' => $token, 'action' => 'delete_group', 'type' => 'collection', 'id' => $collection]); if ($status !== 404) throw new RuntimeException('Cross-owner collection deletion accepted');
[$status] = request('library.php', $sessions[0], ['csrf' => 'wrong', 'action' => 'save', 'id' => $id]); if ($status !== 403) throw new RuntimeException('CSRF was accepted');
echo "Passed owner library changes, filters, CSRF and cross-user isolation.\n";
