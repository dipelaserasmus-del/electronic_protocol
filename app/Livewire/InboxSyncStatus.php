<?php

namespace App\Livewire;

use App\Services\Mail\InboxMover;
use App\Services\Mail\InboxMoves;
use App\Services\Mail\InboxSync;
use App\Services\Mail\MailFolders;
use App\Support\Roles;
use App\Support\SchedulerHeartbeat;
use Carbon\CarbonImmutable;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * R5zj: under Ρυθμίσεις → Εισερχόμενα: how the background download is doing (App\Services\Mail\InboxSync), from its
 * state in the cache; nothing here asks the mail server. R5zk: and the e-mails that wait to be moved.
 */
class InboxSyncStatus extends Component
{
    /** on every request, as SettingsPage: a Livewire action does not pass the page's route */
    public function boot(): void
    {
        abort_unless(auth()->user()?->role?->role === Roles::ADMIN, 403);
    }

    public function checkNow(): void
    {
        InboxSync::askNow();
        $this->dispatch('toast', message: 'Ο έλεγχος θα γίνει μέσα στο επόμενο λεπτό.', type: 'success');
    }

    /** R5zk: «Δοκιμή ξανά»: the e-mail is moved at the next minute, if it can be */
    public function retry(int $id): void
    {
        if (InboxMover::retry($id)) {
            $this->dispatch('toast', message: 'Η μεταφορά θα δοκιμαστεί ξανά μέσα στο επόμενο λεπτό.', type: 'success');
        }
    }

    /** R5zk: «Το μετέφερα από το webmail»: nothing more is done about it */
    public function checked(int $id): void
    {
        InboxMover::close($id);
    }

    #[On('settings-saved')]
    public function saved(): void
    {
    }

    public function render(InboxSync $sync)
    {
        $state = InboxSync::state();
        $on = InboxSync::enabled();
        $snapshot = $on ? InboxSync::snapshot() : null;
        $at = fn (?int $t): ?string => $t === null ? null : CarbonImmutable::createFromTimestamp($t, config('app.timezone'))->format('d/m/Y H:i');

        return view('livewire.inbox-sync-status', ['on' => $on, 'state' => $state, 'snapshot' => $snapshot,
            'missing' => $snapshot === null ? 0 : $sync->missing(), 'skipped' => $on ? count($sync->skipped()) : 0,
            'okAt' => $at($state['ok_at']), 'failingSince' => $at($state['failing_since']),
            'nextAt' => $at($state['next_at'] ?: null), 'scheduler' => SchedulerHeartbeat::alive() && SchedulerHeartbeat::paused() === null,
            'folder' => MailFolders::label(MailFolders::source()),
            'moves' => InboxMoves::open(), 'movesSince' => $at(InboxMover::state()['failing_since']), 'movesKind' => InboxMover::state()['kind']]);
    }
}
