<?php
declare(strict_types=1);
require dirname(__DIR__) . '/shared/Auth.php';
header('Content-Type: application/json'); header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { header('Allow: GET'); http_response_code(405); exit; }
try {
    $db = connect_database(); start_auth_session($db); $userId = require_user(true); session_write_close();
    $q = $db->prepare('SELECT query_text FROM search_history WHERE user_id = ? ORDER BY searched_at DESC, query_text LIMIT 50');
    $q->execute([$userId]); echo json_encode($q->fetchAll(PDO::FETCH_COLUMN), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) { error_log($e->getMessage()); http_response_code(500); echo '{"error":"Search history is unavailable."}'; }
