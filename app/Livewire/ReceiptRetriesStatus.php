<?php

namespace App\Livewire;

use App\Services\Mail\ReceiptRetries;
use App\Support\Roles;
use App\Support\SchedulerHeartbeat;
use Carbon\CarbonImmutable;
use Livewire\Attributes\On;
use Livewire\Component;

/** R5zl: under Ρυθμίσεις → Ειδοποιήσεις: the receipts that wait to be sent, and those that need a person */
class ReceiptRetriesStatus extends Component
{
    /** on every request, as SettingsPage: a Livewire action does not pass the page's route */
    public function boot(): void
    {
        abort_unless(auth()->user()?->role?->role === Roles::ADMIN, 403);
    }

    public function retry(int $id): void
    {
        if (ReceiptRetries::retry($id)) {
            $this->dispatch('toast', message: 'Η απόδειξη θα σταλεί μέσα στο επόμενο λεπτό, αν απαντά ο διακομιστής αλληλογραφίας.', type: 'success');
        }
    }

    public function close(int $id): void
    {
        ReceiptRetries::close($id);
    }

    #[On('settings-saved')]
    public function saved(): void
    {
    }

    public function render()
    {
        $since = ReceiptRetries::state()['failing_since'];

        return view('livewire.receipt-retries-status', ['rows' => ReceiptRetries::open(),
            'since' => $since === null ? null : CarbonImmutable::createFromTimestamp($since, config('app.timezone'))->format('d/m/Y H:i'),
            'on' => ReceiptRetries::enabled(), 'scheduler' => SchedulerHeartbeat::alive() && SchedulerHeartbeat::paused() === null]);
    }
}
