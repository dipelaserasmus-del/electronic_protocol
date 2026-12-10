<?php

namespace App\Http\Controllers;

use App\Models\Protocol;
use App\Services\ProtocolNumbering;
use Illuminate\Support\Facades\Auth;

/**
 * R1b: the rebuilt protocol form (App\Livewire\ProtocolForm) at the old addresses:
 * /home (new), /home/{id} (edit or view), /home/{id}/1 (copy as new), /home?num=N (A02: fill a gap);
 * and the list (R2) at /home/list.
 */
class ProtocolFormController extends Controller
{
    public function create()
    {
        $num = request('num');
        $prefill = is_string($num) && ctype_digit($num) &&   // Z33 (C5): num[]=… is no number
            app(ProtocolNumbering::class)->userMayChooseNumber(Auth::user()) ? (int) $num : null;
        // R7f: an e-mail dropped on the list (ListEmailDrop): taken once, by the next new protocol page
        $listEmail = \App\Livewire\ListEmailDrop::take();
        return view('protocols.form', ['protocol' => new Protocol(), 'copy' => false, 'prefillNum' => $prefill, 'listEmail' => $listEmail]);
    }

    /** R2: the protocol list (App\Livewire\ProtocolList); /home/list/{d|e|f|m}/{userId|a} as before */
    public function list(?string $filter = null, ?string $userId = null)
    {
        return view('protocols.list', ['filter' => $filter, 'userId' => $userId]);
    }

    /**
     * R3h: direct link /protocol/{num} (this year) or /protocol/{num}/{year} → the protocol's form. A number that does
     * not exist, a protocol the user may not see and a malformed number or year all get the same «Δεν υπάρχει» page
     * (404), so the link never tells whether a protocol exists.
     */
    public function link(string $num, ?string $year = null)
    {
        $year ??= now()->format('Y');
        // AR01c: a year detached to ΑΡΙΑΔΝΗ: the same page whether or not the number existed (R3h), with the link
        if (preg_match('/^\d{1,9}$/', $num) && preg_match('/^\d{4}$/', $year) && \App\Services\Archive\DetachedYears::isHidden((int) $year)) {
            return self::detached((int) $year, (int) $num);
        }
        $protocol = null;
        if (preg_match('/^\d{1,9}$/', $num) && preg_match('/^\d{4}$/', $year)) {
            $protocol = Protocol::where('etos', (int) $year)->where('protocolnum', (int) $num)->first();
        }
        if ($protocol === null || Auth::user()->cannot('view', $protocol)) {
            // R4h: administrators (S08: and the Υπεύθυνος Πρωτοκόλλου, who sees the whole trash) are told when it is in the
            // trash (others get the same page whatever the reason)
            $trashed = $protocol === null && \App\Support\Roles::managesProtocols(Auth::user()) && preg_match('/^\d{1,9}$/', $num) && preg_match('/^\d{4}$/', $year)
                ? \App\Models\TrashedProtocol::where('etos', (int) $year)->where('protocolnum', (int) $num)->latest('deleted_at')->first() : null;
            return response()->view('protocols.missing', ['num' => $num, 'year' => $year, 'trashed' => $trashed], 404);
        }
        return redirect('/home/' . $protocol->id);
    }

    /**
     * AR01c: the page of a protocol whose year is in ΑΡΙΑΔΝΗ (/protocol/N/Y, /home/{id}, /goto): «Δεν υπάρχει», with the
     * year said and a link to the protocol in ΑΡΙΑΔΝΗ (no sign-in there: shown to every role).
     */
    public static function detached(int $year, ?int $num = null)
    {
        return response()->view('protocols.missing', ['num' => $num === null ? '' : (string) $num, 'year' => (string) $year, 'trashed' => null,
            'detached' => ['year' => $year, 'url' => \App\Support\Ariadne::url($year, $num)]], 404);
    }

    /** R3a: the advanced search (App\Livewire\SearchPage) */
    public function search()
    {
        return view('protocols.search');
    }

    public function show(Protocol $protocol, $copyAsNew = null)
    {
        abort_if(Auth::user()->cannot('view', $protocol), 404);   // S02 (also before a copy)
        return view('protocols.form', ['protocol' => $protocol, 'copy' => (bool) $copyAsNew, 'prefillNum' => null]);
    }

    /** R4b: the trash (administrators); R4h: also Συγγραφέας / Αναθέτων, for the protocols they registered */
    public function trash()
    {
        abort_unless(\App\Services\Protocols\ProtocolTrash::mayOpen(Auth::user()), 403);
        return view('trash');
    }

    /** R4b: a file in the trash, with the same safe headers as any attachment (R4a). R4s: whoever sees it in the trash */
    public function trashDownload(int $attachment)
    {
        $a = \App\Models\Attachment::onlyTrashed()->findOrFail($attachment);
        abort_if(\App\Services\Archive\DetachedYears::attachmentHidden($a), 404);   // AR01c
        abort_unless(\App\Services\Attachments\Trash::maySee(Auth::user(), $a), 403);
        $path = app(\App\Services\Attachments\Trash::class)->fileInTrash($a);   // only what is in trash/
        abort_if($path === null, 404);
        return \App\Support\SafeFile::download(\Illuminate\Support\Facades\Storage::path($path), $a->name ?: basename($path), $a->mimeType);
    }
}
