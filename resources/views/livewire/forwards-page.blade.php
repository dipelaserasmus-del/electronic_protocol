{{-- FR04: «Προωθήσεις» (App\Livewire\ForwardsPage; App\Services\Forwarding\Outbox) --}}
<div class="forwards-page" @if ($waiting->isNotEmpty()) wire:poll.10s.visible @endif>
    <h1 class="h4 mb-2">Προωθήσεις</h1>
    @unless ($scheduler)
        <x-notice type="warning" id="forwards-scheduler">Η υπηρεσία προγραμματισμένων εργασιών (scheduler) δεν λειτουργεί: τίποτα δεν στέλνεται. Ενημερώστε τον υπεύθυνο του διακομιστή.</x-notice>
    @endunless
    @if ($pause)
        <x-notice type="warning" id="forwards-pause">{{ $pause['blocked'] ? 'Ο διακομιστής αλληλογραφίας αρνείται τα e-mail της υπηρεσίας (όριο αποστολών ή σύνδεση του λογαριασμού).' : 'Ο διακομιστής αλληλογραφίας δεν απαντά.' }}
            Επόμενη προσπάθεια στις {{ $pause['until'] }}. Ό,τι περιμένει στέλνεται μετά μόνο του.</x-notice>
    @endif

    @if ($waiting->isNotEmpty())
        <h2 class="h6 mt-3">Περιμένουν ή δεν στάλθηκαν σε όλους</h2>
        <ul class="list-group mb-4" id="forwards-open">
            @foreach ($waiting as $f)@include('livewire.partials.forward-row', ['c' => $counts[$f->id] ?? []])@endforeach
        </ul>
    @endif

    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h2 class="h6 mb-0 me-auto">Στάλθηκαν</h2>
        <input type="search" class="form-control form-control-sm w-auto" id="forwards-search" wire:model.live.debounce.300ms="search" placeholder="Θέμα, αριθμός, παραλήπτης" aria-label="Εύρεση προώθησης">
    </div>
    @if ($past->isEmpty())
        <p class="text-body-secondary" id="forwards-none">{{ trim($search) !== '' ? 'Δεν βρέθηκε καμία.' : 'Καμία προώθηση ακόμη.' }}</p>
    @else
        <ul class="list-group" id="forwards-past">
            @foreach ($past as $f)@include('livewire.partials.forward-row', ['c' => $counts[$f->id] ?? []])@endforeach
        </ul>
        @if ($hasMore)
            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" wire:click="more">Παλαιότερες</button>
        @endif
    @endif
</div>
