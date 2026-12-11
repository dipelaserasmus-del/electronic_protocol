{{--
    R4c: 👁 opens the file in the preview modal (partials/preview-modal, resources/modern/preview.js); ‹ › go through the
    buttons with the same "group" (a protocol's files, an e-mail's attachments).
    <x-preview-button :name="$a->name" :download="url('/download/'.$a->id)" :preview="url('/preview/'.$a->id)" group="protocol-12" />
    PDFs and images are shown from "download" (the same safe response); text, Word and spreadsheets from "preview"
    (converted on the server, sandboxed). R4j (owner, 2026-11-25): other types get a grey 👁 that is not a button (and
    is left out of ‹ ›), with a tooltip saying why. R5t (owner, 2026-11-25): "stampable" (a saved protocol file that takes
    the stamp, StampedCopy::applies) shows «Με σφραγίδα» in the window; an e-mail's attachments have no number to stamp
    (R5z below: greyed out while the e-mail is still to be done; R5zf: nothing once registered or read).
    R4n (owner, 2026-11-26): "stampPlace" (the attachment, when stampable) adds the stamp's place on this file and the
    address that changes it: the window then offers ↖ ↑ ↗ (top left, centre, right) next to «Με σφραγίδα».
    R4p (owner, 2026-11-27): and whether the stamp is opaque on this file (the same address): see-through / opaque.
    Question 18 (owner, 2026-12-10): no address for a reader, so a reader's window shows no ↖ ↑ ↗ and no opacity.
    R5z (owner, 2026-12-01): "stampLater" (an e-mail's attachment of a type that takes the stamp, before registering)
    shows «Με σφραγίδα» greyed out, with a tooltip: the stamp comes once the e-mail has a protocol number.
    R4q: "stampCorner" (the stamp's own corner, read once by a page with many files, e.g. the list), so that each button
    does not read the stamp's settings again.
--}}
@props(['name' => null, 'download', 'preview', 'group' => null, 'stampInFile' => false, 'stampable' => false, 'stampLater' => false, 'stampPlace' => null, 'stampCorner' => null])
@php
    $kind = \App\Services\Attachments\Preview::kind($name);
    $src = match (true) {
        in_array($kind, ['pdf', 'image'], true) => $download,
        \App\Services\Attachments\Preview::converted($kind) => $preview,
        default => '',
    };
@endphp
@if ($kind === null)
<span {{ $attributes->class(['preview-none']) }} data-preview-none
      title="Δεν υπάρχει προεπισκόπηση για αυτό το είδος αρχείου· ανοίξτε το από το όνομά του." role="img"
      aria-label="Χωρίς προεπισκόπηση: «{{ $name }}»"><i class="bi bi-eye" aria-hidden="true"></i></span>
@else
<button type="button" {{ $attributes->class(['btn btn-sm btn-link p-0 text-body-secondary preview-button']) }}
        data-preview-kind="{{ $kind ?? 'none' }}" data-preview-src="{{ $src }}" data-preview-download="{{ $download }}"
        data-preview-name="{{ $name }}" @if ($group) data-preview-group="{{ $group }}" @endif @if ($stampInFile) data-preview-stamp="in-file" @endif @if ($stampable) data-preview-stampable="1" @elseif ($stampLater) data-preview-stamp-later="1" @endif
        @if ($stampable && $stampPlace instanceof \App\Models\Attachment) data-preview-place="{{ \App\Services\Stamp\StampedCopy::place($stampPlace, $stampCorner) }}" @if (auth()->user() && \App\Policies\ProtocolPolicy::mayPlaceStamp(auth()->user())) data-preview-place-url="{{ url('/attachments/'.$stampPlace->id.'/stamp-place') }}" @endif data-preview-opaque="{{ $stampPlace->stamp_opaque ? '1' : '0' }}" @endif
        title="Προεπισκόπηση" aria-label="Προεπισκόπηση του «{{ $name }}»"><i class="bi bi-eye" aria-hidden="true"></i></button>
@endif
