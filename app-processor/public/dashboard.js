const form = document.querySelector('#upload');
const button = form.querySelector('button');
const uploadMessage = document.querySelector('#upload-message');
const statusMessage = document.querySelector('#status-message');
const assets = document.querySelector('#assets');
const detail = document.querySelector('#asset-detail');
const filters = document.querySelector('#filters');
const editor = document.querySelector('#asset-editor');
const editForm = document.querySelector('#edit-asset');
let timer;
let requestVersion = 0;

function assetRow(asset, state, organize = false) {
    const row = document.createElement('tr');
    row.insertCell().textContent = (asset.favorite ? '? ' : '') + (asset.display_name || asset.filename);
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
    try {
        const response = await fetch('usage.php'); if (!response.ok) throw new Error(); const data = await response.json();
        const format = (bytes) => { const n = Number(bytes); if (n < 1000000) return n.toLocaleString() + ' bytes'; if (n < 1000000000) return (n / 1000000).toLocaleString(undefined, {maximumFractionDigits: 2}) + ' MB'; return (n / 1000000000).toLocaleString(undefined, {maximumFractionDigits: 3}) + ' GB'; };
        const reserved = Number(data.reserved_bytes); summary.textContent = format(data.stored_bytes) + ' stored of ' + format(data.allowance_bytes) + ' ? ' + data.upload_count + ' uploads' + (reserved ? ' ? ' + format(reserved) + ' reserved' : '');
        document.querySelector('#usage-warning').textContent = Number(data.unknown_count) ? 'Storage usage is incomplete: ' + data.unknown_count + ' asset(s) need reconciliation. Uploads are blocked until then.' : '';
        for (const [selector, values, field] of [['#usage-status', data.statuses, 'status'], ['#usage-types', data.types, 'mime_type']]) {
            const list = document.querySelector(selector); list.replaceChildren();
            if (!values.length) { const li = document.createElement('li'); li.textContent = 'None yet'; list.append(li); }
            for (const value of values) { const li = document.createElement('li'); li.textContent = value[field] + ': ' + value.count; list.append(li); }
        }
    } catch { summary.textContent = 'Usage is unavailable.'; }
}
loadSearchHistory(); loadUsage();
