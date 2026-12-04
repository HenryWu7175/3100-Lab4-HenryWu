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
if (!str_contains($http_response_header[0], '200') || !str_contains($accountHtml, $firstEmail) || str_contains($accountHtml, $secondEmail) || !str_contains($accountHtml, 'Tier 1') || !str_contains($accountHtml, 'current_password')) throw new RuntimeException('Account page or isolation failed');
$ctx = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0]]);
file_get_contents('http://127.0.0.1:18081/account.php', false, $ctx);
if (!str_contains($http_response_header[0], '302')) throw new RuntimeException('Unauthenticated account access allowed');
$headers = ['http' => ['ignore_errors' => true, 'header' => 'Cookie: smart_assets_session=' . $sessions[0] . "\r\n"]];
$html = file_get_contents('http://127.0.0.1:18081/plans.php', false, stream_context_create($headers));
if (!str_contains($html, '$5 / month') || !str_contains($html, '$10 / month') || !str_contains($html, 'Current plan')) throw new RuntimeException('Plan prices or current tier missing');
$dashboard = file_get_contents('http://127.0.0.1:18081/index.php', false, stream_context_create($headers));
if (!preg_match('~<aside\b[^>]*>(.*?)</aside>~s', $dashboard, $promotion) || !str_contains($promotion[1], 'View plans') || str_contains($promotion[1], 'henrywu.carrd.co')) throw new RuntimeException('Tier 1 promotion incorrect');
[$status] = request('checkout.php', $sessions[0], ['csrf' => 'bad', 'plan' => 'tier_3']); if ($status !== 403) throw new RuntimeException('Invalid CSRF accepted');
[$status] = request('checkout.php', $sessions[0], ['csrf' => $token, 'plan' => 'tier_3']); if ($status !== 200) throw new RuntimeException('Upgrade failed');
$q = $db->prepare('SELECT tier FROM users WHERE id = ?'); $q->execute([$users[0]]); if ($q->fetchColumn() !== 'tier_3') throw new RuntimeException('Tier not updated');
$q = $db->prepare("SELECT count(*) FROM tier_change_history WHERE user_id = ? AND old_tier = 'tier_1' AND new_tier = 'tier_3'"); $q->execute([$users[0]]); if ((int)$q->fetchColumn() !== 1) throw new RuntimeException('Tier history missing');
$dashboard = file_get_contents('http://127.0.0.1:18081/index.php', false, stream_context_create($headers));
if (!preg_match('~<aside\b[^>]*>(.*?)</aside>~s', $dashboard, $promotion) || !str_contains($promotion[1], 'henrywu.carrd.co') || !str_contains($promotion[1], 'linkedin.com/in/henry-wu-1227n717/') || str_contains($promotion[1], 'View plans')) throw new RuntimeException('Tier 3 promotion incorrect');
$db->prepare('INSERT INTO asset_shares (asset_id, owner_id, recipient_id) VALUES (?, ?, ?)')->execute([$id, $users[0], $users[1]]);
$plansHtml = file_get_contents('http://127.0.0.1:18081/plans.php', false, stream_context_create($headers));
if (!str_contains($plansHtml, 'checkout.php?plan=tier_1') || !str_contains($plansHtml, 'checkout.php?plan=tier_2')) throw new RuntimeException('Lower tier options missing');
[$status] = request('checkout.php', $sessions[0], ['csrf' => $token, 'plan' => 'tier_2']); $q = $db->prepare('SELECT tier FROM users WHERE id = ?'); $q->execute([$users[0]]); if ($status !== 200 || $q->fetchColumn() !== 'tier_2') throw new RuntimeException('Tier 2 downgrade failed');
if ((int)$db->query('SELECT count(*) FROM asset_shares')->fetchColumn() !== 1) throw new RuntimeException('Tier 2 downgrade removed share');
[$status] = request('checkout.php', $sessions[0], ['csrf' => $token, 'plan' => 'tier_1']); $q->execute([$users[0]]); if ($status !== 200 || $q->fetchColumn() !== 'tier_1') throw new RuntimeException('Tier 1 downgrade failed');
if ((int)$db->query('SELECT count(*) FROM asset_shares')->fetchColumn() !== 0) throw new RuntimeException('Tier 1 downgrade retained shares');
$db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash('old-password-123', PASSWORD_DEFAULT), $users[0]]);
[$status] = request('account.php', $sessions[0], ['csrf' => 'bad', 'current_password' => 'old-password-123', 'new_password' => 'new-password-123', 'confirm_password' => 'new-password-123']); if ($status !== 403) throw new RuntimeException('Password CSRF accepted');
[$status] = request('account.php', $sessions[0], ['csrf' => $token, 'current_password' => 'wrong', 'new_password' => 'new-password-123', 'confirm_password' => 'new-password-123']);
$pw = $db->prepare('SELECT password_hash FROM users WHERE id = ?'); $pw->execute([$users[0]]); if ($status !== 200 || !password_verify('old-password-123', $pw->fetchColumn())) throw new RuntimeException('Wrong password changed credentials');
$body = http_build_query(['csrf' => $token, 'current_password' => 'old-password-123', 'new_password' => 'new-password-123', 'confirm_password' => 'new-password-123']);
$context = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'header' => 'Cookie: smart_assets_session=' . $sessions[0] . "\r\nContent-Type: application/x-www-form-urlencoded\r\n", 'content' => $body]]);
$result = file_get_contents('http://127.0.0.1:18081/account.php', false, $context);
$newSession = ''; foreach ($http_response_header as $header) { if (preg_match('/^Set-Cookie: smart_assets_session=([^;]+)/i', $header, $match)) $newSession = $match[1]; }
$pw->execute([$users[0]]); if (!str_contains($result, 'Your password has been changed.') || !password_verify('new-password-123', $pw->fetchColumn()) || $newSession === '') throw new RuntimeException('Password change failed');
$context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'header' => 'Cookie: smart_assets_session=' . $newSession . "\r\n"]]);
file_get_contents('http://127.0.0.1:18081/account.php', false, $context);
if (!str_contains($http_response_header[0], '200')) throw new RuntimeException('Password change did not preserve sign-in');
echo "Passed plan upgrades, downgrades, share revocation and password security checks.\n";
