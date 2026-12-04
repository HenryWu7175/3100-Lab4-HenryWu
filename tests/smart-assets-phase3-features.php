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
$db->prepare("INSERT INTO search_history (user_id, query_text) VALUES (?, ?)")->execute([$users[0], 'red bicycle']);
[$status, $items] = request('search-history.php', $sessions[0]); if ($status !== 200 || $items !== ['red bicycle']) throw new RuntimeException('Search history missing');
[$status, $items] = request('search-history.php', $sessions[1]); if ($status !== 200 || $items !== []) throw new RuntimeException('Search history leaked');
[$status] = request('search-history.php', $sessions[0], ['csrf' => $token]); if ($status !== 405) throw new RuntimeException('History endpoint accepted POST');
[$status, $usage] = request('usage.php', $sessions[0]); if ($status !== 200 || (int)$usage['upload_count'] !== 1 || (int)$usage['unknown_count'] !== 1 || (int)$usage['allowance_bytes'] !== 1000000000) throw new RuntimeException('Incomplete usage incorrect');
[$status, $other] = request('usage.php', $sessions[1]); if ((int)$other['upload_count'] !== 0) throw new RuntimeException('Usage leaked');
$db->prepare("UPDATE assets SET size_bytes = 100, storage_accounting_state = 'stored' WHERE id = ?")->execute([$id]);
[$status, $usage] = request('usage.php', $sessions[0]); if ((int)$usage['stored_bytes'] !== 100 || (int)$usage['unknown_count'] !== 0 || $usage['statuses'][0]['status'] !== 'PENDING' || $usage['types'][0]['mime_type'] !== 'image/jpeg') throw new RuntimeException('Usage breakdown incorrect');
[$status] = request('search.php', $sessions[0], ['csrf' => $token, 'mode' => 'text', 'q' => 'red bicycle']); if ($status !== 503) throw new RuntimeException('Mock mode search should be unavailable');
echo "Passed search history ownership, usage accounting and mock search checks.\n";
