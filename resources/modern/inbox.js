// R5c: the inbox page (livewire/email-inbox). The list on the left scrolls to a message and marks the one being read.
// R5zr (owner, 2026-12-18): the text or the HTML of the e-mails, one switch in their place, saved with the user's account
// (preference inboxPart); R5c's folds, remembered by this browser, are gone with their keys («drop the collapse»).
import { savePreference } from './preferences';

try {
    localStorage.removeItem('inbox.part.text');
    localStorage.removeItem('inbox.part.html');
} catch { /* private window: nothing kept */ }

/** Height of an HTML frame = its content (same origin; the frame runs no scripts). */
export function fit(frame) {
    try {
        const doc = frame.contentWindow?.document;
        if (!doc?.body || !frame.offsetParent) return;   // closed section: measured when opened
        // an e-mail without <!DOCTYPE> is shown in quirks mode, where the body is at least as tall as the frame:
        // shrink the frame first, then take the content's height
        frame.style.height = '0px';
        const height = Math.max(doc.body.scrollHeight, doc.documentElement.scrollHeight);
        frame.style.height = (height + 16) + 'px';
    } catch { /* not readable: keep the default height */ }
}

const USER_SCROLL = ['wheel', 'touchmove', 'keydown'];
const SCROLL_KEYS = ['PageDown', 'PageUp', 'ArrowDown', 'ArrowUp', ' ', 'Home', 'End'];

function inboxPage() {
    return {
        current: null,
        // R5zb (owner, 2026-12-08): the e-mail beside its form (partials/inbox-pane). `pane`: the e-mail shown there;
        // `working`: the e-mail whose form is being worked on (focus or click in it), kept while it is on screen;
        // `mailShown`: done e-mails opened with «Εμφάνιση email» (R5l), the same in the card and in the pane
        pane: null,
        working: null,
        held: null,
        heldTimer: null,
        mailShown: {},
        paneTimer: null,
        // R5zi (owner, 2026-12-12): the newest e-mail on the server, from the badge's check every minute (inbox-count.js)
        server: null,
        /** e-mails arrived after this list was read: the red dot on «Ανανέωση»; reading the list again clears it */
        newMail() {
            if (!this.server || !this.$wire.box || this.$wire.connecting) return false;
            return this.server.box !== this.$wire.box || this.server.newest > this.$wire.newest;
        },
        init() {
            this.pane = this.firstUid();
            // scrolling past several e-mails quickly: the pane follows when the page settles, without flickering
            this.$watch('current', () => { this.letGo(); this.follow(); this.listFollows(); });
            this.$watch('working', () => this.follow());
            // R5zp (CI): the redraw after a save may already have brought the next e-mail to the middle (`current` then
            // does not change when the user scrolls on): the user's own scrolling (not the page's, which follows a
            // redraw or keeps a switch in place) after Z29's moment lets a done e-mail go
            this.onScroll = (e) => {
                if (e.type === 'keydown' && !SCROLL_KEYS.includes(e.key)) return;
                if (this.working !== null && this.held === null) this.letGo();
            };
            USER_SCROLL.forEach((t) => window.addEventListener(t, this.onScroll, { passive: true }));
        },
        destroy() {
            USER_SCROLL.forEach((t) => window.removeEventListener(t, this.onScroll));
        },
        firstUid() {
            const section = this.$root.querySelector('.inbox-pane-mail');
            return section ? Number(section.dataset.uid) : null;
        },
        /** the e-mail the pane should show: the one worked on, else the one in the middle of the screen */
        wanted() {
            const has = (uid) => uid !== null && document.getElementById('pane-' + uid) !== null;
            if (has(this.working)) return this.working;
            if (has(this.current)) return this.current;
            return has(this.pane) ? this.pane : this.firstUid();
        },
        follow(now = false) {
            clearTimeout(this.paneTimer);
            const apply = () => this.show(this.wanted());
            if (now) apply(); else this.paneTimer = setTimeout(apply, 150);
        },
        show(uid) {
            if (uid === null || uid === this.pane) return;
            this.pane = uid;
            window.dispatchEvent(new CustomEvent('inbox-pane', { detail: { uid } }));
            // an HTML part open in that e-mail: its frame was hidden, measure it now
            this.$nextTick(() => document.getElementById('pane-' + uid)?.querySelectorAll('iframe').forEach(fit));
        },
        work(uid) {
            this.working = uid;
        },
        /**
         * R5zp (owner, 2026-12-18): another e-mail in the middle of the screen (or a scroll with one there) while the one
         * worked on is done
         * (registered or read: it has no form left). Its card may stay partly on screen, so its «left» never comes and the
         * pane (with a file open over it) stayed on it for good. Done, it lets the pane go: not during Z29's moment after
         * «inbox-done» (held), nor while the keyboard is in its pane.
         */
        letGo() {
            const uid = this.working;
            if (uid === null || uid === this.current || this.held === uid) return;
            if (!document.getElementById('msg-' + uid)?.classList.contains('is-done')) return;
            if (document.getElementById('pane-' + uid)?.contains(document.activeElement)) return;
            this.working = null;
        },
        /** the form worked on has left the screen: the pane follows the scrolling again (not while the keyboard is in it) */
        left(uid) {
            if (this.held === uid) return;   // just registered: it left only while the page was redrawn (done() below)
            if (this.working === uid && !document.getElementById('pane-' + uid)?.contains(document.activeElement)) this.working = null;
        },
        /**
         * Z29: registered or moved to «Αναγνωσμένα» (R5y's «inbox-done»): the e-mail is still the one worked on. Its form
         * goes at once, so for a moment its short card is above the screen, until the page follows it (followDone): that
         * «left» is not the user scrolling away. Without this, an e-mail near the end of its page lost the pane to the
         * next one (the browser tests saw it now and then, depending on which e-mails earlier tests had left waiting).
         */
        done(uid) {
            this.working = uid;
            this.held = uid;
            this.follow(true);
            clearTimeout(this.heldTimer);
            this.heldTimer = setTimeout(() => {   // the page's smooth scroll is over by then
                this.held = null;
                // Codex review on #341: scrolled away meanwhile, its «left» was ignored and will not come again: do it now
                const box = document.getElementById('msg-' + uid)?.getBoundingClientRect();
                if (!box || box.bottom <= 0 || box.top >= window.innerHeight) {
                    this.left(uid);
                    this.follow(true);
                }
                // (R5zp: not let go here when still on screen: the redraw itself moves the next e-mail to the middle;
                // the user's next scroll does, through letGo())
            }, 1000);
        },
        /** a pane section drawn (the choice switched on, another page, the first connection): show the right one */
        paneAdded() {
            if (this.pane === null || !document.getElementById('pane-' + this.pane)) this.$nextTick(() => this.follow(true));
        },
        toggleMail(uid) {
            this.mailShown[uid] = !this.mailShown[uid];
            this.working = uid;
            this.follow(true);
        },
        /** «Μετάβαση στο email (δεξιά)»: the keyboard goes on in the pane; «στη φόρμα» there comes back */
        toPane(uid) {
            this.working = uid;
            this.follow(true);
            // the part that scrolls takes the focus, so ↓ / PgDn read the e-mail, not the page. R5ze (CI, Firefox): once
            // was not enough: the pane may still be hidden on the next tick, or a Livewire redraw replaces it just after,
            // and the focus was lost. Tried again for a moment, by its id, while the focus is still where Enter left it
            const from = document.activeElement;
            // only while the focus is still on the button or nowhere: never taken back from where the user went
            // (checked before each attempt, Codex review on #368)
            const untouched = () => { const a = document.activeElement; return a === from || a === document.body || a === null; };
            const focus = (tries) => {
                if (!untouched()) return;
                const body = document.getElementById('pane-' + uid)?.querySelector('.inbox-pane-body');
                if (body && body.offsetParent !== null) body.focus({ preventScroll: true });
                if (document.activeElement !== body && tries > 0) setTimeout(() => focus(tries - 1), 50);
            };
            this.$nextTick(() => focus(20));
        },
        /** R5zt: what is filled in inside a closed fold of an e-mail's form (offered: what the form put in Παραλήπτης) */
        foldNote(uid, fold, offered = '') {
            const f = this.$wire.forms?.[uid];
            if (!f) return '';
            const has = (v) => (Array.isArray(v) ? v.length > 0 : String(v ?? '').trim() !== '');
            const filled = fold === 'inboxExtra'
                ? [has(f.sxetiko) && 'σχετικοί αριθμοί', has(f.in_paraliptis) && f.in_paraliptis.trim() !== offered.trim() && 'παραλήπτης', has(f.in_topos_ekdosis) && 'τόπος έκδοσης']
                : [has(f.handle) && 'διεκπεραίωση', has(f.inform) && 'ενημέρωση', has(f.diekp_eos) && 'διεκπεραίωση έως'];
            const list = filled.filter(Boolean).join(', ');
            return list ? `· συμπληρωμένα: ${list}` : '';
        },
        /** R5zv: the chosen row stays in view in the list on the left, whose rows may be more than fit in the window */
        listFollows() {
            const list = document.getElementById('inbox-sidebar');
            const row = list?.querySelector(`a[href="#msg-${this.current}"]`);
            if (!row || list.scrollHeight <= list.clientHeight) return;
            const [box, at] = [list.getBoundingClientRect(), row.getBoundingClientRect()];
            const top = list.querySelector('.inbox-sidebar-pager')?.getBoundingClientRect().bottom ?? box.top;   // R5zy: it stays in place, rows pass under it
            if (at.top < top) list.scrollTop -= top - at.top;
            else if (at.bottom > box.bottom) list.scrollTop += at.bottom - box.bottom;
        },
        paneLabel() {
            return this.pane === null ? '' : (document.getElementById('pane-' + this.pane)?.dataset.label ?? '');
        },
        go(uid) {
            const el = document.getElementById('msg-' + uid);
            if (!el) return;
            this.current = uid;
            this.working = uid;   // R5zb: the pane shows it at once
            this.follow(true);
            // R5ze (owner): to its envelope's top, not the card's: the card sits inside the envelope, whose strip
            // (number, sender, date) and decoration were left under the top bar (as followDone already does)
            const box = el.closest('.inbox-envelope, .inbox-noenvelope') ?? el;
            box.scrollIntoView({ behavior: 'smooth', block: 'start' });
            history.replaceState(null, '', '#msg-' + uid);
            // R5h: the e-mail itself takes the focus (keyboard users start there). Its first field was the folder
            // picker, whose list opened and pulled the page away from the e-mail.
            el.focus({ preventScroll: true });
            this.hold(box);
        },
        /**
         * R5h: e-mails shown as HTML load their frames late and are resized to their content; one above the e-mail
         * changes the page's height and moves it. For a moment the page stays on the e-mail, unless the user scrolls.
         */
        hold(el) {
            this.release?.();
            const top = () => parseFloat(getComputedStyle(el).scrollMarginTop) || 0;
            const keep = () => {
                const off = el.getBoundingClientRect().top - top();
                if (Math.abs(off) > 1 && !smoothScrolling) window.scrollBy(0, off);
            };
            let smoothScrolling = true;
            const settled = () => { smoothScrolling = false; keep(); };
            const observer = new ResizeObserver(keep);
            observer.observe(document.body);
            const stop = () => this.release?.();
            const timer = setTimeout(stop, 2500);
            window.addEventListener('scrollend', settled, { once: true });
            const fallback = setTimeout(settled, 900);   // browsers without scrollend
            ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach((t) => window.addEventListener(t, stop, { passive: true, once: true }));
            this.release = () => {
                observer.disconnect();
                clearTimeout(timer);
                clearTimeout(fallback);
                window.removeEventListener('scrollend', settled);
                ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach((t) => window.removeEventListener(t, stop));
                this.release = null;
            };
        },
        fit,
    };
}

let stopKeeping = null;

/**
 * R5o: keep `el` at `top` (px from the window's top) while the page's height changes: at once, then as HTML frames load
 * and are fitted, for a moment, unless the user scrolls, types or presses the mouse (also on the scrollbar) meanwhile.
 * One at a time: a new toggle replaces the previous one (two would pull the page two ways).
 */
export function keepInPlace(el, top) {
    stopKeeping?.();
    const adjust = () => {
        const off = el.getBoundingClientRect().top - top;
        // instant: Bootstrap makes the page scroll smoothly, and a correction still moving would be measured again
        if (Math.abs(off) > 1) window.scrollBy({ top: off, behavior: 'instant' });
    };
    const events = ['wheel', 'touchstart', 'keydown', 'pointerdown'];
    const observer = new ResizeObserver(adjust);
    const stop = () => {
        observer.disconnect();
        clearTimeout(timer);
        events.forEach((t) => window.removeEventListener(t, stop));
        if (stopKeeping === stop) stopKeeping = null;
    };
    const timer = setTimeout(stop, 2000);
    observer.observe(document.body);
    requestAnimationFrame(adjust);
    events.forEach((t) => window.addEventListener(t, stop, { passive: true }));
    stopKeeping = stop;
}

/**
 * R5zr: an e-mail's text or HTML: x-data="inboxPart('html', true)" (the user's choice; both parts there, so a switch).
 * The switch changes every e-mail of the page at once and saves the choice; an e-mail with one part shows it.
 */
function inboxPart(initial, both) {
    return {
        part: initial,
        init() {
            this.onChange = (e) => {
                this.part = e.detail.part;
                if (this.shown() === 'html') this.$nextTick(() => this.$root.querySelectorAll('iframe').forEach(fit));
            };
            window.addEventListener('inbox-part', this.onChange);
        },
        destroy() { window.removeEventListener('inbox-part', this.onChange); },
        shown() { return both ? this.part : (this.$root.querySelector('.inbox-text') ? 'text' : 'html'); },
        async choose(part) {
            if (!both || part === this.part) return;
            // R5o (owner, 2026-11-23): every e-mail of the page changes; those above the clicked one change height and
            // would move it (the page seemed to jump): the clicked switch stays where it was
            const input = this.$root.querySelector('[data-part-switch]');
            keepInPlace(input, input.getBoundingClientRect().top);
            window.dispatchEvent(new CustomEvent('inbox-part', { detail: { part } }));
            if (!(await savePreference(input.dataset.url, 'inboxPart', part))) {
                window.appToast?.('Η επιλογή δεν αποθηκεύτηκε. Δοκιμάστε ξανά.', 'danger');
            }
        },
        fit,
    };
}

/**
 * R5zt (owner, 2026-12-22): the forms' folds (<details data-fold="inboxExtra | inboxAssign">) open or close in every e-mail
 * of the page at once, and the choice is saved with the user's account, as R5zr's switch. One opened by an error
 * (data-fold-error) stays open while the others close, unless it is the one clicked. A redraw answered before the choice
 * was saved would bring the old state back: the choice is applied again after each one.
 */
const folds = {};
const applyFolds = (except = null) => Object.entries(folds).forEach(([key, open]) => {
    document.querySelectorAll(`details[data-fold="${key}"]`).forEach((d) => {
        if (d !== except && !(d.hasAttribute('data-fold-error') && !open)) d.open = open;
    });
});
document.addEventListener('click', async (e) => {
    const summary = e.target.closest?.('details[data-fold] > summary');
    if (!summary) return;
    e.preventDefault();   // the browser's own toggle: this one only
    const fold = summary.parentElement;
    const open = !fold.open;
    keepInPlace(summary, summary.getBoundingClientRect().top);   // those above it change the page's height (R5o)
    folds[fold.dataset.fold] = open;
    fold.open = open;
    applyFolds(fold);
    if (!(await savePreference(fold.dataset.url, fold.dataset.fold, open ? 'open' : 'closed'))) {
        window.appToast?.('Η επιλογή δεν αποθηκεύτηκε. Δοκιμάστε ξανά.', 'danger');
    }
});
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ succeed }) => succeed(() => queueMicrotask(() => applyFolds())));
});

/**
 * R5m (owner, 2026-11-23): when the web server gives up waiting (502/503/504) or nothing comes back, Livewire would show
 * the raw error page in a dark popup, unreadable for users. On the inbox page it becomes an "inbox-unreachable" event
 * instead: the waiting banner (or the box above the e-mails) says so in plain words, with «Δοκιμή ξανά».
 */
function catchUnreachable() {
    if (!window.Livewire?.interceptRequest || window.__inboxUnreachable) return;
    window.__inboxUnreachable = true;
    const onInbox = () => document.querySelector('[data-inbox-state]') !== null;
    const tell = (status) => window.dispatchEvent(new CustomEvent('inbox-unreachable', { detail: { status } }));
    window.Livewire.interceptRequest(({ onError, onFailure }) => {
        onError(({ response, preventDefault }) => {
            if (onInbox() && [502, 503, 504].includes(response.status)) {
                preventDefault();
                tell(response.status);
            }
        });
        onFailure(() => { if (onInbox()) tell(0); });
    });
}

/** R5m: the waiting banner: seconds counter; turns into the failure message on "inbox-unreachable" */
function inboxWait(counting = true) {
    return {
        seconds: 0,
        failed: false,
        timer: null,
        init() {
            if (counting) this.timer = setInterval(() => this.seconds++, 1000);
        },
        destroy() { clearInterval(this.timer); },
        unreachable() {
            this.failed = true;
            clearInterval(this.timer);
        },
        /** «Δοκιμή ξανά»: waiting again (counter from 0), then $call (R5n: $wire.connect()) */
        retry(call) {
            this.failed = false;
            this.seconds = 0;
            clearInterval(this.timer);
            this.timer = setInterval(() => this.seconds++, 1000);
            call();
        },
    };
}

const register = () => {
    window.Alpine.data('inboxPage', inboxPage);
    window.Alpine.data('inboxPart', inboxPart);
    window.Alpine.data('inboxWait', inboxWait);
    catchUnreachable();
};
document.addEventListener('livewire:init', catchUnreachable);
if (window.Alpine) register();
else document.addEventListener('alpine:init', register);

// R5zb (owner, 2026-12-08): the pane's copy of an attachment says «δεν θα αποθηκευτεί» while its ✓ in the form is off
// (the ✓ stay in the form only; Livewire draws the pane again from the same state after each request)
document.addEventListener('change', (e) => {
    const box = e.target;
    if (!box.id?.match?.(/^f-\d+-file-/)) return;
    document.querySelectorAll(`[data-tick="${CSS.escape(box.id)}"]`).forEach((row) => row.classList.toggle('is-off', !box.checked));
});

// R5r (owner, 2026-11-25): «Καταχώριση» refused (e.g. no Φάκελος): bring the reason into view, since the field can be
// far above the button. The first field marked wrong gets the cursor; a hidden one (a folded section) or an error
// without a field: the message above the buttons. «Μετάβαση στο πεδίο» there does the same.
function showRefusal(uid) {
    const message = document.getElementById(`msg-${uid}`);
    if (!message) return;
    const field = [...message.querySelectorAll('.inbox-form .is-invalid')].find((el) => el.offsetParent !== null);
    const target = field ?? message.querySelector('.inbox-register-error') ?? message.querySelector('.inbox-form-error');
    if (!target) return;
    const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    target.scrollIntoView({ block: 'center', behavior: smooth ? 'smooth' : 'instant' });
    const focusable = target.matches('input, textarea, select') ? target : target.querySelector('input, textarea, select, button');
    focusable?.focus({ preventScroll: true });
}
// R5y (owner, 2026-11-27): registered or moved to «Αναγνωσμένα»: the e-mail shrinks at once (its form goes); the page
// follows it, its top just below the top bar, so the eye does not have to look for it
function followDone(uid) {
    const message = document.getElementById(`msg-${uid}`);
    const box = message?.closest('.inbox-envelope, .inbox-noenvelope') ?? message;
    if (!box) return;
    const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    box.scrollIntoView({ block: 'start', behavior: smooth ? 'smooth' : 'instant' });
}
document.addEventListener('livewire:init', () => {
    window.Livewire.on('inbox-done', ({ uid }) => requestAnimationFrame(() => followDone(uid)));   // after the page is updated
    window.Livewire.on('inbox-register-refused', ({ uid }) => requestAnimationFrame(() => showRefusal(uid)));   // after the page is updated
});
document.addEventListener('click', (e) => {
    const go = e.target.closest?.('[data-goto-invalid]');
    if (go) showRefusal(go.dataset.gotoInvalid);
});
