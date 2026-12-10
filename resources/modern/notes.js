// N05, N07: each user's notepad (partials/notepad.blade.php, App\Http\Controllers\NotesController). A tab on the right
// edge of every page opens a side panel (open / closed is remembered per browser). N07 (owner, 2026-12-05): one mode,
// as in Apple Notes: the user writes straight into the formatted text; the toolbar makes titles, headings,
// subheadings, bold, italic, lists, to-dos and links, and types in today's date or the time (N08). Headings fold their
// section (the arrow on their left), to-dos are
// ticked on their circle. What is stored is still the plain text with a little markdown of N05 (render() draws it,
// serialize() writes it back), so older notes open as they were and the server keeps checking only text. Everything is
// escaped when drawn; only http, https and mailto links are made; pasted text comes in as plain text. It saves itself
// about a second after typing stops; a save from an older copy (another tab) is not allowed to overwrite a newer one
// silently: the user chooses.

const ESC = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
export const escapeHtml = (s) => String(s).replace(/[&<>"']/g, (c) => ESC[c]);

/** an http(s) / mailto address, or null */
export function safeUrl(raw) {
    const text = String(raw).trim();
    if (!/^(https?:\/\/|mailto:)/i.test(text)) return null;
    try {
        const url = new URL(text);
        return ['http:', 'https:', 'mailto:'].includes(url.protocol) ? url.href : null;
    } catch {
        return null;
    }
}

// a backslash keeps the next mark as a plain character (N07: what the user types is never read as a mark)
const ESCAPED = /\\([\\`*_[\]()#+\-.!>])/g;
const KEPT = /\u0001(\d+)\u0001/g;

/** code, bold and italic on escaped text. `_italic_` also inside a word (review of N07: the editor writes italic so, and
 *  a typed `_` is stored as `\_`); `*italic*` only at word edges, as N05 read it */
function marks(html) {
    return html
        .replace(/`([^`]+)`/g, '<code>$1</code>')
        .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
        .replace(/(^|[^*\w])\*([^*\s][^*]*)\*(?!\w)/g, '$1<em>$2</em>')
        .replace(/_([^_\s](?:[^_]*[^_\s])?)_/g, '<em>$1</em>');
}

/** one line's inline formatting; the text is escaped before anything else */
export function inline(text) {
    const kept = [];
    let out = String(text).replace(/[\u0000\u0001]/g, '')
        .replace(ESCAPED, (m, c) => { kept.push(c); return `\u0001${kept.length - 1}\u0001`; });
    const links = [];
    // links first, on the raw text (the address must not be escaped twice); a placeholder keeps them out of the rest
    out = out.replace(/\[([^\]\n]+)\]\(([^)\s]+)\)/g, (m, label, url) => {
        const href = safeUrl(url.replace(KEPT, (k, i) => kept[Number(i)]));
        // the label formatted too (review of N07: a bold link stays bold)
        links.push(href
            ? `<a href="${escapeHtml(href)}" target="_blank" rel="noopener noreferrer">${marks(escapeHtml(label))}</a>`
            : escapeHtml(m));
        return `\u0000${links.length - 1}\u0000`;
    });
    out = marks(escapeHtml(out));
    return out.replace(/\u0000(\d+)\u0000/g, (m, i) => links[Number(i)])
        .replace(KEPT, (m, i) => escapeHtml(kept[Number(i)]));
}

/** the whole note as the editor's HTML: one block per line (an empty line is an empty paragraph), so the text the
 *  user sees and the text stored stay line for line the same */
export function render(text) {
    const lines = String(text ?? '').replace(/\r\n?/g, '\n').split('\n');
    let html = '';
    let list = null;   // 'ul' | 'ol' | null
    const closeList = () => { if (list) { html += `</${list}>`; list = null; } };
    const openList = (kind) => { if (list !== kind) { closeList(); html += `<${kind}>`; list = kind; } };
    const body = (s) => inline(s) || '<br>';
    for (const line of lines) {
        let m;
        if ((m = /^(#{1,3})\s+(.*)$/.exec(line))) {
            closeList();
            html += `<h${m[1].length}>${body(m[2].trim())}</h${m[1].length}>`;
        } else if ((m = /^\s*[-*]\s+\[([ xX])\]\s?(.*)$/.exec(line))) {
            openList('ul');
            html += `<li class="note-todo${m[1] !== ' ' ? ' done' : ''}">${body(m[2])}</li>`;
        } else if ((m = /^\s*[-*]\s+(.*)$/.exec(line))) {
            openList('ul');
            html += `<li>${body(m[1])}</li>`;
        } else if ((m = /^\s*\d+[.)]\s+(.*)$/.exec(line))) {
            openList('ol');
            html += `<li>${body(m[1])}</li>`;
        } else {
            closeList();
            html += `<p>${body(line)}</p>`;
        }
    }
    closeList();
    return html;
}

// ---- the editor's HTML back to the stored text (N07) ----
const BLOCK = new Set(['P', 'DIV', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'UL', 'OL', 'LI', 'BLOCKQUOTE', 'PRE',
    'SECTION', 'ARTICLE', 'HEADER', 'FOOTER', 'TABLE', 'TBODY', 'TR', 'TD', 'TH', 'DL', 'DT', 'DD', 'HR']);
const isBlock = (n) => n.nodeType === 1 && BLOCK.has(n.tagName);

/** typed text: every character that is a mark gets a backslash */
const plain = (s) => s.replace(/[\u0000\u0001]/g, '').replace(/\u00a0/g, ' ').replace(/[\\`*_[\]]/g, '\\$&');

/** a mark around the text of each line, the spaces left outside (else it would not be read back) */
function mark(inner, m) {
    return inner.split('\n').map((part) => {
        const [, lead, core, trail] = /^(\s*)([\s\S]*?)(\s*)$/.exec(part);
        return core ? lead + m + core + m + trail : part;
    }).join('\n');
}

/** the inline text of nodes; a <br> or a block inside them is a new line */
function inlineOf(nodes) {
    let out = '';
    for (const n of nodes) {
        if (n.nodeType === 3) { out += plain(n.data); continue; }
        if (n.nodeType !== 1) continue;
        const tag = n.tagName;
        if (tag === 'BR') { out += '\n'; continue; }
        const inner = inlineOf(n.childNodes);
        if (isBlock(n)) out += (out && !out.endsWith('\n') ? '\n' : '') + inner.replace(/\n$/, '') + '\n';
        else if (tag === 'B' || tag === 'STRONG') out += mark(inner, '**');
        else if (tag === 'I' || tag === 'EM') out += mark(inner, '_');
        else if (tag === 'CODE') out += mark(inner, '`');
        else if (tag === 'A') {
            const href = safeUrl(n.getAttribute('href') ?? '');
            const label = inner.replace(/\n/g, ' ').trim();
            out += href && label ? `[${label}](${href.replace(/\)/g, '%29').replace(/\s/g, '%20')})` : inner;
        } else out += inner;   // anything else (span, font, u…): its text only
    }
    return out;
}

const oneLine = (s) => s.replace(/\n/g, ' ').trim();

/** a paragraph line that would read as a mark keeps it as text */
function guard(line) {
    const m = /^(\s*\d+)([.)]\s[\s\S]*)$/.exec(line);
    if (m) return `${m[1]}\\${m[2]}`;
    return line.replace(/^(\s*)(#|[-+*](?=\s))/, '$1\\$2');
}

function linesOf(nodes, out) {
    let run = null;   // inline nodes between blocks: one paragraph
    const flush = () => {
        if (run === null) return;
        // only the white space between blocks (an HTML source's line breaks): no line of its own
        if (run.every((n) => n.nodeType === 3 && /^\s*\n\s*$/.test(n.data))) { run = null; return; }
        out.push(...inlineOf(run).replace(/\n$/, '').split('\n').map(guard));
        run = null;
    };
    for (const n of nodes) {
        if (!isBlock(n)) { (run ??= []).push(n); continue; }
        flush();
        const tag = n.tagName;
        if (/^H[1-6]$/.test(tag)) {
            out.push(`${'#'.repeat(Math.min(3, Number(tag[1])))} ${oneLine(inlineOf(n.childNodes))}`);
        } else if (tag === 'UL' || tag === 'OL') {
            let i = 0;
            for (const li of n.childNodes) {
                if (li.nodeType === 1 && (li.tagName === 'UL' || li.tagName === 'OL')) { linesOf([li], out); continue; }
                const own = li.nodeType === 1 && li.tagName === 'LI' ? [...li.childNodes] : [li];
                const text = oneLine(inlineOf(own.filter((c) => !(c.nodeType === 1 && /^(UL|OL)$/.test(c.tagName)))));
                if (li.nodeType !== 1 && text === '') continue;   // spaces between the items
                i++;
                const todo = li.nodeType === 1 && li.classList.contains('note-todo');
                const lead = tag === 'OL' ? `${i}. ` : todo ? `- [${li.classList.contains('done') ? 'x' : ' '}] ` : '- ';
                out.push(lead + text);
                linesOf(own.filter((c) => c.nodeType === 1 && /^(UL|OL)$/.test(c.tagName)), out);   // nested: flat
            }
        } else if ([...n.childNodes].some(isBlock)) {
            linesOf(n.childNodes, out);
        } else {
            run = [...n.childNodes];
            if (run.length === 0) run.push(document.createElement('br'));
            flush();
        }
    }
    flush();
    return out;
}

/** the editor's content as the stored text */
export function serialize(root) {
    return linesOf(root.childNodes, []).join('\n');
}

const store = {
    get: (k, d) => { try { return JSON.parse(localStorage.getItem(k)) ?? d; } catch { return d; } },
    set: (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)); } catch { /* private mode */ } },
};

/** a short fingerprint of a heading's title: which headings are folded is kept without their text (Z33) */
const foldKey = (title) => {
    let h = 0x811c9dc5;   // FNV-1a, 32 bits
    for (const c of title) h = Math.imul(h ^ c.codePointAt(0), 0x01000193) >>> 0;
    return h.toString(36);
};

/**
 * Z33 (C42, third security review): what is kept in the browser is the signed-in user's (`user`, their id). The draft
 * and the folded headings carry it and are used only by the same user: on a shared office PC they were per browser,
 * so the next user's notepad showed the previous user's unsaved text and saved it into their own note. The folded
 * headings are kept as fingerprints, not titles; signing out saves the last changes first and drops the draft.
 *
 * Review of Z33: each user's draft has a place of its own (`notes.draft.<id>`, R3: in one shared place, the next user
 * who opened the notepad emptied it, and the unsaved text the manual promises back was lost); the older copies, an
 * unmarked draft and folded headings kept as their titles (`{title: true}`), are removed, not only ignored (R4: the
 * previous user's heading titles stayed in the browser until someone folded a heading).
 */
function notepad({ url, user }) {
    const mine = (kept) => (kept && kept.user === user ? kept : null);
    const draftKey = `notes.draft.${user}`;
    const folds = store.get('notes.folded', null);
    if (folds !== null && (typeof folds !== 'object' || !('user' in folds) || typeof folds.keys !== 'object' || folds.keys === null)) {
        localStorage.removeItem('notes.folded');
    }
    return {
        open: store.get('notes.open', false),
        loaded: false,
        body: '',
        saved: '',       // what the server has (to know whether there are changes)
        savedAt: '',     // HH:MM of the last save
        version: 0,
        status: '',
        conflict: null,  // {body, version, saved}
        timer: null,
        saving: false,
        folded: mine(folds)?.keys ?? {},   // fingerprint => true
        active: {},      // the toolbar's state where the cursor is (bold, h2, todo…)
        range: null,     // the last selection in the editor (a toolbar button puts it back)

        init() {
            if (this.open) this.load();
            this.$watch('open', (v) => { store.set('notes.open', v); if (v && !this.loaded) this.load(); });
            // back to this tab: a newer copy saved elsewhere is shown (or, with unsaved changes here, the choice)
            document.addEventListener('visibilitychange', () => { if (!document.hidden && this.open && this.loaded) this.check(); });
            // leaving with changes not saved yet (review of N05): kept in this browser, and sent with a request that
            // outlives the page when it is small enough; the next page restores the kept copy if the save was lost
            window.addEventListener('pagehide', () => this.leaving());
            document.addEventListener('selectionchange', () => this.selected());
            document.querySelectorAll('form[action$="/logout"]').forEach((f) => f.addEventListener('submit', (e) => this.signingOut(e)));
        },
        /** «Έξοδος»: the last changes saved before the session ends; then the draft is not kept (Z33) */
        async signingOut(e) {
            if (this.signedOut) return;   // sent again below
            this.signedOut = true;
            const form = e.currentTarget;
            if (this.loaded && (this.dirty || this.saving)) {
                e.preventDefault();
                for (let i = 0; i < 50 && this.saving; i++) await new Promise((r) => setTimeout(r, 100));
                if (this.dirty) await this.save();
            }
            // a save that failed: kept, for this user only; one not restored yet (the panel was not opened): kept too
            if (this.loaded && !this.dirty) localStorage.removeItem(draftKey);
            if (e.defaultPrevented) form.submit();
        },
        foldsChanged() { store.set('notes.folded', { user, keys: this.folded }); },
        isFolded(title) { return !!this.folded[foldKey(title)]; },
        leaving() {
            if (!this.loaded || (!this.dirty && !this.saving)) return;
            store.set(draftKey, { user, body: this.body, version: this.version });
            if (!this.dirty || new Blob([this.body]).size > 60000) return;
            const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
            fetch(url, {
                method: 'POST', credentials: 'same-origin', keepalive: true,
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify({ body: this.body, version: this.version }),
            }).catch(() => {});
        },
        get dirty() { return this.body !== this.saved; },

        async request(method, data) {
            const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
            const r = await fetch(url, {
                method, credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
                body: data ? JSON.stringify(data) : undefined,
            });
            return { status: r.status, data: await r.json().catch(() => ({})) };
        },
        async load() {
            try {
                const { data } = await this.request('GET');
                this.body = this.saved = data.body ?? '';
                this.version = data.version ?? 0;
                // a copy kept when the last page was left with changes not saved (review of N05)
                // Z33: this user's own only; another user's is left for them (R3), an older unmarked one is removed
                const draft = mine(store.get(draftKey, null));
                localStorage.removeItem(draftKey);
                localStorage.removeItem('notes.draft');
                const restored = draft && typeof draft.body === 'string' && draft.body !== this.saved;
                if (restored) {
                    this.body = draft.body;
                    this.version = draft.version;   // an older base than the server's: the save then asks (409)
                }
                this.savedAt = data.saved ?? '';
                this.status = this.savedAt ? `Αποθηκεύτηκε ${this.savedAt}` : '';
                this.draw();
                this.loaded = true;
                if (restored) this.save();
            } catch {
                this.status = 'Οι σημειώσεις δεν φορτώθηκαν. Δοκιμάστε ξανά.';
            }
        },
        async check() {
            const { data } = await this.request('GET');
            if ((data.version ?? 0) <= this.version) return;
            if (this.dirty) { this.conflict = data; return; }
            this.body = this.saved = data.body ?? '';
            this.version = data.version;
            this.savedAt = data.saved ?? '';
            this.status = this.savedAt ? `Αποθηκεύτηκε ${this.savedAt}` : '';
            this.draw();
        },
        typed() {
            this.status = 'Μη αποθηκευμένες αλλαγές…';
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.save(), 1000);
        },
        async save(force = false) {
            clearTimeout(this.timer);
            this.timer = null;
            // a save still on its way: this one after it (review of N05: also when the text went back to the saved one)
            if (this.saving) { this.timer = setTimeout(() => this.save(force), 300); return; }
            if (!force && !this.dirty) {   // typed back to what is stored: nothing to save
                this.status = this.savedAt ? `Αποθηκεύτηκε ${this.savedAt}` : '';
                return;
            }
            this.saving = true;
            const body = this.body;
            try {
                const { status, data } = await this.request('POST', { body, version: this.version, force });
                if (status === 409 && (data.body ?? '') === body) {
                    // the newer copy is this very text (e.g. sent as the last page was left): nothing to choose
                    this.saved = body;
                    this.version = data.version;
                    this.savedAt = data.saved ?? '';
                    this.status = this.savedAt ? `Αποθηκεύτηκε ${this.savedAt}` : '';
                } else if (status === 409) {
                    this.conflict = data;
                    this.status = 'Οι σημειώσεις άλλαξαν σε άλλη καρτέλα: δεν αποθηκεύτηκαν.';
                } else if (status === 200) {
                    this.saved = body;
                    this.version = data.version;
                    this.conflict = null;
                    this.savedAt = data.saved;
                    this.status = `Αποθηκεύτηκε ${data.saved}`;
                    if (this.body !== body) this.typed();   // changed while it was being saved: save that too
                } else {
                    this.status = data.message ?? 'Δεν αποθηκεύτηκε. Δοκιμάστε ξανά.';
                }
            } catch {
                this.status = 'Δεν αποθηκεύτηκε (χωρίς σύνδεση). Δοκιμάστε ξανά.';
            } finally {
                this.saving = false;
            }
        },
        takeTheirs() {
            this.body = this.saved = this.conflict.body ?? '';
            this.version = this.conflict.version;
            this.savedAt = this.conflict.saved ?? '';
            this.status = this.savedAt ? `Αποθηκεύτηκε ${this.savedAt}` : '';
            this.conflict = null;
            this.draw();
        },
        keepMine() { this.save(true); },

        // ---- the editor (N07) ----
        /** the stored text drawn into the editor (on load, a newer copy, the other tab's copy) */
        draw() {
            this.$refs.editor.innerHTML = render(this.body);
            this.range = null;
            this.applyFolds();
        },
        /** after every change in the editor: the text to store from what it shows */
        edited(e = null) {
            const ed = this.$refs.editor;
            // everything deleted: a plain empty paragraph again (the browser keeps the first block's heading or list)
            if (e?.inputType?.startsWith('delete') && ed.textContent.trim() === '' && !ed.querySelector('li')) {
                ed.innerHTML = '<p><br></p>';
                document.getSelection().collapse(ed.firstChild, 0);
            }
            // a to-do started by Enter after a ticked one starts not ticked
            const li = this.blockAt()?.closest('li.note-todo.done');
            if (li && li.textContent.trim() === '') li.classList.remove('done');
            if (!ed.firstChild) ed.innerHTML = '<p><br></p>';   // emptied: typing goes on in a paragraph
            this.applyFolds();
            this.unfoldAtCursor();
            this.body = serialize(ed);
            this.selected();
            this.typed();
        },
        /** the block (paragraph, heading, list item) where the cursor is, or null */
        blockAt() {
            const sel = document.getSelection();
            const ed = this.$refs.editor;
            const node = sel?.rangeCount ? sel.anchorNode : null;
            if (!node || !ed.contains(node)) return null;
            const el = node.nodeType === 1 ? node : node.parentElement;
            const block = el.closest('h1, h2, h3, h4, h5, h6, li, p, div');
            return block && block !== ed && ed.contains(block) ? block : null;
        },
        /** the list items the selection touches */
        items() {
            const sel = document.getSelection();
            if (!sel?.rangeCount) return [];
            const range = sel.getRangeAt(0);
            return [...this.$refs.editor.querySelectorAll('li')].filter((li) => range.intersectsNode(li));
        },
        /** the cursor moved: remembered, and the toolbar shows what is there */
        selected() {
            const sel = document.getSelection();
            if (!sel?.rangeCount || !this.$refs.editor?.contains(sel.anchorNode)) return;
            this.range = sel.getRangeAt(0).cloneRange();
            const block = this.blockAt();
            const tag = block?.tagName ?? '';
            const todo = tag === 'LI' && block.classList.contains('note-todo');
            this.active = {
                bold: document.queryCommandState('bold'), italic: document.queryCommandState('italic'),
                h1: tag === 'H1', h2: tag === 'H2', h3: tag === 'H3',
                list: tag === 'LI' && !todo, todo,
            };
        },
        /** the editor focused with the selection a toolbar button found */
        focus() {
            const ed = this.$refs.editor;
            if (document.activeElement !== ed) ed.focus();
            const sel = document.getSelection();
            if (this.range && !(sel.rangeCount && ed.contains(sel.anchorNode))) {
                sel.removeAllRanges();
                sel.addRange(this.range);
            }
            document.execCommand('defaultParagraphSeparator', false, 'p');
        },
        command(name, value = null) {
            if (!this.loaded) return;
            this.focus();
            document.execCommand(name, false, value);
            this.edited();
        },
        /** a list item back to a paragraph (a heading is never inside a list) */
        unlist() {
            const li = this.blockAt()?.closest('li');
            if (li) document.execCommand(li.parentElement.tagName === 'OL' ? 'insertOrderedList' : 'insertUnorderedList');
        },
        /** title (1), heading (2), subheading (3); again on the same one: back to plain text */
        heading(n) {
            if (!this.loaded) return;
            this.focus();
            const same = this.blockAt()?.tagName === `H${n}`;
            this.unlist();
            document.execCommand('formatBlock', false, same ? '<p>' : `<h${n}>`);
            this.edited();
        },
        bullets() {
            if (!this.loaded) return;
            this.focus();
            const items = this.items();
            if (items.length && items.every((li) => li.classList.contains('note-todo'))) {
                items.forEach((li) => li.classList.remove('note-todo', 'done'));   // to-dos become bullets
            } else {
                document.execCommand('insertUnorderedList');
            }
            this.edited();
        },
        todo() {
            if (!this.loaded) return;
            this.focus();
            let items = this.items();
            if (items.length && items.every((li) => li.classList.contains('note-todo'))) {
                document.execCommand('insertUnorderedList');   // to-dos back to plain text
            } else {
                if (!items.length || items.some((li) => li.parentElement.tagName !== 'UL')) {
                    if (items.some((li) => li.parentElement.tagName === 'OL')) document.execCommand('insertOrderedList');
                    document.execCommand('insertUnorderedList');
                }
                items = this.items();
                items.forEach((li) => li.classList.add('note-todo'));
            }
            this.edited();
        },
        link() {
            if (!this.loaded) return;
            this.focus();
            const chosen = this.range && !this.range.collapsed;
            const answer = window.prompt('Διεύθυνση του συνδέσμου (https://…):', 'https://');
            if (answer === null) return;
            const href = safeUrl(answer);
            if (!href) { window.alert('Μόνο διευθύνσεις που αρχίζουν με http://, https:// ή mailto:'); return; }
            this.focus();
            if (chosen) document.execCommand('createLink', false, href);
            else document.execCommand('insertHTML', false, `<a href="${escapeHtml(href)}">${escapeHtml(href)}</a>&nbsp;`);
            this.edited();
        },
        /** N08: today's date (05/12/2026) or the time now (14:05), Greek time as everywhere in the app, typed in at the
         *  cursor as plain text (it replaces a selection) */
        stamp(what) {
            if (!this.loaded) return;
            const options = what === 'date'
                ? { day: '2-digit', month: '2-digit', year: 'numeric' }
                : { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' };
            const text = new Intl.DateTimeFormat('el-GR', { timeZone: 'Europe/Athens', ...options }).format(new Date());
            this.focus();
            document.execCommand('insertText', false, text);
            this.edited();
        },
        /** a click on a link opens it; on a to-do's circle ticks it; on a heading's arrow folds its section */
        clicked(e) {
            const ed = this.$refs.editor;
            const a = e.target.closest('a[href]');
            if (a && ed.contains(a)) {
                e.preventDefault();
                const href = safeUrl(a.getAttribute('href'));
                if (href) window.open(href, '_blank', 'noopener,noreferrer');
                return;
            }
            const gutter = (el) => e.clientX < el.getBoundingClientRect().left + parseFloat(getComputedStyle(el).paddingLeft);
            const li = e.target.closest('li.note-todo');
            if (li && ed.contains(li) && gutter(li)) {
                li.classList.toggle('done');
                this.edited();
                return;
            }
            const h = e.target.closest('h1, h2, h3');
            if (h && ed.contains(h) && gutter(h)) this.fold(h);
        },
        /** the section the cursor went into opened (review of N07: Enter at the end of a folded heading) */
        unfoldAtCursor() {
            const ed = this.$refs.editor;
            let block = this.blockAt();
            while (block && block.parentElement !== ed) block = block.parentElement;
            for (let guard = 0; block?.classList.contains('note-hidden') && guard < 10; guard++) {
                let h = block.previousElementSibling;
                while (h && !h.classList.contains('folded')) h = h.previousElementSibling;
                if (!h) break;
                delete this.folded[foldKey(h.textContent.trim())];
                this.foldsChanged();
                this.applyFolds();
            }
        },
        /** formats the notepad does not keep (underline…) and dropped content are refused; a line break inside a heading
         *  or a list item too (review of N07: it is one line when stored), there Shift+Enter is a plain Enter */
        before(e) {
            if (e.inputType === 'insertLineBreak' && this.blockAt()?.closest('h1, h2, h3, h4, h5, h6, li')) {
                e.preventDefault();
                document.execCommand('insertParagraph');
                return;
            }
            if (/^format(Underline|StrikeThrough|Superscript|Subscript|FontColor|FontName|BackColor|Justify|Indent|Outdent)/.test(e.inputType)
                || e.inputType === 'insertFromDrop') e.preventDefault();
        },
        /** pasted content comes in as plain text */
        pasted(e) {
            e.preventDefault();
            const text = e.clipboardData?.getData('text/plain') ?? '';
            if (text) document.execCommand('insertText', false, text);
        },
        fold(h) {
            const title = h.textContent.trim();
            if (!title) return;
            const key = foldKey(title);
            if (this.folded[key]) delete this.folded[key];
            else this.folded[key] = true;
            this.foldsChanged();
            this.applyFolds();
            // the cursor never stays in a folded part: to the end of its heading
            const sel = document.getSelection();
            const node = sel?.rangeCount ? sel.anchorNode : null;
            const el = node && (node.nodeType === 1 ? node : node.parentElement);
            if (el?.closest('.note-hidden')) {
                const r = document.createRange();
                r.selectNodeContents(h);
                r.collapse(false);
                sel.removeAllRanges();
                sel.addRange(r);
            }
        },
        /** the blocks under a folded heading hidden, up to the next heading of the same or a higher level */
        applyFolds() {
            let below = 0;   // the level of the folded heading being hidden under, or 0
            for (const el of this.$refs.editor.children) {
                const level = Number(/^H([1-3])$/.exec(el.tagName)?.[1] ?? 0);
                if (level && below && level <= below) below = 0;
                el.classList.toggle('note-hidden', below > 0);
                if (level) {
                    const folded = !below && this.isFolded(el.textContent.trim());
                    el.classList.toggle('folded', folded);
                    if (folded) below = level;
                }
                if (el.classList.length === 0) el.removeAttribute('class');
            }
        },
    };
}

const register = () => window.Alpine.data('notepad', notepad);
if (window.Alpine) register();
document.addEventListener('alpine:init', register);
