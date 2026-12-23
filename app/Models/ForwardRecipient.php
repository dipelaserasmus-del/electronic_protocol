<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * FR04: one address of a forward and what became of it
 *
 * @property int $id
 * @property int $forward_id
 * @property int|null $forward_batch_id
 * @property string|null $name
 * @property string $address
 * @property bool $linked FR08: a user who got the protocol in the same step: the link is in their e-mail
 * @property string $status
 * @property int $tries
 * @property string|null $error
 */
class ForwardRecipient extends Model
{
    public $timestamps = false;

    public const WAITING = 'waiting';
    public const SENT = 'sent';
    /** the mail server does not take this address; the others of the forward got the e-mail */
    public const REFUSED = 'refused';
    /** it may have been sent */
    public const CHECK = 'check';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    /** not sent, or not known: a person looks at it */
    public const ATTENTION = [self::REFUSED, self::CHECK, self::FAILED];

    public const LABELS = [self::WAITING => 'περιμένει', self::SENT => 'στάλθηκε', self::REFUSED => 'δεν έγινε δεκτή η διεύθυνση',
        self::CHECK => 'δεν είναι βέβαιο αν στάλθηκε', self::FAILED => 'δεν στάλθηκε', self::CANCELLED => 'ακυρώθηκε'];

    protected $guarded = ['id'];

    protected $casts = ['forward_id' => 'integer', 'forward_batch_id' => 'integer', 'contact_id' => 'integer', 'tries' => 'integer', 'linked' => 'boolean', 'sent_at' => 'immutable_datetime'];
}
