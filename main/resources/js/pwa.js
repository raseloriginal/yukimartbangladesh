import { T } from './util';

// Lets a phone install the website (needs https, or localhost).
const worker = document.querySelector('meta[name=worker]')?.content;
if (worker && 'serviceWorker' in navigator) navigator.serviceWorker.register(worker).catch(() => {});

// Chrome tells when the site can be installed, and gives the one-tap install. Other browsers have no such
// thing (iPhone among them), so there no button is shown.
const LATER = 'install-later';
let offer = null;
let banner = null;
const buttons = () => document.querySelectorAll('[data-install]');
const hide = () => {
    buttons().forEach((button) => { button.hidden = true; });
    banner?.remove();
    banner = null;
};
const later = () => {
    try { return Number(localStorage.getItem(LATER)) > Date.now(); } catch { return false; }
};
const install = async () => {
    if (!offer) return;
    const now = offer;
    offer = null; // the browser lets each offer be used once
    hide();
    await now.prompt();
};

/** A small card at the top. It covers nothing that is needed and can be put away for a week. */
function ask() {
    if (banner || later()) return;
    banner = document.createElement('div');
    banner.className = 'install-card';
    banner.dataset.keep = '';
    const words = Object.assign(document.createElement('div'), { className: 'min-w-0 flex-1' });
    words.append(
        Object.assign(document.createElement('b'), { className: 'block', textContent: T.install }),
        Object.assign(document.createElement('span'), { className: 'block text-[14px]', textContent: T.install_why }),
    );
    const yes = Object.assign(document.createElement('button'), { type: 'button', className: 'btn btn-small', textContent: T.install_yes });
    yes.addEventListener('click', install);
    const no = Object.assign(document.createElement('button'), { type: 'button', className: 'min-h-11 flex-none px-1 font-semibold text-pond', textContent: T.install_later });
    no.addEventListener('click', () => {
        try { localStorage.setItem(LATER, Date.now() + 7 * 864e5); } catch { /* asked again next time */ }
        banner.remove();
        banner = null;
    });
    const row = Object.assign(document.createElement('div'), { className: 'flex flex-none flex-col items-center gap-1' });
    row.append(yes, no);
    banner.append(words, row);
    document.body.append(banner);
}

addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    offer = event;
    buttons().forEach((button) => { button.hidden = false; });
    ask();
});
addEventListener('appinstalled', hide);
document.addEventListener('click', (event) => {
    if (event.target.closest('[data-install]')) install();
});
