{{-- R7f (owner, 2026-12-08): an e-mail file (.eml) dropped on the protocol list → «make a new protocol from it?» → on yes,
     it goes up (App\Livewire\ListEmailDrop) and Νέο opens filled in from it, as if it had been dropped there.
     Only on the list, only for users who may create protocols (protocols/list.blade.php). The drag is recognised as in
     the form (R1e: Firefox on Linux may announce files only as application/x-moz-file or text/uri-list, or with no types
     until the drop); drags that start on the page itself (rows, text) are left alone. --}}
<div class="list-email-drop"
     x-data="{ over: false, depth: 0, inside: false, src: null, state: 'ask', name: '', file: null, problem: '', progress: null, opening: false,
               maxBytes: {{ $maxBytes }},
               hasFiles(e) {
                   {{-- a drag that started on the page; review: its element gone (the list refreshed under it, so no
                        dragend came) no longer counts --}}
                   if (this.inside && this.src?.isConnected !== false) return false;
                   this.inside = false; this.src = null;
                   const t = [...(e.dataTransfer?.types || [])];
                   return t.length === 0 || t.includes('Files') || t.includes('application/x-moz-file') || t.includes('text/uri-list');
               },
               enter(e) { if (this.hasFiles(e)) { e.preventDefault(); this.depth++; this.over = true } },
               hover(e) { if (this.hasFiles(e)) { e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; this.over = true } },
               leave(e) { if (this.hasFiles(e)) { this.depth = Math.max(0, this.depth - 1); if (! this.depth) this.over = false } },
               drop(e) {
                   const fromOutside = this.hasFiles(e);
                   this.inside = false;
                   if (! fromOutside) return;
                   e.preventDefault();   {{-- never let the browser open the file in place of the list --}}
                   this.depth = 0; this.over = false;
                   if (this.state === 'sending') return;   {{-- review: one e-mail at a time; the one going up opens Νέο --}}
                   const files = [...(e.dataTransfer?.files || [])];
                   if (! files.length) return;
                   const emails = files.filter(f => /\.eml$/i.test(f.name));
                   this.file = null; this.problem = ''; this.progress = null;
                   if (files.length > 1) {
                       this.state = 'wrong';
                       this.problem = emails.length > 1
                           ? 'Ρίξτε ένα email τη φορά: κάθε email γίνεται ένα νέο πρωτόκολλο.'
                           : 'Ρίξτε μόνο το email (.eml). Τα υπόλοιπα αρχεία επισυνάπτονται στη φόρμα «Νέο», στα Συνημμένα.';
                   } else if (! emails.length) {
                       this.state = 'wrong';
                       this.problem = 'Στη λίστα μπορείτε να ρίξετε ένα email αποθηκευμένο ως αρχείο .eml, για να γίνει νέο πρωτόκολλο. '
                           + 'Άλλα αρχεία επισυνάπτονται στη φόρμα «Νέο», στα Συνημμένα.';
                   } else if (files[0].size > this.maxBytes) {
                       this.state = 'wrong';
                       this.problem = 'Το email είναι μεγαλύτερο από το όριο των {{ intdiv($maxBytes, 1048576) }} MB και δεν μπορεί να ανέβει.';
                   } else {
                       this.state = 'ask';
                       this.file = files[0];
                   }
                   this.name = files.length === 1 ? files[0].name : '';
                   this.open();
               },
               {{-- Bootstrap ignores show() while the dialog is still closing (a drop right after Άκυρο): shown again
                    once it has closed --}}
               open() {
                   {{-- review: already open (another drop on it): Bootstrap would ignore show() and send no event, so only
                        the focus moves; still closing: shown again once closed --}}
                   if (this.$refs.dialog.classList.contains('show') && ! this.opening) { this.$nextTick(() => this.shown()); return }
                   this.opening = true; bootstrap.Modal.getOrCreateInstance(this.$refs.dialog).show()
               },
               shown() { this.opening = false; this.$refs.dialog.querySelector(this.state === 'ask' ? '#list-email-create' : '#list-email-close')?.focus() },
               hidden() { if (this.opening) bootstrap.Modal.getOrCreateInstance(this.$refs.dialog).show() },
               create() {
                   if (! this.file || this.state === 'sending') return;
                   this.state = 'sending'; this.progress = 0;
                   {{-- the server checks it (ListEmailDrop::updatedEmail) and opens Νέο; a refusal comes back as
                        list-email-refused and stays in the dialog --}}
                   $wire.upload('email', this.file,
                       () => { this.progress = 100 },
                       () => { if (this.state === 'sending') { this.state = 'failed'; this.problem = 'Το email δεν ανέβηκε. Δοκιμάστε ξανά.' } this.progress = null },
                       (p) => { this.progress = p.detail.progress });
               },
               refused(message) { if (this.state !== 'sending') return; this.state = 'failed'; this.progress = null; this.problem = message } }"
     x-on:dragstart.window="inside = true; src = $event.target" x-on:dragend.window="inside = false; src = null"
     x-on:dragenter.window="enter($event)" x-on:dragover.window="hover($event)"
     x-on:dragleave.window="leave($event)" x-on:drop.window="drop($event)"
     x-on:list-email-refused.window="refused($event.detail.message)">

    {{-- whole-window drop target while files are dragged over the list (the form's look, R1c) --}}
    <div class="drop-overlay position-fixed top-0 start-0 w-100 h-100" x-show="over" x-cloak x-transition.opacity aria-hidden="true">
        <div class="bg-body rounded-4 shadow p-4 fs-4 border border-primary border-2">✉️ Αφήστε ένα email (.eml) για νέο πρωτόκολλο</div>
    </div>

    <div class="modal fade" id="list-email-dialog" tabindex="-1" aria-labelledby="list-email-title" aria-hidden="true"
         x-ref="dialog" wire:ignore.self
         x-on:shown-bs-modal.dot="shown()" x-on:hidden-bs-modal.dot="hidden()"
         {{-- review: while it goes up the dialog stays (Esc, a click outside): closing would not stop it opening Νέο --}}
         x-on:hide-bs-modal.dot="if (state === 'sending') $event.preventDefault()">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="list-email-title">
                        <i class="bi bi-envelope-plus me-1" aria-hidden="true"></i>Νέο πρωτόκολλο από email
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Κλείσιμο" x-bind:disabled="state === 'sending'"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2 text-break" x-show="name" x-cloak id="list-email-name">
                        <i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i><strong x-text="name"></strong>
                    </p>
                    <div x-show="state === 'ask' || state === 'sending'" id="list-email-question">
                        <p class="mb-1">Να δημιουργηθεί νέο πρωτόκολλο με βάση αυτό το email;</p>
                        <p class="small text-body-secondary mb-0">Θα ανοίξει η φόρμα «Νέο» προσυμπληρωμένη με στοιχεία από το email και θα
                            περιλαμβάνει ως συνημμένο το παρόν email και ξεχωριστά τα συνημμένα του που αυτό περιέχει. Τίποτα δεν
                            αποθηκεύεται μέχρι να πατήσετε Αποθήκευση.</p>
                    </div>
                    <div class="progress mt-3" role="progressbar" aria-label="Ανέβασμα του email" x-show="state === 'sending'" x-cloak
                         x-bind:aria-valuenow="progress ?? 0" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar" x-bind:style="`width: ${progress ?? 0}%`"></div>
                    </div>
                    {{-- not one .eml (said here), refused by the server (ListEmailDrop::updatedEmail: size, a file that runs
                         code) or the upload failed --}}
                    <div class="alert py-2 mb-0" role="alert" id="list-email-problem" x-show="state === 'wrong' || state === 'failed'" x-cloak
                         x-bind:class="state === 'failed' ? 'alert-danger' : 'alert-warning'">
                        <span x-text="problem"></span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary rounded-pill" data-bs-dismiss="modal" id="list-email-close"
                            x-bind:disabled="state === 'sending'" x-text="state === 'ask' ? 'Άκυρο' : 'Κλείσιμο'">Άκυρο</button>
                    <button type="button" class="btn btn-success rounded-pill" id="list-email-create" x-show="state === 'ask' || state === 'sending'"
                            x-on:click="create()" x-bind:disabled="state === 'sending'">
                        <span class="spinner-border spinner-border-sm me-1" aria-hidden="true" x-show="state === 'sending'" x-cloak></span>
                        <i class="bi bi-plus-lg me-1" aria-hidden="true" x-show="state !== 'sending'"></i>Νέο πρωτόκολλο
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
