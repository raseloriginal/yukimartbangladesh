// A tap always gets an answer: buttons press in, and a thin bar at the top shows that something is on its way.
const bar = Object.assign(document.createElement('div'), { className: 'loading-bar', hidden: true });
bar.setAttribute('aria-hidden', 'true');
bar.dataset.keep = '';
document.body.append(bar);

let wait = null;
let giveUp = null;

/** Quick answers never show the bar. "unless" is asked at the last moment. */
export function startBar(unless = () => false) {
    clearTimeout(wait);
    wait = setTimeout(() => {
        if (unless()) return;
        bar.hidden = false;
        giveUp = setTimeout(stopBar, 20000); // the person stayed on this page after all
    }, 120);
}

export function stopBar() {
    clearTimeout(wait);
    clearTimeout(giveUp);
    bar.hidden = true;
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href]');
    if (!link || link.target || link.hasAttribute('download') || event.button || event.ctrlKey || event.metaKey || event.shiftKey) return;
    const samePage = link.pathname === location.pathname && link.search === location.search && link.hash;
    if (link.origin === location.origin && !samePage) startBar(() => event.defaultPrevented);
});
document.addEventListener('submit', (event) => startBar(() => event.defaultPrevented && !event.target.dataset.busy));
addEventListener('pageshow', stopBar);

// Without this an iPhone does not show a button as pressed.
document.addEventListener('touchstart', () => {}, { passive: true });

// A form that opens from the bottom stays above the keyboard.
const view = window.visualViewport;
const lift = () => {
    const covered = view.scale === 1 ? innerHeight - view.height - view.offsetTop : 0;
    document.documentElement.style.setProperty('--keyboard', `${Math.max(0, Math.round(covered))}px`);
};
view?.addEventListener('resize', lift);
view?.addEventListener('scroll', lift);
