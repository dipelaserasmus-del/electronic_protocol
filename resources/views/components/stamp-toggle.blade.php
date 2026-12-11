{{--
    R4f: «Με σφραγίδα»: the user's choice to see / download / print files with the stamp (default) or the originals.
    Saved with the account (preference "stamped", resources/modern/preview.js); every switch on the page follows.
    R4i (owner, 2026-11-25): shown to every user; the setting "putStamp" is only the choice of those who have not chosen.
    R5zh (owner, 2026-12-11, option B of six shown): a round button with a rubber stamp instead of a switch with words,
    purple when on. The checkbox is still there, over the button and see-through, so preview.js, the keyboard (Space) and
    screen readers («Με σφραγίδα», checked or not) work as before; the words are in its tooltip.
--}}
@php($id = $attributes->get('id', 'stamp-toggle'))
<span {{ $attributes->except('id')->class(['stamp-toggle']) }} id="{{ $id }}" title="Με σφραγίδα: τα PDF, docx, odt και οι εικόνες JPG / PNG ανοίγουν, κατεβαίνουν και τυπώνονται με τη σφραγίδα. Χωρίς: το αρχείο όπως αποθηκεύτηκε.">
    <input type="checkbox" class="stamp-toggle-input" id="{{ $id }}-input" data-stamp-toggle data-url="{{ url('/preferences') }}" aria-label="Με σφραγίδα"
           @checked(\App\Services\Stamp\StampedCopy::wanted(auth()->user()))>
    <span class="stamp-toggle-face" aria-hidden="true"><x-stamp-icon /></span>
</span>
