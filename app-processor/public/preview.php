<?php
declare(strict_types=1);

require dirname(__DIR__) . '/shared/Auth.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { header('Allow: GET'); http_response_code(405); exit; }
$db = connect_database(); start_auth_session($db); $userId = require_user(true); session_write_close();
$id = $_GET['id'] ?? '';
if (!is_string($id) || !preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $id)) { http_response_code(404); exit; }
$q = $db->prepare("SELECT mime_type, storage_uri FROM assets WHERE id = ? AND user_id = ? AND storage_accounting_state = 'stored'");
$q->execute([$id, $userId]); $asset = $q->fetch();
if (!$asset || !in_array($asset['mime_type'], ['image/jpeg', 'image/png', 'application/pdf'], true)) { http_response_code(404); exit; }
$temp = null; $output = null;
try {
    $uri = $asset['storage_uri']; $limit = 10 * 1024 * 1024;
    if (str_starts_with($uri, 'gs://')) {
        $bucket = getenv('GCS_BUCKET_NAME') ?: throw new RuntimeException('Storage bucket is not configured.');
        $prefix = 'gs://' . $bucket . '/';
        if (!str_starts_with($uri, $prefix) || !str_starts_with(substr($uri, strlen($prefix)), $id . '_')) throw new RuntimeException('Invalid object path.');
        require_once dirname(__DIR__) . '/vendor/autoload.php';
        $object = (new Google\Cloud\Storage\StorageClient())->bucket($bucket)->object(substr($uri, strlen($prefix)));
        $info = $object->info();
        if ((int) ($info['size'] ?? 0) < 1 || (int) $info['size'] > $limit) throw new RuntimeException('Invalid stored object size.');
        $temp = tempnam(sys_get_temp_dir(), 'asset-preview-'); if ($temp === false) throw new RuntimeException('Cannot create temporary file.');
        $object->downloadToFile($temp, ['generation' => $info['generation']]); $source = $temp;
    } else {
        $directory = '/var/www/html/storage/uploads'; $source = realpath($uri);
        if ($source === false || dirname($source) !== $directory || !str_starts_with(basename($source), $id . '_') || !is_file($source)) throw new RuntimeException('Invalid local file.');
        $size = filesize($source); if ($size === false || $size < 1 || $size > $limit) throw new RuntimeException('Invalid stored file size.');
    }
    $actualMime = (new finfo(FILEINFO_MIME_TYPE))->file($source);
    if ($actualMime !== $asset['mime_type']) throw new RuntimeException('Stored file type mismatch.');
    if ($asset['mime_type'] === 'application/pdf') {
        $output = tempnam(sys_get_temp_dir(), 'asset-pdf-'); if ($output === false) throw new RuntimeException('Cannot create temporary file.');
        // Render only the first page at a bounded size; stop unusually expensive PDFs.
        $command = ['timeout', '-k', '1s', '12s', 'pdftoppm', '-f', '1', '-l', '1', '-scale-to', '200', '-singlefile', '-png', $source, $output];
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($process) || proc_close($process) !== 0 || !is_file($output . '.png')) throw new RuntimeException('PDF preview could not be generated.');
        $image = file_get_contents($output . '.png');
        if ($image === false || strlen($image) > 1048576) throw new RuntimeException('PDF preview is unavailable.');
        header('Content-Type: image/png'); echo $image;
    } else {
        $info = getimagesize($source);
        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 20000000) throw new RuntimeException('Image dimensions exceed preview limits.');
        $image = $asset['mime_type'] === 'image/jpeg' ? imagecreatefromjpeg($source) : imagecreatefrompng($source);
        if ($image === false) throw new RuntimeException('Image preview could not be generated.');
        $scale = min(1, 200 / max($info[0], $info[1])); $width = max(1, (int) round($info[0] * $scale)); $height = max(1, (int) round($info[1] * $scale));
        $thumb = imagecreatetruecolor($width, $height); $background = imagecolorallocate($thumb, 255, 255, 255); imagefill($thumb, 0, 0, $background);
        imagecopyresampled($thumb, $image, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
        header('Content-Type: image/jpeg'); imagejpeg($thumb, null, 75); imagedestroy($image); imagedestroy($thumb);
    }
} catch (Throwable $e) { error_log('Preview: ' . $e->getMessage()); http_response_code(404); }
finally { if (is_string($temp)) @unlink($temp); if (is_string($output)) { @unlink($output); @unlink($output . '.png'); } }
