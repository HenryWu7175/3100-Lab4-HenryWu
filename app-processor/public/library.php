<?php
declare(strict_types=1);
require dirname(__DIR__) . '/shared/Auth.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
$db = connect_database();
start_auth_session($db);
$userId = require_user(true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
require_csrf();
session_write_close();
try {
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = $_POST['id'] ?? '';
        $name = trim((string) ($_POST['display_name'] ?? ''));
        $notes = (string) ($_POST['notes'] ?? '');
        if (!is_string($id) || !preg_match('/\A[0-9a-f-]{36}\z/i', $id) || mb_strlen($name) > 255 || mb_strlen($notes) > 10000) { throw new InvalidArgumentException('Invalid asset details.'); }
        $groups = [];
        foreach (['collections', 'tags'] as $field) {
            $raw = (string) ($_POST[$field] ?? '');
            $values = array_values(array_unique(array_filter(array_map('trim', explode(',', $raw)), fn($v) => $v !== '')));
            if (count($values) > 30) { throw new InvalidArgumentException('Use at most 30 ' . $field . '.'); }
            foreach ($values as $value) { if (mb_strlen($value) > 100) { throw new InvalidArgumentException('Collection and tag names must be at most 100 characters.'); } }
            $groups[$field] = $values;
        }
        $db->beginTransaction();
        $update = $db->prepare('UPDATE assets SET display_name = ?, notes = ?, favorite = ? WHERE id = ? AND user_id = ?');
        $update->execute([$name === '' ? null : $name, $notes, isset($_POST['favorite']) ? 'true' : 'false', $id, $userId]);
        if ($update->rowCount() !== 1) { $db->rollBack(); http_response_code(404); echo json_encode(['error' => 'Asset not found.']); exit; }
        foreach (['collections' => ['collections', 'asset_collections', 'collection_id'], 'tags' => ['personal_tags', 'asset_personal_tags', 'tag_id']] as $key => [$table, $join, $column]) {
            $db->prepare("DELETE FROM $join WHERE asset_id = ? AND user_id = ?")->execute([$id, $userId]);
            $add = $db->prepare("INSERT INTO $table (user_id, name) VALUES (?, ?) ON CONFLICT (user_id, name) DO UPDATE SET name = EXCLUDED.name RETURNING id");
            $link = $db->prepare("INSERT INTO $join (asset_id, $column, user_id) VALUES (?, ?, ?)");
            foreach ($groups[$key] as $value) { $add->execute([$userId, $value]); $link->execute([$id, $add->fetchColumn(), $userId]); }
        }
        $db->commit();
    } elseif ($action === 'delete_group') {
        $type = $_POST['type'] ?? '';
        $table = ['collection' => 'collections', 'tag' => 'personal_tags'][$type] ?? null;
        $id = $_POST['id'] ?? '';
        if (!$table || !is_string($id) || !preg_match('/\A[0-9a-f-]{36}\z/i', $id)) { throw new InvalidArgumentException('Invalid selection.'); }
        $stmt = $db->prepare("DELETE FROM $table WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        if ($stmt->rowCount() !== 1) { http_response_code(404); echo json_encode(['error' => 'Item not found.']); exit; }
    } else { throw new InvalidArgumentException('Invalid action.'); }
    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    error_log($e->getMessage());
    http_response_code($e instanceof InvalidArgumentException ? 400 : 500);
    echo json_encode(['error' => $e instanceof InvalidArgumentException ? $e->getMessage() : 'Could not update the library.']);
}
