<?php
declare(strict_types=1);
require dirname(__DIR__) . '/shared/Auth.php';
header('Content-Type: application/json'); header('Cache-Control: no-store');
$db = connect_database(); start_auth_session($db); $userId = require_user(true);
try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $view = $_GET['view'] ?? 'received'; session_write_close();
        if ($view === 'received') {
            $q = $db->prepare('SELECT a.id, a.filename, a.display_name, a.mime_type, a.status, a.extracted_metadata, a.created_at, u.email AS owner_email FROM asset_shares s JOIN assets a ON a.id = s.asset_id AND a.user_id = s.owner_id JOIN users u ON u.id = s.owner_id WHERE s.recipient_id = ? ORDER BY s.created_at DESC, s.id DESC');
            $q->execute([$userId]); $items = $q->fetchAll();
            foreach ($items as &$item) { $item['extracted_metadata'] = json_decode($item['extracted_metadata'] ?? 'null', true, flags: JSON_THROW_ON_ERROR); }
            echo json_encode($items, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE); exit;
        }
        if ($view === 'outgoing') {
            $asset = $_GET['asset_id'] ?? '';
            if (!is_string($asset) || !preg_match('/\A[0-9a-f-]{36}\z/i', $asset)) throw new InvalidArgumentException('Invalid asset.');
            $q = $db->prepare('SELECT s.id, u.email FROM asset_shares s JOIN users u ON u.id = s.recipient_id WHERE s.owner_id = ? AND s.asset_id = ? ORDER BY u.email'); $q->execute([$userId, $asset]);
            echo json_encode($q->fetchAll(), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE); exit;
        }
        throw new InvalidArgumentException('Invalid view.');
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: GET, POST'); http_response_code(405); exit; }
    require_csrf(); session_write_close();
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $asset = $_POST['asset_id'] ?? ''; $email = $_POST['email'] ?? '';
        if (!is_string($asset) || !preg_match('/\A[0-9a-f-]{36}\z/i', $asset) || !is_string($email) || !filter_var(trim($email), FILTER_VALIDATE_EMAIL) || strlen($email) > 255) throw new InvalidArgumentException('Enter a valid recipient email.');
        $db->beginTransaction();
        $q = $db->prepare('SELECT tier FROM users WHERE id = ? FOR UPDATE'); $q->execute([$userId]); $tier = $q->fetchColumn();
        if (!in_array($tier, ['tier_2', 'tier_3'], true)) { $db->rollBack(); http_response_code(403); echo '{"error":"Sharing requires Tier 2 or Tier 3."}'; exit; }
        $q = $db->prepare('SELECT id FROM assets WHERE id = ? AND user_id = ?'); $q->execute([$asset, $userId]);
        if (!$q->fetchColumn()) { $db->rollBack(); http_response_code(404); echo '{"error":"Asset not found."}'; exit; }
        $q = $db->prepare('SELECT id FROM users WHERE lower(email) = lower(?) AND email_verified_at IS NOT NULL'); $q->execute([trim($email)]); $recipient = $q->fetchColumn();
        if (!$recipient || $recipient === $userId) { $db->rollBack(); http_response_code(400); echo '{"error":"Choose another verified registered user."}'; exit; }
        $q = $db->prepare('INSERT INTO asset_shares (asset_id, owner_id, recipient_id) VALUES (?, ?, ?) ON CONFLICT (asset_id, recipient_id) DO NOTHING'); $q->execute([$asset, $userId, $recipient]);
        $db->commit();
    } elseif ($action === 'revoke') {
        $id = $_POST['id'] ?? '';
        if (!is_string($id) || !preg_match('/\A[0-9a-f-]{36}\z/i', $id)) throw new InvalidArgumentException('Invalid share.');
        $q = $db->prepare('DELETE FROM asset_shares WHERE id = ? AND owner_id = ?'); $q->execute([$id, $userId]);
        if (!$q->rowCount()) { http_response_code(404); echo '{"error":"Share not found."}'; exit; }
    } else throw new InvalidArgumentException('Invalid action.');
    echo '{"ok":true}';
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack(); error_log($e->getMessage());
    http_response_code($e instanceof InvalidArgumentException ? 400 : 500); echo json_encode(['error' => $e instanceof InvalidArgumentException ? $e->getMessage() : 'Sharing is unavailable.']);
}
