<?php

namespace App\Services\Senders;

use App\Models\KnownSender;
use App\Services\Folders\Suggestions\Features;
use App\Services\Search\ProtocolSearch;
use App\Support\TagList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * FR03 (owner, 2026-12-22): some senders' e-mails (senders, mostly) carry a badly set sender name («1o DHMOTIKO SCHOLEIO AGIOU»). The
 * administrator lists such senders (Ρυθμίσεις → «Ονομασίες αποστολέων»): the designated name, the e-mail
 * addresses, the other names. Then
 *  - a new e-mail of a listed sender fills Αρχή έκδοσης in with the designated name (sender());
 *  - a search for the designated name also finds the protocols registered under the other names (orListed()).
 * Every other sender is untouched, and so is every stored protocol. Not part of forwarding. An empty list changes nothing.
 *
 * Which sender a sender is: its address decides; without a listed address, a name that can only be one sender's. Names are
 * compared whole, never «contains»: a name cut short is the beginning of several senders' names. One instance per request
 * (AppServiceProvider), forgotten when a sender is saved or deleted.
 */
final class SenderNames
{
    /** @var Collection<int, KnownSender>|null */
    private ?Collection $list = null;

    /** @var array<string, KnownSender>|null by address */
    private ?array $byAddress = null;

    /** @var array<string, KnownSender|null>|null by folded name; null: it may be more than one sender */
    private ?array $byName = null;

    /** @var array<int, array{keys: list<string>, sound: string}>|null by sender: how its names compare */
    private ?array $compared = null;

    /** @return Collection<int, KnownSender> */
    public function all(): Collection
    {
        return $this->list ??= KnownSender::orderBy('name')->get();
    }

    /** The sender of a sender as Αρχή έκδοσης has it («Name <x@y.gr>», or either alone); null: not a listed one, or not sure */
    public function of(?string $sender): ?KnownSender
    {
        $sender = (string) $sender;
        if (trim($sender) === '' || $this->all()->isEmpty()) {
            return null;
        }
        $this->index();
        $address = Features::address($sender);

        return ($address !== null ? $this->byAddress[$address] ?? null : null) ?? $this->byName[self::key(self::nameOf($sender))] ?? null;
    }

    /** The sender with the designated name in place of its own, when it is a listed sender's; otherwise as it is */
    public function sender(string $sender): string
    {
        $known = $this->of($sender);
        if ($known === null) {
            return $sender;
        }
        $address = Features::address($sender);

        return $known->name.($address !== null ? " <$address>" : '');
    }

    /** The designated name, when the sender is a listed sender's and is written otherwise (for the results and the inbox) */
    public function otherwise(?string $sender): ?string
    {
        $known = $this->of($sender);

        return $known !== null && self::key(self::nameOf((string) $sender)) !== self::key($known->name) ? $known->name : null;
    }

    /** @return list<string> every name the sender goes by: as written and, for a listed sender, its designated and other names */
    public function namesOf(string $sender): array
    {
        $known = $this->of($sender);
        $names = array_merge([self::nameOf($sender)], $known === null ? [] : [$known->name, ...$known->aliases]);

        return array_values(array_unique($names));
    }

    /**
     * Added to a condition on Αρχή έκδοσης (or on any field): OR the sender is a sender whose designated name has this text.
     * A number alone («12») adds nothing: it would bring every protocol of the 12th sender to a search for a number.
     */
    public function orListed(Builder $w, string $value, bool $whole): void
    {
        if (preg_match('/^[\d\s\/.\-]*$/', $value) || $this->all()->isEmpty()) {
            return;
        }
        // «1o» typed with the Latin letter is the Greek «1ο» of the name (tidyName() writes the names so)
        $value = self::greekOrdinal($value);
        $found = KnownSender::query()->where(fn ($q) => ProtocolSearch::contains($q, 'name', $value, $whole))->get();
        if ($found->isEmpty()) {
            return;
        }
        $addresses = $found->flatMap(fn (KnownSender $s) => $s->addresses)->values()->all();
        $aliases = $found->flatMap(fn (KnownSender $s) => $s->aliases)->unique()->values()->all();
        $address = "TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(in_arxi_ekdosis, '<', -1), '>', 1))";
        if ($addresses !== []) {
            $w->orWhereRaw("$address IN (".self::marks($addresses).')', $addresses);
        }
        if ($aliases !== []) {
            // repeated spaces do not count, as in key() (Codex review on #460); the same other name with the address of another listed sender is that sender's
            $all = $this->all()->flatMap(fn (KnownSender $s) => $s->addresses)->values()->all();
            $w->orWhere(fn ($q) => $q->whereRaw("TRIM(BOTH '\"' FROM TRIM(REGEXP_REPLACE(SUBSTRING_INDEX(in_arxi_ekdosis, '<', 1), '[[:space:]]+', ' '))) IN (".self::marks($aliases).')', $aliases)
                ->when($all !== [], fn ($x) => $x->whereRaw("$address NOT IN (".self::marks($all).')', $all)));
        }
    }

    /**
     * The other senders this name may be: they have it too (as their name or another one), or their designated name begins
     * with it, also when it is written with Latin letters («1o DHMOTIKO SCHOLEIO AGIOU»: 1ο Δημοτικό Σχολείο Αγίου …).
     *
     * @return list<string> their designated names
     */
    public function alsoFits(string $name, ?int $except): array
    {
        $key = self::key($name);
        $sound = self::sound($name);

        $this->compared ??= $this->all()->mapWithKeys(fn (KnownSender $s) => [$s->id => [
            'keys' => array_map(self::key(...), [$s->name, ...$s->aliases]), 'sound' => self::sound($s->name).' ']])->all();

        return $this->all()->filter(fn (KnownSender $s) => $s->id !== $except
            && (in_array($key, $this->compared[$s->id]['keys'], true)
                || ($sound !== '' && str_starts_with($this->compared[$s->id]['sound'], $sound.' '))))->pluck('name')->values()->all();
    }

    private function index(): void
    {
        if ($this->byAddress !== null) {
            return;
        }
        $this->byAddress = $this->byName = [];
        foreach ($this->all() as $s) {
            foreach ($s->addresses as $a) {
                $this->byAddress[$a] = $s;
            }
        }
        foreach ($this->all() as $s) {
            foreach ($s->aliases as $alias) {
                $this->byName[self::key($alias)] = $this->alsoFits($alias, $s->id) === [] ? $s : null;
            }
        }
        foreach ($this->all() as $s) {
            $this->byName[self::key($s->name)] = $s;   // unique
        }
    }

    /** The sender's name without its address and quotation marks */
    public static function nameOf(string $sender): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/<[^>]*>|\S+@\S+/u', ' ', $sender)), " \"'");
    }

    /** Case, accents, final ς and repeated spaces do not count */
    public static function key(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', TagList::fold($name)));
    }

    /** A designated name as it is kept: one line, «1o» with a Latin letter made «1ο» in a Greek name */
    public static function tidyName(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        return preg_match('/\p{Greek}/u', $name) ? self::greekOrdinal($name) : $name;
    }

    private static function greekOrdinal(string $text): string
    {
        return (string) preg_replace_callback('/(?<=\d)[oO](?![\p{L}\p{N}])/u', fn ($m) => $m[0] === 'O' ? 'Ο' : 'ο', $text);
    }

    /** How a name sounds, the same for Greek and for Greek written with Latin letters in the usual ways; only to compare */
    public static function sound(string $name): string
    {
        $t = TagList::fold($name);
        $t = strtr($t, ['ου' => 'u', 'ει' => 'i', 'οι' => 'i', 'αι' => 'e', 'αυ' => 'af', 'ευ' => 'ef', 'μπ' => 'b', 'ντ' => 'd', 'γγ' => 'g', 'γκ' => 'g',
            'θ' => 't', 'χ' => 'x', 'ψ' => 'ps', 'φ' => 'f', 'ξ' => 'x', 'α' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z', 'η' => 'i',
            'ι' => 'i', 'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ο' => 'o', 'π' => 'p', 'ρ' => 'r', 'σ' => 's', 'τ' => 't', 'υ' => 'i', 'ω' => 'o']);
        $t = strtr($t, ['ou' => 'u', 'ei' => 'i', 'oi' => 'i', 'ai' => 'e', 'ay' => 'af', 'au' => 'af', 'ey' => 'ef', 'eu' => 'ef', 'mp' => 'b', 'nt' => 'd',
            'gg' => 'g', 'gk' => 'g', 'th' => 't', 'ch' => 'x', 'kh' => 'x', 'ks' => 'x', 'ph' => 'f', 'h' => 'i', 'y' => 'i', 'w' => 'o', 'c' => 'k', 'q' => 'k']);
        $t = (string) preg_replace('/([a-z])\1+/', '$1', $t);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t));
    }

    /** @param list<string> $values */
    private static function marks(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }
}
