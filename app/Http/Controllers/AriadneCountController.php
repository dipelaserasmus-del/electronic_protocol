<?php

namespace App\Http\Controllers;

use App\Services\Archive\DetachedYears;
use App\Support\Ariadne;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * AR05: the search's box «Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκαν …», asked by the page after its results are shown
 * (resources/modern/ariadne-hint.js; the slot is resources/views/search/ariadne.blade.php), so the results never wait
 * for ΑΡΙΑΔΝΗ. The parameters are the slot's (Ariadne::searchParams), checked again here; only the years detached from
 * ΘΗΣΕΑΣ are asked, whatever the address says. 204, nothing to show: the box is off, the parameters are wrong,
 * ΑΡΙΑΔΝΗ did not answer within a second or found nothing.
 */
class AriadneCountController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $params = Ariadne::enabled() ? $this->params($request) : null;
        $years = $params !== null ? Ariadne::counts($params) : null;
        if (! $years) {
            return response()->noContent();
        }

        return response()->view('search.ariadne-box', [
            'years' => $years,
            'total' => array_sum($years),
            'found' => (int) $request->query('found', '0'),
            'link' => Ariadne::searchUrl($params),
        ])->header('Cache-Control', 'no-store');
    }

    /** @return array<string, string|int>|null the known parameters, valid, with the detached years; null when one is wrong */
    private function params(Request $request): ?array
    {
        $in = $request->query();
        foreach (['q', 'year', 'from', 'to', 'folder', 'found'] as $key) {
            if (isset($in[$key]) && ! is_string($in[$key])) {
                return null;
            }
        }
        $hidden = DetachedYears::hidden();
        $params = [];
        $q = trim($in['q'] ?? '');
        if ($q !== '') {
            if (! Ariadne::wordsAllowed($q)) {
                return null;
            }
            $params['q'] = $q;
        }
        $year = trim($in['year'] ?? '');
        if ($year !== '') {
            if (! preg_match('/^\d{4}$/', $year) || ! in_array((int) $year, $hidden, true)) {
                return null;
            }
            $params['year'] = (int) $year;
        }
        foreach (['from', 'to'] as $key) {
            $date = trim($in[$key] ?? '');
            if ($date !== '') {
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
                    return null;
                }
                $params[$key] = $date;
            }
        }
        $folder = trim($in['folder'] ?? '');
        if ($folder !== '') {
            if (mb_strlen($folder) > Ariadne::MAX_FOLDER) {
                return null;
            }
            $params['folder'] = $folder;
        }
        if (isset($in['found']) && ! ctype_digit($in['found'])) {
            return null;
        }
        if (array_diff_key($params, ['year' => true]) === []) {
            return null;
        }

        return $params + ['years' => implode(',', $hidden)];
    }
}
