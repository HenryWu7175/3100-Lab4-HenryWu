<?php
declare(strict_types=1);

// Run only after stopping all upload requests and workers for this database.
require __DIR__ . '/shared/Database.php';
if (($argv[1] ?? '') !== '--confirm-uploads-stopped') {
    fwrite(STDERR, "Stop uploads and workers first, then pass --confirm-uploads-stopped.\n");
    exit(1);
}
$db = connect_database();
$rows = $db->query("SELECT id, user_id, storage_uri FROM assets WHERE storage_accounting_state IN ('unknown', 'reserved') ORDER BY created_at")->fetchAll();
$errors = 0;
foreach ($rows as $row) {
    try {
        $uri = $row['storage_uri'];
        if (str_starts_with($uri, '/var/www/html/storage/uploads/')) {
            if (dirname($uri) !== '/var/www/html/storage/uploads') { throw new RuntimeException('Invalid local path'); }
            if (!is_dir(dirname($uri)) || !is_readable(dirname($uri))) { throw new RuntimeException('Upload directory is unavailable'); }
            $size = is_file($uri) ? filesize($uri) : null;
            if ($size === false) { throw new RuntimeException('Cannot read local size'); }
        } elseif (preg_match('~^gs://([^/]+)/(.+)$~', $uri, $match)) {
            if ($match[1] !== getenv('GCS_BUCKET_NAME')) { throw new RuntimeException('Unexpected bucket'); }
            require_once __DIR__ . '/vendor/autoload.php';
            $object = (new Google\Cloud\Storage\StorageClient())->bucket($match[1])->object($match[2]);
            $size = $object->exists() ? (int) $object->info()['size'] : null;
        } else {
            throw new RuntimeException('Unrecognized storage URI');
        }
        $db->beginTransaction();
        $lock = $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
        $lock->execute([$row['user_id']]);
        $update = $db->prepare("UPDATE assets SET size_bytes = ?, storage_accounting_state = ?, status = CASE WHEN ? = 'absent' THEN 'FAILED' WHEN storage_accounting_state = 'reserved' AND status = 'FAILED' AND error_message = 'The cloud upload could not be confirmed.' THEN 'PENDING' ELSE status END, error_message = CASE WHEN ? = 'absent' THEN 'Storage object not found during reconciliation.' WHEN storage_accounting_state = 'reserved' AND status = 'FAILED' AND error_message = 'The cloud upload could not be confirmed.' THEN NULL ELSE error_message END WHERE id = ? AND storage_accounting_state IN ('unknown', 'reserved')");
        $state = $size === null ? 'absent' : 'stored';
        $update->execute([$size, $state, $state, $state, $row['id']]);
        $db->commit();
        echo $row['id'] . ': ' . $state . PHP_EOL;
    } catch (Throwable $error) {
        if ($db->inTransaction()) { $db->rollBack(); }
        fwrite(STDERR, $row['id'] . ': ' . $error->getMessage() . PHP_EOL);
        $errors++;
    }
}
exit($errors ? 1 : 0);
