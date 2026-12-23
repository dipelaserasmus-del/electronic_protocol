{{-- R5c: "Εισερχόμενα". Rules: App\Livewire\EmailInbox → App\Services\Mail\EmailRegistration → ProtocolWriter. --}}
@php
    $first = ($page - 1) * $perPage + 1;
    $last = min($total, $page * $perPage);
    $date = fn (?string $iso, string $format = 'd/m/Y H:i') => $iso ? (new \DateTimeImmutable($iso))->setTimezone($zone)->format($format) : '';
    $err = fn (int $uid, string $f) => $errors->first("forms.$uid.$f") ?: null;
    // R5t: a registered e-mail's files, only for whoever may see its protocol (review of R5t); R5zb: asked by the card
    // and by the pane, read once
    $savedCache = [];
    $savedFilesOf = function (array $state) use (&$savedCache) {
        $id = $state['protocol_id'];
        if (! array_key_exists($id, $savedCache)) {
            $protocol = \App\Models\Protocol::find($id);
            $savedCache[$id] = $protocol && auth()->user()->can('view', $protocol)
                ? \App\Models\Attachment::where('protocol_id', $protocol->id)->whereNotNull('savedPath')->orderBy('id')->get()
                : collect();
        }
        return $savedCache[$id];
    };
@endphp
{{-- R5zb (owner, 2026-12-08): «inbox-beside»: the user wants each e-mail beside its form (⚙ «Περιεχόμενο των email»); app.scss shows
     the pane only where the page is wide enough, otherwise the page is as before (the e-mail below its form) --}}
<div class="inbox-page @if ($beside) inbox-beside @endif" x-data="inboxPage" x-on:inbox-done.window="done(Number($event.detail.uid))" x-on:inbox-newest.window="server = $event.detail" data-inbox-state="{{ $connecting ? 'connecting' : ($failure ? 'failed' : 'ready') }}"
     @if ($connecting) wire:init="connect" @endif>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h1 class="h4 mb-0"><i class="bi bi-inbox me-1" aria-hidden="true"></i>Εισερχόμενα email</h1>
        {{-- R7c (owner, 2026-12-05): the mail folder they come from, chosen by an administrator (Ρυθμίσεις), shown to everyone --}}
        <span class="badge rounded-pill text-bg-light border fw-normal me-auto" id="inbox-folder" title="Ο φάκελος του λογαριασμού e-mail που δείχνουν τα Εισερχόμενα (ορίζεται από τον Διαχειριστή στις Ρυθμίσεις)">
            <i class="bi bi-folder2-open me-1" aria-hidden="true"></i>Φάκελος: {{ $folder }}
        </span>
        {{-- R5v (owner, 2026-11-26): «11–20 από 55» only at the pager (no longer twice). R3m (owner, 2026-12-02): the order
             (νεότερα / παλαιότερα πρώτα) is chosen under ⚙ (x-page-preferences envelope), no longer next to the count --}}
        @if ($total > 0)
            <span class="small text-body-secondary" id="inbox-count" data-total="{{ $total }}">{{ $total <= $perPage ? "$total email" : '' }}</span>
        @endif
        {{-- R5m (owner, 2026-11-23): when the e-mails last came from the mail server --}}
        @if ($checkedAt)
            <span class="small text-body-secondary" id="inbox-checked-at" title="Τελευταία φορά που ήρθαν τα email από τον διακομιστή">Τελευταία ανανέωση: {{ $checkedAt }}</span>
        @endif
        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill position-relative" id="inbox-refresh" wire:click="refresh" wire:loading.attr="disabled" title="Νέα email από τον διακομιστή">
            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> Ανανέωση
            {{-- R5zi (owner, 2026-12-12): a red dot when e-mails arrived after this list was read; never refreshed by itself,
                 someone may be filling in a form --}}
            <span class="position-absolute top-0 end-0 p-1 bg-danger border border-light rounded-circle" id="inbox-new-mail" style="display: none"
                  x-show="newMail()" title="Ήρθαν νέα email"><span class="visually-hidden">(ήρθαν νέα email)</span></span>
        </button>
        <x-page-preferences envelope />   {{-- R3l: the page's own choices (⚙) --}}
    </div>

    {{-- R5n: the first connection to the mail server, after the page is shown (EmailInbox::connect) --}}
    @if ($connecting)
        @include('livewire.partials.inbox-connecting', ['initial' => true, 'staleAt' => $stale ? $checkedAt : null])
    @endif

    {{-- R5m: «Ανανέωση» / a page change that the web server gave up on (504) or that got no answer --}}
    @unless ($connecting)
    <div x-data="{ failed: false }" @inbox-unreachable.window="failed = true" x-show="failed" style="display: none"
         class="alert alert-warning mb-3" role="alert" id="inbox-unreachable">
        <strong>Ο διακομιστής email δεν απάντησε εγκαίρως.</strong> Δοκιμάστε ξανά σε λίγο.
        <div class="mt-2">
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" @click="failed = false; $wire.refresh()">
                <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> Δοκιμή ξανά
            </button>
        </div>
    </div>

    @endunless

    {{-- R5zl: the user was told that a receipt would be sent, and it was not --}}
    @php $notSent = \App\Services\Mail\ReceiptRetries::attentionFor(auth()->user()); @endphp
    @if ($notSent->isNotEmpty())
        <x-notice type="warning" id="receipts-not-sent">
            <strong>Αποδείξεις παραλαβής που δεν στάλθηκαν ή δεν είναι βέβαιο ότι στάλθηκαν:</strong>
            @foreach ($notSent as $r)<a href="{{ url('/home/'.$r->protocol_id) }}" target="_blank">{{ $r->label }}</a> ({{ $r->to_address }})@if (! $loop->last), @endif @endforeach.
            Ανοίξτε το πρωτόκολλο για να τη στείλετε ξανά.
        </x-notice>
    @endif

    {{-- FR08: forwards that did not go to everybody --}}
    @if ($forwardsNotSent)
        <x-notice type="warning" id="forwards-not-sent"><strong>{{ $forwardsNotSent === 1 ? 'Μία προώθηση δεν στάλθηκε σε όλους' : $forwardsNotSent.' προωθήσεις δεν στάλθηκαν σε όλους' }}, ή δεν είναι βέβαιο ότι στάλθηκε.</strong>
            <a href="{{ url('/forwards') }}">Προωθήσεις</a></x-notice>
    @endif

    {{-- R5zj: the e-mails come from the background download; the server has stopped answering it --}}
    @if ($silentSince && ! $failure)
        <x-notice type="warning" id="inbox-silent">
            @if ($silentKind === 'login')
                <strong>Ο διακομιστής email{{ $host !== '' ? " ($host)" : '' }} δεν δέχεται τη σύνδεση του λογαριασμού από τις {{ $silentSince }}.</strong>
                Ενημερώστε τον διαχειριστή. Βλέπετε τα email που είχαν ήδη κατέβει ({{ $checkedAt }}).
            @else
                <strong>Ο διακομιστής email{{ $host !== '' ? " ($host)" : '' }} δεν απαντά από τις {{ $silentSince }}.</strong>
                Βλέπετε τα email που είχαν ήδη κατέβει ({{ $checkedAt }}). Όσα ήρθαν μετά θα εμφανιστούν μόλις απαντήσει.
            @endif
        </x-notice>
    @endif
    @if ($missing > 0)
        <x-notice type="info" id="inbox-missing">{{ $missing === 1 ? 'Ένα email αυτής της σελίδας δεν έχει' : $missing.' email αυτής της σελίδας δεν έχουν' }} κατέβει ακόμη από τον διακομιστή.</x-notice>
    @endif

    {{-- R5m: while «Ανανέωση» / a page change waits for the mail server (R5zj: downloaded, only «Ανανέωση» does) --}}
    <div wire:loading.block wire:target="{{ $downloaded ? 'refresh' : 'refresh,gotoPage,previousPage,nextPage' }}">
        @include('livewire.partials.inbox-connecting', ['initial' => false])
    </div>

    {{-- R3q (owner, 2026-12-11): a new order (⚙) can take seconds: shown from the click (preferences.js) until the list
         is drawn again --}}
    <div class="alert alert-info d-flex gap-2 align-items-center mb-3" role="status" id="inbox-reordering" style="display: none !important">
        <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
        <span><strong>Αλλαγή σειράς των email…</strong> Παρακαλώ περιμένετε.</span>
    </div>

    {{-- R5g (owner, 2026-11-20): the list's pager above the e-mails too (the only one was below the last e-mail) --}}
    @if (! $failure && $total > $perPage)
        <x-list-pager :paginator="$paginator" position="top" class="mb-3 justify-content-end" />
    @endif

    @if ($failure)
        {{-- R5m: what happened, in words a user can act on; the server's delay is not the application's fault --}}
        <div class="alert {{ $failureKind === 'slow' ? 'alert-warning' : 'alert-danger' }} mb-3" role="alert" id="inbox-failure" data-kind="{{ $failureKind }}">
            @if ($failureKind === 'slow')
                <strong>Ο διακομιστής email{{ $host !== '' ? " ($host)" : '' }} δεν απάντησε μέσα σε {{ max($failureSeconds, 1) }} δευτερόλεπτα.</strong>
                Δοκιμάστε ξανά σε λίγο.
            @elseif ($failureKind === 'folder')
                <strong>Ο φάκελος «{{ $folder }}» δεν βρέθηκε στον λογαριασμό email.</strong>
                Μπορεί να διαγράφηκε ή να μετονομάστηκε στον διακομιστή. Ένας Διαχειριστής ορίζει τον φάκελο στις Ρυθμίσεις → Λογαριασμός εισερχομένων.
            @elseif ($failureKind === 'login')
                <strong>Ο διακομιστής email δεν δέχτηκε τη σύνδεση του λογαριασμού.</strong>
                Το όνομα χρήστη ή ο κωδικός δεν έγινε δεκτός: ενημερώστε τον διαχειριστή (Ρυθμίσεις → E-mail).
            @else
                <strong>Η σύνδεση με τον λογαριασμό email απέτυχε.</strong> Ελέγξτε τις ρυθμίσεις ή δοκιμάστε ξανά σε λίγο.
            @endif
            @if ($stale && $uids !== [])
                <div class="small mt-1" id="inbox-stale-failed">Τα email που βλέπετε είναι της τελευταίας ανανέωσης{{ $checkedAt ? " ($checkedAt)" : '' }}: μπορεί να μην είναι τα τρέχοντα.</div>
            @endif
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" id="inbox-retry" wire:click="refresh" wire:loading.attr="disabled">
                    <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> Δοκιμή ξανά
                </button>
                @if ($failureKind !== 'folder')
                    <span class="small text-body-secondary">Κωδικός σφάλματος: {{ $failure }}</span>
                @endif
            </div>
        </div>
    @endif

    {{-- R5n: after a failure, the e-mails already shown (last check) stay below the message --}}
    @if (! $failure && $total === 0 && ! $connecting)
        <x-notice type="info" id="inbox-empty">Δεν υπάρχουν εισερχόμενα email ({{ $account }}).</x-notice>
    @elseif ($uids !== [])
        <div class="row g-3 inbox-layout">
            {{-- the page's messages: a click scrolls to the message --}}
            {{-- R3p (owner, 2026-12-08): on a wide window the list stays however narrow the page is set (app.scss) --}}
            <aside class="col-lg-3 d-none d-lg-block inbox-aside">
                <nav class="inbox-sidebar list-group shadow-sm{{ $seasonLine }}" aria-label="Email της σελίδας" id="inbox-sidebar">
                    {{-- R5g: the list on the left is one page of the inbox: which, and the way to the others --}}
                    @if ($lastPage > 1)
                        <div class="list-group-item d-flex align-items-center gap-1 py-1 bg-body-tertiary inbox-sidebar-pager">
                            <button type="button" class="btn btn-sm btn-link px-1" wire:click="gotoPage({{ $page - 1 }})" @disabled($page <= 1)
                                    x-on:click="window.scrollTo({ top: 0 })" aria-label="Προηγούμενη σελίδα" data-pager="side-previous">‹</button>
                            <span class="small flex-grow-1 text-center">Σελίδα {{ $page }} από {{ $lastPage }}
                                <span class="text-body-secondary">· {{ $first }}–{{ $last }} από {{ $total }}</span></span>
                            <button type="button" class="btn btn-sm btn-link px-1" wire:click="gotoPage({{ $page + 1 }})" @disabled($page >= $lastPage)
                                    x-on:click="window.scrollTo({ top: 0 })" aria-label="Επόμενη σελίδα" data-pager="side-next">›</button>
                        </div>
                    @endif
                    @foreach ($messages as $uid => $m)
                        @php $from = (string) ($m['from_name'] ?: $m['from_email']); $mark = \App\Support\Mail\SubjectMark::split((string) $m['subject']);
                             $files = array_map(strval(...), array_column($m['attachments'], 'name')); @endphp
                        <a href="#msg-{{ $uid }}" title="{{ implode("\n", array_filter([$from, $m['subject'], $files ? 'Συνημμένα: '.implode(', ', $files) : ''])) }}" class="list-group-item list-group-item-action py-2 inbox-sidebar-item @if (isset($done[$uid])) is-done @endif"
                           wire:key="side-{{ $uid }}" x-on:click.prevent="go({{ $uid }})" :class="{ active: current === {{ $uid }} }">
                            {{-- R5o (owner, 2026-11-23): its place in the inbox; the result (✓ number) under the time. R5zv (owner, 2026-12-22):
                                 the number alone (the total is in the pager above and in «N από M»), the subject over the whole
                                 width on up to two lines, its «Fwd: / Re:» as one mark, the first attachment's name --}}
                            <div class="inbox-sidebar-when">
                                <small class="d-block text-nowrap">{{ $date($m['date'], 'd/m H:i') }}</small>
                                @if (($done[$uid]['type'] ?? null) === 'registered')
                                    @if (isset($done[$uid]['lost']))
                                        {{-- R5zm: registered by someone else at this user's click --}}
                                        <span class="badge text-bg-warning inbox-sidebar-done" title="Καταχωρίστηκε από άλλον χρήστη: η φόρμα σας δεν καταχωρίστηκε"><i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i> {{ $done[$uid]['label'] }}</span>
                                    @else
                                        <span class="badge text-bg-success inbox-sidebar-done"><i class="bi bi-check-lg" aria-hidden="true"></i> {{ $done[$uid]['label'] }}</span>
                                    @endif
                                @elseif (($done[$uid]['type'] ?? null) === 'read')
                                    <span class="badge text-bg-secondary inbox-sidebar-done">αναγνωσμένο</span>
                                @endif
                            </div>
                            <div class="d-flex gap-2 align-items-baseline inbox-sidebar-from">
                                <span class="small inbox-sidebar-n">{{ $first + $loop->index }}</span>
                                <span class="fw-semibold text-truncate">{{ $from }}</span>
                            </div>
                            <div class="small inbox-sidebar-subject">
                                @if ($mark['mark'])<i class="bi {{ $mark['mark'] === 'forward' ? 'bi-arrow-90deg-right' : 'bi-arrow-90deg-left' }}" aria-hidden="true"></i><span class="visually-hidden">{{ $mark['mark'] === 'forward' ? 'Προώθηση:' : 'Απάντηση:' }}</span>@endif
                                {{ $mark['subject'] !== '' ? $mark['subject'] : '(χωρίς θέμα)' }}
                            </div>
                            @if ($files)
                                <div class="small d-flex gap-1 inbox-sidebar-files">
                                    <i class="bi bi-paperclip" aria-label="Συνημμένα:"></i>
                                    <span class="text-truncate">{{ $files[0] }}</span>
                                    @if (count($files) > 1)<span class="fw-semibold flex-shrink-0">+{{ count($files) - 1 }}</span>@endif
                                </div>
                            @endif
                        </a>
                    @endforeach
                </nav>
                {{-- R5zw (owner, 2026-12-22): the borders of the three columns can be dragged (inbox-panes.js); beside the forms only --}}
                @if ($beside)
                    @include('livewire.partials.inbox-divider', ['pane' => 'list', 'label' => 'Πλάτος της λίστας'])
                @endif
            </aside>

            <div class="col-lg-9 inbox-main">
                {{-- R5q: the look in the key: another look replaces the whole list (Livewire would mix old and new e-mails) --}}
                <div wire:key="inbox-look-{{ $envelope }}">
                @foreach ($messages as $uid => $m)
                    @php $f = $forms[$uid] ?? []; $state = $done[$uid] ?? null; $n = $first + $loop->index; $x = $extra[$uid] ?? null;
                         $saved = ($state['type'] ?? null) === 'registered';
                         $mark = match ($state['type'] ?? null) { 'registered' => ' is-saved', 'read' => ' is-read', default => '' }
                             .(isset($state['lost']) ? ' is-lost' : ''); @endphp
                    {{-- R5x (owner, 2026-11-26): registered: marked in any look («none» too). R5y (owner, 2026-11-27): the whole
                         e-mail tinted and bordered green; moved to «Αναγνωσμένα»: grey --}}
                    {{-- R5p (owner, 2026-11-23): each e-mail in an envelope: the sender and the date as the address strip,
                         «N από M» kept; a gap between envelopes. R5q (owner, 2026-11-25): the user's own look; «none» = R5o's
                         thin line with ↓ N από M ↓ between two e-mails, no envelope
                         HD01 (owner, 2026-12-02): in a holiday period the envelope gets season-<name> (app.scss): a colour and a
                         small drawing; a class only, so turning it off keeps what is typed in the forms --}}
                    {{-- R5zb: the wrapper opened by one tag for both looks, its strip in a block of its own: an @if / @else that
                         opened the wrapper in each branch left Livewire's block markers unbalanced (the end marker inside the
                         wrapper), and a later redraw of the page failed half-way («reading 'before'») --}}
                    @if ($envelope === 'none' && ! $loop->first)
                        <div class="inbox-sep" role="separator" wire:key="sep-{{ $uid }}">
                            <span class="inbox-sep-label"><i class="bi bi-arrow-down" aria-hidden="true"></i> {{ $n }} από {{ $total }} <i class="bi bi-arrow-down" aria-hidden="true"></i></span>
                        </div>
                    @endif
                    <div class="{{ $envelope === 'none' ? 'inbox-noenvelope'.$mark : 'inbox-envelope inbox-envelope-'.$envelope.($season ? ' season-'.$season : '').$mark }}" wire:key="env-{{ $uid }}">
                    @unless ($envelope === 'none')
                    <div class="inbox-envelope-address" aria-hidden="true">
                        <span class="inbox-envelope-n">{{ $n }} από {{ $total }}</span>
                        <span class="inbox-envelope-from text-truncate">{{ $m['from_name'] ?: ($m['from_email'] ?: '—') }}@if ($m['from_name'] && $m['from_email']) <small>&lt;{{ $m['from_email'] }}&gt;</small>@endif</span>
                        <span class="inbox-envelope-date text-nowrap">{{ $date($m['date'], 'd/m/Y H:i') }}</span>
                    </div>
                    @endunless
                    <article class="card shadow-sm inbox-message @if ($state) is-done @endif" id="msg-{{ $uid }}" wire:key="msg-{{ $uid }}" tabindex="-1"
                             data-uid="{{ $uid }}" x-intersect.margin.-40%.0.-55%.0="current = {{ $uid }}" x-intersect:leave="left({{ $uid }})"
                             x-on:focusin="work({{ $uid }})" x-on:pointerdown="work({{ $uid }})" :class="{ 'mail-shown': mailShown[{{ $uid }}], 'is-in-pane': pane === {{ $uid }} }">
                        {{-- R5ze (owner): which form the column on the right shows, kept in view while any of it is on screen --}}
                        <div class="inbox-pane-flag" aria-hidden="true"><span>{{ $n }} από {{ $total }}<i class="bi bi-caret-right-fill"></i></span></div>
                        {{-- R5o (owner, 2026-11-23): lavender like the e-mail below, so the e-mails stand apart (done: green) --}}
                        <header class="card-header d-flex flex-wrap gap-2 align-items-baseline inbox-message-head">
                            {{-- R5za (owner, 2026-12-08): with an envelope «N από M» and the date are on its strip, so only
                                 once on screen; here they stay for screen readers (the strip is aria-hidden) --}}
                            <span class="{{ $envelope === 'none' ? 'badge text-bg-primary' : 'visually-hidden' }}">{{ $n }} από {{ $total }}</span>
                            <h2 class="h6 mb-0 flex-grow-1 text-break inbox-subject">{{ $m['subject'] !== '' ? $m['subject'] : '(χωρίς θέμα)' }}</h2>
                            <small class="{{ $envelope === 'none' ? 'text-body-secondary text-nowrap' : 'visually-hidden' }}">{{ $date($m['date'], 'd/m/Y H:i:s') }}</small>
                        </header>

                        @isset($forwarded[$uid])
                            <div class="px-3 pt-2"><livewire:forwarded-note :source="$forwarded[$uid]['source']" :protocol="$state['protocol_id'] ?? null" :key="'forwarded-'.$uid.'-'.($state['protocol_id'] ?? 0)" /></div>
                        @endisset
                        @if ($state)
                            <div class="card-body">
                                @if ($state['type'] === 'registered')
                                    @php
                                        // R5zm (owner, 2026-12-16): registered by someone else (or in another tab): said in the first
                                        // line, by whom. At this user's own click («lost»): amber, a heading of its own, and what
                                        // they had filled in that was not saved, against the muscle memory of a green «done»
                                        $by = ($state['by_whom'] ?? false) ? (trim((string) ($state['user'] ?? '')) ?: null) : false;
                                        $lost = $state['lost'] ?? null;
                                        $byWhom = $by === null ? 'από άλλον χρήστη'
                                            : ($by === auth()->user()->name ? ($lost !== null ? 'από εσάς, σε άλλη καρτέλα ή παράθυρο,' : 'από εσάς') : 'από τον χρήστη '.$by);
                                    @endphp
                                    <x-notice type="{{ $lost !== null || $state['warnings'] ? 'warning' : 'success' }}" class="{{ 'mb-0 inbox-done'.($lost !== null ? ' inbox-done-lost' : '') }}">
                                        @if ($lost !== null)
                                            <div class="fw-bold fs-5 mb-1 inbox-lost-head">Η φόρμα σας ΔΕΝ καταχωρίστηκε</div>
                                            Το email καταχωρίστηκε ήδη, λίγο πριν από εσάς, <strong>{{ $byWhom }}</strong> με αριθμό <strong>{{ $state['label'] }}</strong>
                                        @elseif ($by !== false)
                                            Καταχωρίστηκε <strong>{{ $byWhom }}</strong> με αριθμό <strong>{{ $state['label'] }}</strong>
                                        @else
                                            Καταχωρίστηκε με αριθμό <strong>{{ $state['label'] }}</strong>
                                        @endif
                                        @if (\App\Models\TrashedProtocol::where('protocol_id', $state['protocol_id'])->exists())
                                            {{-- R4h: deleted since: it is in the trash --}}
                                            <span class="badge text-bg-secondary ms-1 inbox-in-trash">το πρωτόκολλο είναι στον κάδο</span>
                                        @else
                                            <a href="{{ url('/home/'.$state['protocol_id']) }}" target="_blank" class="ms-1">Άνοιγμα πρωτοκόλλου ↗</a>
                                        @endif
                                        @if ($lost !== null)
                                            <div class="mt-2 inbox-lost">
                                                @if ($lost === [])
                                                    Ό,τι είχατε συμπληρώσει υπάρχει ήδη στο πρωτόκολλο.
                                                @else
                                                    <div class="fw-semibold">Όσα είχατε συμπληρώσει και δεν αποθηκεύτηκαν (αν χρειάζεται, διορθώστε το πρωτόκολλο):</div>
                                                    <table class="table table-sm table-borderless mb-0 w-auto small inbox-lost-fields">
                                                        <thead><tr><th scope="col">Πεδίο</th><th scope="col">Η φόρμα σας</th>@if ($lost[0][2] !== null)<th scope="col">Στο πρωτόκολλο</th>@endif</tr></thead>
                                                        <tbody>
                                                            @foreach ($lost as [$label, $typed, $kept])
                                                                <tr><th scope="row" class="fw-normal">{{ $label }}</th><td class="fw-semibold text-break">{{ $typed }}</td>@if ($kept !== null)<td class="text-break">{{ $kept !== '' ? $kept : '—' }}</td>@endif</tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                @endif
                                            </div>
                                        @endif
                                        @if ($state['messages'] || $state['warnings'])
                                            <ul class="mb-0 ps-3">
                                                @foreach ($state['messages'] as $line)<li>{{ $line }}</li>@endforeach
                                                @foreach ($state['warnings'] as $line)<li><strong>{{ $line }}</strong></li>@endforeach
                                            </ul>
                                        @endif
                                        @if (in_array($state['move'] ?? null, ['pending', 'saving'], true))
                                            <span class="badge text-bg-light border fw-normal mt-1 inbox-move-pending"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>Εκκρεμεί η μεταφορά του email</span>
                                        @endif
                                        @if ($downloaded && ($state['moved'] ?? null) === false)
                                            {{-- R5zj: its move failed; the list is not read from the server, so the way out is here --}}
                                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill mt-1" wire:click="markRead({{ $uid }})"
                                                    wire:loading.attr="disabled" wire:target="register,markRead" data-action="mark-read">Αναγνωσμένο</button>
                                        @endif
                                    </x-notice>
                                    {{-- R5t: the protocol's files, with the stamp. R5zb: with the e-mail beside the form they are in the pane
                                         (green, as the e-mail), and here a line says so --}}
                                    <div class="inbox-beside-off">
                                        @include('livewire.partials.inbox-saved-files', ['savedFiles' => $savedFilesOf($state), 'where' => 'card'])
                                    </div>
                                    @if ($beside && $savedFilesOf($state)->isNotEmpty())
                                        <div class="inbox-beside-on small text-body-secondary mt-2 inbox-saved-beside">
                                            <i class="bi bi-arrow-right-square me-1" aria-hidden="true"></i>Τα αρχεία του πρωτοκόλλου, για προβολή και εκτύπωση με τη σφραγίδα, είναι δεξιά.
                                        </div>
                                    @endif
                                @else
                                    <x-notice type="info" class="mb-0 inbox-done">{{ in_array($state['move'] ?? 'moved', ['moved', 'gone', 'closed'], true) ? 'Μεταφέρθηκε στα αναγνωσμένα, χωρίς πρωτόκολλο.' : 'Σημειώθηκε ως αναγνωσμένο, χωρίς πρωτόκολλο.' }}
                                        @foreach ($state['messages'] ?? [] as $line)<div>{{ $line }}</div>@endforeach
                                        @if (($state['move'] ?? null) === 'pending')
                                            <span class="badge text-bg-light border fw-normal mt-1 inbox-move-pending"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>Εκκρεμεί η μεταφορά του email</span>
                                        @endif
                                    </x-notice>
                                @endif
                                {{-- R5l (owner, 2026-11-20): done: the e-mail folds; open it again, or go on to the next one --}}
                                @php
                                    $keys = array_keys($messages);
                                    $next = collect(array_slice($keys, array_search($uid, $keys, true) + 1))->first(fn ($k) => ! isset($done[$k]));
                                @endphp
                                <div class="d-flex flex-wrap gap-2 mt-2 inbox-done-actions">
                                    {{-- R5zb: the e-mail's state is the page's (inboxPage.mailShown), so that the pane beside opens it too --}}
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" x-on:click="toggleMail({{ $uid }})" :aria-expanded="(!! mailShown[{{ $uid }}]).toString()"
                                            aria-expanded="false" aria-controls="{{ $beside ? 'mail-'.$uid.' pane-mail-'.$uid : 'mail-'.$uid }}" data-action="show-mail">
                                        <span x-show="! mailShown[{{ $uid }}]">Εμφάνιση email ▾</span><span x-show="mailShown[{{ $uid }}]" x-cloak>Απόκρυψη ▴</span></button>
                                    @if ($mayForward && $saved)
                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-action="forward-registered"
                                                x-on:click="Livewire.dispatch('forward-open', { mode: 'protocol', id: {{ $state['protocol_id'] }} })"><i class="bi bi-forward me-1" aria-hidden="true"></i>Προώθηση</button>
                                    @endif
                                    @if ($next)
                                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" x-on:click="go({{ $next }})" data-action="next-mail">
                                            Επόμενο email ↓</button>
                                    @endif
                                </div>
                            </div>
                        @else
                            <form class="card-body inbox-form" wire:submit="register({{ $uid }}, {{ $receiptOnly ? 'true' : 'false' }})" novalidate>
                                @if ($err($uid, 'form'))<x-notice type="error" class="inbox-form-error">{{ $err($uid, 'form') }}</x-notice>@endif
                                <div class="row g-2">
                                    {{-- folder (R1f picker): R5s (owner, 2026-11-25) required for every e-mail, so no «— Χωρίς φάκελο» here --}}
                                    <div class="col-md-4 position-relative" x-data="folderPicker({ model: 'forms.{{ $uid }}.fakelos', choices: [] })" x-on:click.outside="close()">
                                        <label for="f-{{ $uid }}-fakelos" class="form-label small fw-semibold mb-1">Φάκελος</label>
                                        <input id="f-{{ $uid }}-fakelos" class="form-control folder-input @if ($err($uid, 'fakelos')) is-invalid @endif" autocomplete="off" data-combobox
                                               role="combobox" aria-autocomplete="list" aria-controls="folder-list-{{ $uid }}" :aria-expanded="open"
                                               :value="open ? query : label()" :placeholder="open ? (label() || 'Γράψτε κωδικό ή λέξη της περιγραφής') : '—'"
                                               x-on:focus="show()" x-on:click="show()" x-on:input="input($event)" x-on:keydown="key($event)"
                                               x-on:blur="setTimeout(() => { if (! $root.contains(document.activeElement)) close() }, 150)">
                                        <ul class="list-group shadow folder-list" id="folder-list-{{ $uid }}" role="listbox" tabindex="-1" x-show="open" x-cloak>
                                            <template x-for="(f, n) in items" :key="f[0]">
                                                <li class="list-group-item list-group-item-action py-1" role="option" :aria-selected="n === active"
                                                    :class="{ active: n === active }" :data-folder-active="n === active ? '' : null" :title="f[1]"
                                                    x-on:mousedown.prevent="choose(f)" x-on:mousemove="active = n">
                                                    <span class="fw-semibold" x-html="f[0] === '' ? '—' : mark(f[0])"></span>
                                                    <span class="folder-describe" x-html="mark(f[1])"></span>
                                                </li>
                                            </template>
                                            <li class="list-group-item text-body-secondary py-1" x-show="! items.length">Κανένας φάκελος δεν ταιριάζει.</li>
                                        </ul>
                                        @if ($err($uid, 'fakelos'))<div class="invalid-feedback">{{ $err($uid, 'fakelos') }}</div>@endif
                                        <x-folder-suggestion :suggestion="$extra[$uid]['folder'] ?? null" :model="'forms.'.$uid.'.fakelos'"
                                                             :current="$f['fakelos'] ?? ''" :id="'folder-suggestion-'.$uid" />
                                    </div>
                                    <div class="col-md-8">
                                        <label for="f-{{ $uid }}-thema" class="form-label small fw-semibold mb-1">Θέμα</label>
                                        {{-- R5d: an e-mail without a subject: its attachment's name is offered (a click puts it in the field).
                                             FS03 (Codex review on #203): sent when left, so the suggested folder follows it (as Αρχή έκδοσης) --}}
                                        <textarea id="f-{{ $uid }}-thema" rows="1" class="form-control @if ($err($uid, 'thema')) is-invalid @endif" wire:model.live.blur="forms.{{ $uid }}.thema"
                                                  @if ($x['subjectGuess']) placeholder="{{ $x['subjectGuess'] }}" data-fill-placeholder
                                                  @elseif (($m['subject'] ?? '') === '') placeholder="Το email δεν έχει θέμα: γράψτε το θέμα" @endif>{{ $f['thema'] ?? '' }}</textarea>
                                        @if ($err($uid, 'thema'))<div class="invalid-feedback">{{ $err($uid, 'thema') }}</div>@endif
                                        @if ($x['subjectGuess'])
                                            <div class="form-text subject-guess">Το email δεν έχει θέμα: αν μείνει κενό, θέμα θα γίνει το όνομα του συνημμένου.</div>
                                        @endif
                                    </div>
                                    {{-- R5d: the same document registered before? (were YES/NO dialogs) --}}
                                    @if ($x['similar'][0] || $x['similar'][1])
                                        <div class="col-12 inbox-similar">
                                            <x-notice type="warning" class="mb-0">
                                                @if ($x['similar'][0])
                                                    Υπάρχει ήδη πρωτόκολλο με το ίδιο θέμα:
                                                    @foreach ($x['similar'][0] as $p)<a href="{{ url('/home/'.$p->id) }}" target="_blank">{{ $p->protocolnum }}/{{ $p->etos }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach
                                                @endif
                                                @if ($x['similar'][1])
                                                    Υπάρχει ήδη πρωτόκολλο με τον ίδιο αριθμό και ημερομηνία εισερχομένου:
                                                    @foreach ($x['similar'][1] as $p)<a href="{{ url('/home/'.$p->id) }}" target="_blank">{{ $p->protocolnum }}/{{ $p->etos }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach
                                                @endif
                                            </x-notice>
                                        </div>
                                    @endif
                                    {{-- R5o (owner, 2026-11-23): the protocol form's sections and colours: Εισερχόμενο (green) --}}
                                    <div class="col-12">
                                        <fieldset class="card border-success-subtle inbox-section" data-section="incoming">
                                            <legend class="card-header h6 mb-0 w-100 bg-success-subtle py-1 small fw-semibold">Εισερχόμενο</legend>
                                            <div class="card-body p-2">
                                                <div class="row g-2">
                                                <div class="col-12 col-sm-4 col-md-2">
                                                    <label for="f-{{ $uid }}-in_num" class="form-label small fw-semibold mb-1">Αριθ. εισερχ.</label>
                                                    <input id="f-{{ $uid }}-in_num" class="form-control @if ($err($uid, 'in_num')) is-invalid @endif" autocomplete="off" wire:model="forms.{{ $uid }}.in_num" value="{{ $f['in_num'] ?? '' }}">
                                                    @if ($err($uid, 'in_num'))<div class="invalid-feedback">{{ $err($uid, 'in_num') }}</div>@endif
                                                </div>
                                                <div class="col-12 col-sm-8 col-md-4">
                                                    <label for="f-{{ $uid }}-in_date" class="form-label small fw-semibold mb-1">Ημ/νία εισερχ.</label>
                                                    {{-- R5e (owner, 2026-11-19): the app's date field: "9" → 09/this month, ◀ ▶, Σήμερα, calendar --}}
                                                    <x-date-input name="in_date" :id="'f-'.$uid.'-in_date'" :error="$err($uid, 'in_date')" :value="$f['in_date'] ?? ''" :help="false"
                                                                  wire:model="forms.{{ $uid }}.in_date" />
                                                </div>
                                                <div class="col-12 beside-date">
                                                    <label for="f-{{ $uid }}-in_arxi_ekdosis" class="form-label small fw-semibold mb-1">Αρχή έκδοσης</label>
                                                    <input id="f-{{ $uid }}-in_arxi_ekdosis" class="form-control @if ($err($uid, 'in_arxi_ekdosis')) is-invalid @endif" autocomplete="off" list="suggest-in_arxi_ekdosis"
                                                           wire:model.live.blur="forms.{{ $uid }}.in_arxi_ekdosis" value="{{ $f['in_arxi_ekdosis'] ?? '' }}">
                                                    @if ($err($uid, 'in_arxi_ekdosis'))<div class="invalid-feedback">{{ $err($uid, 'in_arxi_ekdosis') }}</div>@endif
                                                    {{-- FR03: a listed sender whose e-mail carries another name --}}
                                                    @if ($m['from_name'] && app(\App\Services\Senders\SenderNames::class)->otherwise(\App\Support\Mail\MailContent::sender($m)))
                                                        <div class="form-text mt-0 sender-sent-as">Στο e-mail: {{ $m['from_name'] }}</div>
                                                    @endif
                                                </div>
                                                <div class="col-12">
                                                    <label for="f-{{ $uid }}-in_perilipsi" class="form-label small fw-semibold mb-1">Περίληψη</label>
                                                    <textarea id="f-{{ $uid }}-in_perilipsi" rows="2" class="form-control @if ($err($uid, 'in_perilipsi')) is-invalid @endif" wire:model="forms.{{ $uid }}.in_perilipsi">{{ $f['in_perilipsi'] ?? '' }}</textarea>
                                                    @if ($err($uid, 'in_perilipsi'))<div class="invalid-feedback">{{ $err($uid, 'in_perilipsi') }}</div>@endif
                                                </div>
                                                </div>
                                                {{-- R5zt (owner, 2026-12-22): seldom changed, folded: open or closed in every form at once, saved per user
                                                     (data-fold, inbox.js); a field with an error opens it in this form only. While folded, a
                                                     note says what is filled in there (not the user's own name, offered as Παραλήπτης) --}}
                                                @php $wrong = $err($uid, 'sxetiko') || $err($uid, 'in_paraliptis') || $err($uid, 'in_topos_ekdosis'); @endphp
                                                <details class="mt-2 inbox-more" data-fold="inboxExtra" data-url="{{ url('/preferences') }}" @if ($wrong) data-fold-error @endif @if ($folds['inboxExtra'] || $wrong) open @endif>
                                                    <summary class="small fw-semibold">Επιπλέον πεδία Εισερχόμενων
                                                        <span class="fw-normal inbox-fold-note" x-text="foldNote({{ $uid }}, 'inboxExtra', @js((string) auth()->user()->name))"></span></summary>
                                                    <div class="row g-2 mt-0">
                                                        <div class="col-md-4" x-data="tagBox('sxetiko', false, [{{ $uid }}])">
                                                            <label for="f-{{ $uid }}-sxetiko" class="form-label small fw-semibold mb-1"
                                                                   title="Αριθμός (π.χ. 12/2026 ή 12) και Enter ή κόμμα. Κλικ σε ετικέτα για αλλαγή.">Σχετικοί αριθμοί</label>
                                                            @include('livewire.partials.related-tags', ['related' => $x['related'], 'id' => "f-$uid-sxetiko", 'args' => ", $uid", 'error' => $err($uid, 'sxetiko')])
                                                        </div>
                                                        <div class="col-md-4">
                                                            <label for="f-{{ $uid }}-in_paraliptis" class="form-label small fw-semibold mb-1">Παραλήπτης</label>
                                                            <input id="f-{{ $uid }}-in_paraliptis" class="form-control @if ($err($uid, 'in_paraliptis')) is-invalid @endif" autocomplete="off" list="suggest-in_paraliptis"
                                                                   wire:model="forms.{{ $uid }}.in_paraliptis" value="{{ $f['in_paraliptis'] ?? '' }}">
                                                            @if ($err($uid, 'in_paraliptis'))<div class="invalid-feedback">{{ $err($uid, 'in_paraliptis') }}</div>@endif
                                                        </div>
                                                        <div class="col-md-4">
                                                            <label for="f-{{ $uid }}-in_topos_ekdosis" class="form-label small fw-semibold mb-1">Τόπος έκδοσης</label>
                                                            <input id="f-{{ $uid }}-in_topos_ekdosis" class="form-control @if ($err($uid, 'in_topos_ekdosis')) is-invalid @endif" autocomplete="off" list="suggest-in_topos_ekdosis"
                                                                   wire:model="forms.{{ $uid }}.in_topos_ekdosis" value="{{ $f['in_topos_ekdosis'] ?? '' }}">
                                                            @if ($err($uid, 'in_topos_ekdosis'))<div class="invalid-feedback">{{ $err($uid, 'in_topos_ekdosis') }}</div>@endif
                                                        </div>
                                                    </div>
                                                </details>
                                            </div>
                                        </fieldset>
                                    </div>
                                    {{-- R5o: Εξερχόμενο (blue): some e-mails are outgoing documents; folded unless filled in or wrong --}}
                                    @if ($canOut)
                                        @php $outOpen = trim(($f['out_to'] ?? '').($f['out_date'] ?? '').($f['out_perilipsi'] ?? '').($f['diekp_date'] ?? '')) !== ''
                                            || $err($uid, 'out_to') || $err($uid, 'out_date') || $err($uid, 'out_perilipsi') || $err($uid, 'diekp_date'); @endphp
                                        <div class="col-12" x-data="{ open: @js($outOpen) }" wire:key="out-{{ $uid }}-{{ $outOpen ? 'open' : 'folded' }}">
                                            <fieldset class="card border-info-subtle inbox-section" data-section="outgoing">
                                                <legend class="card-header h6 mb-0 w-100 bg-info-subtle py-1 small fw-semibold">
                                                    <button type="button" class="btn btn-link btn-sm p-0 text-reset fw-semibold text-decoration-none w-100 text-start"
                                                            x-on:click="open = ! open" :aria-expanded="open" aria-controls="out-{{ $uid }}" data-section-toggle="outgoing">
                                                        <i class="bi" :class="open ? 'bi-chevron-up' : 'bi-chevron-down'" aria-hidden="true"></i> Εξερχόμενο
                                                    </button>
                                                </legend>
                                                <div class="card-body p-2" id="out-{{ $uid }}" x-show="open" @unless ($outOpen) style="display: none" @endunless>
                                                    <div class="row g-2">
                                                        <div class="col-md-6">
                                                            <label for="f-{{ $uid }}-out_to" class="form-label small fw-semibold mb-1">Απευθύνεται σε</label>
                                                            <input id="f-{{ $uid }}-out_to" class="form-control @if ($err($uid, 'out_to')) is-invalid @endif" autocomplete="off" list="suggest-out_to"
                                                                   wire:model="forms.{{ $uid }}.out_to" value="{{ $f['out_to'] ?? '' }}">
                                                            @if ($err($uid, 'out_to'))<div class="invalid-feedback">{{ $err($uid, 'out_to') }}</div>@endif
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label for="f-{{ $uid }}-out_date" class="form-label small fw-semibold mb-1">Ημ/νία εξερχομένου</label>
                                                            <x-date-input name="out_date" :id="'f-'.$uid.'-out_date'" :error="$err($uid, 'out_date')" :value="$f['out_date'] ?? ''" :help="false"
                                                                          wire:model="forms.{{ $uid }}.out_date" />
                                                        </div>
                                                        <div class="col-12">
                                                            <label for="f-{{ $uid }}-out_perilipsi" class="form-label small fw-semibold mb-1">Περίληψη</label>
                                                            <textarea id="f-{{ $uid }}-out_perilipsi" rows="2" class="form-control @if ($err($uid, 'out_perilipsi')) is-invalid @endif"
                                                                      wire:model="forms.{{ $uid }}.out_perilipsi">{{ $f['out_perilipsi'] ?? '' }}</textarea>
                                                            @if ($err($uid, 'out_perilipsi'))<div class="invalid-feedback">{{ $err($uid, 'out_perilipsi') }}</div>@endif
                                                        </div>
                                                        {{-- review of R5o: with «Διεκπεραίωση» (Ανάθεση), an outgoing document needs it (protocol checks) --}}
                                                        @if ($canDone)
                                                            <div class="col-md-6">
                                                                <label for="f-{{ $uid }}-diekp_date" class="form-label small fw-semibold mb-1">Διεκπεραιώθηκε την</label>
                                                                <x-date-input name="diekp_date" :id="'f-'.$uid.'-diekp_date'" :error="$err($uid, 'diekp_date')" :value="$f['diekp_date'] ?? ''" :help="false"
                                                                              wire:model="forms.{{ $uid }}.diekp_date" />
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                            </fieldset>
                                        </div>
                                    @endif
                                    {{-- R5d: keywords as tags (R1f), with suggestions from the e-mail's subject --}}
                                    <div class="col-12" x-data="tagBox('keywords', true, [{{ $uid }}])">
                                        <label for="f-{{ $uid }}-keywords" class="form-label small fw-semibold mb-1">Λέξεις κλειδιά</label>
                                        <div class="position-relative">
                                            <div class="form-control d-flex flex-wrap align-items-center gap-1 tag-box @if ($err($uid, 'keywords')) is-invalid @endif"
                                                 x-on:click.self="$el.querySelector('.tag-input')?.focus()">
                                                @foreach ($x['keywords'] as $i => $k)
                                                    <span class="badge rounded-pill border d-inline-flex align-items-center gap-1 tag-pill keyword-pill"
                                                          wire:key="kw-{{ $uid }}-{{ $i }}-{{ $k }}" data-tag="{{ $k }}">
                                                        <span class="d-inline-flex align-items-center gap-1" x-show="editing !== {{ $i }}">
                                                            <button type="button" class="tag-text" x-on:click="edit({{ $i }})" aria-label="Αλλαγή {{ $k }}">{{ $k }}</button>
                                                            <button type="button" class="btn-close" style="font-size: .55em" wire:click="removeTag('keywords', {{ $i }}, {{ $uid }})"
                                                                    aria-label="Αφαίρεση {{ $k }}"></button>
                                                        </span>
                                                        <input class="tag-edit" data-edit="{{ $i }}" x-show="editing === {{ $i }}" x-cloak autocomplete="off" aria-label="Αλλαγή {{ $k }}"
                                                               x-on:keydown="key($event, {{ $i }})" x-on:input="typed($event, {{ $i }})" x-on:blur="left($event, {{ $i }})">
                                                    </span>
                                                @endforeach
                                                <input id="f-{{ $uid }}-keywords" class="border-0 flex-grow-1 p-0 bg-transparent tag-input" autocomplete="off"
                                                       role="combobox" aria-autocomplete="list" aria-controls="keywords-suggest-{{ $uid }}" :aria-expanded="items.length > 0"
                                                       placeholder="{{ $x['keywords'] ? '' : 'π.χ. εκδρομή' }}"
                                                       x-on:keydown="key($event)" x-on:input="typed($event)" x-on:blur="left($event)">
                                            </div>
                                            <ul class="list-group shadow tag-suggest" id="keywords-suggest-{{ $uid }}" role="listbox" tabindex="-1" x-show="items.length" x-cloak>
                                                <template x-for="(it, n) in items" :key="it[0]">
                                                    <li class="list-group-item list-group-item-action py-1 d-flex justify-content-between gap-2" role="option"
                                                        :class="{ active: n === active }" :aria-selected="n === active"
                                                        x-on:mousedown.prevent="pick(it[0])" x-on:mousemove="active = n">
                                                        <span x-html="mark(it[0])"></span>
                                                        <small class="opacity-75" x-text="it[1] + (it[1] === 1 ? ' φορά' : ' φορές')"></small>
                                                    </li>
                                                </template>
                                            </ul>
                                        </div>
                                        @if ($err($uid, 'keywords'))<div class="invalid-feedback d-block">{{ $err($uid, 'keywords') }}</div>@endif
                                        @if ($x['suggested'])
                                            <div class="d-flex flex-wrap align-items-center gap-1 mt-1 keyword-suggestions">
                                                <small class="text-body-secondary me-1">Προτάσεις από το θέμα και τα συνημμένα:</small>
                                                @foreach ($x['suggested'] as [$word, $inUse])
                                                    <button type="button" class="btn btn-sm rounded-pill py-0 {{ $inUse ? 'btn-outline-primary' : 'btn-outline-secondary' }}"
                                                            wire:click="addTag('keywords', @js($word), {{ $uid }})" data-suggest="{{ $word }}"
                                                            title="{{ $inUse ? 'Λέξη κλειδί που ήδη χρησιμοποιείται' : 'Νέα λέξη κλειδί' }}">+ {{ $word }}</button>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                {{-- less used: assignment (administrators and Αναθέτων) and the receipt's address --}}
                                {{-- R5zt: with Διατήρηση; open or closed in every form at once, saved per user --}}
                                @php $wrong = $err($uid, 'handle') || $err($uid, 'diekp_eos') || $err($uid, 'reply_to_email') || $err($uid, 'keep'); @endphp
                                <details class="mt-2 inbox-more" data-fold="inboxAssign" data-url="{{ url('/preferences') }}" @if ($wrong) data-fold-error @endif @if ($folds['inboxAssign'] || $wrong) open @endif>
                                    <summary class="small fw-semibold">Ανάθεση και απόδειξη παραλαβής
                                        <span class="fw-normal inbox-fold-note" x-text="foldNote({{ $uid }}, 'inboxAssign')"></span></summary>
                                    <div class="row g-2 mt-1">
                                        @if ($canAssign)
                                            <div class="col-md-4">
                                                <label for="f-{{ $uid }}-handle" class="form-label small fw-semibold mb-1">Διεκπεραίωση</label>
                                                <select id="f-{{ $uid }}-handle" multiple size="3" class="form-select @if ($err($uid, 'handle')) is-invalid @endif" wire:model="forms.{{ $uid }}.handle">
                                                    @foreach ($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                                                </select>
                                                @if ($err($uid, 'handle'))<div class="invalid-feedback">{{ $err($uid, 'handle') }}</div>@endif
                                            </div>
                                            <div class="col-md-4">
                                                <label for="f-{{ $uid }}-inform" class="form-label small fw-semibold mb-1">Ενημέρωση</label>
                                                <select id="f-{{ $uid }}-inform" multiple size="3" class="form-select" wire:model="forms.{{ $uid }}.inform">
                                                    @foreach ($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label for="f-{{ $uid }}-diekp_eos" class="form-label small fw-semibold mb-1">Διεκπεραίωση έως</label>
                                                <input id="f-{{ $uid }}-diekp_eos" class="form-control @if ($err($uid, 'diekp_eos')) is-invalid @endif" autocomplete="off" placeholder="ηη/μμ/εεεε"
                                                       wire:model="forms.{{ $uid }}.diekp_eos" value="{{ $f['diekp_eos'] ?? '' }}">
                                                @if ($err($uid, 'diekp_eos'))<div class="invalid-feedback">{{ $err($uid, 'diekp_eos') }}</div>@endif
                                                <div class="mt-2">@include('livewire.partials.inbox-keep')</div>
                                            </div>
                                        @endif
                                        <div class="col-md-8">
                                            <label for="f-{{ $uid }}-reply_to_email" class="form-label small fw-semibold mb-1">Απόδειξη παραλαβής σε</label>
                                            <input id="f-{{ $uid }}-reply_to_email" type="email" class="form-control @if ($err($uid, 'reply_to_email')) is-invalid @endif" autocomplete="off"
                                                   wire:model="forms.{{ $uid }}.reply_to_email" value="{{ $f['reply_to_email'] ?? '' }}">
                                            @if ($err($uid, 'reply_to_email'))<div class="invalid-feedback">{{ $err($uid, 'reply_to_email') }}</div>@endif
                                        </div>
                                        @unless ($canAssign)
                                            <div class="col-md-4">@include('livewire.partials.inbox-keep')</div>
                                        @endunless
                                    </div>
                                </details>

                                {{-- R5j (owner, 2026-11-20): the files right above the buttons: opened and printed almost every time --}}
                                <div class="mt-3">@include('livewire.partials.inbox-attachments')</div>

                                {{-- R5k (owner, 2026-11-20): this e-mail is being registered (any of its buttons): say so until it is done.
                                     R5r (owner, 2026-11-25): only after half a second, so a quick refusal (e.g. no Φάκελος) does not
                                     look like a save under way --}}
                                @php $mine = "register({$uid}, false), register({$uid}, true), register({$uid}, false, true), register({$uid}, true, true)"; @endphp
                                <div class="alert alert-info py-2 mt-2 mb-0 align-items-center gap-2 inbox-saving" role="status" style="display: none" wire:loading.flex.delay.longer wire:target="{{ $mine }}">{{-- hidden until loading: Livewire's own CSS knows only some spellings --}}
                                    <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                                    Καταχωρίζεται… αποθηκεύονται και τα συνημμένα. Μην κλείσετε τη σελίδα.
                                </div>

                                {{-- R5d: similar protocols found on «Καταχώριση»: a second, explicit click registers it --}}
                                @if ($err($uid, 'similar'))
                                    <x-notice type="warning" class="mt-2 mb-0 inbox-confirm">
                                        Υπάρχει ήδη πρωτόκολλο που μοιάζει με αυτό το email (δείτε παραπάνω). Να καταχωριστεί ούτως ή άλλως;
                                        @php $anyway = 'register('.$uid.', '.(($confirming[$uid] ?? false) ? 'true' : 'false').', true)'; @endphp
                                        <button type="button" class="btn btn-sm btn-warning rounded-pill ms-2" data-action="register-anyway"
                                                wire:click="{{ $anyway }}" wire:loading.attr="disabled" wire:target="register,markRead">
                                            Ναι, καταχώριση</button>
                                    </x-notice>
                                @endif
                                {{-- R5r (owner, 2026-11-25): refused: why, right above the buttons (the field may be far above) --}}
                                @php $why = collect(\App\Livewire\EmailInbox::FIELDS)->push('form')->reject(fn ($k) => $k === 'similar')->map(fn ($k) => $err($uid, $k))->filter()->first(); @endphp
                                @if ($why)
                                    <x-notice type="error" class="mt-2 mb-0 inbox-register-error">
                                        <strong>Δεν καταχωρίστηκε.</strong> {{ $why }}
                                        <button type="button" class="btn btn-sm btn-link p-0 ms-1 align-baseline" data-goto-invalid="{{ $uid }}">Μετάβαση στο πεδίο</button>
                                    </x-notice>
                                @endif
                                {{-- R5y (owner, 2026-11-27): one spinner, in the notice above; the buttons only wait (disabled) --}}
                                <x-pill-actions class="mt-2 inbox-actions">
                                    @unless ($receiptOnly)
                                        <x-pill type="submit" variant="primary" wire:loading.attr="disabled" wire:target="register,markRead" data-action="register">
                                            <i class="bi bi-journal-plus" aria-hidden="true"></i> Καταχώριση
                                        </x-pill>
                                    @endunless
                                    <x-pill :variant="$receiptOnly ? 'primary' : 'secondary'" wire:click="register({{ $uid }}, true)" wire:loading.attr="disabled" wire:target="register,markRead" data-action="register-receipt">
                                        <i class="bi bi-envelope-check" aria-hidden="true"></i> Καταχώριση και απόδειξη
                                    </x-pill>
                                    @if ($mayForward)   {{-- FR08: both open the dialog; nothing is sent by them --}}
                                        <x-pill wire:click="askForward({{ $uid }}, true)" wire:loading.attr="disabled" wire:target="register,markRead,askForward,registerAndForward" data-action="register-forward">
                                            <i class="bi bi-forward-fill" aria-hidden="true"></i> Καταχώριση και προώθηση…
                                        </x-pill>
                                        <x-pill wire:click="askForward({{ $uid }}, false)" wire:loading.attr="disabled" wire:target="register,markRead,askForward,registerAndForward" data-action="forward" title="Προώθηση χωρίς πρωτόκολλο">
                                            <i class="bi bi-forward" aria-hidden="true"></i> Προώθηση…
                                        </x-pill>
                                    @endif
                                    <x-pill wire:click="markRead({{ $uid }})" wire:loading.attr="disabled" wire:target="register,markRead" data-action="mark-read" title="Το email φεύγει από τα εισερχόμενα χωρίς πρωτόκολλο">
                                        <i class="bi bi-envelope-open" aria-hidden="true"></i> Αναγνωσμένο
                                    </x-pill>
                                </x-pill-actions>
                                {{-- R5zb: from the form's last button, Tab reaches this (shown on focus), then the next e-mail's
                                     Φάκελος; Enter goes to the e-mail in the pane, and «στη φόρμα» there comes back --}}
                                @if ($beside)
                                    <div class="inbox-beside-on"><button type="button" class="btn btn-sm btn-link visually-hidden-focusable inbox-to-pane"
                                            x-on:click="toPane({{ $uid }})" data-action="to-pane">Μετάβαση στο email (δεξιά)</button></div>
                                @endif
                            </form>
                        @endif

                        {{-- the e-mail itself; R5j: coloured apart from the form above (to glance at) --}}
                        <div class="card-body border-top inbox-mail small" id="mail-{{ $uid }}">
                            @include('livewire.partials.inbox-mail-body', ['where' => 'card'])
                        </div>
                    </article>
                    </div>
                @endforeach
                </div>

                @if ($lastPage > 1)
                    <x-list-pager :paginator="$paginator" position="bottom" class="justify-content-end inbox-pager" />
                @endif
            </div>

            {{-- R5zb (owner, 2026-12-08): the e-mail beside its form, for users who chose it (⚙ «Περιεχόμενο των email»), where the page
                 is wide enough (app.scss); after the forms, so Tab goes from form to form --}}
            @if ($beside)
                <aside class="inbox-reading" id="inbox-reading" aria-label="Το email">
                    @include('livewire.partials.inbox-divider', ['pane' => 'mail', 'label' => 'Πλάτος του email'])
                    @include('livewire.partials.inbox-pane')
                </aside>
            @endif
        </div>
    @endif
</div>
