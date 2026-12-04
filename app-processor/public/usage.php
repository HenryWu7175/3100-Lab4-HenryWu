<?php
declare(strict_types=1);
require dirname(__DIR__) . '/shared/Auth.php';
header('Content-Type: application/json'); header('Cache-Control: no-store');
try {
    $db = connect_database(); start_auth_session($db); $userId = require_user(true); session_write_close();
    $q = $db->prepare("SELECT u.tier, count(a.id) AS upload_count, COALESCE(sum(a.size_bytes) FILTER (WHERE a.storage_accounting_state = 'stored'), 0) AS stored_bytes, COALESCE(sum(a.size_bytes) FILTER (WHERE a.storage_accounting_state = 'reserved'), 0) AS reserved_bytes, count(a.id) FILTER (WHERE a.storage_accounting_state = 'unknown') AS unknown_count FROM users u LEFT JOIN assets a ON a.user_id = u.id WHERE u.id = ? GROUP BY u.id");
    $q->execute([$userId]); $usage = $q->fetch(); if (!$usage) { http_response_code(404); exit('{}'); }
    $limits = ['tier_1' => 1000000000, 'tier_2' => 5000000000, 'tier_3' => 10000000000]; $usage['allowance_bytes'] = $limits[$usage['tier']];
    $q = $db->prepare('SELECT status, count(*) AS count FROM assets WHERE user_id = ? GROUP BY status ORDER BY status'); $q->execute([$userId]); $usage['statuses'] = $q->fetchAll();
    $q = $db->prepare('SELECT mime_type, count(*) AS count FROM assets WHERE user_id = ? GROUP BY mime_type ORDER BY mime_type'); $q->execute([$userId]); $usage['types'] = $q->fetchAll();
    echo json_encode($usage, JSON_THROW_ON_ERROR);
} catch (Throwable $e) { error_log($e->getMessage()); http_response_code(500); echo '{"error":"Usage is unavailable."}'; }
