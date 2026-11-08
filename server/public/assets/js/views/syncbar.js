// "Sync" with the online service (SyncBarViewModel / the SyncBar template): status text and a Sync button.
// Shown when a user is signed in.
import { button, h, icon, plural, toast } from '../ui.js';

export function syncBar(app, afterSync) {
    const { online } = app;
    const status = h('span.muted.small.sync-status');
    const sync = button([icon('sync'), 'Sync'], async () => {
        const result = await online.syncAll();
        if (result) {
            const parts = [];
            if (result.gamesAdded) parts.push(`${plural(result.gamesAdded, 'new game')}`);
            if (result.playsAdded) parts.push(`${plural(result.playsAdded, 'new play')}`);
            toast(parts.length ? `Downloaded ${parts.join(' and ')}.` : 'Everything is up to date.');
            afterSync?.();
        }
    }, '', { title: 'Send your results and download all online games and results', 'aria-label': 'Sync' });

    const update = () => {
        sync.disabled = online.isSyncing;
        const text = online.isSyncing ? 'Syncing…'
            : online.lastError ? `⚠ ${online.lastError}`
                : online.waiting > 0 ? `${online.waiting} waiting to be sent`
                    : online.lastSync ? `Synced ${online.lastSync.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}` : '';
        status.textContent = text;
        status.title = text;
    };
    online.addEventListener('changed', update);
    update();
    return h('div.row.sync-bar', status, sync);
}
