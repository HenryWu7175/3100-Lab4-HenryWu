<?php
require dirname(__DIR__) . '/shared/Auth.php';
$db = connect_database();
start_auth_session($db);
$userId = require_user();
$groupQuery = $db->prepare('SELECT id, name FROM collections WHERE user_id = ? ORDER BY name'); $groupQuery->execute([$userId]); $collections = $groupQuery->fetchAll();
$groupQuery = $db->prepare('SELECT id, name FROM personal_tags WHERE user_id = ? ORDER BY name'); $groupQuery->execute([$userId]); $tags = $groupQuery->fetchAll();
function library_escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
require __DIR__ . '/layout.php';
page_start('Dashboard', true, user_is_admin($db, $userId));
?>
<script src="dashboard.js?v=<?= urlencode((string) filemtime(__DIR__ . '/dashboard.js')) ?>" defer></script>
<section class="card border-0 shadow-sm workspace-card"><div class="card-body p-4 p-md-5">
    <h1>Smart Assets</h1>
    <div class="row g-3 my-3">
        <div class="col-md-6">
            <form id="upload" action="upload.php" method="post" enctype="multipart/form-data" class="card card-body bg-body-tertiary h-100">
                <h2 class="h5 mb-3">Upload an asset</h2>
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <label for="asset" class="form-label">Choose a file</label>
                <input id="asset" name="asset" type="file" required class="form-control" accept=".jpg,.jpeg,.png,.pdf,.mp3,.wav" aria-describedby="file-help">
                <div id="file-help" class="form-text">JPEG, PNG, PDF, MP3, or WAV. Up to 10 MiB.</div>
                <div><button class="btn btn-primary mt-3">Upload</button></div>
                <p id="upload-message" class="mb-0" role="status"></p>
            </form>
        </div>
        <div class="col-md-6">
            <aside class="card card-body h-100 border-primary-subtle bg-primary-subtle">
                <span class="eyebrow mb-2">MORE ROOM TO CREATE</span>
                <h2 class="h5 mb-2">Get more with a higher tier</h2>
                <p class="mb-2">Tier 2 includes 5 GB of storage; Tier 3 includes 10 GB.</p>
                <p class="small mb-0">Asset sharing and reports are planned for higher tiers. Contact an administrator to change your tier.</p>
            </aside>
        </div>
    </div>
        <section class="card card-body mb-4">
            <h2 class="h4">Search assets</h2>
            <?php if (getenv('AI_MODE') !== 'VERTEX'): ?><p class="text-secondary">Running searches requires Vertex AI.</p><?php endif; ?>
            <form id="search" action="search.php" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <label class="form-label" for="query">Search text</label>
                <input class="form-control mb-3" id="query" name="q" maxlength="1000" list="search-history" autocomplete="off"><datalist id="search-history"></datalist>
                <label class="form-label" for="query-image">Or choose a query image</label>
                <input class="form-control mb-3" id="query-image" name="query_image" type="file" accept=".jpg,.jpeg,.png">
                <label class="form-label" for="search-mode">Search mode</label>
                <select class="form-select mb-3" id="search-mode" name="mode">
                    <option value="multimodal">Cross-modal</option>
                    <option value="text">Text only</option>
                </select>
                <button class="btn btn-primary">Search</button>
            </form>
            <p id="search-message" class="mt-2 mb-0" role="status"></p>
            <div class="table-responsive">
                <table class="table table-striped" id="search-results" hidden>
                    <thead><tr><th scope="col">File</th><th scope="col">Similarity</th><th scope="col">Result</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    <section class="card card-body mb-4" aria-labelledby="usage-title"><h2 class="h4 mb-3" id="usage-title">Your usage</h2>
        <p id="usage-summary" role="status">Loading usage?</p><p id="usage-warning" class="text-warning-emphasis" role="status"></p>
        <div class="row"><div class="col-md-6"><h3 class="h6 mt-0">Processing status</h3><ul id="usage-status"></ul></div><div class="col-md-6"><h3 class="h6 mt-0">File types</h3><ul id="usage-types"></ul></div></div>
    </section>
    <h2 class="h4">My library</h2>
    <form id="filters" class="card card-body bg-body-tertiary mb-3"><div class="row g-2">
        <div class="col-md-3"><label class="form-label" for="filter-type">File type</label><select class="form-select" id="filter-type" name="type"><option value="">All types</option><option value="image/jpeg">JPEG</option><option value="image/png">PNG</option><option value="application/pdf">PDF</option><option value="audio/mpeg">MP3</option><option value="audio/wav">WAV</option></select></div>
        <div class="col-md-3"><label class="form-label" for="filter-status">Status</label><select class="form-select" id="filter-status" name="status"><option value="">All statuses</option><?php foreach (['PENDING', 'PROCESSING', 'COMPLETED', 'FAILED'] as $v): ?><option value="<?= $v ?>"><?= $v ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label" for="filter-collection">Collection</label><select class="form-select" id="filter-collection" name="collection"><option value="">All collections</option><?php foreach ($collections as $item): ?><option value="<?= library_escape($item['id']) ?>"><?= library_escape($item['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label" for="filter-tag">Personal tag</label><select class="form-select" id="filter-tag" name="tag"><option value="">All tags</option><?php foreach ($tags as $item): ?><option value="<?= library_escape($item['id']) ?>"><?= library_escape($item['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label" for="filter-from">From date</label><input class="form-control" type="date" id="filter-from" name="from"></div><div class="col-md-3"><label class="form-label" for="filter-to">Through date</label><input class="form-control" type="date" id="filter-to" name="to"></div>
        <div class="col-md-3 align-self-end"><label><input type="checkbox" name="favorite" value="1"> Favorites only</label></div><div class="col-md-3 align-self-end"><button class="btn btn-outline-secondary" type="reset">Clear filters</button></div>
    </div></form>
    <details class="mb-3"><summary>Manage collections and personal tags</summary><p class="form-text">Remove a collection or tag from all your assets.</p><div class="d-flex flex-wrap gap-3"><?php foreach (['collection' => $collections, 'tag' => $tags] as $kind => $items): ?><?php foreach ($items as $item): ?><form class="delete-group" method="post"><input type="hidden" name="csrf" value="<?= library_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="delete_group"><input type="hidden" name="type" value="<?= $kind ?>"><input type="hidden" name="id" value="<?= library_escape($item['id']) ?>"><button class="btn btn-sm btn-outline-danger" type="submit">Remove <?= library_escape($kind) ?>: <?= library_escape($item['name']) ?></button></form><?php endforeach; ?><?php endforeach; ?></div><p id="group-message" role="status"></p></details>
    <p id="status-message" role="status"></p>
    <div class="table-responsive">
        <table class="table table-striped">
            <thead><tr><th scope="col">File</th><th scope="col">Status</th><th scope="col">Result</th><th scope="col">Edit</th></tr></thead>
            <tbody id="assets"></tbody>
        </table>
    </div>
    <dialog id="asset-editor" class="border rounded shadow p-4" style="max-width: 600px; width: 90%">
        <h2 class="h5">Edit asset</h2><form id="edit-asset"><input type="hidden" name="csrf" value="<?= library_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id">
        <label class="form-label" for="edit-name">Display name</label><input class="form-control mb-2" id="edit-name" name="display_name" maxlength="255" placeholder="Original filename">
        <label class="form-label" for="edit-notes">Private notes</label><textarea class="form-control mb-2" id="edit-notes" name="notes" maxlength="10000"></textarea>
        <label class="form-label" for="edit-collections">Collections (comma-separated)</label><input class="form-control mb-2" id="edit-collections" name="collections">
        <label class="form-label" for="edit-tags">Personal tags (comma-separated)</label><input class="form-control mb-2" id="edit-tags" name="tags">
        <label class="d-block mb-3"><input type="checkbox" name="favorite"> Favorite</label><p id="edit-message" role="status"></p><button class="btn btn-primary" type="submit">Save</button> <button class="btn btn-secondary" type="button" id="edit-cancel">Cancel</button></form>
    </dialog>
    <dialog id="asset-detail" class="border rounded shadow p-4 w-75">
        <h2 class="h5" id="detail-title"></h2>
        <pre class="text-wrap" id="detail-metadata"></pre>
        <form method="dialog"><button class="btn btn-secondary">Close</button></form>
    </dialog>
</div></section>
<?php page_end(); ?>
