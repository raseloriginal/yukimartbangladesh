import { fetchPage, refresh, shown, sign } from './refresh';
import { $, T } from './util';

/**
 * When something changed, a button says so. Nothing on the page moves until it is tapped.
 * Without the realtime service the page asks again once a minute.
 */
const meta = $('meta[name=live]');
if (meta) {
    const note = Object.assign(document.createElement('button'), { type: 'button', className: 'btn live-note', hidden: true });
    note.dataset.keep = '';
    note.setAttribute('aria-live', 'polite');
    note.innerHTML = '<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/></svg><span></span>';
    document.body.append(note);
    let newOrder = false;
    note.addEventListener('click', async () => {
        note.hidden = true;
        const top = newOrder;
        if (!(await refresh())) return location.reload();
        if (top) scrollTo({ top: 0, behavior: 'smooth' });
    });

    let waiting = false;
    const busy = () => document.hidden || $('form[data-busy]') || $('dialog[open]');
    const check = async () => {
        if (document.hidden || $('form[data-busy]')) return void (waiting = true);
        waiting = false;
        try {
            const { reply, page } = await fetchPage(location.href, { 'X-Quiet': '1' });
            // Sent somewhere else: this page is over (logged out, or the trip moved on).
            if (reply.redirected) return void (busy() ? (waiting = true) : location.reload());
            if (!page) return;
            const now = sign(page);
            newOrder = now.newest > shown.newest;
            $('span', note).textContent = newOrder ? T.new_order : T.new_info;
            note.hidden = now.words === shown.words;
        } catch { /* no internet: try again next time */ }
    };
    const later = () => { if (waiting && !busy()) check(); };
    document.addEventListener('visibilitychange', later);
    document.addEventListener('close', () => setTimeout(later, 300), true);
    document.addEventListener('page:refreshed', () => { note.hidden = true; later(); });

    let timer = null;
    const poll = (on) => {
        clearInterval(timer);
        timer = on ? setInterval(check, 60000) : null;
        if (on) check();
    };
    if (meta.content && meta.dataset.url) {
        const source = new EventSource(`${meta.dataset.url}/events?pass=${encodeURIComponent(meta.content)}`);
        source.addEventListener('changed', check);
        source.addEventListener('open', () => poll(false));
        source.addEventListener('error', () => { if (!timer) poll(true); });
    } else {
        poll(true);
    }
}
