// R5zw (owner, 2026-12-22): the borders between the inbox's columns (partials/inbox-divider: the list | the forms | the e-mail)
// are dragged, or moved with ← →; double click or Enter: the original width. Saved with the user's account as a share of the
// page's width, so it fits another screen, and drawn by the server (<body>'s variables, outside what Livewire redraws).
import { savePreference } from './preferences';
import { keepInPlace } from './inbox';

const PANES = { list: { variable: '--inbox-list', key: 'inboxListWidth' }, mail: { variable: '--inbox-mail', key: 'inboxMailWidth' } };
// as app.scss (inbox-list-width, inbox-mail-width): rem, except the list's largest share
const LIMITS = { list: 12, listShare: 0.35, mail: 20, form: 25 };

const rem = () => parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
const width = (el) => (el && el.offsetParent !== null ? el.getBoundingClientRect().width : 0);

/** where a border is now and how far it may go: the width of its column in px */
function measure(pane) {
    const layout = document.querySelector('.inbox-layout');
    const total = layout.getBoundingClientRect().width;
    const [list, mail] = [width(layout.querySelector('.inbox-aside')), width(layout.querySelector('.inbox-reading'))];
    const least = LIMITS[pane] * rem();
    const most = total - LIMITS.form * rem() - (pane === 'list' ? mail : list);
    return { total, now: pane === 'list' ? list : mail, least, most: Math.max(least, pane === 'list' ? Math.min(most, total * LIMITS.listShare) : most) };
}

const fit = (px, m) => Math.min(m.most, Math.max(m.least, px));

function tell(divider) {
    const m = measure(divider.dataset.pane);
    for (const [k, v] of [['valuenow', m.now], ['valuemin', m.least], ['valuemax', m.most]]) divider.setAttribute(`aria-${k}`, String(Math.round(v / m.total * 100)));
}

/** the width of a column, null = the original; the form being worked on stays where it is on the screen */
function apply(pane, share) {
    const form = document.querySelector('.inbox-message.is-in-pane');
    const top = form?.getBoundingClientRect().top;
    if (share === null) document.body.style.removeProperty(PANES[pane].variable);
    else document.body.style.setProperty(PANES[pane].variable, `${share / 10}%`);
    // after this event: keepInPlace lets go at the next key, and a listener added now would still hear this one
    if (form) setTimeout(() => keepInPlace(form, top));
    window.dispatchEvent(new Event('resize'));   // a file's preview over the e-mail and the HTML frames follow
    document.querySelectorAll('.inbox-divider').forEach(tell);
    const reset = document.getElementById('inbox-widths-reset');
    if (reset) reset.disabled = !Object.values(PANES).some(({ variable }) => document.body.style.getPropertyValue(variable));
}

// one after the other: two at once would each write the user's choices without the other's
let saving = Promise.resolve();
const keyTimers = {};   // a pane's save waiting for the next arrow key; any newer save of that pane takes its place
function save(url, pane, share) {
    clearTimeout(keyTimers[pane]);
    saving = saving.then(async () => {
        if (!(await savePreference(url, PANES[pane].key, share))) window.appToast?.('Το πλάτος δεν αποθηκεύτηκε. Δοκιμάστε ξανά.', 'danger');
    });
}

let drag = null;
function stop() {
    if (!drag) return null;
    const ended = drag;
    drag = null;
    ended.guide.remove();
    document.body.classList.remove('inbox-resizing');
    window.removeEventListener('keydown', escape, true);
    return ended;
}
function escape(e) {
    if (e.key !== 'Escape') return;
    e.stopPropagation();
    stop();
}
document.addEventListener('pointerdown', (e) => {
    const divider = e.target.closest?.('.inbox-divider');
    if (!divider || e.button !== 0) return;
    const pane = divider.dataset.pane;
    const m = measure(pane);
    const guide = document.createElement('div');
    guide.className = 'inbox-divider-guide';
    const box = divider.getBoundingClientRect();
    const edge = box.left + box.width / 2;
    drag = { divider, pane, m, guide, from: e.clientX, to: m.now, id: e.pointerId,
        // the list grows to the right, the e-mail to the left
        move(x) {
            const by = x - this.from;
            this.to = fit(m.now + (pane === 'list' ? by : -by), m);
            guide.style.transform = `translateX(${edge + (pane === 'list' ? this.to - m.now : m.now - this.to)}px)`;
        } };
    drag.move(e.clientX);
    document.body.append(guide);
    document.body.classList.add('inbox-resizing');
    divider.setPointerCapture?.(e.pointerId);
    window.addEventListener('keydown', escape, true);
});
document.addEventListener('pointermove', (e) => { if (drag && e.pointerId === drag.id) drag.move(e.clientX); });
document.addEventListener('pointerup', (e) => {
    if (!drag || e.pointerId !== drag.id) return;
    const { divider, pane, m, to } = stop();
    if (Math.abs(to - m.now) < 2) return;   // a click, or back where it was
    const share = Math.round(to / m.total * 1000);
    apply(pane, share);
    save(divider.dataset.url, pane, share);
});
document.addEventListener('pointercancel', stop);
document.addEventListener('dblclick', (e) => {
    const divider = e.target.closest?.('.inbox-divider');
    if (divider) original(divider.dataset.url, [divider.dataset.pane]);
});

function original(url, panes) {
    panes.filter((pane) => document.body.style.getPropertyValue(PANES[pane].variable)).forEach((pane) => {
        apply(pane, null);
        save(url, pane, null);
    });
}
document.addEventListener('click', (e) => {
    const reset = e.target.closest?.('#inbox-widths-reset');
    if (reset) original(reset.dataset.url, Object.keys(PANES));
});

document.addEventListener('keydown', (e) => {
    const divider = e.target.closest?.('.inbox-divider');
    if (!divider || e.ctrlKey || e.altKey || e.metaKey) return;
    const { pane, url } = divider.dataset;
    if (e.key === 'Enter') {
        e.preventDefault();
        original(url, [pane]);
    } else if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
        e.preventDefault();
        const m = measure(pane);
        const by = (e.key === 'ArrowRight' ? 1 : -1) * (pane === 'list' ? 1 : -1) * rem();
        const share = Math.round(fit(m.now + by, m) / m.total * 1000);
        apply(pane, share);
        clearTimeout(keyTimers[pane]);   // several presses: one save, of the last width
        keyTimers[pane] = setTimeout(() => save(url, pane, share), 500);
    }
});
document.addEventListener('focusin', (e) => { if (e.target.matches?.('.inbox-divider')) tell(e.target); });
