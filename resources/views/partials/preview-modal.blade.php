{{-- R4c: the preview of a file (one per page; filled by resources/modern/preview.js from the 👁 buttons) --}}
<div class="modal fade" id="preview-modal" tabindex="-1" aria-labelledby="preview-title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-fullscreen-lg-down preview-dialog">
        <div class="modal-content">
            <div class="modal-header gap-2 py-2">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-preview-step="-1" title="Προηγούμενο αρχείο (←)" aria-label="Προηγούμενο αρχείο">‹</button>
                <span class="small text-body-secondary text-nowrap" id="preview-count"></span>
                <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-preview-step="1" title="Επόμενο αρχείο (→)" aria-label="Επόμενο αρχείο">›</button>
                <h2 class="modal-title h6 text-truncate mb-0 flex-grow-1 ms-2" id="preview-title"></h2>
                <x-stamp-toggle id="preview-stamp" class="me-2 text-nowrap" />
                {{-- R5z (owner, 2026-12-01): an e-mail's attachment before registering: the switch is there, greyed out, so that
                     users know the stamp comes once the e-mail has a protocol number --}}
                @php($later = 'Η σφραγίδα θα είναι διαθέσιμη αφού αποδοθεί αριθμός πρωτοκόλλου.')
                <div class="form-check form-switch mb-0 me-2 text-nowrap stamp-toggle" id="preview-stamp-later" title="{{ $later }}" hidden>
                    <input class="form-check-input" type="checkbox" role="switch" id="preview-stamp-later-input" disabled title="{{ $later }}" aria-describedby="preview-stamp-later-why">
                    <label class="form-check-label small" for="preview-stamp-later-input" title="{{ $later }}">Με σφραγίδα</label>
                    <span class="visually-hidden" id="preview-stamp-later-why">{{ $later }}</span>
                </div>
                {{-- R4n (owner, 2026-11-26): where the stamp goes on this file, when the usual place hides something --}}
                <div class="btn-group btn-group-sm me-2" role="group" id="preview-place" aria-label="Θέση της σφραγίδας σε αυτό το αρχείο" hidden>
                    @foreach (\App\Services\Protocols\Stamp::PLACES as $place => $label)
                        <button type="button" class="btn btn-outline-secondary" data-stamp-place="{{ $place }}" aria-pressed="false"
                                title="Σφραγίδα {{ $label }} (σε αυτό το αρχείο, για όλους)" aria-label="Σφραγίδα {{ $label }}">
                            <i class="bi bi-{{ ['top-left' => 'arrow-up-left', 'top-center' => 'arrow-up', 'top-right' => 'arrow-up-right'][$place] }}" aria-hidden="true"></i></button>
                    @endforeach
                </div>
                {{-- R4p (owner, 2026-11-27): the stamp on this file as it is (see-through, number and date on white) or opaque --}}
                <div class="btn-group btn-group-sm me-2" role="group" id="preview-opacity" aria-label="Η σφραγίδα σε αυτό το αρχείο: διάφανη ή αδιαφανής" hidden>
                    <button type="button" class="btn btn-outline-secondary" data-stamp-opaque="0" aria-pressed="false"
                            title="Διάφανη σφραγίδα: φαίνεται ό,τι είναι από κάτω, ο αριθμός και η ημερομηνία σε λευκό (σε αυτό το αρχείο, για όλους)" aria-label="Διάφανη σφραγίδα">
                        <i class="bi bi-transparency" aria-hidden="true"></i></button>
                    <button type="button" class="btn btn-outline-secondary" data-stamp-opaque="1" aria-pressed="false"
                            title="Αδιαφανής σφραγίδα: όλη σε λευκό, δεν φαίνεται τίποτα από κάτω (σε αυτό το αρχείο, για όλους)" aria-label="Αδιαφανής σφραγίδα">
                        <i class="bi bi-square-fill" aria-hidden="true"></i></button>
                </div>
                <a class="btn btn-sm btn-outline-primary rounded-pill text-nowrap" id="preview-download" href="#" download>
                    <i class="bi bi-download me-1" aria-hidden="true"></i>Λήψη</a>
                <button type="button" class="btn-close ms-1" data-bs-dismiss="modal" aria-label="Κλείσιμο"></button>
            </div>
            <div class="small px-3 py-1 bg-warning-subtle border-bottom" id="preview-note" hidden>
                Κατά προσέγγιση εμφάνιση: η μορφή (γραμματοσειρές, διάταξη) μπορεί να διαφέρει. Για το ακριβές αρχείο πατήστε <em>Λήψη</em>.
            </div>
            {{-- R5zf (owner, 2026-12-11): a Word file is shown converted, without the stamp; the stamp (and ↖ ↑ ↗, opacity) is in
                 the file «Λήψη» gives --}}
            <div class="small px-3 py-1 bg-info-subtle border-bottom" id="preview-word-stamp-note" hidden>
                <i class="bi bi-info-circle" aria-hidden="true"></i> Η σφραγίδα μπαίνει στο αρχείο που δίνει η <em>Λήψη</em>· η προεπισκόπηση δείχνει το αρχείο χωρίς αυτήν.
            </div>
            <div class="small px-3 py-1 bg-info-subtle border-bottom" id="preview-stamp-note" hidden>
                <i class="bi bi-patch-check" aria-hidden="true"></i> Η σφραγίδα είναι μέσα στο αρχείο: αποθηκεύτηκε έτσι, πριν από την αλλαγή του τρόπου σφράγισης.
            </div>
            <div class="modal-body p-0 preview-body" id="preview-body"></div>
        </div>
    </div>
</div>
