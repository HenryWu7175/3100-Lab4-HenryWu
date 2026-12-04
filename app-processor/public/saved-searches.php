<?php
declare(strict_types=1);
require dirname(__DIR__) . '/shared/Auth.php';
header('Content-Type: application/json'); header('Cache-Control: no-store');
$db = connect_database(); start_auth_session($db); $userId = require_user(true);
try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        session_write_close();
        $q = $db->prepare('SELECT id, name, query_text FROM saved_searches WHERE user_id = ? ORDER BY created_at DESC, id DESC'); $q->execute([$userId]); echo json_encode($q->fetchAll(), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE); exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Allow: GET, POST'); exit; }
    require_csrf(); session_write_close();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $name = $_POST['name'] ?? ''; $text = $_POST['query_text'] ?? '';
        if (!is_string($name) || !is_string($text) || !mb_check_encoding($name, 'UTF-8') || !mb_check_encoding($text, 'UTF-8')) throw new InvalidArgumentException('Enter a valid name and query.');
        $name = trim($name); $text = trim($text);
        if ($name === '' || mb_strlen($name) > 100 || $text === '' || mb_strlen($text) > 1000) throw new InvalidArgumentException('Enter a name up to 100 characters and a query up to 1,000 characters.');
        $q = $db->prepare('INSERT INTO saved_searches (user_id, name, query_text) VALUES (?, ?, ?) ON CONFLICT (user_id, name) DO UPDATE SET query_text = EXCLUDED.query_text RETURNING id'); $q->execute([$userId, $name, $text]);
    } elseif ($action === 'delete') {
        $id = $_POST['id'] ?? '';
        if (!is_string($id) || !preg_match('/\A[0-9a-f-]{36}\z/i', $id)) throw new InvalidArgumentException('Invalid search.');
        $q = $db->prepare('DELETE FROM saved_searches WHERE id = ? AND user_id = ?'); $q->execute([$id, $userId]);
        if ($q->rowCount() !== 1) { http_response_code(404); echo '{"error":"Search not found."}'; exit; }
    } else throw new InvalidArgumentException('Invalid action.');
    echo '{"ok":true}';
} catch (Throwable $e) { error_log($e->getMessage()); http_response_code($e instanceof InvalidArgumentException ? 400 : 500); echo json_encode(['error' => $e instanceof InvalidArgumentException ? $e->getMessage() : 'Saved searches are unavailable.']); }
