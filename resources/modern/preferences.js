// R3d: the user's own screen choices (App\Support\UserPreferences), saved with the account.
// <button data-preference="width" data-value="narrow" data-url="/preferences" aria-pressed="false">: a click saves the
// choice and applies it at once; the buttons of the same choice show which one is on (aria-pressed).
const token = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/** Saves one choice; resolves to true when the server kept it. */
export async function savePreference(url, key, value) {
    try {
        const r = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token(), Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ key, value }),
        });
        return r.ok;
    } catch {
        return false;
    }
}

const apply = {
    width: value => {
        document.body.classList.toggle('layout-narrow', value === 'narrow');
        document.querySelectorAll('[data-width-steps]').forEach(showWidth);   // R3j
    },
    // R3e: the links to the home page (brand, Λίστα) lead to the new one at once
    home: (value, btn) => document.querySelectorAll('[data-home-link]').forEach(a => { a.href = btn.dataset.home; }),
    // R5q: an open inbox is drawn again with the chosen look
    envelope: () => window.Livewire?.dispatch('envelope-changed'),
    // HD01: the holiday touch on or off: the inbox drawn again (the same event: from the cache, not the mail server)
    season: () => window.Livewire?.dispatch('envelope-changed'),
    // R3m: an open inbox is listed again in the chosen order, from the first page
    inboxOrder: () => {
        if (!window.Livewire) return;
        waitForInbox();
        window.Livewire.dispatch('inbox-order-changed');
    },
    // R5zb: the e-mail below or beside its form: the page marks the choice at once (the note under ⚙ follows it) and
    // the inbox is drawn again (from the cache) with or without the pane
    inboxMail: (value) => {
        document.querySelector('.inbox-page')?.classList.toggle('inbox-beside', value === 'beside');
        window.dispatchEvent(new CustomEvent('inbox-pane', { detail: { uid: null } }));   // a preview over the pane closes
        window.Livewire?.dispatch('inbox-mail-changed');
    },
};

// R3q (owner, 2026-12-11): the inbox in a new order can take seconds: a notice from the click until Livewire answers
const reordering = show => {
    const el = document.getElementById('inbox-reordering');
    if (el) el.style.setProperty('display', show ? 'flex' : 'none', 'important');
};
let reorderPending = false;
function waitForInbox() {
    reorderPending = true;
    if (waitForInbox.hooked) return;
    waitForInbox.hooked = true;
    window.Livewire.hook('commit', ({ succeed, fail }) => {
        if (!reorderPending) return;
        const done = () => { reorderPending = false; reordering(false); };
        succeed(() => queueMicrotask(done));
        fail(done);
    });
}

document.addEventListener('click', async e => {
    const btn = e.target.closest?.('[data-preference]');
    if (!btn) return;
    const { preference: key, value, url } = btn.dataset;
    const reorder = key === 'inboxOrder' && btn.getAttribute('aria-pressed') !== 'true' && !!document.getElementById('inbox-reordering');
    if (reorder) reordering(true);
    if (!(await savePreference(url, key, value))) {
        if (reorder) reordering(false);
        window.appToast?.('Η επιλογή δεν αποθηκεύτηκε. Δοκιμάστε ξανά.', 'danger');
        return;
    }
    document.querySelectorAll(`[data-preference="${key}"]`).forEach(b => b.setAttribute('aria-pressed', String(b.dataset.value === value)));
    apply[key]?.(value, btn);
});

// R1za (owner, 2026-12-08): Μία / Δύο στήλες of the protocol page are under ⚙ (Livewire actions of the form); the menu is
// wire:ignore, so the check moves when the form says which is on (after setColumns or resetLayout)
window.addEventListener('form-columns', e => {
    const columns = String(e.detail?.columns ?? '');
    document.querySelectorAll('[data-form-columns]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.formColumns === columns)));
});

// R3j (owner, 2026-11-25): under «Στενό, στο κέντρο», − / + make the narrow page narrower or wider (steps of
// data-step rem, data-min…data-max) and ↺ goes back to the default (about half the screen); saved with the account
// (narrowWidth; null = the default). The label says how much of the window the page takes. The menu stays open.
const rem = () => parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;

/** the narrow page's width now, in rem (the user's own, or the default as it is on this screen) */
function currentWidth() {
    const own = parseFloat(document.body.style.getPropertyValue('--narrow-width'));
    if (own) return own;
    const main = document.querySelector('main');
    const max = main ? parseFloat(getComputedStyle(main).maxWidth) : NaN;
    return Number.isFinite(max) ? max / rem() : Math.max(60, window.innerWidth / 2 / rem());
}

function showWidth(group) {
    const { min, max } = group.dataset;
    const w = currentWidth();
    const px = Math.min(w * rem(), window.innerWidth);
    group.querySelector('.width-steps-value').textContent = `${Math.round(px / window.innerWidth * 100)}%`;
    group.querySelector('[data-width-step="-1"]').disabled = w <= Number(min);
    group.querySelector('[data-width-step="1"]').disabled = w >= Number(max) || w * rem() >= window.innerWidth;
    group.querySelector('[data-width-step="0"]').disabled = !document.body.style.getPropertyValue('--narrow-width');
}

let widthTimer = null;
function stepWidth(group, direction) {
    const [min, max, step] = ['min', 'max', 'step'].map(k => Number(group.dataset[k]));
    let value = null;
    if (direction) {
        const near = min + Math.round((currentWidth() - min) / step) * step;   // the default may sit between two steps
        value = Math.min(max, Math.max(min, near + direction * step));
        document.body.style.setProperty('--narrow-width', `${value}rem`);
    } else {
        document.body.style.removeProperty('--narrow-width');
    }
    showWidth(group);
    clearTimeout(widthTimer);   // several clicks in a row: one save, of the last width
    widthTimer = setTimeout(async () => {
        if (!(await savePreference(group.dataset.url, 'narrowWidth', value))) {
            window.appToast?.('Το πλάτος δεν αποθηκεύτηκε. Δοκιμάστε ξανά.', 'danger');
        }
    }, 400);
}

function bindWidthSteps() {
    document.querySelectorAll('[data-width-steps]:not([data-bound])').forEach(group => {
        group.dataset.bound = '1';
        group.addEventListener('click', e => {
            e.stopPropagation();   // Bootstrap would close the menu: keep it open to see the page change
            const btn = e.target.closest('[data-width-step]');
            if (btn && !btn.disabled) stepWidth(group, Number(btn.dataset.widthStep));
        });
        showWidth(group);
    });
}
document.addEventListener('DOMContentLoaded', bindWidthSteps);
document.addEventListener('livewire:navigated', bindWidthSteps);
document.addEventListener('shown.bs.dropdown', () => document.querySelectorAll('[data-width-steps]').forEach(showWidth));

// R3l (owner, 2026-11-30): the ⓘ of each section under ⚙ explains it (a Bootstrap tooltip, made on first hover or focus);
// closing the menu closes an open tooltip too
document.addEventListener('mouseover', showTip);
document.addEventListener('focusin', showTip);
function showTip(e) {
    const el = e.target.closest?.('[data-pref-tip]');
    if (!el || !window.bootstrap || window.bootstrap.Tooltip.getInstance(el)) return;
    window.bootstrap.Tooltip.getOrCreateInstance(el, { customClass: 'page-prefs-tooltip' }).show();
}
document.addEventListener('hide.bs.dropdown', e => {
    e.target.closest?.('.page-prefs')?.querySelectorAll('[data-pref-tip]').forEach(el => window.bootstrap?.Tooltip.getInstance(el)?.hide());
});
