<?php
declare(strict_types=1);

final class QuotaException extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus) { parent::__construct($message); }
}

function reserve_asset(PDO $db, string $id, string $filename, string $mime, string $uri, string $userId, int $size): void
{
    if ($size <= 0) { throw new InvalidArgumentException('Size must be positive.'); }
    $db->beginTransaction();
    try {
        $owner = $db->prepare('SELECT tier FROM users WHERE id = ? FOR UPDATE');
        $owner->execute([$userId]);
        $tier = $owner->fetchColumn();
        if ($tier === false) { throw new RuntimeException('Account no longer exists.'); }
        $usage = $db->prepare("SELECT COALESCE(sum(size_bytes) FILTER (WHERE storage_accounting_state IN ('reserved', 'stored')), 0) AS used, count(*) FILTER (WHERE storage_accounting_state = 'unknown') AS unknown FROM assets WHERE user_id = ?");
        $usage->execute([$userId]);
        $accounting = $usage->fetch();
        $limits = ['tier_1' => 1000000000, 'tier_2' => 5000000000, 'tier_3' => 10000000000];
        if ((int) $accounting['unknown'] > 0) { throw new QuotaException('Storage usage must be reconciled before uploading.', 409); }
        if ((int) $accounting['used'] + $size > $limits[$tier]) { throw new QuotaException('This upload exceeds your storage allowance.', 413); }
        $insert = $db->prepare("INSERT INTO assets (id, filename, mime_type, storage_uri, user_id, size_bytes, storage_accounting_state, status, error_message) VALUES (?, ?, ?, ?, ?, ?, 'reserved', 'FAILED', ?)");
        $insert->execute([$id, $filename, $mime, $uri, $userId, $size, StorageAdapter::CLOUD_UPLOAD_FAILED]);
        $db->commit();
    } catch (Throwable $exception) {
        if ($db->inTransaction()) { $db->rollBack(); }
        throw $exception;
    }
}
