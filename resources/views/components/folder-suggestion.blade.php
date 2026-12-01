{{-- FS03: the suggested folder under «Φάκελος» (inbox and new protocol form). One folder, no percentage (owner,
     2026-11-30); a click puts it in the field; the tooltip says which words spoke for it, or which administrator's rule (FS04). Hidden when the field already
     has that folder. $suggestion: App\Services\Folders\Suggestions\FolderSuggestion::for() --}}
@props(['suggestion' => null, 'model', 'current' => '', 'id'])
@if ($suggestion && ! \App\Services\Folders\Suggestions\FolderSuggestion::taken($current, $suggestion['fakelos']))
    <div class="form-text folder-suggestion d-flex align-items-baseline gap-1 text-truncate" id="{{ $id }}" wire:key="{{ $id }}-{{ $suggestion['fakelos'] }}">
        <i class="bi bi-lightbulb text-warning" aria-hidden="true"></i>
        <span>Πρόταση:</span>
        <button type="button" class="btn btn-link btn-sm p-0 align-baseline text-start text-truncate folder-suggestion-take"
                wire:click="$set(@js($model), @js($suggestion['fakelos']))" x-data="checksTip"
                data-bs-title="{{ ($suggestion['rule'] ?? null) !== null ? 'Από τον κανόνα «'.$suggestion['rule'].'» του διαχειριστή' : 'Από όσα έμαθε η εφαρμογή από τα πρωτόκολλα: '.$suggestion['because'] }}. Κλικ για να επιλεγεί."
                aria-label="Επιλογή του προτεινόμενου φακέλου {{ $suggestion['fakelos'] }}">
            <span class="fw-semibold">{{ $suggestion['fakelos'] }}</span>@if ($suggestion['describe'] !== '') · {{ $suggestion['describe'] }}@endif
        </button>
    </div>
@endif
