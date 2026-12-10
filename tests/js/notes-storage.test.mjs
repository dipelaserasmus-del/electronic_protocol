// Z33 (C42, third security review): what the notepad (resources/modern/notes.js) keeps in the browser belongs to one
// user. Before, the unsaved draft and the folded headings were kept per browser: on a shared office PC the next
// user's notepad showed the previous user's draft and saved it into their own note.
//
// Plain Node, no packages: node --test tests/js/*.test.mjs   (CI: the browser tests' job)
import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';

const storage = new Map();
globalThis.localStorage = {
    getItem: (k) => (storage.has(k) ? storage.get(k) : null),
    setItem: (k, v) => storage.set(k, String(v)),
    removeItem: (k) => storage.delete(k),
};
const listeners = {};
globalThis.document = {
    addEventListener: () => {},
    querySelector: () => null,
    querySelectorAll: () => [],
    getSelection: () => null,
    hidden: false,
};
let factory;
globalThis.window = { Alpine: { data: (name, fn) => { factory = fn; } }, addEventListener: (type, fn) => { listeners[type] = fn; } };
globalThis.fetch = async () => ({ status: 200, json: async () => ({}) });

await import('../../resources/modern/notes.js');

/** a notepad of `user` whose server holds `note`; records what it saves */
function pad(user, note = { body: '', version: 0, saved: null }) {
    const p = factory({ url: '/notes', user });
    p.$refs = { editor: { innerHTML: '', children: [] } };
    p.$watch = () => {};
    p.saves = [];
    p.request = async (method, data) => {
        if (method === 'POST') {
            p.saves.push(data);
            return { status: 200, data: { body: data.body, version: data.version + 1, saved: '09:00' } };
        }
        return { status: 200, data: note };
    };
    return p;
}

beforeEach(() => storage.clear());

test("another user's unsaved draft is never shown or saved", async () => {
    const a = pad(7, { body: 'του Α', version: 3, saved: '08:00' });
    await a.load();
    a.body = 'ιδιωτικό κείμενο του Α';   // typed, the page left before the save
    a.leaving();
    assert.ok([...storage.values()].some((v) => v.includes('ιδιωτικό')), 'kept in the browser for A');

    const b = pad(8, { body: 'του Β', version: 3, saved: '08:30' });
    await b.load();
    assert.equal(b.body, 'του Β');
    assert.deepEqual(b.saves, [], "nothing of A's saved into B's note");
    assert.ok(![...storage.values()].some((v) => v.includes('ιδιωτικό')), "A's text no longer in the browser");
});

test('their own draft comes back to the same user', async () => {
    const a = pad(7, { body: 'του Α', version: 3, saved: '08:00' });
    await a.load();
    a.body = 'ιδιωτικό κείμενο του Α';
    a.leaving();

    const again = pad(7, { body: 'του Α', version: 3, saved: '08:00' });
    await again.load();
    assert.equal(again.body, 'ιδιωτικό κείμενο του Α');
    assert.deepEqual(again.saves.map((s) => s.body), ['ιδιωτικό κείμενο του Α'], 'and is saved');
});

test('signing out saves the last changes first and keeps no draft', async () => {
    const a = pad(7, { body: 'του Α', version: 3, saved: '08:00' });
    await a.load();
    a.body = 'τελευταία αλλαγή';   // typed less than a second ago
    let sent = 0;
    const form = { submit: () => { sent++; } };
    const e = { currentTarget: form, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    await a.signingOut(e);
    assert.deepEqual(a.saves.map((s) => s.body), ['τελευταία αλλαγή']);
    assert.equal(sent, 1, 'then the sign-out goes on');
    a.leaving();   // the page goes
    assert.equal(storage.get('notes.draft'), undefined);
});

test('a draft kept by an older version (no owner) is dropped', async () => {
    storage.set('notes.draft', JSON.stringify({ body: 'κάποιου άλλου', version: 0 }));
    const b = pad(8);
    await b.load();
    assert.equal(b.body, '');
    assert.deepEqual(b.saves, []);
});

test('folded headings: kept for their user, their titles never stored', async () => {
    const a = pad(7);
    a.applyFolds = () => {};
    a.fold({ textContent: ' Μισθοδοσία Ιανουαρίου ' });
    const kept = [...storage.entries()].map(([k, v]) => k + v).join(' ');
    assert.ok(!kept.includes('Μισθοδοσία'), 'no heading text in the browser: ' + kept);
    assert.ok(pad(7).isFolded('Μισθοδοσία Ιανουαρίου'), 'still folded for A');
    assert.ok(!pad(8).isFolded('Μισθοδοσία Ιανουαρίου'), 'not for B');
});
