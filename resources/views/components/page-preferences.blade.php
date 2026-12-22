{{--
    R3l (owner, 2026-11-30): the user's own choices for the page in view, under a ⚙ at the right end of the page's title
    row (under the top bar), no longer in the user menu. Each page shows only the choices it can use:
    - Πλάτος σελίδας: every page (all of them are drawn in <main>, which the narrow width centres);
    - Αρχική σελίδα: the protocol list only (<x-page-preferences home />);
    - the holiday switch (HD01): the inbox and, HD02, the protocol list;
    - Εμφάνιση των e-mail, Σειρά των e-mail (R3m) and Το email (R5zb: below the form or beside
      it): the inbox only (<x-page-preferences envelope />), right after its «Ανανέωση».
    - E-mail για τα αντίγραφα ασφαλείας (R6p): the backups page, administrators only (<x-page-preferences backups />).
    - Διάταξη ενοτήτων (R1za): the protocol page only (<x-page-preferences :form="$layout['columns']" />): Μία στήλη /
      Δύο στήλες and Επαναφορά διάταξης, which were a row above the sections. Μία / Δύο στήλες shows only while two
      columns can be drawn (a window of 1200px or more and a page of 1100px or more, app.scss: .form-columns-choice),
      so under «Στενό, στο κέντρο» at its usual width it is not offered.
    Each section has an ⓘ with a tooltip. The choices are saved with the account at once (resources/modern/preferences.js);
    the menu stays open (data-bs-auto-close="outside") so the page changes in view. wire:ignore: the pages are Livewire
    components that redraw (the list polls), which would close an open menu or undo the pressed choice.
--}}
@props(['home' => false, 'envelope' => false, 'backups' => false, 'form' => null])
@auth
@php
    $user = auth()->user();
    $narrow = \App\Support\UserPreferences::get($user, 'width') === 'narrow';
    [$widthMin, $widthMax, $widthStep] = \App\Support\UserPreferences::RANGES['narrowWidth'];
    $url = url('/preferences');
    $sections = [
        'width' => 'Πόσο φαρδιές εμφανίζονται οι σελίδες: σε όλη την οθόνη ή στενές, στο κέντρο (με − / + γίνονται στενότερες ή φαρδύτερες, με ↺ ξανά όπως ήταν). Ισχύει σε όλες τις σελίδες και ακολουθεί τον λογαριασμό σας σε κάθε υπολογιστή.',
        'home' => 'Ποια λίστα ανοίγει μετά τη σύνδεση και με το «Λίστα» ή το όνομα της εφαρμογής πάνω αριστερά. Ακολουθεί τον λογαριασμό σας σε κάθε υπολογιστή.',
        'envelope' => 'Πώς ξεχωρίζουν μεταξύ τους τα e-mail στα Εισερχόμενα: με περίγραμμα φακέλου ή μόνο με μια γραμμή. Αφορά μόνο εσάς· όσο δεν επιλέγετε, ισχύει η αρχική επιλογή των Ρυθμίσεων.',
        'season' => 'Στις γιορτές (Χριστούγεννα, Πάσχα, καλοκαίρι) τα Εισερχόμενα και η λίστα πρωτοκόλλων αλλάζουν λίγο: ένα χρώμα και ένα μικρό σχέδιο. Με «Όχι» μένουν και τα δύο όπως πάντα ως την επόμενη περίοδο γιορτών. Αφορά μόνο εσάς.',
        'backupMail' => 'Αν θα λαμβάνετε στο e-mail σας το μήνυμα μετά από κάθε ημερήσιο αντίγραφο ασφαλείας (και για τα σφάλματα). Αφορά μόνο εσάς· οι άλλοι Διαχειριστές το επιλέγουν για τον εαυτό τους. Με «Όχι», ένα σφάλμα το βλέπετε ακόμη ως μήνυμα στην εφαρμογή.',
        'form' => 'Πώς είναι τοποθετημένες οι ενότητες της σελίδας του πρωτοκόλλου. Σύρετε μια ενότητα από τη λαβή της ⠿ για να τη μετακινήσετε και πατήστε ▴ / ▾ για να την κλείσετε ή να την ανοίξετε. Οι δύο στήλες χωρούν μόνο σε φαρδιά σελίδα· όταν δεν χωρούν, η επιλογή δεν εμφανίζεται. Ακολουθεί τον λογαριασμό σας σε κάθε υπολογιστή.',
        'inboxMail' => 'Καθορίζει το μέρος της οθόνης όπου εμφανίζεται το περιεχόμενο ενός email: είτε κάτω από τη φόρμα είτε δίπλα στη φόρμα. Η επιλογή «δίπλα» λαμβάνεται υπ\' όψιν μόνο εφόσον το πλάτος του παραθύρου και της οθόνης διαθέτει αρκετό χώρο. Ακολουθεί τον λογαριασμό σας σε κάθε υπολογιστή.',
        'inboxOrder' => 'Με ποια σειρά εμφανίζονται τα e-mail στα Εισερχόμενα: πρώτα τα πιο πρόσφατα ή πρώτα τα παλαιότερα. Αφορά μόνο εσάς· όσο δεν επιλέγετε, ισχύει η αρχική επιλογή των Ρυθμίσεων.',
    ];
    $tip = fn (string $key, string $title) => '<span class="d-inline-flex align-items-center gap-1" tabindex="0" role="button" data-bs-toggle="tooltip" data-bs-placement="left" '
        .'data-pref-tip="'.$key.'" title="'.e($sections[$key]).'" aria-label="'.e($title.': '.$sections[$key]).'">'.e($title)
        .' <i class="bi bi-info-circle" aria-hidden="true"></i></span>';
@endphp
<div class="dropdown page-prefs" wire:ignore>
    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill page-prefs-toggle" id="page-prefs" data-bs-toggle="dropdown"
            data-bs-auto-close="outside" aria-expanded="false" title="Προτιμήσεις της σελίδας" aria-label="Προτιμήσεις της σελίδας">
        <i class="bi bi-gear" aria-hidden="true"></i></button>
    <div class="dropdown-menu dropdown-menu-end page-prefs-menu" aria-labelledby="page-prefs">
        <h6 class="dropdown-header text-uppercase fw-bold"><i class="bi bi-person me-1" aria-hidden="true"></i>Προτιμήσεις</h6>

        <h6 class="dropdown-header">{!! $tip('width', 'Πλάτος σελίδας') !!}</h6>
        <button type="button" class="dropdown-item d-flex align-items-center" data-preference="width" data-value="full" data-url="{{ $url }}"
                aria-pressed="{{ $narrow ? 'false' : 'true' }}"><i class="bi bi-arrows-angle-expand me-2" aria-hidden="true"></i>Όλη η οθόνη
            <i class="bi bi-check2 ms-auto ps-3 preference-check" aria-hidden="true"></i></button>
        <button type="button" class="dropdown-item d-flex align-items-center" data-preference="width" data-value="narrow" data-url="{{ $url }}"
                aria-pressed="{{ $narrow ? 'true' : 'false' }}"><i class="bi bi-arrows-angle-contract me-2" aria-hidden="true"></i>Στενό, στο κέντρο
            <i class="bi bi-check2 ms-auto ps-3 preference-check" aria-hidden="true"></i></button>
        {{-- R3j: the narrow page narrower / wider, or back to the default; shown only while the page is narrow --}}
        <div class="width-steps d-flex align-items-center gap-1 px-3 pb-1" role="group" aria-label="Πλάτος της στενής σελίδας"
             data-width-steps data-url="{{ $url }}" data-min="{{ $widthMin }}" data-max="{{ $widthMax }}" data-step="{{ $widthStep }}">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-width-step="-1" title="Στενότερη" aria-label="Στενότερη σελίδα"><i class="bi bi-dash-lg" aria-hidden="true"></i></button>
            <span class="width-steps-value small text-body-secondary text-center flex-grow-1" aria-live="polite"></span>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-width-step="1" title="Φαρδύτερη" aria-label="Φαρδύτερη σελίδα"><i class="bi bi-plus-lg" aria-hidden="true"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-width-step="0" title="Επαναφορά στο αρχικό πλάτος" aria-label="Επαναφορά στο αρχικό πλάτος"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></button>
        </div>

        @if ($home)
            {{-- R3e: the user's home page (login, the brand link, Λίστα) --}}
            <h6 class="dropdown-header">{!! $tip('home', 'Αρχική σελίδα') !!}</h6>
            @php $homeChoice = \App\Support\Navigation::homeChoice($user); @endphp
            @foreach (\App\Support\UserPreferences::HOMES as $key => [$label, $icon, $path])
                <button type="button" class="dropdown-item d-flex align-items-center" data-preference="home" data-value="{{ $key }}" data-url="{{ $url }}"
                        data-home="{{ url($path) }}" aria-pressed="{{ $homeChoice === $key ? 'true' : 'false' }}"><i class="bi bi-{{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}
                    <i class="bi bi-check2 ms-auto ps-3 preference-check" aria-hidden="true"></i></button>
            @endforeach
        @endif

        @if ($envelope)
            {{-- R5q: the inbox's look, each user's own --}}
            <h6 class="dropdown-header">{!! $tip('envelope', 'Εμφάνιση των e-mail') !!}</h6>
            @php $envelopeChoice = \App\Support\UserPreferences::envelope($user); @endphp
            @foreach (\App\Support\UserPreferences::ENVELOPES as $key => [$label, $icon])
                <button type="button" class="dropdown-item d-flex align-items-center" data-preference="envelope" data-value="{{ $key }}" data-url="{{ $url }}"
                        aria-pressed="{{ $envelopeChoice === $key ? 'true' : 'false' }}"><i class="bi bi-{{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}
                    <i class="bi bi-check2 ms-auto ps-3 preference-check" aria-hidden="true"></i></button>
            @endforeach

        @endif

        @if ($envelope || $home)
            {{-- HD01 (owner, 2026-12-02): a holiday period's touch on the inbox and (HD02) the list of protocols: only while there is one and the
                 administrator allows it (inboxSeasonal); «Όχι» lasts until the next period --}}
            @php $seasonPeriod = \App\Support\UserPreferences::seasonPeriod(); @endphp
            @if ($seasonPeriod)
                @php $seasonOn = \App\Support\UserPreferences::get($user, 'season') === 'on'; @endphp
                <h6 class="dropdown-header"><span class="season-pic season-pic-{{ $seasonPeriod['name'] }} me-1" aria-hidden="true"></span>{!! $tip('season', \App\Support\Season::LABELS[$seasonPeriod['name']]) !!}</h6>
                @foreach (['on' => ['Ναι', 'stars'], 'off' => ['Όχι, ως τις επόμενες γιορτές', 'slash-circle']] as $key => [$label, $icon])
                    <button type="button" class="dropdown-item d-flex align-items-center" data-preference="season" data-value="{{ $key }}" data-url="{{ $url }}"
                            aria-pressed="{{ ($key === 'on') === $seasonOn ? 'true' : 'false' }}"><i class="bi bi-{{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}
                        <i class="bi bi-check2 ms-auto ps-3 preference-check" aria-hidden="true"></i></button>
                @endforeach
            @endif
        @endif

        @if ($envelope)
            {{-- R3m (owner, 2026-12-02): the inbox's order (R5v), here instead of next to the count; back to the first page --}}
            <h6 class="dropdown-header">{!! $tip('inboxOrder', 'Σειρά των e-mail') !!}</h6>
            @php $newestFirst = \App\Support\UserPreferences::inboxNewestFirst($user); @endphp
            @foreach (\App\Support\UserPreferences::INBOX_ORDERS as $key => [$label, $icon])
                <button type="button" class="dropdown-item d-flex align-items-center" data-preference="inboxOrder" data-value="{{ $key }}" data-url="{{ $url }}"
                        aria-pressed="{{ ($key === 'newest') === $newestFirst ? 'true' : 'false' }}"><i class="bi bi-{{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}
                    <i class="bi bi-check2 ms-auto ps-3 preference-check" aria-hidden="true"></i></button>
            @endforeach

            {{-- R5zb (owner, 2026-12-08): the e-mail below its form (default, as before) or beside it; the old layout is
                 always one click away. The note says when «δίπλα» does not fit the page as it is now (app.scss) --}}
            <h6 class="dropdown-header">{!! $tip('inboxMail', 'Περιεχόμενο των email') !!}</h6>
            @php $mailChoice = \App\Support\UserPreferences::get($user, 'inboxMail'); @endphp
            @foreach (\App\Support\UserPreferences::INBOX_MAIL as $key => [$label, $icon])
                <button type="button" class="dropdown-item d-flex align-items-center" data-preference="inboxMail" data-value="{{ $key }}" data-url="{{ $url }}"
                        aria-pressed="{{ $mailChoice === $key ? 'true' : 'false' }}"><i class="bi bi-{{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}
                    <i class="bi bi-check2 ms-auto ps-3 preference-check" aria-hidden="true"></i></button>
            @endforeach
            <div class="px-3 pb-1 small text-body-secondary inbox-mail-nofit" id="inbox-mail-nofit">Σε αυτό το πλάτος δεν χωρά δίπλα: το email φαίνεται κάτω από τη φόρμα.</div>
            {{-- R5zw: the columns' own widths, dragged on the page: back to the original ones --}}
            <button type="button" class="dropdown-item inbox-panes-reset" id="inbox-widths-reset" data-url="{{ $url }}"
                    @disabled(\App\Support\UserPreferences::inboxWidths($user) === '')><i class="bi bi-arrow-counterclockwise me-2" aria-hidden="true"></i>Αρχικά πλάτη των στηλών</button>
        @endif

        @if ($form)
            {{-- R1za (owner, 2026-12-08): the protocol page's arrangement (R1i), here instead of a row above the sections.
                 Livewire actions of the protocol form; the menu is wire:ignore, so the check follows the form-columns
                 event (preferences.js) --}}
            <h6 class="dropdown-header">{!! $tip('form', 'Διάταξη ενοτήτων') !!}</h6>
            <div class="form-columns-choice" role="group" aria-label="Στήλες">
                @foreach ([1 => ['Μία στήλη', 'view-stacked', 'layout-one'], 2 => ['Δύο στήλες', 'layout-split', 'layout-two']] as $columns => [$label, $icon, $id])
                    <button type="button" class="dropdown-item d-flex align-items-center" id="{{ $id }}" wire:click="setColumns({{ $columns }})"
                            data-form-columns="{{ $columns }}" aria-pressed="{{ (int) $form === $columns ? 'true' : 'false' }}"><i class="bi bi-{{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}
                        <i class="bi bi-check2 ms-auto ps-3 preference-check" aria-hidden="true"></i></button>
                @endforeach
            </div>
            <button type="button" class="dropdown-item d-flex align-items-center" id="layout-reset" wire:click="resetLayout"
                    title="Η αρχική διάταξη των ενοτήτων"><i class="bi bi-arrow-counterclockwise me-2" aria-hidden="true"></i>Επαναφορά διάταξης</button>
        @endif

        @if ($backups && $user->role?->role === \App\Support\Roles::ADMIN)
            {{-- R6p (owner, 2026-12-03): each administrator chooses whether the daily backup's e-mails come to them (on by default) --}}
            <h6 class="dropdown-header">{!! $tip('backupMail', 'E-mail για τα αντίγραφα ασφαλείας') !!}</h6>
            @php $backupMail = \App\Support\UserPreferences::get($user, 'backupMail'); @endphp
            @foreach (['on' => ['Ναι, να τα λαμβάνω', 'envelope-check'], 'off' => ['Όχι', 'envelope-slash']] as $key => [$label, $icon])
                <button type="button" class="dropdown-item d-flex align-items-center" data-preference="backupMail" data-value="{{ $key }}" data-url="{{ $url }}"
                        aria-pressed="{{ $backupMail === $key ? 'true' : 'false' }}"><i class="bi bi-{{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}
                    <i class="bi bi-check2 ms-auto ps-3 preference-check" aria-hidden="true"></i></button>
            @endforeach
        @endif
    </div>
</div>
@endauth
