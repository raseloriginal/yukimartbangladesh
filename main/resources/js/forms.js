import { refresh } from './refresh';
import { startBar, stopBar } from './smooth';
import { $, $$, T, uuid } from './util';

const keys = new WeakMap();

/** One key per thing being saved. It stays the same on a retry, so the server never records twice. */
const keyFor = (form) => keys.get(form) ?? keys.set(form, form.dataset.key || uuid()).get(form);

/** The person chose something else in this form: the next send is a new thing. */
export const forgetKey = (form) => keys.delete(form);

export function clearErrors(form) {
    $$('[data-error]', form).forEach((el) => { el.hidden = true; });
    $$('[aria-invalid]', form).forEach((el) => el.removeAttribute('aria-invalid'));
}

export function showError(form, message, field = null) {
    // lat and cost.3 become lat and cost[3]
    const name = field?.replace(/\.(\w+)/g, '[$1]');
    const slot = (name && $(`[data-error="${CSS.escape(name)}"]`, form)) || (field && $(`[data-error="${field.split('.')[0]}"]`, form)) || $('[data-error=""]', form);
    if (!slot) return;
    $('[data-message]', slot).textContent = message;
    slot.hidden = false;
    const input = name && form.elements[name];
    if (input instanceof HTMLElement) input.setAttribute('aria-invalid', 'true');
    slot.scrollIntoView({ block: 'nearest' });
}

/** Sends the form. On any failure everything typed stays where it is. */
async function send(form, button) {
    if (form.dataset.busy) return;
    clearErrors(form);
    const event = new CustomEvent('form:data', { cancelable: true, detail: new FormData(form, button) });
    if (!form.dispatchEvent(event)) return;
    const data = event.detail;
    data.set('_key', keyFor(form));

    form.dataset.busy = '1';
    startBar();
    let label = button?.innerHTML;
    if (button) {
        button.disabled = true;
        button.textContent = T[form.dataset.busyText] ?? T.saving;
    }
    let leaving = false;
    let go = null;
    try {
        const reply = await fetch(form.action, {
            method: 'POST',
            body: data,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': $('meta[name=csrf-token]').content },
        });
        const json = await reply.json().catch(() => ({}));
        if (reply.ok) {
            keys.delete(form);
            form.dataset.saved = '1';
            form.dispatchEvent(new CustomEvent('form:ok'));
            if (json.login) {
                form.closest('dialog')?.close();
                showLogin(json.login);
            } else if (json.go) {
                leaving = true;
                go = json.go;
            } else {
                form.dispatchEvent(new CustomEvent('form:saved', { detail: json }));
            }
            return;
        }
        const status = { 401: T.logged_out, 403: T.forbidden, 413: T.too_big, 419: T.expired }[reply.status];
        const fields = Object.entries(json.errors ?? {});
        if (reply.status === 422 && fields.length) {
            fields.reverse().forEach(([field, [message]]) => showError(form, message, field));
        } else {
            showError(form, status ?? (reply.status === 422 ? json.message : T.failed));
        }
        form.dispatchEvent(new CustomEvent('form:failed', { detail: json }));
    } catch {
        showError(form, T[form.dataset.offlineText] ?? T.offline);
        form.dispatchEvent(new CustomEvent('form:failed', { detail: {} }));
        if ('again' in form.dataset) label = T.again;
    } finally {
        delete form.dataset.busy;
        if (!leaving) stopBar();
        if (button && !leaving) {
            button.disabled = false;
            button.innerHTML = label;
        }
        // Here and not after the block: the "return" above leaves the function.
        if (go) show(form, go);
    }
}

/** After a save. The same page is brought up to date where it is; any other one is opened. */
async function show(form, go) {
    const to = new URL(go, location.href);
    // On a computer a list and the chosen line are one page: /dues and /dues/5.
    const same = to.pathname === location.pathname
        || (matchMedia('(width >= 1024px)').matches && to.pathname.startsWith(`${location.pathname}/`) && /\/\d+$/.test(to.pathname));
    if (same) {
        form.dataset.busy = '1'; // no second tap on the old numbers
        form.closest('dialog')?.close();
        // What was sent is now what the server says, not what was typed.
        const sent = [...form.elements].filter((el) => el.name || 'old' in el.dataset);
        if (await refresh(to.pathname === location.pathname ? location.href : go)) {
            sent.forEach((el) => {
                if (el.tagName === 'SELECT') [...el.options].forEach((o) => { o.selected = o.defaultSelected; });
                else if (el.type === 'checkbox' || el.type === 'radio') el.checked = el.defaultChecked;
                else if (el.type !== 'file' && el.type !== 'hidden') el.value = el.defaultValue;
            });
            delete form.dataset.busy;
            stopBar();
            document.dispatchEvent(new CustomEvent('form:shown'));
            return;
        }
    }
    location.assign(go);
}

/** The password is shown once. Closing reloads the page behind it. */
function showLogin(login) {
    const dialog = $('#login-details');
    const page = !(dialog instanceof HTMLDialogElement); // the admin sees it on the page itself
    for (const [name, value] of Object.entries(login)) {
        const slot = $(`[data-login="${name}"]`, dialog);
        if (slot) slot.textContent = value;
    }
    $('[data-copy]', dialog).onclick = async () => {
        const lines = $$('[data-copy-row]', dialog).map((row) => [...row.children].map((c) => c.textContent.trim()).join(': '));
        const note = $('[data-copied]', dialog);
        try {
            await navigator.clipboard.writeText(lines.join('\n'));
            note.textContent = T.copied;
        } catch {
            note.textContent = T.copy_failed;
        }
    };
    if (page) {
        $('[data-before-login]').hidden = true;
        dialog.hidden = false;
        $('[data-areas-link]', dialog).href = login.areas_url;
        $('[data-assign-link]', dialog).href = login.assign_url;
        scrollTo(0, 0);
        return;
    }
    dialog.addEventListener('close', async () => { if (!(await refresh())) location.reload(); }, { once: true });
    dialog.showModal();
}

/** Puts values into a dialog's form: inputs by name, and [data-text] elements. */
function fill(dialog, button) {
    const form = $('form', dialog);
    const values = JSON.parse(button.dataset.fill ?? '{}');
    if (form) {
        form.reset();
        clearErrors(form);
        keys.delete(form);
        if (button.dataset.action) form.action = button.dataset.action;
        for (const [name, value] of Object.entries(values)) {
            const input = form.elements[name];
            if (!input) continue;
            if (input instanceof RadioNodeList && input[0]?.type === 'checkbox') {
                [...input].forEach((box) => { box.checked = value.map(String).includes(box.value); });
            } else if (input.type === 'checkbox') {
                input.checked = Boolean(value);
            } else {
                input.value = value ?? '';
            }
        }
    }
    $$('[data-text]', dialog).forEach((el) => { el.textContent = values[el.dataset.text] ?? el.dataset.default ?? ''; });
    $$('[data-only]', dialog).forEach((el) => { el.hidden = el.dataset.only !== (button.dataset.mode ?? 'add'); });
    dialog.dispatchEvent(new CustomEvent('dialog:filled', { detail: values }));
}

document.addEventListener('submit', (event) => {
    if (event.target.matches('form[data-ajax]')) {
        event.preventDefault();
        send(event.target, event.submitter);
    }
});

document.addEventListener('click', (event) => {
    const open = event.target.closest('[data-open]');
    if (open) {
        const dialog = document.getElementById(open.dataset.open);
        dialog.showModal();
        fill(dialog, open);
    }
    if (event.target.closest('[data-close]')) event.target.closest('dialog').close();

    const eye = event.target.closest('[data-eye]');
    if (eye) {
        const input = eye.previousElementSibling;
        input.type = input.type === 'password' ? 'text' : 'password';
        eye.setAttribute('aria-pressed', input.type === 'text');
    }
});

document.addEventListener('change', (event) => {
    if (event.target.matches('form[data-ajax] input[type=radio]')) clearErrors(event.target.form);
    if (event.target.matches('[data-auto-submit]')) event.target.form.requestSubmit();
});

