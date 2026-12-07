<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\Protocol
 *
 * @property integer $id
 * @property integer $user_id
 * @property integer $protocolnum
 * @property ?\Carbon\CarbonImmutable $protocoldate  (D04: DATE column; Z01d: a date, as dateOf())
 * @property integer $etos
 * @property string $fakelos
 * @property string $thema
 * @property string $in_num
 * @property ?\Carbon\CarbonImmutable $in_date
 * @property string $in_topos_ekdosis
 * @property string $in_arxi_ekdosis
 * @property string $in_paraliptis
 * @property string $diekperaiosi
 * @property string $in_perilipsi
 * @property ?\Carbon\CarbonImmutable $out_date
 * @property string $out_to
 * @property string $out_cc
 * @property string $out_perilipsi
 * @property string $keywords
 * @property string $paratiriseis
 * @property string $flags
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereId($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereUserId($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereProtocolnum($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereProtocoldate($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereEtos($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereFakelos($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereThema($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereInNum($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereInDate($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereInToposEkdosis($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereInArxiEkdosis($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereInParaliptis($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereInResponsible($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereInPerilipsi($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereOutDate($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereOutSintaktis($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereOutTo($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereOutCc($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereOutPerilipsi($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereKeywords($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereParatiriseis($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereFlags($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereCreatedAt($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Models\Protocol whereUpdatedAt($value)
 */


class Protocol extends Model
{
    use \App\Models\Concerns\Audited;   // X01: changes go to the audit log

    public function auditProtocolId(): ?int
    {
        return (int) $this->getKey();
    }

    public function auditContext(): array
    {
        return ['ref' => $this->protocolnum.'/'.$this->etos];
    }

    use HasFactory;

    /**
     * D01: the longest text (in characters) for the TEXT columns thema, in_arxi_ekdosis, in_perilipsi and
     * out_perilipsi. TEXT holds 65,535 bytes; 16,000 characters fit even if every one takes 4 bytes (emoji).
     */
    public const LONG_TEXT_MAX = 16000;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'user_id',
        'protocolnum',
        'protocoldate',
        'etos',
        'fakelos',
        'thema',
        'in_num',
        'in_date',
        'in_topos_ekdosis',
        'in_arxi_ekdosis',
        'in_paraliptis',
        'diekperaiosi',
        'diekp_eos',
        'in_perilipsi',
        'out_date',
        'diekp_date',
        'sxetiko',
        'out_to',
        'out_perilipsi',
        'keywords',
        'paratiriseis'
    ];

    /** D04: DATE columns; Z01d: read as dates (App\Casts\DateOnly; until then the old code saw integers Ymd) */
    public const DATE_COLUMNS = ['protocoldate', 'in_date', 'out_date', 'diekp_eos', 'diekp_date'];

    protected $casts = [
        'protocoldate' => \App\Casts\DateOnly::class,
        'in_date' => \App\Casts\DateOnly::class,
        'out_date' => \App\Casts\DateOnly::class,
        'diekp_eos' => \App\Casts\DateOnly::class,
        'diekp_date' => \App\Casts\DateOnly::class,
    ];

    /** D04: a date column as a date (for new code), or null */
    public function dateOf(string $column): ?\Carbon\CarbonImmutable
    {
        abort_unless(in_array($column, self::DATE_COLUMNS, true), 500, "Not a date column: $column");
        $raw = $this->getAttributes()[$column] ?? null;
        return is_string($raw) && preg_match('/^\d{4}-\d{2}-\d{2}/', $raw) ? \Carbon\CarbonImmutable::parse(substr($raw, 0, 10))->startOfDay() : null;
    }

    public function attachments()
    {
        return $this->hasMany('App\Models\Attachment', 'protocol_id');
    }

    /** D02: users assigned for διεκπεραίωση (type d) or ενημέρωση (type e) */
    public function assignments()
    {
        return $this->hasMany(ProtocolAssignment::class, 'protocol_id');
    }

    /** R1a: assignments given through $protocol->diekperaiosi, written to protocol_assignments on save */
    private ?array $pendingAssignments = null;

    /**
     * R1a: the old column diekperaiosi is gone; this keeps its text form "d14,e10" for the legacy screens that still
     * read or write it (prints, receipts, inbox registration). Reading: from protocol_assignments (or what was set and
     * not saved yet). Writing: parsed (see Assignments::parse) and applied to the table when the protocol is saved.
     * New code uses the assignments relation and App\Support\Assignments::replace().
     */
    protected function diekperaiosi(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(
            get: function () {
                if ($this->pendingAssignments !== null) {
                    return \App\Support\Assignments::asText($this->pendingAssignments);
                }
                if (! $this->exists || $this->getKey() === null) {
                    return '';
                }
                return \App\Support\Assignments::asText($this->assignments);
            },
            set: function ($value) {
                $this->pendingAssignments = \App\Support\Assignments::parse(is_array($value) ? implode(',', $value) : $value);
                return [];   // no column
            },
        )->withoutObjectCaching();
    }

    protected static function booted(): void
    {
        // AR01c: the years detached to the archive ΑΡΙΑΔΝΗ are left out of every query (allYears(): every row)
        static::addGlobalScope(new Scopes\HideDetachedYears);
        static::saved(function (Protocol $protocol) {
            if ($protocol->pendingAssignments !== null) {
                \App\Support\Assignments::replace($protocol, $protocol->pendingAssignments);
                $protocol->pendingAssignments = null;
                $protocol->unsetRelation('assignments');
            }
        });
    }

    /** D02: assigned to this user (for type d or e, or either) */
    public function scopeAssignedTo($query, int $userId, ?string $type = null)
    {
        return $query->whereHas('assignments', function ($q) use ($userId, $type) {
            $q->where('user_id', $userId);
            if ($type !== null) {
                $q->where('type', $type);
            }
        });
    }

    /** D02: assigned to anyone for this type */
    public function scopeAssignedFor($query, string $type)
    {
        return $query->whereHas('assignments', fn ($q) => $q->where('type', $type));
    }

    /** S02 "limitProtocolAccessList": created by the user or assigned to them (d or e) */
    public function scopeOwnOrAssigned($query, int $userId)
    {
        return $query->where(function ($q) use ($userId) {
            $q->where('user_id', $userId)->orWhere(fn ($q) => $q->assignedTo($userId));
        });
    }

    public static function last()
    {
        return self::allYears()->latest()->first();   // AR01c: numbering sees every row
    }

    /**
     * AR01c: every protocol, also of the years detached to ΑΡΙΑΔΝΗ (numbering, in-use counts, the backups, the
     * archive). Only the readers in the bypass list of docs/agent/ARCHITECTURE.md use it.
     */
    public static function allYears(): \Illuminate\Database\Eloquent\Builder
    {
        return static::withoutGlobalScope(Scopes\HideDetachedYears::class);
    }
}
