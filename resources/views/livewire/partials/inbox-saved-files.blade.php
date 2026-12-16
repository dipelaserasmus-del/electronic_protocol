{{--
    R5t (owner, 2026-11-25): registered: now the files have a number, so they are previewed and printed here, with the stamp
    if wanted (before registering there is no number to stamp). $savedFiles: only for whoever may see the protocol (review
    of R5t), none once it is in the trash.
    R5zb (owner, 2026-12-08): drawn in the card ($where = 'card') and in the pane beside the forms ($where = 'pane'), so
    that a registered e-mail's files are printed with the stamp right there; ids and preview groups apart.
--}}
@if ($savedFiles->isNotEmpty())
    <div class="mt-2 inbox-saved-files" data-saved-files="{{ $where }}">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <span class="small fw-semibold">Τα αρχεία του πρωτοκόλλου {{ $state['label'] }}</span>
            {{-- R5zm (owner, 2026-12-16): the stamp only where a file takes it (a PDF, an image, …), not for an .eml alone --}}
            @if ($savedFiles->contains(fn ($a) => \App\Services\Stamp\StampedCopy::applies($a)))
                <span class="ms-auto" wire:ignore><x-stamp-toggle :id="($where === 'pane' ? 'pane-stamp-' : 'saved-stamp-').$uid" /></span>
            @endif
        </div>
        @foreach ($savedFiles as $a)
            {{-- R5zg (Codex review on #372): the e-mail's attachment it was saved from, by the key registration puts in the
                 stored name («<number>-<date>_<key>_<name>»): two attachments may share a name, so the window never matches by name --}}
            @php($fromKey = preg_match('~^\d+-\d{8}_(\d+(?:-\d+)*)_~', basename((string) $a->savedPath), $km) ? $km[1] : '')
            <div class="d-flex flex-wrap align-items-center gap-2 py-1 border-bottom inbox-saved-file" wire:key="{{ $where }}-saved-{{ $uid }}-{{ $a->id }}" @if ($fromKey !== '') data-mail-key="{{ $fromKey }}" @endif>
                <x-file-badge :name="$a->name" :size="$a->size" :mime="$a->mimeType" />
                <x-preview-button :name="$a->name" :download="url('/download/'.$a->id)" :preview="url('/preview/'.$a->id)"
                                  :group="($where === 'pane' ? 'pane-saved-' : 'saved-').$state['protocol_id']" :stamp-in-file="(bool) $a->stamp_in_file"
                                  :stampable="\App\Services\Stamp\StampedCopy::applies($a)" :stamp-place="$a" />
                <a href="{{ url('/download/'.$a->id) }}" target="_blank" class="text-break small">{{ $a->name }}</a>
            </div>
        @endforeach
    </div>
@endif
