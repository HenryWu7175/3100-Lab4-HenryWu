const form = document.querySelector('#upload');
const button = form.querySelector('button');
const uploadMessage = document.querySelector('#upload-message');
const statusMessage = document.querySelector('#status-message');
const assets = document.querySelector('#assets');
const detail = document.querySelector('#asset-detail');
const filters = document.querySelector('#filters');
const editor = document.querySelector('#asset-editor');
const editForm = document.querySelector('#edit-asset');
const currentTier = document.querySelector('.workspace-card').dataset.tier;
const upgradeDialog = document.querySelector('#upgrade-dialog');
function showUpgrade(message) {
    upgradeDialog.querySelector('#upgrade-message').textContent = message;
    upgradeDialog.showModal();
}
let timer;
let requestVersion = 0;
const previews = new Map();

function assetRow(asset, state, organize = false) {
    const row = document.createElement('tr');
    const fileCell = row.insertCell();
    if (organize) {
        const file = document.createElement('div'); file.className = 'd-flex align-items-center gap-3';
        if (asset.mime_type === 'audio/mpeg' || asset.mime_type === 'audio/wav') {
            const icon = document.createElement('span'); icon.className = 'asset-preview asset-audio-icon'; icon.setAttribute('role', 'img'); icon.setAttribute('aria-label', 'Audio file'); icon.textContent = '\u266b'; file.append(icon);
        } else if (['image/jpeg', 'image/png', 'application/pdf'].includes(asset.mime_type)) {
            let preview = previews.get(asset.id);
            if (!preview) {
                preview = document.createElement('img'); preview.className = 'asset-preview'; preview.alt = ''; preview.loading = 'lazy';
                preview.addEventListener('error', () => { preview.hidden = true; });
                preview.src = 'preview.php?id=' + encodeURIComponent(asset.id); previews.set(asset.id, preview);
            }
            file.append(preview);
        }
        const name = document.createElement('span'); name.textContent = (asset.favorite ? '\u2605 ' : '') + (asset.display_name || asset.filename); file.append(name); fileCell.append(file);
    } else { fileCell.textContent = (asset.favorite ? '\u2605 ' : '') + (asset.display_name || asset.filename); }
    row.insertCell().textContent = state;
    const result = row.insertCell();
    if (asset.extracted_metadata) {
        const action = document.createElement('button');
        action.type = 'button';
        action.className = 'btn btn-sm btn-outline-secondary';
        action.textContent = 'View metadata';
        action.addEventListener('click', () => {
            detail.querySelector('#detail-title').textContent = asset.display_name || asset.filename;
            detail.querySelector('#detail-metadata').textContent = JSON.stringify(asset.extracted_metadata, null, 2);
            detail.showModal();
        });
        result.append(action);
    } else {
        result.textContent = asset.error_message || '';
    }
    if (organize) {
        const action = document.createElement('button'); action.type = 'button'; action.className = 'btn btn-sm btn-outline-primary';
        action.setAttribute('aria-label', 'Edit ' + (asset.display_name || asset.filename));
        action.title = 'Edit asset';
        action.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M12.854.146a.5.5 0 0 0-.708 0L10.5 1.793l3.707 3.707 1.647-1.646a.5.5 0 0 0 0-.708zM13.5 6.207 9.793 2.5 2 10.293V14h3.707zM1 15h14v1H1z"/></svg>';
        action.addEventListener('click', () => {
            editForm.elements.id.value = asset.id; editForm.elements.display_name.value = asset.display_name || '';
            editForm.elements.notes.value = asset.notes || ''; editForm.elements.collections.value = asset.collections.join(', '); editForm.elements.tags.value = asset.tags.join(', '); editForm.elements.favorite.checked = asset.favorite;
            document.querySelector('#edit-message').textContent = ''; editor.showModal();
        });
        row.insertCell().append(action);
        const share = document.createElement('button'); share.type = 'button'; share.className = 'btn btn-sm btn-outline-primary'; share.textContent = 'Share'; share.setAttribute('aria-label', 'Share ' + (asset.display_name || asset.filename));
        share.addEventListener('click', () => { if (currentTier === 'tier_1') { showUpgrade('Sharing is available with Tier 2 and Tier 3.'); return; } shareForm.elements.asset_id.value = asset.id; shareForm.elements.email.value = ''; shareMessage.textContent = ''; shareDialog.showModal(); loadOutgoingShares(); });
        row.insertCell().append(share);
    }
    return row;
}

async function refreshAssets() {
    clearTimeout(timer);
    const version = ++requestVersion;
    try {
        const response = await fetch('status.php?' + new URLSearchParams(new FormData(filters)));
        if (!response.ok) {
            throw new Error('Asset status is unavailable.');
        }
        const rows = await response.json();
        if (version !== requestVersion) return;
        assets.replaceChildren(...rows.map((asset) => assetRow(asset, asset.status, true)));
        statusMessage.textContent = rows.length ? '' : 'No assets match these filters.';
    } catch {
        statusMessage.textContent = 'Asset status is unavailable. Retrying…';
    } finally {
        timer = setTimeout(refreshAssets, 3000);
    }
}

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    button.disabled = true;
    uploadMessage.textContent = 'Uploading…';
    try {
        const response = await fetch(form.action, {method: 'POST', body: new FormData(form)});
        const asset = await response.json();
        if (!response.ok) {
            throw new Error(asset.error);
        }
        form.reset();
        uploadMessage.textContent = 'Upload queued.';
    } catch (error) {
        uploadMessage.textContent = error.message || 'Upload failed.';
    } finally {
        button.disabled = false;
        loadUsage();
    }
});

filters.addEventListener('change', () => { clearTimeout(timer); refreshAssets(); });
filters.addEventListener('reset', () => { setTimeout(() => { clearTimeout(timer); refreshAssets(); }, 0); });
document.querySelector('#edit-cancel').addEventListener('click', () => editor.close());
editForm.addEventListener('submit', async (event) => {
    event.preventDefault(); const message = document.querySelector('#edit-message');
    try {
        const response = await fetch('library.php', {method: 'POST', body: new FormData(editForm)}); const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Could not save changes.');
        window.location.reload();
    } catch (error) { message.textContent = error.message || 'Could not save changes.'; }
});
document.querySelectorAll('.delete-group').forEach((groupForm) => groupForm.addEventListener('submit', async (event) => {
    event.preventDefault(); if (!window.confirm('Remove this item from all your assets?')) return;
    try { const response = await fetch('library.php', {method: 'POST', body: new FormData(groupForm)}); const result = await response.json(); if (!response.ok) throw new Error(result.error); window.location.reload(); }
    catch (error) { document.querySelector('#group-message').textContent = error.message || 'Could not remove item.'; }
}));
refreshAssets();

const search = document.querySelector('#search');
if (search) {
    const searchButton = search.querySelector('button');
    const searchMessage = document.querySelector('#search-message');
    const results = document.querySelector('#search-results');
    search.addEventListener('submit', async (event) => {
        event.preventDefault();
        searchButton.disabled = true;
        searchMessage.textContent = 'Searching…';
        results.hidden = true;
        try {
            const response = await fetch(search.action, {method: 'POST', body: new FormData(search)});
            const rows = await response.json();
            if (!response.ok) {
                throw new Error(rows.error);
            }
            results.tBodies[0].replaceChildren(...rows.map((asset) => assetRow(asset, asset.similarity.toFixed(3))));
            results.hidden = rows.length === 0;
            searchMessage.textContent = rows.length ? '' : 'No indexed assets found.';
            loadSearchHistory();
        } catch (error) {
            searchMessage.textContent = error.message || 'Search failed.';
        } finally {
            searchButton.disabled = false;
        }
    });
}

async function loadSearchHistory() {
    try {
        const response = await fetch('search-history.php');
        if (!response.ok) return;
        const history = await response.json();
        const list = document.querySelector('#search-history');
        list.replaceChildren(...history.map((query) => { const option = document.createElement('option'); option.value = query; return option; }));
    } catch { /* Search remains usable if history is unavailable. */ }
}
async function loadUsage() {
    const summary = document.querySelector('#usage-summary');
    const bar = document.querySelector('#usage-bar');
    try {
        const response = await fetch('usage.php'); if (!response.ok) throw new Error(); const data = await response.json();
        const format = (bytes) => { const n = Number(bytes); if (n < 1000000) return n.toLocaleString() + ' bytes'; if (n < 1000000000) return (n / 1000000).toLocaleString(undefined, {maximumFractionDigits: 2}) + ' MB'; return (n / 1000000000).toLocaleString(undefined, {maximumFractionDigits: 3}) + ' GB'; };
        const stored = Number(data.stored_bytes);
        const allowance = Number(data.allowance_bytes);
        const reserved = Number(data.reserved_bytes);
        const storageText = format(stored) + ' stored of ' + format(allowance);
        summary.textContent = storageText + ' \u00b7 ' + data.upload_count + ' uploads' + (reserved ? ' \u00b7 ' + format(reserved) + ' reserved' : '');
        const hasQuota = Number.isFinite(stored) && stored >= 0 && Number.isFinite(allowance) && allowance > 0;
        if (hasQuota) {
            const percent = Math.min(100, (stored / allowance) * 100);
            bar.firstElementChild.style.width = percent + '%';
            bar.setAttribute('aria-valuenow', percent);
            bar.setAttribute('aria-valuetext', storageText);
        }
        bar.hidden = !hasQuota;
        document.querySelector('#usage-warning').textContent = Number(data.unknown_count) ? 'Storage usage is incomplete: ' + data.unknown_count + ' asset(s) need reconciliation. Uploads are blocked until then.' : '';
        for (const [selector, values, field] of [['#usage-status', data.statuses, 'status'], ['#usage-types', data.types, 'mime_type']]) {
            const list = document.querySelector(selector); list.replaceChildren();
            if (!values.length) { const li = document.createElement('li'); li.textContent = 'None yet'; list.append(li); }
            for (const value of values) { const li = document.createElement('li'); li.textContent = value[field] + ': ' + value.count; list.append(li); }
        }
    } catch {
        bar.hidden = true;
        summary.textContent = 'Usage is unavailable.';
    }
}
loadSearchHistory(); loadUsage();

const shareDialog = document.querySelector('#share-dialog');
const shareForm = document.querySelector('#share-form');
const shareMessage = document.querySelector('#share-message');
const shareList = document.querySelector('#share-list');
async function loadOutgoingShares() {
    try {
        const response = await fetch('shares.php?view=outgoing&asset_id=' + encodeURIComponent(shareForm.elements.asset_id.value));
        if (!response.ok) throw new Error('Could not load shares.');
        const shares = await response.json(); shareList.replaceChildren();
        for (const item of shares) {
            const li = document.createElement('li'); li.className = 'list-group-item d-flex align-items-center justify-content-between';
            const email = document.createElement('span'); email.textContent = item.email;
            const revoke = document.createElement('button'); revoke.type = 'button'; revoke.className = 'btn btn-sm btn-outline-danger'; revoke.textContent = 'Revoke'; revoke.setAttribute('aria-label', 'Revoke access for ' + item.email);
            revoke.addEventListener('click', async () => {
                const body = new FormData(); body.set('csrf', shareForm.elements.csrf.value); body.set('action', 'revoke'); body.set('id', item.id);
                try { const response = await fetch('shares.php', {method: 'POST', body}); const result = await response.json(); if (!response.ok) throw new Error(result.error); shareMessage.textContent = 'Access revoked.'; await loadOutgoingShares(); }
                catch (error) { shareMessage.textContent = error.message || 'Could not revoke access.'; }
            });
            li.append(email, revoke); shareList.append(li);
        }
        if (!shares.length) { const li = document.createElement('li'); li.className = 'list-group-item text-secondary'; li.textContent = 'Not shared yet.'; shareList.append(li); }
    } catch (error) { shareMessage.textContent = error.message; }
}
shareForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    try { const response = await fetch('shares.php', {method: 'POST', body: new FormData(shareForm)}); const result = await response.json(); if (!response.ok) throw new Error(result.error); shareMessage.textContent = 'Asset shared.'; shareForm.elements.email.value = ''; await loadOutgoingShares(); }
    catch (error) { shareMessage.textContent = error.message || 'Could not share asset.'; }
});
document.querySelector('#share-close').addEventListener('click', () => shareDialog.close());
const showOwned = document.querySelector('#show-owned');
const showShared = document.querySelector('#show-shared');
showOwned.addEventListener('click', () => { document.querySelector('#owned-library').hidden = false; document.querySelector('#shared-library').hidden = true; showOwned.setAttribute('aria-pressed', 'true'); showShared.setAttribute('aria-pressed', 'false'); showOwned.className = 'btn btn-primary'; showShared.className = 'btn btn-outline-primary'; });
showShared.addEventListener('click', async () => {
    document.querySelector('#owned-library').hidden = true; document.querySelector('#shared-library').hidden = false; showOwned.setAttribute('aria-pressed', 'false'); showShared.setAttribute('aria-pressed', 'true'); showOwned.className = 'btn btn-outline-primary'; showShared.className = 'btn btn-primary';
    const message = document.querySelector('#shared-message');
    try {
        const response = await fetch('shares.php?view=received'); if (!response.ok) throw new Error('Shared assets are unavailable.'); const items = await response.json();
        const rows = items.map((item) => {
            const row = document.createElement('tr'); row.insertCell().textContent = item.display_name || item.filename; row.insertCell().textContent = item.owner_email; row.insertCell().textContent = item.status; const cell = row.insertCell();
            if (item.extracted_metadata) { const button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-sm btn-outline-secondary'; button.textContent = 'View metadata'; button.addEventListener('click', () => { detail.querySelector('#detail-title').textContent = item.display_name || item.filename; detail.querySelector('#detail-metadata').textContent = JSON.stringify(item.extracted_metadata, null, 2); detail.showModal(); }); cell.append(button); }
            return row;
        });
        document.querySelector('#shared-assets').replaceChildren(...rows); message.textContent = items.length ? '' : 'No assets have been shared with you.';
    } catch (error) { message.textContent = error.message || 'Shared assets are unavailable.'; }
});

document.querySelectorAll('.report-download').forEach((link) => link.addEventListener('click', (event) => { if (currentTier !== 'tier_3') { event.preventDefault(); showUpgrade('CSV and JSON exports are available with Tier 3.'); } }));
