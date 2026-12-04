<?php
declare(strict_types=1);
require dirname(__DIR__) . '/shared/Auth.php';
header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { header('Allow: GET'); http_response_code(405); exit; }
$format = $_GET['format'] ?? '';
if (!in_array($format, ['csv', 'json'], true)) { http_response_code(400); exit('Choose CSV or JSON.'); }
try {
    $db = connect_database(); start_auth_session($db); $userId = require_user(); session_write_close();
    $db->beginTransaction();
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
    $tier = $db->prepare('SELECT tier FROM users WHERE id = ?'); $tier->execute([$userId]);
    if ($tier->fetchColumn() !== 'tier_3') { $db->rollBack(); http_response_code(403); exit('Reports require Tier 3.'); }
    $q = $db->prepare(<<<'SQL'
        SELECT a.id, a.filename, a.display_name, a.mime_type, a.status, a.created_at,
               a.extracted_metadata, CASE WHEN a.user_id = :owned THEN 'owned' ELSE 'shared' END AS access,
               CASE WHEN a.user_id = :tag_owner THEN COALESCE((SELECT json_agg(t.name ORDER BY t.name) FROM asset_personal_tags ap JOIN personal_tags t ON t.id = ap.tag_id AND t.user_id = ap.user_id WHERE ap.asset_id = a.id AND ap.user_id = a.user_id), '[]'::json) ELSE '[]'::json END AS personal_tags
        FROM assets a WHERE a.user_id = :owner OR EXISTS (
            SELECT 1 FROM asset_shares s WHERE s.asset_id = a.id AND s.owner_id = a.user_id AND s.recipient_id = :recipient
        ) ORDER BY a.created_at DESC, a.id DESC
        SQL);
    $q->execute(['owned' => $userId, 'tag_owner' => $userId, 'owner' => $userId, 'recipient' => $userId]);
    $records = [];
    foreach ($q as $row) {
        $metadata = json_decode($row['extracted_metadata'] ?? 'null', true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($metadata)) $metadata = [];
        $records[] = [
            'id' => $row['id'], 'access' => $row['access'], 'filename' => $row['filename'], 'display_name' => $row['display_name'],
            'mime_type' => $row['mime_type'], 'status' => $row['status'], 'created_at' => $row['created_at'],
            'type' => is_string($metadata['type'] ?? null) ? $metadata['type'] : null,
            'summary' => is_string($metadata['summary'] ?? null) ? $metadata['summary'] : null,
            'transcript' => is_string($metadata['transcript'] ?? null) ? $metadata['transcript'] : null,
            'ai_tags' => is_array($metadata['tags'] ?? null) ? array_values(array_filter($metadata['tags'], 'is_string')) : [],
            'personal_tags' => json_decode($row['personal_tags'], true, flags: JSON_THROW_ON_ERROR),
        ];
    }
    $db->commit();
    header('Content-Disposition: attachment; filename="smart-storeage-report.' . $format . '"');
    if ($format === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($records, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT); exit;
    }
    header('Content-Type: text/csv; charset=utf-8');
    $out = fopen('php://output', 'wb');
    $fields = ['id', 'access', 'filename', 'display_name', 'mime_type', 'status', 'created_at', 'type', 'summary', 'transcript', 'ai_tags', 'personal_tags'];
    fputcsv($out, $fields, ',', '"', '', "\r\n");
    foreach ($records as $record) {
        $values = [];
        foreach ($fields as $field) {
            $value = $record[$field]; if (is_array($value)) $value = json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            $value = (string) ($value ?? '');
            if (preg_match('/^[\s\x00-\x1f]*[=+@-]/u', $value) || preg_match('/^[\t\r\n]/', $value)) $value = "'" . $value;
            $values[] = $value;
        }
        fputcsv($out, $values, ',', '"', '', "\r\n");
    }
    fclose($out);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log($e->getMessage()); http_response_code(500); exit('Report is unavailable.');
}
