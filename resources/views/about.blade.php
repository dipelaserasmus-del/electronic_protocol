@extends('layouts.modern')
{{-- N03: first page on the new layout. W02 (owner, 2026-12-01): open to every visitor (linked from the first page).
     LIC01 (owner, 2026-12-04): rewritten for the new version and its licence (LICENSE, NOTICE); the original developers
     stay named in «Ιστορικό»; no e-mail addresses and no donation button.
     RD01 (owner, 2026-12-05): Claude Code named as the programmer of the new version, as in the README.
     W06 (owner, 2026-12-13): the manual's link, and for signed-in users the installed version. --}}
@section('title', 'Πληροφορίες')
@section('content')
    {{-- W02: open to every visitor; one not signed in goes back to the sign-in page from here --}}
    <div class="d-flex justify-content-between align-items-center">
        <div>@guest<a href="{{ url('/') }}" id="about-back" class="btn btn-sm btn-outline-primary rounded-pill"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Είσοδος</a>@endguest</div>
        <x-page-preferences />   {{-- R3l --}}
    </div>
    <div class="row justify-content-center">
        <div class="col-lg-8 col-md-10">
            <h1 class="h2 text-center mb-4">Πληροφορίες</h1>

            <div class="card mb-4" id="about-app">
                <div class="card-header text-center h5 bg-primary-subtle">Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ</div>
                <div class="card-body">
                    {{-- TH01 (owner, 2026-12-06): the application's emblem, the ship of Theseus, next to what it is --}}
                    <div class="d-flex flex-column flex-md-row align-items-center gap-3 mb-3">
                        <p class="mb-0">
                            Διαδικτυακή εφαρμογή για την τήρηση του πρωτοκόλλου εισερχομένων και εξερχομένων εγγράφων:
                            πρωτοκόλληση εγγράφων και e-mail με τα συνημμένα τους, φάκελοι αρχειοθέτησης και χρόνοι
                            διατήρησης, αναθέσεις, αναζήτηση, εκτυπώσεις και αντίγραφα ασφαλείας.
                        </p>
                        <div class="about-ship" id="about-ship" role="img" aria-label="Το πλοίο του Θησέα"></div>
                    </div>
                    {{-- TH01 (owner, 2026-12-06): the maintainer's two GitHub profiles --}}
                    <p class="mb-1" id="about-maintainer">
                        Συντήρηση: <a href="https://github.com/thagorastos" target="_blank" rel="noopener"><strong>thagorastos</strong></a>
                        · <a href="https://github.com/dipelaserasmus-del" target="_blank" rel="noopener">dipelaserasmus-del</a>
                    </p>
                    <p class="mb-0" id="about-programming">
                        Προγραμματισμός: <a href="https://claude.com/claude-code" target="_blank" rel="noopener"><strong>Claude Code</strong></a>
                        (Anthropic), βοηθός προγραμματισμού με τεχνητή νοημοσύνη, με την καθοδήγηση και τον έλεγχο του
                        thagorastos.
                    </p>
                    @if ($manualUrl = \App\Support\Manual::url())
                        <p class="mb-0 mt-1" id="about-manual">
                            Οδηγίες: <a href="{{ $manualUrl }}" target="_blank" rel="noopener"><strong>Εγχειρίδιο χρήσης</strong></a>
                        </p>
                    @endif
                    {{-- W06: not for visitors: which version runs is nobody else's business --}}
                    @auth
                        @if ($version = \App\Support\AppVersion::label())
                            <p class="mb-0 mt-1" id="about-version">Έκδοση: <strong>{{ $version }}</strong></p>
                        @endif
                    @endauth
                </div>
            </div>

            <div class="card mb-4" id="about-licence">
                <div class="card-header text-center h5 bg-warning-subtle">Άδεια χρήσης</div>
                <div class="card-body">
                    <p>
                        Το Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ διατίθεται <b>δωρεάν</b> σε φορείς του δημόσιου τομέα και σε μη
                        κερδοσκοπικούς φορείς.
                    </p>
                    <ul>
                        <li>Εγκαθίσταται στην υποδομή του Πανελλήνιου Σχολικού Δικτύου (sch.gr) ή σε υπολογιστή ή
                            διακομιστή στις εγκαταστάσεις του φορέα.</li>
                        <li>Ιδιώτες και ιδιωτικά σχολεία μπορούν να το δοκιμάσουν· για πραγματική χρήση χρειάζονται
                            έγγραφη άδεια του δημιουργού.</li>
                        <li>Επιτρέπεται η τροποποίησή του μόνο για εσωτερική χρήση.</li>
                        <li>Απαγορεύονται η πώληση, η εμπορική εκμετάλλευση, η παροχή υπηρεσιών επί πληρωμή και η
                            διανομή τροποποιημένων εκδόσεων, εκτός αν ο δημιουργός το επιτρέψει εγγράφως.</li>
                    </ul>
                    <p class="mb-0">
                        Πλήρεις όροι:
                        <a href="https://github.com/dipelaserasmus-del/electronic_protocol/blob/master/LICENSE" target="_blank" rel="noopener">Άδεια Μη Εμπορικής Χρήσης</a>
                        και <a href="https://github.com/dipelaserasmus-del/electronic_protocol/blob/master/NOTICE" target="_blank" rel="noopener">σημειώσεις για τα πνευματικά δικαιώματα</a>.
                    </p>

                    <h2 class="h5 text-center bg-warning-subtle py-1 mt-4">Αποποίηση ευθυνών</h2>
                    <p>
                        Παρέχεται «ως έχει», χωρίς καμία εγγύηση. Στο μέγιστο βαθμό που επιτρέπει ο νόμος, ο δημιουργός
                        δεν ευθύνεται για ζημίες, απώλεια δεδομένων ή διακοπή λειτουργίας. Τα αντίγραφα ασφαλείας είναι
                        ευθύνη του χρήστη.
                    </p>

                    <h2 class="h5 text-center bg-warning-subtle py-1">Υποστήριξη</h2>
                    <p class="mb-0">
                        Δεν παρέχεται τεχνική υποστήριξη, ούτε υποχρέωση διορθώσεων, ενημερώσεων ή υλοποίησης αιτημάτων.
                    </p>
                </div>
            </div>

            <div class="card mb-4" id="about-history">
                <div class="card-header text-center h5 bg-secondary-subtle">Ιστορικό</div>
                <div class="card-body">
                    <p class="mb-0">
                        Το έργο βασίζεται αρχικά στο Ηλ. Πρωτόκολλο που δημιούργησαν ο <strong>Γεώργιος Θεοδώρου</strong>
                        και ο <strong>Παναγιώτης Ζώτος</strong> (2017), με τη συμβολή της κοινότητας «Το Στέκι των
                        Πληροφορικών». Η νέα έκδοση γράφτηκε από την αρχή το 2026· τα τμήματα του αρχικού έργου που
                        παραμένουν διέπονται από την άδεια MIT.
                    </p>
                </div>
            </div>

            <div class="card" id="about-credits">
                <div class="card-header text-center h5 bg-secondary-subtle">Λογισμικό τρίτων</div>
                <div class="card-body">
                    <p class="mb-0">
                        Γραμμένο σε PHP με το framework <a href="https://laravel.com/" target="_blank" rel="noopener"><strong>Laravel</strong></a>,
                        το <a href="https://livewire.laravel.com/" target="_blank" rel="noopener"><strong>Livewire</strong></a>
                        και το <a href="https://getbootstrap.com/" target="_blank" rel="noopener"><strong>Bootstrap</strong></a>
                        με τα Bootstrap Icons. Χρησιμοποιεί και άλλες βιβλιοθήκες ανοιχτού κώδικα, η καθεμιά με τη δική
                        της άδεια.
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection
