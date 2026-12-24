/* Link Health Manager, GPL-2.0-or-later. Original project by Jeremy A. Henry. */
(() => {
    'use strict';
    const panel = document.getElementById('hg-lh-automatic');
    const run = document.getElementById('hg-lh-run');
    const stop = document.getElementById('hg-lh-stop');
    const progress = document.getElementById('hg-lh-progress');
    const config = window.hgLinkHealth;
    if (!panel || !run || !stop || !progress || !config) return;
    panel.hidden = false;
    let paused = false;
    let active = false;
    async function batch(operation) {
        const form = new URLSearchParams({
            action: 'hg_link_health_batch',
            nonce: config.nonce,
            operation
        });
        const response = await fetch(config.url, {
            method: 'POST', credentials: 'same-origin', body: form,
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }
        });
        let json;
        try { json = await response.json(); } catch (e) {
            throw new Error('The batch response was not readable. Refresh to see saved progress.');
        }
        if (!response.ok || !json.success) {
            throw new Error(json.data && json.data.message || 'Batch failed. Refresh to see saved progress.');
        }
        return json.data;
    }
    stop.addEventListener('click', () => {
        paused = true;
        stop.disabled = true;
        progress.textContent = 'Pausing after the current request finishes…';
    });
    run.addEventListener('click', async () => {
        if (active) return;
        paused = false;
        active = true;
        run.disabled = true;
        stop.disabled = false;
        try {
            let op = run.dataset.operation;
            let result;
            // No concurrent requests. The hard upper bound also prevents a stalled phase from looping.
            for (let i = 0; i < 200 && !paused; i++) {
                progress.textContent = 'Running the next bounded batch…';
                result = await batch(op);
                op = 'next';
                run.dataset.operation = 'next';
                run.textContent = 'Resume automatic scan';
                if (result.phase === 'complete') {
                    progress.textContent = 'Scan complete. Loading the saved report…';
                    window.location.reload();
                    return;
                }
                progress.textContent = result.phase === 'discover'
                    ? 'Discovering: ' + result.discovered + ' / ' + result.posts + ' posts'
                    : 'Checking: ' + result.checked + ' / ' + result.links + ' links';
                if (!paused) await new Promise(resolve => setTimeout(resolve, 200));
            }
            progress.textContent = 'Scan paused. Refresh to see the saved report or resume.';
        } catch (e) {
            progress.textContent = e.message + ' No automatic retry.';
            // The server may have saved a batch despite a lost response; do not restart and replace it.
            run.dataset.operation = 'next';
            run.textContent = 'Resume automatic scan';
        } finally {
            active = false;
            run.disabled = false;
            stop.disabled = true;
        }
    });
})();
