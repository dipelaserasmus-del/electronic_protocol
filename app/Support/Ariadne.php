<?php

namespace App\Support;

use App\Models\Config;
use App\Services\Archive\DetachedYears;
use App\Services\Search\ProtocolSearch;
use App\Services\Search\SearchCriteria;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * AR01c: links to ΑΡΙΑΔΝΗ, the read-only archive of old years (its own application; Ρυθμίσεις → «Αρχείο παλαιών ετών»,
 * setting ariadneUrl). Its addresses: <base>, <base>/<year>, <base>/<year>/protocol/<number>. Null when not set.
 *
 * AR05 (owner, 2026-12-08): the search's box «Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκαν …» (setting ariadneSearch).
 * searchParams() turns a ΘΗΣΕΑΣ search into ΑΡΙΑΔΝΗ's /search parameters, or null when ΑΡΙΑΔΝΗ cannot run the same
 * search (then no box and no call); counts() asks ΑΡΙΑΔΝΗ's /search/count from the server, at most one second, and
 * keeps only the years detached from ΘΗΣΕΑΣ. The box's count is ΑΡΙΑΔΝΗ's own for the parameters its button opens.
 */
final class Ariadne
{
    /** set for a minute after ΑΡΙΑΔΝΗ did not answer: no call until then */
    public const DOWN = 'ariadne:down';

    /** ΑΡΙΑΔΝΗ's own limits (its ArchiveController): q 200 characters, folder 50 */
    public const MAX_Q = 200;

    public const MAX_FOLDER = 50;

    public const MAX_WORDS = 12;

    /** the largest answer accepted from /search/count (a few years of counts are far less) */
    private const MAX_BODY = 16384;

    /** The whole call's time limit, the answer's reading included, in seconds (tests make it shorter) */
    public static float $timeLimit = 1.0;

    /** what ΑΡΙΑΔΝΗ's search drops from the words (FTS5 signs; its Search::words()) */
    private const FTS_SIGNS = '/["*^():{}\[\]+]/u';

    /**
     * Every criterion of SearchCriteria has a rule in searchParams(); a criterion added later and not listed here gives
     * no box (tests/Feature/AriadneSearchParamsTest.php checks the list against the class)
     */
    public const RULED = ['number', 'numberTo', 'year', 'dates', 'relative', 'folder', 'text', 'empty', 'assigneeId',
        'assigneeName', 'registrarId', 'registrarName', 'pending', 'words', 'numberYear'];   // numberYear: only how ΘΗΣΕΑΣ reads a bare number

    public static function url(?int $year = null, ?int $number = null): ?string
    {
        $base = self::base((string) Config::getConfigValueOf('ariadneUrl'));
        if ($base === null) {
            return null;
        }
        if ($year === null) {
            return $base;
        }

        return $base.'/'.$year.($number !== null ? '/protocol/'.$number : '');
    }

    /** AR05: the box can show: the setting is on, ΑΡΙΑΔΝΗ's address is set and some year is detached */
    public static function enabled(): bool
    {
        return (string) Config::getConfigValueOf('ariadneSearch') === '1' && self::url() !== null && DetachedYears::hidden() !== [];
    }

    /**
     * AR05: ΑΡΙΑΔΝΗ's /search parameters for the same search ('q', 'year', 'from', 'to', 'folder', 'years'; empty ones
     * left out), or null when ΑΡΙΑΔΝΗ cannot run it (no box, no call). $ignored: parts of the typed text not used.
     *
     * @param  list<string>  $ignored
     * @return array<string, string|int>|null
     */
    public static function searchParams(SearchCriteria $c, array $ignored = []): ?array
    {
        if ($ignored !== [] || ! self::enabled()) {
            return null;
        }
        // a criterion without a rule here (added to SearchCriteria later) gives no box
        $rest = clone $c;
        $fresh = new SearchCriteria();
        foreach (self::RULED as $property) {
            $rest->{$property} = $fresh->{$property};
        }
        if (! $rest->isEmpty()) {
            return null;
        }
        $set = fn (?string $v) => trim((string) $v) !== '';
        // ΑΡΙΑΔΝΗ has none of these: a number or a range (AR01c links a number of a detached year itself), the dates of
        // the incoming and outgoing document, the deadline (R2zb), empty fields, the assignee, who registered it, the pending check
        if ($c->number !== null || $c->numberTo !== null || $c->empty !== [] || $c->pending
            || $c->assigneeId !== null || $set($c->assigneeName) || $c->registrarId !== null || $set($c->registrarName)
            || $c->folder === SearchCriteria::NO_FOLDER || $set($c->text['name'] ?? null)) {
            return null;
        }
        foreach (['in_date', 'out_date', 'diekp_eos'] as $field) {
            if (($c->dates[$field][0] ?? null) || ($c->dates[$field][1] ?? null)) {
                return null;
            }
        }
        $hidden = DetachedYears::hidden();
        $params = [];

        // the words: "=" (whole word) and the quotes of a phrase dropped, so ΑΡΙΑΔΝΗ finds each word from its start;
        // a field's text is found in any field there (broader, but the box counts what the button opens)
        $split = fn (string $v) => preg_split('/\s+/u', trim(ProtocolSearch::wholeOf(trim($v))[0]), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $free = array_merge([], ...array_map($split, array_values($c->words)));
        $fields = array_merge([], ...array_map($split, array_values(array_diff_key($c->text, ['name' => true]))));
        $q = implode(' ', [...$free, ...$fields]);
        if ($free === [] && preg_match('~^\d{1,7}(/\d{4})?$~', $q)) {
            return null;   // a number typed in a field (σχετ:5/2019) would be a protocol number there
        }
        if ($q !== '') {
            if (! self::wordsAllowed($q)) {
                return null;
            }
            $params['q'] = $q;
        }

        if ($c->year !== null) {
            if (! in_array($c->year, $hidden, true)) {
                return null;   // a year still in ΘΗΣΕΑΣ (also the advanced search's prefilled year)
            }
            $params['year'] = $c->year;
        }

        [$from, $to] = $c->dates['protocoldate'] ?? [null, null];
        if ($from || $to) {
            $touches = array_filter($hidden, fn (int $y) => (! $from || $y >= $from->year) && (! $to || $y <= $to->year));
            if ($touches === []) {
                return null;
            }
            $params += array_filter(['from' => $from?->format('Y-m-d'), 'to' => $to?->format('Y-m-d')]);
        }

        if ($c->folder !== '') {
            $code = ProtocolSearch::exactFolder($c->folder);   // one folder's code; ΑΡΙΑΔΝΗ matches it exactly
            if ($code === null || mb_strlen($code) > self::MAX_FOLDER) {
                return null;
            }
            $params['folder'] = $code;
        }

        if (array_diff_key($params, ['year' => true]) === []) {
            return null;   // ΑΡΙΑΔΝΗ finds nothing with a year alone
        }

        // only these years: ΑΡΙΑΔΝΗ may also hold a year still in ΘΗΣΕΑΣ (written, not detached yet)
        return $params + ['years' => implode(',', $hidden)];
    }

    /** AR05: words ΑΡΙΑΔΝΗ can search quickly: at most 12 and 200 characters, each at least 2 letters or digits */
    public static function wordsAllowed(string $q): bool
    {
        if (mb_strlen($q) > self::MAX_Q) {
            return false;
        }
        if (preg_match('~^\s*\d{1,9}(/\d{4})?\s*$~', $q)) {
            return true;   // a protocol number (N or N/YYYY): ΑΡΙΑΔΝΗ looks it up as a number
        }
        $words = preg_split('/\s+/u', trim((string) preg_replace(self::FTS_SIGNS, ' ', TagList::fold($q))), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === [] || count($words) > self::MAX_WORDS) {
            return false;
        }
        foreach ($words as $w) {
            // AR05 review: ΑΡΙΑΔΝΗ's index splits a word into letters and digits (unicode61) and matches only its last
            // part as a prefix: «Υ.Α.» would be «υ» then any word starting with «α». That last part needs 2 characters.
            $parts = preg_split('/[^\p{L}\p{N}]+/u', $w, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($parts === [] || mb_strlen((string) end($parts)) < 2) {
                return false;
            }
        }

        return true;
    }

    /** AR05: the button's address: the same search in ΑΡΙΑΔΝΗ (the browsers' address, ariadneUrl) */
    public static function searchUrl(array $params): string
    {
        return self::url().'/search?'.http_build_query($params);
    }

    /**
     * AR05: how many protocols ΑΡΙΑΔΝΗ finds per year for these parameters, only in years detached from ΘΗΣΕΑΣ (and only
     * the year asked, if one), years with none left out; null when ΑΡΙΑΔΝΗ did not answer within a second or answered
     * something else (then it is not asked again for a minute). An answer is kept for five minutes, so moving through
     * the pages of the results asks nothing.
     *
     * @return array<int, int>|null year => count, oldest first
     */
    public static function counts(array $params): ?array
    {
        $base = self::base((string) config('services.ariadne.internal_url')) ?? self::url();
        if ($base === null || Cache::has(self::DOWN)) {
            return null;
        }
        $key = 'ariadne:count:'.sha1($base.'|'.json_encode($params));
        $years = Cache::get($key);
        if (! is_array($years)) {
            $years = self::ask($base, $params);
            if ($years === null) {
                return null;
            }
            Cache::put($key, $years, 300);
        }
        $hidden = DetachedYears::hidden();
        $only = isset($params['year']) ? (int) $params['year'] : null;
        $out = [];
        foreach ($years as $year => $count) {
            $year = (int) $year;
            if ($count > 0 && in_array($year, $hidden, true) && ($only === null || $only === $year)) {
                $out[$year] = $count;
            }
        }
        ksort($out);

        return $out;
    }

    /** @return array<int, int>|null ΑΡΙΑΔΝΗ's answer, year => count; null (and ΑΡΙΑΔΝΗ marked down) on any failure */
    private static function ask(string $base, array $params): ?array
    {
        $deadline = microtime(true) + self::$timeLimit;
        try {
            $response = Http::connectTimeout(0.5)->timeout(1)->withoutRedirecting()->acceptJson()
                ->withHeaders(['User-Agent' => 'thiseas-ariadne-count'])->withOptions(['stream' => true, 'read_timeout' => 0.5])
                ->get($base.'/search/count', $params);
            [$years, $reason] = self::read($response->status(), self::capped($response, $deadline));
        } catch (\Throwable $e) {
            [$years, $reason] = [null, class_basename($e)];
        }
        if ($years === null) {
            Cache::put(self::DOWN, 1, 60);
            Log::info('ARIADNE count unavailable', ['reason' => $reason]);   // never the search words
        }

        return $years;
    }

    /**
     * AR05 review: the answer read up to MAX_BODY + 1 bytes only (streamed), so a wrong address that answers with a large
     * body never fills the memory; a declared Content-Length over the limit is not read at all.
     */
    private static function capped(\Illuminate\Http\Client\Response $response, float $deadline): ?string
    {
        if ((int) $response->header('Content-Length') > self::MAX_BODY) {
            return str_repeat(' ', self::MAX_BODY + 1);
        }
        $stream = $response->toPsrResponse()->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $body = '';
        while (! $stream->eof() && strlen($body) <= self::MAX_BODY) {
            // PR review: a streamed body has no total time limit of its own (timeout applies to each read): an answer
            // sent slowly stops at the same 1 s as the rest, so a slow ΑΡΙΑΔΝΗ never holds a worker
            if (microtime(true) > $deadline) {
                return null;   // too slow
            }
            $chunk = $stream->read(self::MAX_BODY + 1 - strlen($body));
            if ($chunk === '') {
                break;
            }
            $body .= $chunk;
        }

        return $body;
    }

    /** @return array{0: array<int, int>|null, 1: string} the years, or null and why */
    private static function read(int $status, ?string $body): array
    {
        if ($body === null) {
            return [null, 'too slow'];
        }
        if ($status !== 200) {
            return [null, 'status '.$status];
        }
        if (strlen($body) > self::MAX_BODY) {
            return [null, 'too large'];
        }
        $json = json_decode($body, true, 8);
        if (! is_array($json)) {
            return [null, 'not JSON'];
        }
        if (($json['format'] ?? null) !== 1 || ($json['ready'] ?? null) !== true || ($json['complete'] ?? null) !== true) {
            return [null, 'not ready or not complete'];
        }
        if (! is_array($json['years'] ?? null)) {
            return [null, 'no years'];
        }
        $years = [];
        foreach ($json['years'] as $year => $count) {
            if (! preg_match('/^\d{4}$/', (string) $year) || ! is_int($count) || $count < 0) {
                return [null, 'bad years'];
            }
            $years[(int) $year] = $count;
        }

        return [$years, ''];
    }

    /** an http(s) address without the final /, or null */
    private static function base(string $address): ?string
    {
        $base = rtrim(trim($address), '/');

        return $base !== '' && preg_match('~^https?://~i', $base) ? $base : null;
    }
}
