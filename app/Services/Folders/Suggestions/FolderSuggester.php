<?php

namespace App\Services\Folders\Suggestions;

use App\Models\Config;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Protocols\ProtocolWriter;
use App\Support\FolderCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FS02: the learned folder suggestion, stored. «Εκμάθηση» (an administrator's request, or `folders:learn`) reads the
 * protocols of a period (TrainingSet), builds the model (FolderModel, words seen in at least two protocols) and replaces
 * the tables folder_suggest_words / folder_suggest_folders with it; what it did is kept in the setting
 * `folderSuggestLearned` (JSON). A suggestion loads only the rows of its own words (one indexed query) and every
 * folder's totals.
 *
 * Settings (Ρυθμίσεις → Προτεινόμενος φάκελος): `folderSuggestMode` ('' off, 'rules', 'learn' = rules + learning),
 * `folderSuggestMinConfidence` (0–100, empty = 70: a suggestion below it is not shown), `folderSuggestLearnOnSave`
 * (each new protocol with a folder adds its words to the stored model at once; off by default, owner 2026-11-30).
 * No scheduler (owner): learning runs only when asked.
 */
final class FolderSuggester
{
    public const MODE = 'folderSuggestMode';

    public const MIN_CONFIDENCE = 'folderSuggestMinConfidence';

    public const LEARN_ON_SAVE = 'folderSuggestLearnOnSave';

    /** The last learning run (JSON), not a setting of the page */
    public const LEARNED = 'folderSuggestLearned';

    public const DEFAULT_MIN_CONFIDENCE = 70;

    /** The default period of «Εκμάθηση» (owner, 2026-11-30) */
    public const DEFAULT_DAYS = 360;

    /** Words seen in fewer protocols are not stored (FS01's measurement: as accurate, half the rows) */
    private const MIN_COUNT = 2;

    private const CHUNK = 1000;

    /** @var array<string, array{docs: int, words: int}>|null the folders' totals, once per request */
    private static ?array $folders = null;

    /** @var int|null the stored model's number of words, once per request */
    private static ?int $vocabulary = null;

    public static function mode(): string
    {
        $mode = (string) Config::getConfigValueOf(self::MODE);

        return in_array($mode, ['rules', 'learn'], true) ? $mode : '';
    }

    public static function minConfidence(): int
    {
        $v = trim((string) Config::getConfigValueOf(self::MIN_CONFIDENCE));

        return $v === '' ? self::DEFAULT_MIN_CONFIDENCE : max(0, min(100, (int) $v));
    }

    public static function learnsOnSave(): bool
    {
        return (bool) Config::getConfigValueOf(self::LEARN_ON_SAVE);
    }

    /**
     * What the last learning run did, null before the first.
     *
     * @return array{at: string, by: string, from: ?string, to: ?string, protocols: int, folders: int, words: int, pairs: int, seconds: float}|null
     */
    public static function learned(): ?array
    {
        $info = json_decode((string) Config::getConfigValueOf(self::LEARNED), true);

        return is_array($info) && isset($info['at']) ? $info : null;
    }

    /**
     * Learn from the protocols dated from / to (Y-m-d; null = no limit) and replace the stored model.
     *
     * @return array the run's record (as learned())
     */
    public static function learn(?string $from, ?string $to, ?User $by = null): array
    {
        $started = microtime(true);
        $model = new FolderModel;
        $set = TrainingSet::load($from, $to);
        foreach ($set as $r) {
            $model->learn($r['folder'], $r['features']);
        }
        $model->prune(self::MIN_COUNT);

        DB::transaction(function () use ($model) {
            DB::table('folder_suggest_words')->delete();
            DB::table('folder_suggest_folders')->delete();
            $chunk = [];
            foreach ($model->rows() as $row) {
                $chunk[] = $row;
                if (count($chunk) === self::CHUNK) {
                    DB::table('folder_suggest_words')->insert($chunk);
                    $chunk = [];
                }
            }
            if ($chunk !== []) {
                DB::table('folder_suggest_words')->insert($chunk);
            }
            foreach (array_chunk(self::folderRows($model->folders()), self::CHUNK) as $rows) {
                DB::table('folder_suggest_folders')->insert($rows);
            }
        });
        self::$folders = self::$vocabulary = null;

        $size = $model->size();
        $info = ['at' => CarbonImmutable::now()->format('Y-m-d H:i:s'), 'by' => (string) ($by?->name ?? $by?->username ?? ''),
            'from' => $from, 'to' => $to, 'protocols' => $size['protocols'], 'folders' => $size['folders'],
            'words' => $size['words'], 'pairs' => $size['pairs'], 'seconds' => round(microtime(true) - $started, 2)];
        Config::setConfigValueOf(self::LEARNED, json_encode($info, JSON_UNESCAPED_UNICODE));
        \App\Services\Audit\AuditLog::record('folders_learned', 'folder', null, null, null,
            array_intersect_key($info, array_flip(['from', 'to', 'protocols', 'folders', 'words'])), $by);

        return $info;
    }

    /**
     * The folder suggested for these words (Features::of), or null: learning off, nothing learned yet, no word known,
     * or not sure enough (below folderSuggestMinConfidence).
     *
     * @param list<string> $features
     * @return array{folder: string, confidence: float, because: list<string>}|null the folder as its key (FolderCode::key)
     */
    public static function suggest(array $features): ?array
    {
        if (self::mode() !== 'learn' || $features === [] || ! self::learned()) {
            return null;
        }
        $counts = [];
        foreach (array_chunk(array_values(array_unique($features)), self::CHUNK) as $some) {
            foreach (DB::table('folder_suggest_words')->whereIn('feature', $some)->get(['feature', 'folder', 'n']) as $r) {
                $counts[$r->feature][$r->folder] = (int) $r->n;
            }
        }
        if ($counts === []) {
            return null;
        }
        self::$folders ??= DB::table('folder_suggest_folders')->get()
            ->mapWithKeys(fn ($f) => [$f->folder => ['docs' => (int) $f->docs, 'words' => (int) $f->words]])->all();

        $s = FolderModel::fromStored($counts, self::$folders, self::vocabulary())->suggest($features);

        return $s !== null && $s['confidence'] * 100 >= self::minConfidence() ? $s : null;
    }

    /**
     * Learning on each save (folderSuggestLearnOnSave): a new protocol with a folder adds its words to the stored model.
     * A hint, never a reason for a save to fail: errors are only reported. Edits and deletions are not followed: the
     * next «Εκμάθηση» replaces everything.
     */
    public static function learnOne(Protocol $protocol): void
    {
        try {
            $folder = trim((string) $protocol->fakelos);
            if (self::mode() !== 'learn' || ! self::learnsOnSave() || $folder === '' || ! self::learned()
                || ProtocolWriter::isPlaceholder($protocol)) {
                return;
            }
            $names = DB::table('attachments')->where('protocol_id', $protocol->id)->whereNull('deleted_at')->pluck('name')->all();
            $features = Features::ofListed($protocol->thema, $protocol->in_arxi_ekdosis, array_map('strval', $names));
            $key = FolderCode::key($folder);
            DB::transaction(function () use ($features, $key) {
                if ($features !== []) {
                    DB::table('folder_suggest_words')->upsert(
                        array_map(fn ($f) => ['feature' => $f, 'folder' => $key, 'n' => 1], $features),
                        ['feature', 'folder'], ['n' => DB::raw('n + 1')]);
                }
                DB::table('folder_suggest_folders')->upsert([['folder' => $key, 'docs' => 1, 'words' => count($features)]],
                    ['folder'], ['docs' => DB::raw('docs + 1'), 'words' => DB::raw('words + '.count($features))]);
            });
            self::$folders = self::$vocabulary = null;
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * The number of words of the stored model, as it is now: learning on save adds words after the run (Codex review on
     * #198: the run's own count would skew the smoothing). One count of the primary key, once per request.
     */
    public static function vocabulary(): int
    {
        return self::$vocabulary ??= max(1, DB::table('folder_suggest_words')->distinct()->count('feature'));
    }

    /** Forget what this request loaded (tests; after learning) */
    public static function flush(): void
    {
        self::$folders = self::$vocabulary = null;
    }

    /** @return list<array{folder: string, docs: int, words: int}> */
    private static function folderRows(array $folders): array
    {
        $rows = [];
        foreach ($folders as $folder => $f) {
            $rows[] = ['folder' => (string) $folder, 'docs' => $f['docs'], 'words' => $f['words']];
        }

        return $rows;
    }
}
