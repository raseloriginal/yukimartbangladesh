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

// A tap beside an open box closes it, as in a phone app. Not one that shows something only once (data-stay).
const beside = (event) => {
    const box = event.target;
    if (!box.matches?.('dialog[open]:not([data-stay])') || box.querySelector('form[data-busy]')) return false;
    const r = box.getBoundingClientRect(); // its own padding belongs to it
    return event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom;
};
let pressed = null; // where the finger went down: dragging out of the box must not close it
document.addEventListener('pointerdown', (event) => { pressed = beside(event) ? event.target : null; });
document.addEventListener('click', (event) => {
    if (pressed === event.target && beside(event)) event.target.close();
    pressed = null;
});

// On a phone a sheet is pulled down by its top to close it.
let pull = null;
document.addEventListener('pointerdown', (event) => {
    const box = event.target.closest?.('[data-grip]')?.closest('dialog');
    if (!box || box.hasAttribute('data-stay') || event.target.closest('button') || matchMedia('(width >= 1024px)').matches) return;
    pull = { box, from: event.clientY, by: 0, id: event.pointerId };
    box.style.transition = 'none';
});
document.addEventListener('pointermove', (event) => {
    if (event.pointerId !== pull?.id) return;
    pull.by = Math.max(0, event.clientY - pull.from);
    pull.box.style.translate = `0 ${pull.by}px`;
});
const letGo = (event) => {
    if (event.pointerId !== pull?.id) return;
    const { box, by } = pull;
    pull = null;
    box.style.transition = '';
    box.style.translate = '';
    if (event.type === 'pointerup' && by > 90 && !box.querySelector('form[data-busy]')) box.close();
};
document.addEventListener('pointerup', letGo);
document.addEventListener('pointercancel', letGo);

// A form that opens from the bottom stays above the keyboard.
const view = window.visualViewport;
const lift = () => {
    const covered = view.scale === 1 ? innerHeight - view.height - view.offsetTop : 0;
    document.documentElement.style.setProperty('--keyboard', `${Math.max(0, Math.round(covered))}px`);
};
view?.addEventListener('resize', lift);
view?.addEventListener('scroll', lift);
