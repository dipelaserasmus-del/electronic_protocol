<?php

namespace App\Livewire;

use App\Services\Forwarding\Outbox;
use App\Support\ContactsMode;
use App\Support\Roles;
use Livewire\Attributes\On;
use Livewire\Component;

/** FR04: under Ρυθμίσεις → Επαφές και προώθηση: how many forwards wait, also after forwarding was turned off and they were let go */
class ForwardsStatus extends Component
{
    public function boot(): void
    {
        abort_unless(Roles::of(auth()->user()) === Roles::ADMIN, 403);
    }

    public function cancelAll(): void
    {
        $n = Outbox::cancelAll();
        $this->dispatch('toast', message: "Ακυρώθηκαν: δεν θα σταλούν σε $n ".($n === 1 ? 'παραλήπτη' : 'παραλήπτες').'.', type: 'success');
    }

    #[On('settings-saved')]
    public function saved(): void {}

    public function render()
    {
        return view('livewire.forwards-status', ['left' => Outbox::waiting(), 'on' => ContactsMode::forwarding()]);
    }
}
