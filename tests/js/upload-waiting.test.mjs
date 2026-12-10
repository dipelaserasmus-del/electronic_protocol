// Z33 review (R14): the line the protocol form shows while uploads wait for the server's throttle
// (resources/views/livewire/protocol-form.blade.php, #upload-waiting; Z33, C44). The wait is at least one second
// (ProtocolForm::uploadWaitFor()), so one second was common, and the line read «σε 1 δευτερόλεπτα…».
//
// Plain Node, no packages: node --test tests/js/*.test.mjs   (CI: the browser tests' job)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const blade = readFileSync(new URL('../../resources/views/livewire/protocol-form.blade.php', import.meta.url), 'utf8');
const block = blade.match(/id="upload-waiting"[\s\S]*?<\/div>/);
assert.ok(block, 'the waiting line is on the form');
const expression = block[0].match(/x-text="([^"]*)"/)[1];
/** the line as Alpine shows it after `waiting` seconds (the expression is evaluated as Alpine does, with the component's data) */
const line = (waiting) => new Function('waiting', `return ${expression};`)(waiting);

test('one second is singular', () => {
    assert.equal(line(1), 'Πολλά αρχεία σε λίγο χρόνο: τα επόμενα ανεβαίνουν σε 1 δευτερόλεπτο…');
});

test('more seconds are plural', () => {
    assert.equal(line(2), 'Πολλά αρχεία σε λίγο χρόνο: τα επόμενα ανεβαίνουν σε 2 δευτερόλεπτα…');
    assert.equal(line(45), 'Πολλά αρχεία σε λίγο χρόνο: τα επόμενα ανεβαίνουν σε 45 δευτερόλεπτα…');
});
