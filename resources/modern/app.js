// N03/N04: scripts of the rebuilt pages (layouts/modern). Livewire 4 brings Alpine with it, so it is not imported here.
// The shared components work with plain event delegation, so they also work on pages without Livewire and on
// content Livewire adds later.
import * as bootstrap from 'bootstrap';
import 'bootstrap-icons/font/bootstrap-icons.min.css';   // R3d: icons in the top bar (<i class="bi bi-…">)
import { expandDate, shiftDate, toIso, fromIso } from './date-input';
import './tags';
import './search';
import './preferences';
import './inbox';
import './unsaved';   // R1k
import './inbox-panes';   // R5zw
import './inbox-count';   // R5f
import './notes';   // N05
import './preview';   // R4c
import './checks-table';   // A07
import './ariadne-hint';   // AR05
import './senders';   // FR03
import './protocol-history';   // X03

window.bootstrap = bootstrap;

/* ---------- date input (<x-date-input>) ---------- */
const dateField = el => el.closest('[data-date-input]')?.querySelector('input[data-date-value]');

function setDate(input, value) {
    input.value = value;
    input.classList.remove('is-invalid');
    input.dispatchEvent(new Event('input', { bubbles: true }));   // Livewire wire:model / Alpine see the change
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

document.addEventListener('focusout', e => {
    const input = e.target.closest?.('input[data-date-value]');
    if (!input) return;
    const v = expandDate(input.value);
    if (v === null) input.classList.add('is-invalid');
    else if (v !== input.value) setDate(input, v);
    else input.classList.remove('is-invalid');
});

// R1c: a field showing a suggestion (data-fill-placeholder): the first click into it, while empty, puts the suggestion
// there to edit (e.g. the subject taken from an attachment's name)
document.addEventListener('focusin', e => {
    const field = e.target.closest?.('[data-fill-placeholder]');
    if (!field || field.value || !field.placeholder || field.readOnly || field.disabled) return;
    field.value = field.placeholder;
    field.dispatchEvent(new Event('input', { bubbles: true }));
});

// R1b: entering the field selects its text, so typing the day replaces the date (e.g. TAB from the number, then "9")
document.addEventListener('focusin', e => {
    const input = e.target.closest?.('input[data-date-value]');
    if (input && !input.readOnly) input.select();
});

document.addEventListener('keydown', e => {
    const input = e.target.closest?.('input[data-date-value]');
    if (!input || input.readOnly || input.disabled) return;
    // Enter accepts what was typed; ↑ / ↓ move one day, like the ◀ ▶ buttons
    if (e.key === 'Enter') { const v = expandDate(input.value); if (v) { setDate(input, v); } }
    if (e.key === 'ArrowUp' || e.key === 'ArrowDown') { e.preventDefault(); setDate(input, shiftDate(input.value, e.key === 'ArrowUp' ? 1 : -1)); }
});

document.addEventListener('click', e => {
    const btn = e.target.closest?.('[data-date-action]');
    if (!btn) return;
    const input = dateField(btn);
    if (!input || input.readOnly || input.disabled) return;
    const action = btn.dataset.dateAction;
    if (action === 'prev') setDate(input, shiftDate(input.value, -1));
    if (action === 'next') setDate(input, shiftDate(input.value, 1));
    if (action === 'today') setDate(input, shiftDate('', 0));
    if (action === 'calendar') {
        const picker = btn.closest('[data-date-input]').querySelector('input[type=date]');
        picker.value = toIso(input.value);
        try { picker.showPicker(); } catch { picker.click(); }
    }
});

document.addEventListener('change', e => {
    if (e.target.matches?.('[data-date-input] input[type=date]')) {
        const input = dateField(e.target);
        if (e.target.value) setDate(input, fromIso(e.target.value));
        input.focus();
    }
});

/* ---------- pill action buttons (<x-pill-actions>): one row; what doesn't fit goes to the ⋯ menu ---------- */
function layoutPills(bar) {
    const pills = [...bar.querySelectorAll(':scope > .pill-actions-row > .pill')];
    const more = bar.querySelector(':scope > .pill-more');
    const menu = more.querySelector('.dropdown-menu');
    pills.forEach(p => p.classList.remove('d-none'));
    more.classList.add('d-none');
    menu.replaceChildren();
    const row = bar.querySelector(':scope > .pill-actions-row');
    if (row.scrollWidth <= row.clientWidth + 1) return;   // everything fits

    more.classList.remove('d-none');
    // hide pills from the end until the row (plus the ⋯ button) fits
    for (let i = pills.length - 1; i >= 0 && row.scrollWidth > row.clientWidth + 1; i--) {
        pills[i].classList.add('d-none');
        const item = document.createElement('li');
        const a = document.createElement('button');
        a.type = 'button';
        a.className = 'dropdown-item';
        a.textContent = pills[i].textContent.trim();
        a.addEventListener('click', () => pills[i].click());   // the hidden original does the work (link, form submit…)
        item.append(a);
        menu.prepend(item);
    }
}

function initPills(root = document) {
    root.querySelectorAll('[data-pill-actions]:not([data-pill-ready])').forEach(bar => {
        bar.dataset.pillReady = '1';
        new ResizeObserver(() => layoutPills(bar)).observe(bar);
        layoutPills(bar);
    });
}

/* ---------- toasts: window.appToast(message, type, link), Livewire $this->dispatch('toast', message: …, type: …,
   url: …, label: …). Top centre under the top bar; a click anywhere on one closes it (R1e). ---------- */
window.appToast = function (message, type = 'success', link = null) {
    const box = document.getElementById('app-toasts');
    if (!box) return;
    const colour = { success: 'success', error: 'danger', danger: 'danger', warning: 'warning', info: 'info' }[type] ?? 'secondary';
    const el = document.createElement('div');
    el.className = `toast align-items-center text-bg-${colour} border-0`;
    el.setAttribute('role', type === 'error' || type === 'danger' ? 'alert' : 'status');
    el.setAttribute('aria-live', 'polite');
    el.title = 'Κλικ για κλείσιμο';
    el.innerHTML = '<div class="d-flex"><div class="toast-body"></div>'
        + '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Κλείσιμο"></button></div>';
    const body = el.querySelector('.toast-body');
    body.textContent = message;   // text only, never HTML
    // optional link (e.g. the restored file's protocol): same-site addresses only
    if (link?.url && new URL(link.url, location.href).origin === location.origin) {
        const a = document.createElement('a');
        a.href = link.url;
        a.className = 'd-block fw-semibold text-reset mt-1';
        a.textContent = link.label || link.url;
        body.append(a);
    }
    box.append(el);
    const toast = bootstrap.Toast.getOrCreateInstance(el, { delay: type === 'error' || type === 'danger' ? 10000 : 5000 });
    el.addEventListener('click', () => toast.hide());   // a link still opens
    el.addEventListener('hidden.bs.toast', () => el.remove());
    toast.show();
};
window.addEventListener('toast', e => window.appToast(e.detail?.message ?? '', e.detail?.type ?? 'success',
    e.detail?.url ? { url: e.detail.url, label: e.detail.label } : null));

/* ---------- R2x: the list's «Μετάβαση σε»: the row ProtocolList::goTo found is scrolled into view (clear of the fixed
   head) and lit for a moment; its link gets the focus. A ?goto= address is used once. ---------- */
window.addEventListener('list-goto', e => {
    const id = String(e.detail?.id ?? '');
    // R2za: a missing number: its «ΚΕΝΟ» row (drawn right after the protocol `id`)
    const gap = e.detail?.gap ? String(e.detail.gap) : '';
    const show = (tries = 0) => {
        const row = document.querySelector(gap ? `tr.gap-row[data-gap="${CSS.escape(gap)}"]` : `.protocol-row[data-id="${CSS.escape(id)}"]`);
        if (!row) { if (tries < 60) requestAnimationFrame(() => show(tries + 1)); return; }   // the new page not drawn yet
        row.scrollIntoView({ block: 'center' });
        row.classList.remove('goto-flash');
        void row.offsetWidth;   // the same row again: restart the light
        row.classList.add('goto-flash');
        row.querySelector(gap ? 'a.gap-create' : 'a.stretched-link-row')?.focus({ preventScroll: true });
        clearTimeout(row.gotoTimer);
        row.gotoTimer = setTimeout(() => row.classList.remove('goto-flash'), 3500);
    };
    show();
    const address = new URL(location.href);
    if (address.searchParams.has('goto')) {
        address.searchParams.delete('goto');
        history.replaceState(history.state, '', address);
    }
});

/* ---------- confirm dialog: any button/link/form with data-confirm="question" ---------- */
let pendingConfirm = null;

function askConfirm(message, onYes, yesLabel) {
    const modal = document.getElementById('app-confirm');
    if (!modal) { if (window.confirm(message)) onYes(); return; }
    modal.querySelector('[data-confirm-message]').textContent = message;
    modal.querySelector('[data-confirm-yes]').textContent = yesLabel || 'Ναι';
    pendingConfirm = onYes;
    bootstrap.Modal.getOrCreateInstance(modal).show();
}

document.addEventListener('click', e => {
    const yes = e.target.closest?.('#app-confirm [data-confirm-yes]');
    if (yes) {
        const run = pendingConfirm;
        pendingConfirm = null;
        bootstrap.Modal.getInstance(document.getElementById('app-confirm'))?.hide();
        if (run) run();
        return;
    }
    const el = e.target.closest?.('a[data-confirm], button[data-confirm]');
    if (!el || el.dataset.confirmed) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    askConfirm(el.dataset.confirm, () => {
        el.dataset.confirmed = '1';
        el.click();                       // runs the normal action (link, submit, Livewire wire:click)
        delete el.dataset.confirmed;
    }, el.dataset.confirmYes);
}, true);

// capture phase: runs before the form's own submit handlers (AJAX, Livewire wire:submit), which only see the
// re-submitted event after "Ναι"
document.addEventListener('submit', e => {
    const form = e.target;
    if (!form.matches?.('form[data-confirm]') || form.dataset.confirmed) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    const submitter = e.submitter ?? undefined;
    askConfirm(form.dataset.confirm, () => { form.dataset.confirmed = '1'; form.requestSubmit(submitter); delete form.dataset.confirmed; }, form.dataset.confirmYes);
}, true);

/* ---------- start ---------- */
function init() {
    initPills();
    document.querySelectorAll('#app-toasts [data-toast-message]').forEach(t => {
        window.appToast(t.dataset.toastMessage, t.dataset.toastType);
        t.remove();
    });
}
document.addEventListener('DOMContentLoaded', init);
document.addEventListener('livewire:navigated', init);
document.addEventListener('livewire:init', () => {
    window.Livewire?.hook?.('morph.updated', ({ el }) => initPills(el.parentElement ?? document));
});

// exposed for the browser tests of the shared date rules
window.appDate = { expandDate, shiftDate };

/* review of R2i: a row over the whole list (ΚΕΝΟ, "no protocols") spans only the columns shown on this screen. Spanning
   the hidden ones too made the fixed-width table count them, and they took the subject's room. */
function fitFullRows(root = document) {
    root.querySelectorAll?.('table').forEach(table => {
        const cells = table.querySelectorAll('[data-full-row]');
        if (!cells.length) return;
        const shown = [...(table.tHead?.rows[0]?.cells ?? [])].filter(th => getComputedStyle(th).display !== 'none').length;
        if (shown) cells.forEach(td => { td.colSpan = shown; });
    });
}
// the content's width, not only the window's: the narrow page width (Πλάτος σελίδας) hides columns too (review of R2i)
document.addEventListener('DOMContentLoaded', () => {
    fitFullRows();
    const main = document.querySelector('main');
    if (main && window.ResizeObserver) new ResizeObserver(() => fitFullRows()).observe(main);
});
window.addEventListener('resize', () => fitFullRows());
document.addEventListener('livewire:init', () => window.Livewire.hook('morph.updated', () => fitFullRows()));

/* R2: height of the sticky top bar, for headers that stick right under it (.table-sticky) */
function measureTopbar() {
    const bar = document.querySelector('.app-topbar');
    if (bar) document.documentElement.style.setProperty('--app-topbar-height', `${bar.getBoundingClientRect().height}px`);
}
window.addEventListener('load', measureTopbar);
window.addEventListener('resize', measureTopbar);

/*
 * R2t (owner, 2026-11-27): the list's head stays under the top bar; its height (it changes: the gaps notice, a narrower
 * window, a re-render) puts the table's column titles right under it. 0 where it does not stay (small or low screens).
 * While it is stuck it casts a thin shadow over the rows going under it.
 */
const listHeadsWatched = new WeakSet();   // a re-render keeps the element: watched once (Livewire drops data-* set here)
const listHeadSize = window.ResizeObserver ? new ResizeObserver(() => measureListHead()) : null;
function measureListHead() {
    const head = document.getElementById('list-head');
    const stays = head && getComputedStyle(head).position === 'sticky';
    document.documentElement.style.setProperty('--list-head-height', `${stays ? head.getBoundingClientRect().height : 0}px`);
}
function listHeadStuck() {
    const head = document.getElementById('list-head');
    if (!head) return;
    const style = getComputedStyle(head);
    head.classList.toggle('is-stuck', style.position === 'sticky' && window.scrollY > 0
        && head.getBoundingClientRect().top <= (parseFloat(style.top) || 0) + 0.5);
}
function watchListHead() {
    const head = document.getElementById('list-head');
    if (head && !listHeadsWatched.has(head)) {
        listHeadsWatched.add(head);
        listHeadSize?.observe(head);
    }
    measureListHead();
    listHeadStuck();
}
window.addEventListener('resize', measureListHead);
window.addEventListener('scroll', listHeadStuck, { passive: true });
document.addEventListener('DOMContentLoaded', watchListHead);
document.addEventListener('livewire:navigated', watchListHead);
document.addEventListener('livewire:init', () => window.Livewire.hook('morph.updated', ({ el }) => { if (el.id === 'list-head') watchListHead(); }));

// R2m (owner, 2026-11-25): ↻ next to «Λίστα» refreshes the list (ProtocolList listens for «list-refresh»); the round ↑ at
// the bottom right goes back to the top of the page
document.addEventListener('click', (e) => {
    const refresh = e.target.closest?.('[data-list-refresh]');
    if (refresh) {
        window.Livewire?.dispatch('list-refresh');
        refresh.classList.remove('spinning');
        void refresh.offsetWidth;   // restart the turn
        refresh.classList.add('spinning');
        return;
    }
    if (e.target.closest?.('[data-scroll-top]')) {
        const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.scrollTo({ top: 0, behavior: smooth ? 'smooth' : 'instant' });
    }
});

// R1l (owner, 2026-11-25): the protocol form's «Αποθήκευση» refused (e.g. no Φάκελος for a protocol with files): the
// first field marked wrong is brought into view with the cursor in it, as in the inbox (R5r); without one in view, the
// first error message on the page (R1t: or a warning marked data-refused, e.g. a new protocol without a folder)
function showFormError() {
    const visible = (el) => el.offsetParent !== null;
    const field = [...document.querySelectorAll('main .is-invalid')].find(visible);
    const target = field ?? [...document.querySelectorAll('main .invalid-feedback, main .alert-danger, main .text-danger, main [data-refused]')].find(visible);
    if (!target) return;
    const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    target.scrollIntoView({ block: 'center', behavior: smooth ? 'smooth' : 'instant' });
    const focusable = target.matches('input, textarea, select') ? target : target.querySelector?.('input, textarea, select');
    focusable?.focus({ preventScroll: true });
}
document.addEventListener('livewire:init', () => {
    window.Livewire.on('form-refused', () => requestAnimationFrame(() => requestAnimationFrame(showFormError)));   // after the page is updated
});

// R1s (owner, 2026-12-01): an e-mail file (.eml) chosen or dropped in a new protocol filled the form in (R1r): the note
// that says what was filled in is at the top of the form, often out of sight while the files are dropped further down
document.addEventListener('livewire:init', () => {
    window.Livewire.on('form-email-filled', () => requestAnimationFrame(() => requestAnimationFrame(() => {
        const note = document.getElementById('email-filled');
        if (!note) return;
        const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        note.scrollIntoView({ block: 'center', behavior: smooth ? 'smooth' : 'instant' });
    })));
});

/*
 * R1q (owner, 2026-11-27): the protocol form starts where typing starts: the number (its own autofocus), otherwise the
 * date when it may be changed. Only when nothing has the focus yet (a click is never undone). Never Φάκελος: its list
 * opens on focus and would cover the fields below it.
 */
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('protocol-form');
    if (!form || (document.activeElement && document.activeElement !== document.body)) return;
    const first = ['#f-protocolnum', '#f-protocoldate']
        .map((s) => form.querySelector(s))
        .find((el) => el && el.matches('input, textarea') && !el.readOnly && !el.disabled && !el.closest('fieldset:disabled') && el.offsetParent !== null);
    first?.focus({ preventScroll: true });
});
