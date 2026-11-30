<?php

namespace App\Services\Folders\Suggestions;

/**
 * FS01: the learned part of the folder suggestion, a naive Bayes model over the words of Features. Learning counts,
 * for every word, in how many protocols of each folder it appeared; a suggestion adds up the evidence of the words of
 * the new protocol (plus how common each folder is) and offers the folder with the most, with its probability.
 *
 * Words the model never saw do not count. prune() drops what rarely helps (words seen once, the weakest folders of a
 * word) to keep the stored model small; the totals of each folder stay as learned.
 */
final class FolderModel
{
    /** Smoothing: how much an unseen (word, folder) pair counts. */
    private const ALPHA = 0.5;

    /** @var array<string, array<string, int>> word => folder => protocols */
    private array $counts = [];

    /** @var array<string, int> folder => protocols */
    private array $docs = [];

    /** @var array<string, int> folder => words counted */
    private array $words = [];

    private int $total = 0;

    /** FS02: the size of the whole vocabulary when only some words were loaded from the stored model */
    private ?int $vocabulary = null;

    /**
     * FS02: a model from the stored rows: the counts of the words needed (not all of them), every folder's totals, and
     * the number of words of the whole model.
     *
     * @param array<string, array<string, int>> $counts word => folder => protocols
     * @param array<string, array{docs: int, words: int}> $folders
     */
    public static function fromStored(array $counts, array $folders, int $vocabulary): self
    {
        $m = new self;
        $m->counts = $counts;
        foreach ($folders as $folder => $f) {
            $m->docs[(string) $folder] = (int) $f['docs'];
            $m->words[(string) $folder] = (int) $f['words'];
        }
        $m->total = array_sum($m->docs);
        $m->vocabulary = $vocabulary;

        return $m;
    }

    /**
     * FS02: the rows to store: every (word, folder, protocols).
     *
     * @return \Generator<array{feature: string, folder: string, n: int}>
     */
    public function rows(): \Generator
    {
        foreach ($this->counts as $feature => $folders) {
            foreach ($folders as $folder => $n) {
                yield ['feature' => (string) $feature, 'folder' => (string) $folder, 'n' => $n];
            }
        }
    }

    /** @return array<string, array{docs: int, words: int}> FS02: every folder's totals, to store */
    public function folders(): array
    {
        $out = [];
        foreach ($this->docs as $folder => $n) {
            $out[(string) $folder] = ['docs' => $n, 'words' => $this->words[$folder] ?? 0];
        }

        return $out;
    }

    /** @param list<string> $features */
    public function learn(string $folder, array $features): void
    {
        $this->docs[$folder] = ($this->docs[$folder] ?? 0) + 1;
        $this->total++;
        foreach ($features as $f) {
            $this->counts[$f][$folder] = ($this->counts[$f][$folder] ?? 0) + 1;
        }
        $this->words[$folder] = ($this->words[$folder] ?? 0) + count($features);
    }

    /** Drop words seen in fewer than $minCount protocols, and keep only the $topFolders strongest folders of each word. */
    public function prune(int $minCount = 2, ?int $topFolders = null): void
    {
        foreach ($this->counts as $f => $folders) {
            if (array_sum($folders) < $minCount) {
                unset($this->counts[$f]);

                continue;
            }
            if ($topFolders !== null && count($folders) > $topFolders) {
                arsort($folders);
                $this->counts[$f] = array_slice($folders, 0, $topFolders, true);
            }
        }
    }

    /**
     * The most likely folder for these words, with its probability (0–1) and the words that spoke most for it.
     *
     * @param list<string> $features
     * @return array{folder: string, confidence: float, because: list<string>}|null null when nothing was learned
     *         or none of the words is known
     */
    public function suggest(array $features): ?array
    {
        $known = array_values(array_filter($features, fn ($f) => isset($this->counts[$f])));
        if ($this->total === 0 || $known === []) {
            return null;
        }
        $vocabulary = $this->vocabulary ?? count($this->counts);
        $scores = [];
        foreach ($this->docs as $folder => $n) {
            $denominator = log($this->words[$folder] + self::ALPHA * $vocabulary);
            $s = log($n / $this->total);
            foreach ($known as $f) {
                $s += log(($this->counts[$f][$folder] ?? 0) + self::ALPHA) - $denominator;
            }
            $scores[$folder] = $s;
        }
        arsort($scores);
        $best = array_key_first($scores);
        $max = $scores[$best];
        $sum = 0.0;
        foreach ($scores as $s) {
            $sum += exp($s - $max);
        }

        // the words that speak for the folder: seen with it most often, relative to all their protocols
        $because = array_filter($known, fn ($f) => ($this->counts[$f][$best] ?? 0) > 0);
        usort($because, fn ($a, $b) => [$this->share($b, $best), $this->counts[$b][$best]] <=> [$this->share($a, $best), $this->counts[$a][$best]]);

        return ['folder' => (string) $best, 'confidence' => 1 / $sum, 'because' => array_slice($because, 0, 3)];
    }

    /** In how many protocols the word was seen with the folder, and in how many in all: [n, of] */
    public function evidence(string $feature, string $folder): array
    {
        $folders = $this->counts[$feature] ?? [];

        return [$folders[$folder] ?? 0, array_sum($folders)];
    }

    /** @return array{protocols: int, folders: int, words: int, pairs: int} */
    public function size(): array
    {
        return ['protocols' => $this->total, 'folders' => count($this->docs), 'words' => count($this->counts),
            'pairs' => array_sum(array_map('count', $this->counts))];
    }

    private function share(string $feature, string $folder): float
    {
        [$n, $of] = $this->evidence($feature, $folder);

        return $of > 0 ? $n / $of : 0.0;
    }
}
