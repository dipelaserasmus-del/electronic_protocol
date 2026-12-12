<?php

namespace App\Services\Mail;

use App\Models\InboxMove;
use App\Models\Protocol;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * R5zk: one e-mail about to be registered without the mail server. ProtocolWriter::create() calls it:
 *   claim()  — inside the protocol's transaction: the e-mail is this protocol's, or the save is undone whole;
 *   stored() — its files are stored: the scheduler may move the e-mail;
 *   undo()   — inside the transaction that removes the protocol, when a file could not be stored.
 * A request that dies between claim() and stored() leaves the row «saving»: InboxMover never moves it by itself.
 */
final class InboxTicket
{
    private ?int $id = null;

    /** @param array<string, mixed> $email the row's columns about the e-mail (InboxMoves::describe) */
    public function __construct(private array $email, private User $user) {}

    /** @throws EmailAlreadyRegistered */
    public function claim(Protocol $protocol): void
    {
        $this->insert(InboxMove::SAVING, 'registered', $protocol);
    }

    /**
     * «Αναγνωσμένο»: no protocol, or the one it was registered with before, when its move had failed
     *
     * @throws EmailAlreadyRegistered
     */
    public function read(?int $protocolId = null, ?string $label = null): void
    {
        $this->insert(InboxMove::PENDING, 'read', null, $protocolId, $label);
    }

    public function stored(): void
    {
        InboxMove::whereKey($this->id)->where('status', InboxMove::SAVING)->update(['status' => InboxMove::PENDING]);
    }

    public function undo(): void
    {
        InboxMove::whereKey($this->id)->where('status', InboxMove::SAVING)->delete();
    }

    private function insert(string $status, string $action, ?Protocol $protocol, ?int $protocolId = null, ?string $label = null): void
    {
        // the same e-mail under another UID while its first registration waits: renumbered by the server, or moved out and
        // back in the webmail. Once moved it may come back on purpose, to be registered again.
        $open = $this->email['sha256'] === null ? [] : InboxMove::whereIn('status', InboxMove::OPEN)->where('sha256', $this->email['sha256'])->get();
        foreach ($open as $same) {
            if (! InboxMoves::released($same)) {   // its protocol was deleted: no longer registered
                throw new EmailAlreadyRegistered($same);
            }
        }
        try {
            $this->id = InboxMove::create($this->email + ['status' => $status, 'action' => $action, 'protocol_id' => $protocol?->id ?? $protocolId,
                'label' => $protocol ? "{$protocol->protocolnum}/{$protocol->etos}" : $label, 'user_id' => $this->user->id,
                'user_name' => mb_substr((string) $this->user->name, 0, 255), 'created_at' => CarbonImmutable::now()])->id;
        } catch (UniqueConstraintViolationException) {
            throw new EmailAlreadyRegistered(InboxMove::where('message_key', $this->email['message_key'])->first());
        }
    }
}
