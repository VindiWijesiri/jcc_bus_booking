/**
 * JCC.LK - Offline-First Non-Operating / Maintenance Expense Sync Engine
 *
 * Uses IndexedDB (`jcc_maint_queue_v1`) to store expense entries AND full compressed
 * photographs locally FIRST before attempting cloud synchronization.
 *
 * Guarantees:
 *  - Persistent Device Terminal ID (`localStorage.jcc_terminal_id`)
 *  - Unique idempotency ID (`client_tx_id`) per entry (prevents duplicates on retry)
 *  - Status lifecycle: `pending` -> `synced` | `failed` (with Retry Sync)
 *  - Automatic background sync when internet reconnects (`online` event)
 *  - Zero data loss: entries are only marked/removed after server confirms `ok: true`
 */
(function (window) {
    'use strict';

    const DB_NAME = 'jcc_maint_queue_v1';
    const DB_VERSION = 1;
    const STORE = 'queue';
    const TERM_KEY = 'jcc_terminal_id';

    function getTerminalId() {
        try {
            let tid = localStorage.getItem(TERM_KEY);
            if (!tid) {
                const rand = Math.random().toString(36).substring(2, 8).toUpperCase();
                const ua = /Android/i.test(navigator.userAgent) ? 'AND'
                    : (/iPhone|iPad/i.test(navigator.userAgent) ? 'IOS' : 'PC');
                tid = 'JCC-' + ua + '-' + rand;
                localStorage.setItem(TERM_KEY, tid);
            }
            return tid;
        } catch (e) {
            return 'JCC-WEB-LOCAL';
        }
    }

    function genClientTxId() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return 'nme-' + window.crypto.randomUUID();
        }
        return 'nme-' + Date.now() + '-' + Math.random().toString(36).slice(2, 12);
    }

    function openDB() {
        return new Promise((resolve, reject) => {
            if (!window.indexedDB) {
                reject(new Error('IndexedDB unavailable'));
                return;
            }
            const req = indexedDB.open(DB_NAME, DB_VERSION);
            req.onupgradeneeded = function (e) {
                const db = e.target.result;
                if (!db.objectStoreNames.contains(STORE)) {
                    const os = db.createObjectStore(STORE, { keyPath: 'client_tx_id' });
                    os.createIndex('sync_status', 'sync_status', { unique: false });
                    os.createIndex('created_at', 'created_at', { unique: false });
                }
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error || new Error('IndexedDB open failed'));
        });
    }

    async function putItem(item) {
        try {
            const db = await openDB();
            return await new Promise((resolve, reject) => {
                const tx = db.transaction(STORE, 'readwrite');
                tx.objectStore(STORE).put(item);
                tx.oncomplete = () => resolve(item);
                tx.onerror = () => reject(tx.error);
            });
        } catch (e) {
            // Fallback localStorage (metadata only if quota tight)
            const list = readFallback().filter(x => x.client_tx_id !== item.client_tx_id);
            list.unshift(item);
            localStorage.setItem('jcc_maint_queue_fb', JSON.stringify(list));
            return item;
        }
    }

    async function getAllItems() {
        try {
            const db = await openDB();
            return await new Promise((resolve, reject) => {
                const tx = db.transaction(STORE, 'readonly');
                const req = tx.objectStore(STORE).getAll();
                req.onsuccess = () => {
                    const rows = req.result || [];
                    rows.sort((a, b) => String(b.created_at || '').localeCompare(String(a.created_at || '')));
                    resolve(rows);
                };
                req.onerror = () => reject(req.error);
            });
        } catch (e) {
            return readFallback();
        }
    }

    async function getItem(clientTxId) {
        const all = await getAllItems();
        return all.find(x => x.client_tx_id === clientTxId) || null;
    }

    async function deleteItem(clientTxId) {
        try {
            const db = await openDB();
            await new Promise((resolve, reject) => {
                const tx = db.transaction(STORE, 'readwrite');
                tx.objectStore(STORE).delete(clientTxId);
                tx.oncomplete = () => resolve();
                tx.onerror = () => reject(tx.error);
            });
        } catch (e) {
            const list = readFallback().filter(x => x.client_tx_id !== clientTxId);
            localStorage.setItem('jcc_maint_queue_fb', JSON.stringify(list));
        }
    }

    function readFallback() {
        try {
            return JSON.parse(localStorage.getItem('jcc_maint_queue_fb') || '[]');
        } catch (e) {
            return [];
        }
    }

    /**
     * Compress image files to max 1600px JPEG q=0.80 (PDFs kept untouched).
     */
    function fileToBase64(file) {
        return new Promise((resolve, reject) => {
            if (!file) { resolve(''); return; }
            if (file.type === 'application/pdf') {
                const fr = new FileReader();
                fr.onload = () => resolve(String(fr.result || ''));
                fr.onerror = () => reject(new Error('Could not read PDF file.'));
                fr.readAsDataURL(file);
                return;
            }
            const reader = new FileReader();
            reader.onload = function (ev) {
                const img = new Image();
                img.onload = function () {
                    const maxDim = 1600;
                    let w = img.naturalWidth || img.width;
                    let h = img.naturalHeight || img.height;
                    if (w > maxDim || h > maxDim) {
                        if (w >= h) { h = Math.round(h * (maxDim / w)); w = maxDim; }
                        else { w = Math.round(w * (maxDim / h)); h = maxDim; }
                    }
                    const canvas = document.createElement('canvas');
                    canvas.width = w;
                    canvas.height = h;
                    const ctx = canvas.getContext('2d');
                    ctx.fillStyle = '#FFFFFF';
                    ctx.fillRect(0, 0, w, h);
                    ctx.drawImage(img, 0, 0, w, h);
                    resolve(canvas.toDataURL('image/jpeg', 0.80));
                };
                img.onerror = () => resolve(String(ev.target.result || ''));
                img.src = String(ev.target.result || '');
            };
            reader.onerror = () => reject(new Error('Could not read image file.'));
            reader.readAsDataURL(file);
        });
    }

    let syncingNow = false;

    async function syncOne(clientTxId, apiUrl, csrfToken) {
        const item = await getItem(clientTxId);
        if (!item) return { ok: false, error: 'Queued record not found.' };
        if (!navigator.onLine) {
            item.sync_status = 'pending';
            item.sync_error = 'Offline — waiting for internet connection.';
            await putItem(item);
            return { ok: false, offline: true, error: item.sync_error };
        }

        item.sync_attempts = (parseInt(item.sync_attempts || 0, 10) || 0) + 1;
        await putItem(item);

        try {
            const payload = Object.assign({}, item, {
                action: 'sync',
                csrf_token: csrfToken,
            });
            const res = await fetch(apiUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });
            const text = await res.text();
            let data;
            try {
                data = JSON.parse(text);
            } catch (err) {
                throw new Error('Server returned an unexpected response (HTTP ' + res.status + ').');
            }
            if (!res.ok || !data.ok) {
                throw new Error(data.error || ('Sync failed (HTTP ' + res.status + ').'));
            }

            // Confirmed synced by server — remove from local pending queue!
            await deleteItem(clientTxId);
            return { ok: true, duplicate: !!data.duplicate, expense: data.expense, message: data.message };
        } catch (err) {
            item.sync_status = 'failed';
            item.sync_error = err && err.message ? err.message : 'Network error during sync.';
            item.last_attempt_at = new Date().toISOString();
            await putItem(item);
            return { ok: false, error: item.sync_error };
        }
    }

    async function syncAllPending(apiUrl, csrfToken, onUpdate) {
        if (syncingNow || !navigator.onLine) return { synced: 0, failed: 0 };
        syncingNow = true;
        let synced = 0;
        let failed = 0;
        try {
            const items = await getAllItems();
            for (const it of items) {
                if (it.sync_status === 'synced') continue;
                const r = await syncOne(it.client_tx_id, apiUrl, csrfToken);
                if (r.ok) synced++;
                else failed++;
            }
        } finally {
            syncingNow = false;
            if (typeof onUpdate === 'function') {
                onUpdate({ synced, failed });
            }
        }
        return { synced, failed };
    }

    window.JCCMaintSync = {
        getTerminalId,
        genClientTxId,
        putItem,
        getAllItems,
        getItem,
        deleteItem,
        fileToBase64,
        syncOne,
        syncAllPending,
    };
})(window);
