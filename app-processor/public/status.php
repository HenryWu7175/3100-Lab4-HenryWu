<?php
declare(strict_types=1);
require dirname(__DIR__) . '/shared/Auth.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
try {
    $db = connect_database(); start_auth_session($db); $userId = require_user(true); session_write_close();
    $where = ['a.user_id = :owner']; $params = ['owner' => $userId];
    $type = $_GET['type'] ?? ''; $status = $_GET['status'] ?? ''; $favorite = $_GET['favorite'] ?? '';
    if ($type !== '' && in_array($type, ['image/jpeg', 'image/png', 'application/pdf', 'audio/mpeg', 'audio/wav'], true)) { $where[] = 'a.mime_type = :type'; $params['type'] = $type; }
    if ($status !== '' && in_array($status, ['PENDING', 'PROCESSING', 'COMPLETED', 'FAILED'], true)) { $where[] = 'a.status = :status'; $params['status'] = $status; }
    if ($favorite === '1') { $where[] = 'a.favorite = true'; }
    foreach (['collection' => ['asset_collections', 'collection_id'], 'tag' => ['asset_personal_tags', 'tag_id']] as $key => [$table, $column]) {
        $value = $_GET[$key] ?? '';
        if (is_string($value) && preg_match('/\A[0-9a-f-]{36}\z/i', $value)) { $where[] = "EXISTS (SELECT 1 FROM $table f WHERE f.asset_id = a.id AND f.user_id = a.user_id AND f.$column = :$key)"; $params[$key] = $value; }
    }
    foreach (['from' => '>=', 'to' => '<'] as $key => $op) {
        $date = $_GET[$key] ?? '';
        if (is_string($date) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date) && ($d = DateTimeImmutable::createFromFormat('!Y-m-d', $date)) && $d->format('Y-m-d') === $date) {
            $where[] = "a.created_at $op CAST(:$key AS date)" . ($key === 'to' ? " + interval '1 day'" : ''); $params[$key] = $date;
        }
    }
    $sql = "SELECT a.id, a.filename, a.display_name, a.notes, a.favorite, a.mime_type, a.created_at, a.status, a.extracted_metadata, a.error_message, COALESCE((SELECT json_agg(c.name ORDER BY c.name) FROM asset_collections ac JOIN collections c ON c.id = ac.collection_id AND c.user_id = ac.user_id WHERE ac.asset_id = a.id AND ac.user_id = a.user_id), '[]'::json) AS collections, COALESCE((SELECT json_agg(t.name ORDER BY t.name) FROM asset_personal_tags at JOIN personal_tags t ON t.id = at.tag_id AND t.user_id = at.user_id WHERE at.asset_id = a.id AND at.user_id = a.user_id), '[]'::json) AS tags FROM assets a WHERE " . implode(' AND ', $where) . ' ORDER BY a.created_at DESC, a.id DESC';
    $query = $db->prepare($sql); $query->execute($params); $assets = $query->fetchAll();
    foreach ($assets as &$asset) { foreach (['extracted_metadata', 'collections', 'tags'] as $field) { $asset[$field] = json_decode($asset[$field] ?? 'null', true, flags: JSON_THROW_ON_ERROR); } $asset['favorite'] = (bool)$asset['favorite']; }
    echo json_encode($assets, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) { error_log($e->getMessage()); http_response_code(500); echo '{"error":"Asset status is unavailable."}'; }
