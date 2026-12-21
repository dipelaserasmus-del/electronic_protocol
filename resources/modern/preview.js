// R4c: the preview modal (partials/preview-modal.blade.php). A 👁 button (<x-preview-button>) opens its file; ‹ › and
// the arrow keys go through the buttons of the same group (a protocol's files, an e-mail's attachments), wrapping round.
// PDFs: the browser's viewer; images: <img>; text, Word, spreadsheets: the page converted on the server, in a frame with
// an empty sandbox (no scripts, no forms, no navigation, its own origin); other types: a message and the download.
import { Modal } from 'bootstrap';
import { savePreference } from './preferences';

const read = (button) => ({
    kind: button.dataset.previewKind,
    src: button.dataset.previewSrc,
    download: button.dataset.previewDownload,
    name: button.dataset.previewName || 'αρχείο',
    stampInFile: button.dataset.previewStamp === 'in-file',   // R4f
    stampable: button.dataset.previewStampable === '1',       // R5t: «Με σφραγίδα» only where a stamp can be put
    stampLater: button.dataset.previewStampLater === '1',     // R5z: greyed out until the e-mail has a protocol number
    place: button.dataset.previewPlace ?? '',                 // R4n: the stamp's place on this file
    placeUrl: button.dataset.previewPlaceUrl ?? '',
    opaque: button.dataset.previewOpaque === '1',             // R4p: the stamp opaque on this file
    button,
});

let items = [];
let index = 0;
let stampVersion = 0;
let saving = false;   // R4n: a stamp place (R4p: or its opacity) being saved

const $ = (id) => document.getElementById(id);

function frame(src, title, sandboxed) {
    const f = document.createElement('iframe');
    if (sandboxed) f.setAttribute('sandbox', '');   // nothing allowed
    f.className = 'preview-frame';
    f.title = title;
    f.src = src;
    return f;
}

function message(text, download) {
    const box = document.createElement('div');
    box.className = 'preview-message text-center text-body-secondary';
    const p = document.createElement('p');
    p.textContent = text;
    const a = document.createElement('a');
    a.className = 'btn btn-primary rounded-pill';
    a.href = download;
    a.setAttribute('download', '');
    a.textContent = 'Λήψη του αρχείου';
    box.append(p, a);
    return box;
}

function show() {
    const item = items[index];
    const body = $('preview-body');
    $('preview-title').textContent = item.name;
    $('preview-title').title = item.name;
    $('preview-count').textContent = items.length > 1 ? `${index + 1} από ${items.length}` : '';
    document.querySelectorAll('[data-preview-step]').forEach((b) => { b.hidden = items.length < 2; });
    $('preview-download').href = item.download;
    $('preview-note').hidden = !['word', 'sheet'].includes(item.kind);
    $('preview-stamp-note').hidden = !item.stampInFile;
    if ($('preview-stamp')) $('preview-stamp').hidden = !item.stampable;
    if ($('preview-stamp-later')) $('preview-stamp-later').hidden = item.stampable || !item.stampLater;
    showPlace(item);
    body.dataset.kind = item.kind;

    let content;
    // R4f: a fresh copy after «Με σφραγίδα» changes (the address is the same)
    // R4o: pictures take the stamp too, so they are fetched again in the same way
    const fresh = item.src && ['pdf', 'image'].includes(item.kind);
    const src = fresh ? `${item.src}${item.src.includes('?') ? '&' : '?'}v=${stampVersion}` : item.src;
    if (!item.src) {
        content = message('Η προεπισκόπηση δεν υποστηρίζεται για αυτό το είδος αρχείου.', item.download);
    } else if (item.kind === 'image') {
        content = document.createElement('img');
        content.className = 'preview-image';
        content.alt = item.name;
        content.src = src;
    } else {
        content = frame(src, item.name, item.kind !== 'pdf');   // Chrome does not show a PDF in a sandboxed frame
    }
    body.replaceChildren(content);
}

// R4n: ↖ ↑ ↗ for a file that takes the stamp, while «Με σφραγίδα» is on; the file's place pressed.
// R4p: next to them, see-through / opaque, in the same way
function showPlace(item) {
    const stampOn = document.querySelector('[data-stamp-toggle]')?.checked ?? false;
    const visible = item.stampable && item.placeUrl && stampOn;
    const press = (b, on) => { b.classList.toggle('active', on); b.setAttribute('aria-pressed', String(on)); };
    const group = $('preview-place');
    if (group) {
        group.hidden = !visible;
        group.querySelectorAll('[data-stamp-place]').forEach((b) => press(b, b.dataset.stampPlace === item.place));
    }
    const opacity = $('preview-opacity');
    if (opacity) {
        opacity.hidden = !visible;
        opacity.querySelectorAll('[data-stamp-opaque]').forEach((b) => press(b, (b.dataset.stampOpaque === '1') === item.opaque));
    }
    // R5zf: a Word file is shown converted and without the stamp; the stamp is in the file «Λήψη» gives
    const word = $('preview-word-stamp-note');
    if (word) word.hidden = !(item.stampable && stampOn && !['pdf', 'image'].includes(item.kind));
}

function step(by) {
    if (items.length < 2) return;
    index = (index + by + items.length) % items.length;
    show();
}

/*
 * R5zb (owner, 2026-12-08): a 👁 in the inbox's pane (the e-mail beside its form) opens the preview over the pane, not
 * over the page: no backdrop, the page still scrolls and the form beside it can be filled in; ← → and Esc as before.
 * The same window (one Bootstrap Modal, made again when the way changes); its place follows the pane.
 */
const pane = () => document.querySelector('.inbox-reading .inbox-pane');
let docked = false;
let opener = null;   // the 👁 that opened the docked preview: the keyboard goes back there when it closes

function placeDock() {
    const box = pane()?.getBoundingClientRect();
    const modal = $('preview-modal');
    if (!box || !modal || box.width === 0) return;
    // R5zq (owner, 2026-12-18): below the e-mail's bar and subject, which stay in view: whose file this is
    const head = [...pane().querySelectorAll('.inbox-pane-mail')].find((s) => s.offsetParent !== null)
        ?.querySelector('.inbox-pane-subject')?.getBoundingClientRect();
    const top = head && head.bottom > box.top && head.bottom < box.bottom - 120 ? head.bottom : box.top;
    for (const [k, v] of Object.entries({ left: box.left, top, width: box.width, height: box.bottom - top })) {
        modal.style.setProperty(`--dock-${k}`, `${Math.round(v)}px`);
    }
}

/** Bootstrap stops the page scrolling under a modal (and pads it for the scrollbar): not under the docked one */
function freeScroll() {
    document.body.classList.remove('modal-open');
    for (const el of [document.body, ...document.querySelectorAll('.fixed-top, .fixed-bottom, .is-fixed, .sticky-top')]) {
        for (const [prop, key] of [['overflow', 'bsOverflow'], ['padding-right', 'bsPaddingRight'], ['margin-right', 'bsMarginRight']]) {
            if (key in el.dataset) { el.style.setProperty(prop, el.dataset[key]); delete el.dataset[key]; } else el.style.removeProperty(prop);
        }
    }
}

function openModal(dock) {
    const el = $('preview-modal');
    const shown = el.classList.contains('show');
    if (shown && docked !== dock) {   // the other way while open: close, then open again
        // after the page's own «hidden» handler has emptied the window: draw the file again, then open the other way
        el.addEventListener('hidden.bs.modal', () => setTimeout(() => { show(); openModal(dock); }), { once: true });
        Modal.getInstance(el)?.hide();
        return;
    }
    if (!shown && el.dataset.mode !== (dock ? 'docked' : 'window')) {
        Modal.getInstance(el)?.dispose();
        el.dataset.mode = dock ? 'docked' : 'window';
    }
    docked = dock;
    el.classList.toggle('preview-docked', dock);
    el.classList.toggle('fade', !dock);   // over the pane: at once (a close during the fade-in is ignored by Bootstrap)
    if (dock) placeDock();
    const modal = Modal.getOrCreateInstance(el, dock ? { backdrop: false, focus: false } : {});
    modal.show();
    if (dock) {
        freeScroll();
        el.removeAttribute('aria-modal');
        el.focus({ preventScroll: true });   // Esc and ← → from the keyboard; a click in the form takes the focus back
    }
}

function closeDocked() {
    const el = $('preview-modal');
    if (docked && el?.classList.contains('show')) Modal.getInstance(el)?.hide();
}

let placing = false;
const replace = () => {
    if (!docked || placing) return;
    placing = true;
    requestAnimationFrame(() => {
        placing = false;
        if (!pane() || pane().offsetParent === null) closeDocked();   // the pane went (a narrower window): close
        else placeDock();
    });
};
window.addEventListener('resize', replace);
window.addEventListener('scroll', replace, { passive: true });
// Codex review on #325: the page's own width can change without the window's (⚙ → Πλάτος σελίδας, − / +): the pane
// moves or goes, so the preview follows it or closes
const pageSize = new ResizeObserver(replace);
document.addEventListener('shown.bs.modal', (e) => {
    if (e.target.id !== 'preview-modal' || !docked) return;
    for (const el of [document.querySelector('main'), pane()].filter(Boolean)) pageSize.observe(el);
});
document.addEventListener('hidden.bs.modal', (e) => { if (e.target.id === 'preview-modal') pageSize.disconnect(); });
// another e-mail in the pane: its files are not this one's
window.addEventListener('inbox-pane', closeDocked);
// Esc closes the docked preview from anywhere but a field being typed in (the form beside it): a PDF shown by the browser
// can keep the keys from Bootstrap's own Esc
document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || !docked || !$('preview-modal')?.classList.contains('show')) return;
    const typing = document.activeElement?.matches?.('input, textarea, select, [contenteditable]') && !$('preview-modal').contains(document.activeElement);
    if (!typing) closeDocked();
});
document.addEventListener('shown.bs.modal', (e) => { if (e.target.id === 'preview-modal' && docked) freeScroll(); });
document.addEventListener('hidden.bs.modal', (e) => {
    if (e.target.id !== 'preview-modal' || !docked) return;
    if (opener?.isConnected && opener.offsetParent !== null && (!document.activeElement || document.activeElement === document.body || e.target.contains(document.activeElement))) {
        opener.focus({ preventScroll: true });
    }
});

document.addEventListener('click', (e) => {
    const stepper = e.target.closest?.('[data-preview-step]');
    if (stepper) { step(Number(stepper.dataset.previewStep)); return; }
    const button = e.target.closest?.('[data-preview-kind]');
    if (!button) return;
    e.preventDefault();
    const group = button.dataset.previewGroup;
    const buttons = group ? [...document.querySelectorAll('[data-preview-group]')].filter((b) => b.dataset.previewGroup === group) : [button];
    items = buttons.map(read);
    index = Math.max(0, buttons.indexOf(button));
    opener = button;
    show();
    const inPane = button.closest('.inbox-reading');
    openModal(Boolean(inPane && inPane.offsetParent !== null));
});

/*
 * R5zg (owner, 2026-12-11): an e-mail registered while one of its files is open (over the pane, the form beside it): the
 * window read the file before it had a number, so «Με σφραγίδα» stayed greyed out until it was opened again. Now it turns
 * to the same file among the new protocol's (Τα αρχεία του πρωτοκόλλου, drawn by the same redraw, matched by the
 * attachment's key), with the real switch.
 * A file that was not kept (its ✓ off) has no stamp to come: only the promise goes.
 */
// the attachment's key: its address ends in /viewEmailAttachment/<uid>/<key>; the saved file's row carries it (data-mail-key)
const keyOf = (item) => item.download?.match(/\/viewEmailAttachment\/\d+\/([^/?#]+)/)?.[1] ?? '';
function toSaved(uid, tries) {
    const item = items[index];
    if (!item || !$('preview-modal')?.classList.contains('show')) return;
    const scopes = [document.getElementById('pane-' + uid), document.getElementById('msg-' + uid)?.closest('.inbox-envelope, .inbox-noenvelope') ?? document.getElementById('msg-' + uid)];
    // the copy the window was opened from first (pane or card), the other if that one is not drawn
    if (!docked) scopes.reverse();
    const lists = scopes.map((el) => [...(el?.querySelectorAll('[data-saved-files] [data-preview-kind]') ?? [])]).filter((l) => l.length);
    const saved = lists.find((l) => l[0].offsetParent !== null) ?? lists[0];
    if (!saved) {
        if (tries > 0) setTimeout(() => toSaved(uid, tries - 1), 100);   // the redraw not there yet
        return;
    }
    // by the attachment's key, never by name: two attachments may share a name (Codex review on #372)
    const key = keyOf(item);
    const match = key ? saved.find((b) => b.closest('[data-mail-key]')?.dataset.mailKey === decodeURIComponent(key)) : undefined;
    if (!match) {
        item.stampLater = false;
        if ($('preview-stamp-later')) $('preview-stamp-later').hidden = true;
        return;
    }
    items = saved.map(read);
    index = saved.indexOf(match);
    opener = match;
    show();
}
window.addEventListener('inbox-done', (e) => {
    const uid = Number(e.detail?.uid);
    const group = items[index]?.button?.dataset.previewGroup ?? '';
    if (!uid || (group !== `mail-${uid}` && group !== `pane-${uid}`)) return;
    setTimeout(() => toSaved(uid, 20), 0);
});

// R4n: a place chosen (R4p: or see-through / opaque): saved for the file (for every user), shown again with it
document.addEventListener('click', async (e) => {
    const choice = e.target.closest?.('[data-stamp-place], [data-stamp-opaque]');
    const item = items[index];
    if (!choice || !item?.placeUrl || saving) return;
    const change = 'stampPlace' in choice.dataset
        ? { place: choice.dataset.stampPlace }
        : { opaque: choice.dataset.stampOpaque === '1' };
    if (change.place === item.place || change.opaque === item.opaque) return;
    // review of R4n: one save at a time (the buttons wait), so a quick second click never loses to the first
    saving = true;
    const buttons = document.querySelectorAll('#preview-place [data-stamp-place], #preview-opacity [data-stamp-opaque]');
    const groups = [$('preview-place'), $('preview-opacity')].filter(Boolean);
    groups.forEach((g) => g.setAttribute('aria-busy', 'true'));
    buttons.forEach((b) => { b.disabled = true; });
    const done = () => {
        saving = false;
        groups.forEach((g) => g.removeAttribute('aria-busy'));
        buttons.forEach((b) => { b.disabled = false; });
    };
    const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    let ok = false;
    try {
        const r = await fetch(item.placeUrl, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify(change),
        });
        ok = r.ok;
    } catch { ok = false; }
    done();
    if (!ok) {
        window.appToast?.('place' in change
            ? 'Η θέση της σφραγίδας δεν αποθηκεύτηκε. Δοκιμάστε ξανά.'
            : 'Η επιλογή διάφανη / αδιαφανής δεν αποθηκεύτηκε. Δοκιμάστε ξανά.', 'danger');
        return;
    }
    // the 👁 opens it so next time too
    if ('place' in change) {
        item.place = change.place;
        item.button.dataset.previewPlace = change.place;
    } else {
        item.opaque = change.opaque;
        item.button.dataset.previewOpaque = change.opaque ? '1' : '0';
    }
    stampVersion++;
    show();
});

document.addEventListener('keydown', (e) => {
    if (!$('preview-modal')?.classList.contains('show') || e.altKey || e.ctrlKey || e.metaKey) return;
    // R5zb: beside the docked preview the form can be typed in: the arrows move in its fields there, Esc closes only from the preview
    if (docked && !$('preview-modal').contains(document.activeElement)) return;
    if (e.key === 'ArrowLeft') { e.preventDefault(); step(-1); }
    if (e.key === 'ArrowRight') { e.preventDefault(); step(1); }
});

// closed: stop whatever was loading or playing
document.addEventListener('hidden.bs.modal', (e) => {
    if (e.target.id === 'preview-modal') $('preview-body').replaceChildren();
});

// R4f: «Με σφραγίδα» (<x-stamp-toggle>): saved with the account; every switch follows; an open PDF is shown again
document.addEventListener('change', async (e) => {
    const toggle = e.target.closest?.('[data-stamp-toggle]');
    if (!toggle) return;
    const on = toggle.checked;
    document.querySelectorAll('[data-stamp-toggle]').forEach((t) => { t.checked = on; });
    if (!(await savePreference(toggle.dataset.url, 'stamped', on ? 'yes' : 'no'))) {
        document.querySelectorAll('[data-stamp-toggle]').forEach((t) => { t.checked = !on; });
        window.appToast?.('Η επιλογή δεν αποθηκεύτηκε. Δοκιμάστε ξανά.', 'danger');
        return;
    }
    stampVersion++;
    if ($('preview-modal')?.classList.contains('show') && items[index]) {
        if (['pdf', 'image'].includes(items[index].kind)) show();   // R4o: pictures too
        else showPlace(items[index]);   // R4n: ↖ ↑ ↗ (R4p: and see-through / opaque) only while «Με σφραγίδα» is on
    }
});
