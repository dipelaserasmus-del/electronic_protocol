<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Archive\DetachedYears;
use App\Services\Audit\AuditPresenter;
use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * X03 (owner, 2026-12-10): the protocol's history under «Τελευταία αλλαγή» (resources/views/livewire/protocol-form.blade.php),
 * asked by the page only when the line is clicked. Only Διαχειριστής and Υπεύθυνος Πρωτοκόλλου (Roles::managesProtocols),
 * and only a protocol they may open; everyone else 403. The protocol's own entries of Ιστορικό ενεργειών
 * (audit_log.protocol_id: the protocol, its attachments, assignments, downloads), newest first, LIMIT of them, worded
 * as the history page words them (AuditPresenter). X04 (owner, 2026-12-11): no link to the whole history in it, the
 * protocol's «Ιστορικό» button beside it opens that (administrators: AuditHistory::allowed).
 */
class ProtocolHistoryController extends Controller
{
    public const LIMIT = 15;

    public function __invoke(Request $request, Protocol $protocol): Response
    {
        $user = $request->user();
        abort_unless(Roles::managesProtocols($user) && $user->can('view', $protocol), 403);

        // AR01c: a detached year's history is in its package (its protocols are not found here anyway)
        $query = DetachedYears::excludeAudit(AuditEntry::query())->where('protocol_id', $protocol->id);
        $total = (clone $query)->count();
        AuditPresenter::fresh();

        $entries = $query->orderByDesc('id')->limit(self::LIMIT)->get();

        return response()->view('protocols.history-popover', [
            'entries' => $entries,
            'more' => max(0, $total - self::LIMIT),
            // the user's full name as it is now; the name they signed in with when the account is gone
            'names' => User::whereIn('id', $entries->pluck('user_id')->filter()->unique())->pluck('name', 'id'),
        ])->header('Cache-Control', 'no-store');
    }
}
