<?php

namespace App\Livewire;

use App\Models\Forward;
use App\Models\ForwardRecipient;
use App\Services\Forwarding\Outbox;
use App\Services\Forwarding\SendingPause;
use App\Support\ContactsMode;
use App\Support\Roles;
use App\Support\SchedulerHeartbeat;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * FR04: «Προωθήσεις», for those who may forward and only while it is on: what waits (and can be taken back), what was not sent to
 * everybody, and what was sent, with each recipient.
 */
class ForwardsPage extends Component
{
    public const SHOWN = 50;

    /** The forward whose recipients are shown */
    #[Url(except: 0)]
    public int $open = 0;

    public string $search = '';

    public int $shown = self::SHOWN;

    public function boot(): void
    {
        abort_unless(Roles::managesProtocols(auth()->user()), 403);
        abort_unless(ContactsMode::forwarding(), 404);
    }

    public function toggle(int $id): void
    {
        $this->open = $this->open === $id ? 0 : $id;
    }

    public function more(): void
    {
        $this->shown = min($this->shown + self::SHOWN, 1000);
    }

    public function cancel(int $id): void
    {
        $n = Outbox::cancel($id);
        $this->dispatch('toast', message: $n > 0 ? 'Ακυρώθηκε: δεν θα σταλεί σε '.$n.' '.($n === 1 ? 'παραλήπτη' : 'παραλήπτες').'.' : 'Δεν ακυρώθηκε: έχει ήδη σταλεί ή στέλνεται τώρα.', type: $n > 0 ? 'success' : 'warning');
    }

    public function retry(int $id): void
    {
        $n = Outbox::retry($id);
        $this->dispatch('toast', message: $n > 0 ? 'Θα σταλεί ξανά σε '.$n.' '.($n === 1 ? 'παραλήπτη' : 'παραλήπτες').' μέσα στο επόμενο λεπτό.' : 'Δεν μπορεί να σταλεί ξανά: η εφαρμογή δεν έχει πια το e-mail.', type: $n > 0 ? 'success' : 'warning');
    }

    public function seen(int $id): void
    {
        Outbox::seen($id);
    }

    public function render()
    {
        $open = Outbox::open();
        $find = '%'.addcslashes(trim($this->search), '%_\\').'%';
        $past = Forward::whereNotIn('id', $open->modelKeys())->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q->where('subject', 'like', $find)->orWhere('label', 'like', $find)
            ->orWhere('original_from', 'like', $find)->orWhereHas('recipients', fn ($r) => $r->where('address', 'like', $find)->orWhere('name', 'like', $find))))
            ->orderByDesc('id')->limit($this->shown + 1)->get();
        $ids = [...$open->modelKeys(), ...$past->modelKeys()];
        $counts = [];
        foreach (ForwardRecipient::whereIn('forward_id', $ids)->selectRaw('forward_id, status, COUNT(*) AS n')->groupBy('forward_id', 'status')->toBase()->get() as $row) {
            $counts[$row->forward_id][$row->status] = (int) $row->n;
        }
        $pause = SendingPause::state();

        return view('livewire.forwards-page', ['waiting' => $open, 'past' => $past->take($this->shown), 'hasMore' => $past->count() > $this->shown, 'counts' => $counts,
            'people' => $this->open > 0 ? ForwardRecipient::where('forward_id', $this->open)->orderByRaw("status = 'sent'")->orderBy('name')->orderBy('address')->get() : collect(),
            'pause' => SendingPause::holds() ? ['blocked' => $pause['blocked'], 'until' => CarbonImmutable::createFromTimestamp($pause['next_at'], config('app.timezone'))->format('d/m/Y H:i')] : null,
            'scheduler' => SchedulerHeartbeat::alive() && SchedulerHeartbeat::paused() === null]);
    }
}
