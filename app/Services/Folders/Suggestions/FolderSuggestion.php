<?php

namespace App\Services\Folders\Suggestions;

use App\Models\Keepvalue;
use App\Support\FolderCode;
use App\Support\TagList;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FS03: the one folder suggested under «Φάκελος» while registering (the inbox and the new protocol form), and how
 * often it is taken. The suggestion is FolderSuggester's (learning; FS04 adds the rules), given as a folder of today's
 * list with its description and the words that spoke for it, never with a percentage (owner, 2026-11-30).
 *
 * The choice is counted when a new protocol is saved (`count`, inside the save's transaction): one row per day in
 * folder_suggest_days, «shown» when a suggestion was there, then «taken» (the protocol has that folder) or «other».
 */
final class FolderSuggestion
{
    /** Where a word came from, as the tooltip says it (Features' prefixes) */
    private const FROM = ['t' => 'θέμα', 'f' => 'όνομα αρχείου', 'n' => 'αποστολέας', 'a' => 'διεύθυνση', 'd' => 'τομέας'];

    /**
     * The folder suggested for a protocol with this subject, sender (Αρχή έκδοσης) and attachments' names, or null.
     *
     * FS04: an administrator's rule first (SuggestRules: «Μόνο από κανόνες» and «Από κανόνες και από εκμάθηση»), then
     * learning (only the latter); a rule's folder no longer in the list: the next rule.
     *
     * @param list<string> $fileNames
     * @return array{fakelos: string, describe: string, because: string, rule: ?string}|null rule: the rule's name, or null
     *         for a learned suggestion (`because` then lists its words)
     */
    public static function for(?string $subject, ?string $sender, array $fileNames = []): ?array
    {
        $mode = FolderSuggester::mode();
        if ($mode === '') {
            return null;
        }
        $texts = SuggestRules::texts($subject, $sender, $fileNames);
        foreach (SuggestRules::matching($texts) as $rule) {
            if ($folder = self::folders()[FolderCode::key($rule->folder)] ?? null) {
                return ['fakelos' => $folder[0], 'describe' => $folder[1], 'because' => '', 'rule' => $rule->name];
            }
        }
        if ($mode !== 'learn') {
            return null;
        }
        $s = FolderSuggester::suggest(Features::ofListed($subject, $sender, $fileNames));
        $folder = $s === null ? null : (self::folders()[$s['folder']] ?? null);   // a folder no longer in the list: none
        if ($folder === null) {
            return null;
        }

        return ['fakelos' => $folder[0], 'describe' => $folder[1], 'because' => self::because($s['because'], $subject, $sender, $fileNames), 'rule' => null];
    }

    /** Is the chosen folder the suggested one (the same code, as FolderCode compares codes)? */
    public static function taken(?string $chosen, string $suggested): bool
    {
        $chosen = trim((string) $chosen);

        return $chosen !== '' && FolderCode::key($chosen) === FolderCode::key($suggested);
    }

    /**
     * A new protocol was saved with this folder; $suggested is the folder suggested for it ('' / null: none, nothing
     * counted). Runs inside the save's transaction: one row per day.
     */
    public static function count(?string $suggested, ?string $chosen): void
    {
        $suggested = trim((string) $suggested);
        if ($suggested === '') {
            return;
        }
        $taken = self::taken($chosen, $suggested) ? 1 : 0;
        DB::table('folder_suggest_days')->upsert(
            [['day' => CarbonImmutable::today()->toDateString(), 'shown' => 1, 'taken' => $taken, 'other' => 1 - $taken]],
            ['day'],
            ['shown' => DB::raw('shown + 1'), 'taken' => DB::raw('taken + '.$taken), 'other' => DB::raw('other + '.(1 - $taken))]);
    }

    /**
     * The counts of the last $days days (today included), or of every day (null).
     *
     * @return array{shown: int, taken: int, other: int}
     */
    public static function acceptance(?int $days = null): array
    {
        $q = DB::table('folder_suggest_days');
        if ($days !== null) {
            $q->where('day', '>=', CarbonImmutable::today()->subDays($days - 1)->toDateString());
        }
        $row = $q->selectRaw('COALESCE(SUM(shown), 0) AS shown, COALESCE(SUM(taken), 0) AS taken, COALESCE(SUM(other), 0) AS other')->first();

        return ['shown' => (int) $row->shown, 'taken' => (int) $row->taken, 'other' => (int) $row->other];
    }

    /** @return array<string, array{0: string, 1: string}> today's folders by key: [code, description]; the first of a key */
    private static function folders(): array
    {
        return once(function () {
            $folders = [];
            foreach (Keepvalue::get(['fakelos', 'describe']) as $f) {
                $code = trim((string) $f->fakelos);
                if ($code !== '') {
                    $folders[FolderCode::key($code)] ??= [$code, trim((string) $f->describe)];
                }
            }

            return $folders;
        });
    }

    /**
     * «θέμα: άδεια, μαθητή · αποστολέας: σχολείο»: the words as they were written (Features keeps them folded).
     *
     * @param list<string> $features
     * @param list<string> $fileNames
     */
    private static function because(array $features, ?string $subject, ?string $sender, array $fileNames): string
    {
        $written = [];
        foreach ([(string) $subject, (string) $sender, ...array_map('strval', $fileNames)] as $text) {
            foreach (preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) {
                $written[TagList::fold($w)] ??= mb_strtolower($w);
            }
        }
        $groups = [];
        foreach ($features as $f) {
            [$from, $word] = explode(':', $f, 2) + [1 => ''];
            $groups[self::FROM[$from] ?? $from][] = in_array($from, ['a', 'd'], true) ? $word : ($written[$word] ?? $word);
        }

        return implode(' · ', array_map(fn ($from, $words) => $from.': '.implode(', ', $words), array_keys($groups), $groups));
    }
}
