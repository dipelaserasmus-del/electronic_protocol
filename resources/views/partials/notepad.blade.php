{{-- N05: the user's notepad: a tab on the right edge of every page, a side panel (resources/modern/notes.js).
     N07: one mode: the text is written straight in its formatted form; the toolbar formats it. --}}
<div class="notepad" x-data="notepad({ url: @js(url('/notes')), user: @js(auth()->id()) })" x-on:keydown.escape.window="open = false" id="notepad">
    <button type="button" class="notepad-tab btn btn-primary shadow" x-on:click="open = ! open" x-show="! open"
            aria-controls="notepad-panel" :aria-expanded="open" id="notepad-tab">
        <i class="bi bi-journal-text" aria-hidden="true"></i> <span>Σημειώσεις</span></button>
    <aside class="notepad-panel shadow-lg border-start" id="notepad-panel" x-show="open" x-cloak x-transition.opacity
           role="complementary" aria-label="Οι σημειώσεις μου">
        <div class="notepad-head d-flex align-items-center gap-2 px-3 py-2 border-bottom">
            <h2 class="h6 mb-0 me-auto"><i class="bi bi-journal-text" aria-hidden="true"></i> Οι σημειώσεις μου</h2>
            <button type="button" class="btn-close" x-on:click="open = false" aria-label="Κλείσιμο"></button>
        </div>
        <div class="notepad-conflict alert alert-warning m-2 py-2 small" x-show="conflict" x-cloak role="alert" id="notepad-conflict">
            Οι σημειώσεις αποθηκεύτηκαν μετά σε άλλη καρτέλα ή υπολογιστή.
            <div class="d-flex gap-2 mt-1">
                <button type="button" class="btn btn-sm btn-outline-secondary" x-on:click="takeTheirs()" id="notepad-theirs">Φόρτωση των νεότερων</button>
                <button type="button" class="btn btn-sm btn-warning" x-on:click="keepMine()" id="notepad-mine">Κράτηση των δικών μου</button>
            </div>
        </div>
        {{-- mousedown.prevent: a button never takes the cursor out of the text --}}
        <div class="notepad-toolbar btn-toolbar gap-1 px-2 py-1 border-bottom" role="toolbar" aria-label="Μορφοποίηση" id="notepad-toolbar">
            <div class="btn-group btn-group-sm" role="group" aria-label="Επικεφαλίδες">
                <button type="button" class="btn btn-light" title="Τίτλος" aria-label="Τίτλος" id="notepad-h1" :class="active.h1 && 'active'" :aria-pressed="!! active.h1"
                        x-on:mousedown.prevent x-on:click="heading(1)"><i class="bi bi-type-h1" aria-hidden="true"></i></button>
                <button type="button" class="btn btn-light" title="Επικεφαλίδα" aria-label="Επικεφαλίδα" id="notepad-h2" :class="active.h2 && 'active'" :aria-pressed="!! active.h2"
                        x-on:mousedown.prevent x-on:click="heading(2)"><i class="bi bi-type-h2" aria-hidden="true"></i></button>
                <button type="button" class="btn btn-light" title="Υποεπικεφαλίδα" aria-label="Υποεπικεφαλίδα" id="notepad-h3" :class="active.h3 && 'active'" :aria-pressed="!! active.h3"
                        x-on:mousedown.prevent x-on:click="heading(3)"><i class="bi bi-type-h3" aria-hidden="true"></i></button>
            </div>
            <div class="btn-group btn-group-sm" role="group" aria-label="Γραμματοσειρά">
                <button type="button" class="btn btn-light" title="Έντονα (Ctrl+B)" aria-label="Έντονα" id="notepad-bold" :class="active.bold && 'active'" :aria-pressed="!! active.bold"
                        x-on:mousedown.prevent x-on:click="command('bold')"><i class="bi bi-type-bold" aria-hidden="true"></i></button>
                <button type="button" class="btn btn-light" title="Πλάγια (Ctrl+I)" aria-label="Πλάγια" id="notepad-italic" :class="active.italic && 'active'" :aria-pressed="!! active.italic"
                        x-on:mousedown.prevent x-on:click="command('italic')"><i class="bi bi-type-italic" aria-hidden="true"></i></button>
            </div>
            <div class="btn-group btn-group-sm" role="group" aria-label="Λίστες">
                <button type="button" class="btn btn-light" title="Λίστα" aria-label="Λίστα" id="notepad-list" :class="active.list && 'active'" :aria-pressed="!! active.list"
                        x-on:mousedown.prevent x-on:click="bullets()"><i class="bi bi-list-ul" aria-hidden="true"></i></button>
                <button type="button" class="btn btn-light" title="Εκκρεμότητα" aria-label="Εκκρεμότητα" id="notepad-todo" :class="active.todo && 'active'" :aria-pressed="!! active.todo"
                        x-on:mousedown.prevent x-on:click="todo()"><i class="bi bi-check2-circle" aria-hidden="true"></i></button>
            </div>
            <div class="btn-group btn-group-sm" role="group" aria-label="Σύνδεσμος, ημερομηνία και ώρα">
                <button type="button" class="btn btn-light" title="Σύνδεσμος" aria-label="Σύνδεσμος" id="notepad-link"
                        x-on:mousedown.prevent x-on:click="link()"><i class="bi bi-link-45deg" aria-hidden="true"></i></button>
                {{-- N08: today's date / the time now, typed in at the cursor --}}
                <button type="button" class="btn btn-light" title="Σημερινή ημερομηνία" aria-label="Σημερινή ημερομηνία" id="notepad-date"
                        x-on:mousedown.prevent x-on:click="stamp('date')"><i class="bi bi-calendar-event" aria-hidden="true"></i></button>
                <button type="button" class="btn btn-light" title="Τρέχουσα ώρα" aria-label="Τρέχουσα ώρα" id="notepad-time"
                        x-on:mousedown.prevent x-on:click="stamp('time')"><i class="bi bi-clock" aria-hidden="true"></i></button>
            </div>
        </div>
        {{-- filled by notes.js (draw / render): no Alpine directive inside it --}}
        <div class="notepad-editor flex-grow-1 overflow-auto" x-ref="editor" id="notepad-editor"
             :contenteditable="loaded ? 'true' : 'false'" role="textbox" aria-multiline="true" aria-label="Σημειώσεις"
             spellcheck="true" :class="body.trim() === '' && 'is-empty'"
             x-on:input="edited($event)" x-on:beforeinput="before($event)" x-on:paste="pasted($event)" x-on:drop.prevent
             x-on:click="clicked($event)"></div>
        <div class="notepad-status small text-body-secondary px-3 py-1 border-top" x-text="status" id="notepad-status" aria-live="polite"></div>
    </aside>
</div>
