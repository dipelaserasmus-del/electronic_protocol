<?php

namespace App\Livewire;

use App\Models\ForwardRecipient;
use App\Models\Protocol;
use App\Services\Forwarding\Outbox;
use App\Support\ContactsMode;
use App\Support\Roles;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * FR08: «Προωθήθηκε…» on an e-mail of the inbox and on a protocol: when, by whom, to which groups and how many, what became of it, and
 * «Αναίρεση» while it waits. Nothing while forwarding is off. On a protocol, everybody who may see it reads this; the addresses are on
 * «Προωθήσεις», for those who forward.
 */
class ForwardedNote extends Component
{
    #[Locked]
    public string $source = '';

    #[Locked]
    public ?int $protocol = null;

    public function cancel(int $id): void
    {
        abort_unless(ContactsMode::forwarding() && Roles::managesProtocols(auth()->user()), 403);
        abort_unless($this->forwards()->contains('id', $id), 404);
        $n = Outbox::cancel($id);
        $this->dispatch('toast', message: $n > 0 ? 'Αναιρέθηκε: δεν θα σταλεί σε '.$n.' '.($n === 1 ? 'παραλήπτη' : 'παραλήπτες').'.' : 'Δεν αναιρέθηκε: έχει ήδη σταλεί ή στέλνεται τώρα.', type: $n > 0 ? 'success' : 'warning');
    }

    #[On('forward-added')]
    public function added(): void {}

    private function forwards(): \Illuminate\Support\Collection
    {
        $user = auth()->user();
        $may = ContactsMode::forwarding() && $user !== null && ($this->protocol === null ? Roles::managesProtocols($user)
            : ($p = Protocol::allYears()->find($this->protocol)) !== null && $user->can('view', $p));

        return $may ? Outbox::before($this->source, $this->protocol) : collect();
    }

    public function render()
    {
        $forwards = $this->forwards();
        $counts = [];
        foreach (ForwardRecipient::whereIn('forward_id', $forwards->pluck('id'))->selectRaw('forward_id, status, COUNT(*) AS n')->groupBy('forward_id', 'status')->toBase()->get() as $row) {
            $counts[$row->forward_id][$row->status] = (int) $row->n;
        }

        return view('livewire.forwarded-note', ['forwards' => $forwards, 'counts' => $counts, 'manages' => Roles::managesProtocols(auth()->user()),
            'waits' => collect($counts)->contains(fn ($c) => isset($c['waiting']))]);
    }
}
