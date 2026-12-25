import { $ } from './util';

/**
 * Loads the page again when something changed, but never while someone is typing.
 * Without the realtime service the page asks again once a minute.
 */
const meta = $('meta[name=live]');
if (meta) {
    let waiting = false;
    let touched = false;
    const busy = () => touched || $('dialog[open]') || $('form[data-busy]') || document.hidden;
    const reload = () => {
        if (busy()) waiting = true;
        else location.reload();
    };
    const later = () => { if (waiting && !busy()) location.reload(); };
    document.addEventListener('input', () => { touched = true; });
    document.addEventListener('visibilitychange', later);
    document.addEventListener('close', () => setTimeout(later, 300), true);

    let last = null;
    /** Compares the page with a fresh copy, so a quiet minute never moves anything. */
    const check = async () => {
        if (document.hidden) return;
        try {
            const reply = await fetch(location.href, { headers: { 'X-Quiet': '1' } });
            if (!reply.ok || reply.redirected) return void (reply.redirected && reload());
            const page = new DOMParser().parseFromString(await reply.text(), 'text/html');
            const now = page.querySelector('main')?.textContent.replace(/\s+/g, ' ');
            if (last !== null && now !== last) reload();
            last = now;
        } catch { /* no internet: try again next minute */ }
    };
    let timer = null;
    const poll = (on) => {
        clearInterval(timer);
        timer = on ? setInterval(check, 60000) : null;
        if (on) check();
    };

    if (meta.content && meta.dataset.url) {
        const source = new EventSource(`${meta.dataset.url}/events?pass=${encodeURIComponent(meta.content)}`);
        source.addEventListener('changed', reload);
        source.addEventListener('open', () => poll(false));
        source.addEventListener('error', () => { if (!timer) poll(true); });
    } else {
        poll(true);
    }
}
