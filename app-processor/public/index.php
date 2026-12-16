<?php
require dirname(__DIR__) . '/src/Auth.php';
$db = connect_database();
start_auth_session($db);
$guest = session_is_guest();
$admin = false;
$currentTier = 'tier_1';
if ($guest) {
    session_write_close();
    header('Cache-Control: no-store');
    require dirname(__DIR__) . '/src/GuestDashboard.php';
} else {
    $userId = require_user();
    $tierQuery = $db->prepare('SELECT tier FROM users WHERE id = ?'); $tierQuery->execute([$userId]); $currentTier = $tierQuery->fetchColumn() ?: 'tier_1';
    $groupQuery = $db->prepare('SELECT id, name FROM collections WHERE user_id = ? ORDER BY name'); $groupQuery->execute([$userId]); $collections = $groupQuery->fetchAll();
    $groupQuery = $db->prepare('SELECT id, name FROM personal_tags WHERE user_id = ? ORDER BY name'); $groupQuery->execute([$userId]); $tags = $groupQuery->fetchAll();
    $admin = user_is_admin($db, $userId);
}
function library_escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
require __DIR__ . '/layout.php';
page_start('Dashboard', !$guest, $admin, $guest);
?>
<?php if (!$guest): ?>
<script src="dashboard.js?v=<?= urlencode((string) filemtime(__DIR__ . '/dashboard.js')) ?>" defer></script>
<?php endif; ?>
<section class="card border-0 shadow-sm workspace-card" data-tier="<?= htmlspecialchars($currentTier, ENT_QUOTES, 'UTF-8') ?>"><div class="card-body p-4 p-md-5">
    <h1>Smart Storage</h1>
    <div class="row g-3 my-3">
        <div class="col-md-6">
            <?php if ($guest): ?>
                <section class="card card-body bg-body-tertiary h-100">
                    <h2 class="h5 mb-3">Upload an asset</h2>
                    <p class="form-text">JPEG, PNG, PDF, MP3, or WAV. Up to 10 MiB.</p>
                    <div class="mt-auto"><a id="guest-upload" class="btn btn-primary" href="login.php">Upload</a></div>
                </section>
            <?php else: ?>
            <form id="upload" action="upload.php" method="post" enctype="multipart/form-data" class="card card-body bg-body-tertiary h-100">
                <h2 class="h5 mb-3">Upload an asset</h2>
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <label for="asset" class="form-label">Choose a file</label>
                <input id="asset" name="asset" type="file" required class="form-control" accept=".jpg,.jpeg,.png,.pdf,.mp3,.wav" aria-describedby="file-help">
                <div id="file-help" class="form-text">JPEG, PNG, PDF, MP3, or WAV. Up to 10 MiB.</div>
                <div><button class="btn btn-primary mt-3">Upload</button></div>
                <p id="upload-message" class="mb-0" role="status"></p>
            </form>
            <?php endif; ?>
        </div>
        <div class="col-md-6">
            <aside class="card card-body h-100 border-primary-subtle bg-primary-subtle">
                <?php if ($currentTier === 'tier_3'): ?>
                    <span class="eyebrow mb-2">THANK YOU FOR BEING HERE</span>
                    <h2 class="h5 mb-2">Enjoying Smart Storage?</h2>
                    <p class="mb-2">Explore more projects from the creator.</p>
                    <div class="d-flex flex-wrap gap-2 mt-auto"><a class="btn btn-outline-primary" href="https://henrywu.carrd.co/" target="_blank" rel="noopener noreferrer">My other websites</a><a class="btn btn-outline-primary" href="https://www.linkedin.com/in/henry-wu-1227n717/" target="_blank" rel="noopener noreferrer">Meet the creator</a></div>
                <?php else: ?>
                    <span class="eyebrow mb-2">MORE ROOM TO CREATE</span>
                    <h2 class="h5 mb-2">Get more with a higher tier</h2>
                    <p class="mb-3">Unlock features such as sharing, exports, and much more.</p>
                    <div class="mt-auto"><a class="btn btn-primary" href="<?= $guest ? 'login.php' : 'plans.php' ?>"><?= $guest ? 'Sign in to view plans' : 'View plans' ?></a></div>
                <?php endif; ?>
            </aside>
        </div>
    </div>
        <section class="card card-body mb-4">
            <h2 class="h4">Search assets</h2>
            <?php if ($guest): ?>
                <form id="search" action="index.php" method="get">
                    <label class="form-label" for="query">Search text</label>
                    <input class="form-control mb-3" type="search" id="query" name="q" maxlength="1000" value="<?= library_escape($query) ?>">
                    <button class="btn btn-primary">Search</button>
                </form>
            <?php else: ?>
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
            <?php endif; ?>
        </section>
    <?php if (!$guest): ?>
    <section class="card card-body mb-4" aria-labelledby="usage-title"><h2 class="h4 mb-3" id="usage-title">Your usage</h2>
        <div id="usage-bar" class="progress mb-2" role="progressbar" aria-label="Storage used"
             aria-valuemin="0" aria-valuemax="100" hidden>
            <div class="progress-bar"></div>
        </div>
        <p id="usage-summary" role="status">Loading usage...</p><p id="usage-warning" class="text-warning-emphasis" role="status"></p>
        <div class="row"><div class="col-md-6"><h3 class="h6 mt-0">Processing status</h3><ul id="usage-status"></ul></div><div class="col-md-6"><h3 class="h6 mt-0">File types</h3><ul id="usage-types"></ul></div></div>
    </section>
    <section class="card card-body mb-4" aria-labelledby="reports-title"><h2 class="h4 mb-2" id="reports-title">Export reports</h2><p class="text-secondary">Tier 3 reports include your assets and assets currently shared with you.</p><div class="d-flex gap-2"><a class="btn btn-outline-primary report-download" href="report.php?format=csv">Download CSV</a><a class="btn btn-outline-primary report-download" href="report.php?format=json">Download JSON</a></div></section>
    <div class="d-flex gap-2 mb-3" role="group" aria-label="Library view"><button type="button" id="show-owned" class="btn btn-primary" aria-pressed="true">My library</button><button type="button" id="show-shared" class="btn btn-outline-primary" aria-pressed="false">Shared with me</button></div>
    <?php endif; ?>
    <section id="owned-library"><h2 class="h4"><?= $guest ? 'Sample library' : 'My library' ?></h2>
    <?php if (!$guest): ?>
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
    <?php elseif (!$samples): ?>
        <p role="status">No matching sample assets.</p>
    <?php endif; ?>
    <div class="table-responsive">
        <table class="table table-striped">
            <thead><tr><th scope="col">File</th><th scope="col">Status</th><th scope="col">Result</th><?php if (!$guest): ?><th scope="col">Edit</th><th scope="col">Share</th><?php endif; ?></tr></thead>
            <tbody id="assets">
                <?php if ($guest): ?>
                    <?php foreach ($samples as $asset): ?>
                        <tr>
                            <td><?= library_escape($asset['name']) ?><div class="small text-secondary"><?= library_escape($asset['type']) ?></div></td>
                            <td><span class="status-badge status-online">Completed</span></td>
                            <td><details><summary>View metadata</summary><p class="mt-2 mb-0"><?= library_escape($asset['description']) ?></p></details></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    </section>
    <?php if ($guest): ?>
        <dialog id="guest-upload-dialog" class="sign-in-dialog border-0 shadow p-0"
                aria-labelledby="guest-upload-title" aria-describedby="guest-upload-message">
            <div class="sign-in-dialog-body">
                <div class="d-flex align-items-start justify-content-between gap-3">
                    <span class="brand-mark mb-3" aria-hidden="true">SS</span>
                    <form method="dialog"><button class="btn-close" type="submit" aria-label="Close"></button></form>
                </div>
                <h2 id="guest-upload-title" class="h4 mb-2">Sign in to upload</h2>
                <p id="guest-upload-message" class="text-secondary mb-0">You need to log in for this feature.</p>
            </div>
            <div class="sign-in-dialog-actions">
                <form method="dialog"><button class="btn btn-outline-secondary mt-0" type="submit" autofocus>Cancel</button></form>
                <a class="btn btn-primary" href="login.php">Go to login</a>
            </div>
        </dialog>
        <script>
            const guestUpload = document.getElementById('guest-upload');
            const guestUploadDialog = document.getElementById('guest-upload-dialog');
            if (typeof guestUploadDialog.showModal === 'function') {
                guestUpload.setAttribute('aria-haspopup', 'dialog');
                guestUpload.addEventListener('click', (event) => {
                    event.preventDefault();
                    guestUploadDialog.showModal();
                });
            }
        </script>
    <?php else: ?>
    <section id="shared-library" hidden><h2 class="h4">Shared with me</h2><p class="text-secondary">View-only access to shared asset metadata.</p><p id="shared-message" role="status"></p><div class="table-responsive"><table class="table table-striped"><thead><tr><th scope="col">File</th><th scope="col">Owner</th><th scope="col">Status</th><th scope="col">Result</th></tr></thead><tbody id="shared-assets"></tbody></table></div></section>
    <dialog id="upgrade-dialog" class="upgrade-dialog border-0 shadow p-4" aria-labelledby="upgrade-title" aria-describedby="upgrade-message">
        <p class="eyebrow mb-2">GET MORE WITH A HIGHER TIER</p>
        <h2 class="h4 mb-3" id="upgrade-title">Unlock more features</h2>
        <p id="upgrade-message"></p>
        <p class="text-secondary">Explore plans for more storage, sharing, exports, and more.</p>
        <div class="d-flex flex-wrap gap-2"><a class="btn btn-primary" href="plans.php">View plans</a><form method="dialog"><button class="btn btn-outline-secondary mt-0">Close</button></form></div>
    </dialog>
    <dialog id="share-dialog" class="border rounded shadow p-4" style="max-width: 600px; width: 90%"><h2 class="h5">Share asset</h2><p>Share view-only metadata with a verified user. Tier 2 or 3 is required.</p><form id="share-form"><input type="hidden" name="csrf" value="<?= library_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="create"><input type="hidden" name="asset_id"><label class="form-label" for="share-email">Recipient email</label><input class="form-control" id="share-email" name="email" type="email" required><button type="submit" class="btn btn-primary">Share</button> <button type="button" id="share-close" class="btn btn-secondary">Close</button></form><p id="share-message" role="status"></p><h3 class="h6">Currently shared with</h3><ul id="share-list" class="list-group list-group-flush"></ul></dialog>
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
    <?php endif; ?>
</div></section>
<?php page_end(); ?>
