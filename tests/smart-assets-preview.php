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
$directory = '/var/www/html/storage/uploads/';
$imageId = $db->query('SELECT gen_random_uuid()')->fetchColumn();
$imageFile = $directory . $imageId . '_test.png';
$image = imagecreatetruecolor(400, 300); imagefill($image, 0, 0, imagecolorallocate($image, 100, 150, 200)); imagepng($image, $imageFile); imagedestroy($image);
$pdfId = $db->query('SELECT gen_random_uuid()')->fetchColumn(); $pdfFile = $directory . $pdfId . '_test.pdf';
$objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Contents 4 0 R >>', "<< /Length 0 >>\nstream\n\nendstream"];
$pdf = "%PDF-1.4\n"; $offsets = [0]; foreach ($objects as $i => $object) { $offsets[] = strlen($pdf); $pdf .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n"; }
$xref = strlen($pdf); $pdf .= "xref\n0 5\n0000000000 65535 f \n"; foreach (array_slice($offsets, 1) as $offset) $pdf .= sprintf("%010d 00000 n \n", $offset); $pdf .= "trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n"; file_put_contents($pdfFile, $pdf);
register_shutdown_function(function () use ($imageFile, $pdfFile): void { @unlink($imageFile); @unlink($pdfFile); });
$insert = $db->prepare("INSERT INTO assets (id, user_id, filename, mime_type, storage_uri, size_bytes, storage_accounting_state) VALUES (?, ?, ?, ?, ?, ?, 'stored')");
$insert->execute([$imageId, $users[0], 'test.png', 'image/png', $imageFile, filesize($imageFile)]); $insert->execute([$pdfId, $users[0], 'test.pdf', 'application/pdf', $pdfFile, filesize($pdfFile)]);
function previewRequest(string $id, string $sid): array {
    $headers = $sid === '' ? '' : 'Cookie: smart_assets_session=' . $sid . "\r\n";
    $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'header' => $headers]]);
    $body = file_get_contents('http://127.0.0.1:18081/preview.php?id=' . urlencode($id), false, $ctx);
    preg_match('/ (\d{3}) /', $http_response_header[0], $match); return [(int)$match[1], $body, $http_response_header];
}
[$status, $body, $responseHeaders] = previewRequest($imageId, $sessions[0]);
$size = @getimagesizefromstring($body); if ($status !== 200 || !$size || max($size[0], $size[1]) > 200 || $size['mime'] !== 'image/jpeg') throw new RuntimeException('Image thumbnail failed');
if (!str_contains(strtolower(implode(' ', $responseHeaders)), 'no-store')) throw new RuntimeException('Preview cache is not private');
[$status, $body] = previewRequest($pdfId, $sessions[0]); $size = @getimagesizefromstring($body); if ($status !== 200 || !$size || max($size[0], $size[1]) > 200 || $size['mime'] !== 'image/png') throw new RuntimeException('PDF thumbnail failed');
[$status] = previewRequest($imageId, $sessions[1]); if ($status !== 404) throw new RuntimeException('Another user could view the original preview');
$db->prepare('INSERT INTO asset_shares (asset_id, owner_id, recipient_id) VALUES (?, ?, ?)')->execute([$imageId, $users[0], $users[1]]);
[$status] = previewRequest($imageId, $sessions[1]); if ($status !== 404) throw new RuntimeException('A share exposed original preview');
[$status] = previewRequest($imageId, ''); if ($status !== 401) throw new RuntimeException('Unauthenticated preview was allowed');
echo "Passed bounded image and PDF previews and owner-only access checks.\n";
