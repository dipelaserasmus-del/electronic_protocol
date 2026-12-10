<?php

namespace App\Http\Controllers;

use App\Livewire\AuditHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Z33 (C37): «Εξαγωγή CSV» of Ιστορικό ενεργειών, streamed from its own address with the page's filters
 * (?user=&action=&from=&to=&protocol=). It was a Livewire action, and Livewire keeps a download whole in memory (and
 * again in base64 in its answer): an unfiltered export of a log some years old ran out of memory. Administrators only,
 * as the page (AuditHistory::allowed()).
 */
class AuditExportController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        abort_unless(AuditHistory::allowed(Auth::user()), 403);
        $filters = [];
        foreach (['user', 'action', 'from', 'to', 'protocol'] as $key) {
            $value = $request->query($key);
            $filters[$key] = is_string($value) ? mb_substr($value, 0, 100) : '';
        }

        return AuditHistory::csv($filters);
    }
}
