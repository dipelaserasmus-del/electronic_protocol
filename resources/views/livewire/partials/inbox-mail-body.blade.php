{{--
    The e-mail itself (Από, Προς, Κοιν., Θέμα, Απάντηση σε; the text; the HTML), as an e-mail program shows it (R5j).
    R5zb (owner, 2026-12-08): drawn below the form ($where = 'card', as before) and, for users who chose it, in the pane
    beside the forms ($where = 'pane'); app.scss shows one of the two. No ids in here: the two copies must not clash.
--}}
<dl class="row mb-2 inbox-headers">
    <dt class="col-sm-2">Από</dt><dd class="col-sm-10 text-break mb-1">{{ \App\Support\Mail\MailContent::sender($m) }}</dd>
    @if (! empty($m['to']))<dt class="col-sm-2">Προς</dt>@include('livewire.partials.inbox-addresses', ['addresses' => $m['to'], 'kind' => 'to'])@endif
    @if (! empty($m['cc']))<dt class="col-sm-2">Κοιν.</dt>@include('livewire.partials.inbox-addresses', ['addresses' => $m['cc'], 'kind' => 'cc'])@endif
    {{-- R5j: as an e-mail program shows it --}}
    <dt class="col-sm-2">Θέμα</dt><dd class="col-sm-10 text-break mb-1 fw-semibold inbox-mail-subject">{{ $m['subject'] !== '' ? $m['subject'] : '(χωρίς θέμα)' }}</dd>
    @if (! empty($m['reply_to']))<dt class="col-sm-2">Απάντηση σε</dt><dd class="col-sm-10 text-break mb-1">{{ $m['reply_to'] }}</dd>@endif
</dl>

{{-- the files: above the buttons while the e-mail waits (R5j); here once it is registered or read (the pane has its own) --}}
@if ($state && $where === 'card')
    @include('livewire.partials.inbox-attachments')
@endif

{{-- R5zc (owner, 2026-12-09): an e-mail with no text (some arrive so, often with files only) says so, or the empty
     space would look like an e-mail that did not show (one that could not be read is not «empty»: Inbox::summary) --}}
@if ($m['empty'] ?? false)
    <div class="inbox-no-body" role="note" data-empty-body>
        <i class="bi bi-envelope-dash" aria-hidden="true"></i>
        <div>
            <strong>Το email δεν έχει κείμενο.</strong>
            {{ ! empty($m['attachments']) ? 'Ο αποστολέας έστειλε μόνο τα συνημμένα του.' : 'Ο αποστολέας το έστειλε κενό.' }}
            <span class="d-block text-body-secondary">Δεν πρόκειται για σφάλμα εμφάνισης.</span>
            @if ($m['has_html'] ?? false)
                {{-- its HTML part is there but shows nothing: still one click away, in case --}}
                <a href="{{ url('/viewEmailHtml/'.$uid) }}" target="_blank" rel="noopener" class="d-inline-block mt-1 inbox-html-tab">
                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Άνοιγμα του (κενού) HTML σε νέα καρτέλα</a>
            @endif
        </div>
    </div>
@endif
@if (trim((string) ($m['text'] ?? '')) !== '' && ! ($m['empty'] ?? false))
    <section class="inbox-part" x-data="inboxPart('text')">
        <button type="button" class="btn btn-sm btn-link px-0 text-reset fw-semibold inbox-part-toggle" x-on:click="toggle()" :aria-expanded="open" data-part-toggle="text">
            <i class="bi" :class="open ? 'bi-chevron-up' : 'bi-chevron-down'" aria-hidden="true"></i> Κείμενο
        </button>
        <div class="inbox-text" x-show="open" x-cloak>{{ $m['text'] }}</div>
    </section>
@endif
@if (($m['has_html'] ?? false) && ! ($m['empty'] ?? false))
    <section class="inbox-part" x-data="inboxPart('html')">
        <button type="button" class="btn btn-sm btn-link px-0 text-reset fw-semibold inbox-part-toggle" x-on:click="toggle()" :aria-expanded="open" data-part-toggle="html">
            <i class="bi" :class="open ? 'bi-chevron-up' : 'bi-chevron-down'" aria-hidden="true"></i> Εμφάνιση HTML
        </button>
        {{-- R5o (owner, 2026-11-23): was the pill «HTML σε νέα καρτέλα» among the actions --}}
        <a href="{{ url('/viewEmailHtml/'.$uid) }}" target="_blank" rel="noopener" class="btn btn-sm btn-link px-1 text-reset inbox-html-tab"
           title="Άνοιγμα του HTML σε νέα καρτέλα" aria-label="Άνοιγμα του HTML σε νέα καρτέλα"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
        {{-- the frame in wire:ignore (fitted by the browser); the @if outside it: Livewire's markers of an @if inside an
             ignored element break its redraw of the e-mail («reading 'before'», R5zb) --}}
        @if ($beside)
            {{-- R5zb: with the pane each e-mail is on the page twice (below its form and in the pane) and only one copy
                 is shown: the frame loads when it comes into view, so the hidden copy loads nothing --}}
            <div x-show="open" x-cloak wire:ignore>
                <iframe class="inbox-html w-100 border rounded" title="Το email ως HTML" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"
                        data-src="{{ url('/viewEmailHtml/'.$uid) }}" x-intersect.once="$el.src || ($el.src = $el.dataset.src)" x-on:load="fit($el)"></iframe>
            </div>
        @else
            <div x-show="open" x-cloak wire:ignore>
                <iframe class="inbox-html w-100 border rounded" title="Το email ως HTML" loading="lazy"
                        sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"
                        src="{{ url('/viewEmailHtml/'.$uid) }}" x-on:load="fit($el)"></iframe>
            </div>
        @endif
    </section>
@endif
