{{-- R5c/R5j: an e-mail's attachments (and Outlook's winmail.dat notice); ✓ = saved with the protocol while it waits.
     R5zb (owner, 2026-12-08): $pane = the copy in the pane beside the forms: the same files, to open, without the ✓ (they
     stay in the form, the only ones saved); a file whose ✓ is off says «δεν θα αποθηκευτεί» (inbox.js follows the ✓) --}}
@php $pane = $pane ?? false; @endphp
@if (! empty($m['winmail']))
    {{-- R5b: Outlook's winmail.dat, opened --}}
    <x-notice type="info" class="inbox-winmail">
        @if ($m['winmail']['report'])
            <strong>Αναφορά ανάγνωσης / παράδοσης</strong> (Outlook): τα στοιχεία της φαίνονται στο κείμενο.
        @else
            Το email ήρθε ως <code>winmail.dat</code> (Outlook): εμφανίζονται το κείμενο και τα αρχεία που περιέχει.
        @endif
    </x-notice>
@endif
@if ($m['attachments'])
    <div class="inbox-attachments mb-2" role="group" aria-label="Συνημμένα">
        <div class="fw-semibold mb-1">Συνημμένα</div>
        <ul class="list-unstyled mb-0 d-flex flex-wrap gap-2">
            @foreach ($m['attachments'] as $a)
                @php $kept = $f['files'][$a['key']] ?? false; @endphp
                <li class="inbox-attachment border rounded px-2 py-1 d-flex align-items-center gap-2 @if ($pane && ! $state && ! $kept) is-off @endif"
                    wire:key="{{ $pane ? 'pa' : 'a' }}-{{ $uid }}-{{ $a['key'] }}" @if ($pane && ! $state) data-tick="f-{{ $uid }}-file-{{ $a['key'] }}" @endif>
                    @unless ($state || $pane)
                        <input type="checkbox" class="form-check-input mt-0" id="f-{{ $uid }}-file-{{ $a['key'] }}" wire:model="forms.{{ $uid }}.files.{{ $a['key'] }}"
                               @checked($kept) aria-label="Αποθήκευση του {{ $a['name'] }}">
                    @endunless
                    <x-file-badge :name="$a['name']" :size="$a['size']" :mime="$a['mime']" />
                    {{-- R4c: 👁 opens it here; ‹ › go through this e-mail's attachments. R5z: «Με σφραγίδα» greyed out there
                         for a type that takes the stamp (it comes with the protocol number). R5zf (owner): only while the
                         e-mail is still to be done; registered, the stamp is on the protocol's files above, and one moved to
                         «Αναγνωσμένα» never gets a number, so there is nothing to promise --}}
                    <x-preview-button :name="$a['name']" :download="url('/viewEmailAttachment/'.$uid.'/'.$a['key'])"
                                      :preview="url('/previewEmailAttachment/'.$uid.'/'.$a['key'])" :group="($pane ? 'pane-' : 'mail-').$uid"
                                      :stamp-later="! $state && in_array(strtolower(pathinfo($a['name'], PATHINFO_EXTENSION)), \App\Services\Protocols\Stamp::STAMPABLE, true)" />
                    <a href="{{ url('/viewEmailAttachment/'.$uid.'/'.$a['key']) }}" target="_blank" class="text-break">{{ $a['name'] }}</a>
                    {{-- shown only on a file of the pane whose ✓ is off (app.scss); no @if here: a second @if block in the row
                         broke Livewire's redraw of a done e-mail («reading 'before'») --}}
                    <span class="small text-body-secondary text-nowrap inbox-not-kept">δεν θα αποθηκευτεί</span>
                </li>
            @endforeach
        </ul>
    </div>
@endif

