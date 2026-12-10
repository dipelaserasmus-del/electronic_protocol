<?php

namespace App\Http\Controllers;

use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

use Illuminate\Support\Facades\Gate;
use Auth;
use Storage;
use App\Models\Config;
use App\Models\Protocol;
use App\Models\Attachment;


/**
 * What is left of the original controller (Z01c: the old form's store / update and the jQuery autocomplete are
 * gone): the landing redirect after login, ◀ ▶ between protocols (/goto), a file's download and preview, «Σχετικά».
 */
class ProtocolController extends Controller implements HasMiddleware
{
    /** Who may use this controller (was the constructor's \$this->middleware(), N02). */
    public static function middleware(): array
    {
        return [
            new Middleware('auth', except: ['about']),   // W02 (owner, 2026-12-01): Πληροφορίες open to every visitor
            new Middleware('writer:home/list', except: ['gotonum', 'download', 'preview', 'about']),
        ];
    }

    /**
     * B07: disabled. It asked the ORIGINAL author's GitHub repository (g-theodoroy) for new commits on login:
     * a network call that waits for a timeout on servers without internet, and — since this fork has its own
     * history — advice to apply someone else's changes. Updates of this fork come through its own repository.
     * The route stays: the login redirects here, and it forwards each role to its landing page as before.
     */
    public function chkForUpdates()
    {
        return redirect(\App\Support\Navigation::landing(auth()->user()));   // R3e: the user's home page
    }

    public function gotonum($etos, $protocolnum, $step = null)
    {
        $limitProtocolAccessList = $this->limitProtocolAccessList();
        // AR01c: a number of a year detached to ΑΡΙΑΔΝΗ: the page with its link there
        if (request('find') && ctype_digit((string) $etos) && \App\Services\Archive\DetachedYears::isHidden((int) $etos)) {
            return ProtocolFormController::detached((int) $etos, ctype_digit((string) $protocolnum) ? (int) $protocolnum : null);
        }
        if (request('find')) {
            // φιλτραρω τα πρωτόκολλα για το χρήστη
            if ($limitProtocolAccessList) {
                $count = Protocol::whereEtos($etos)->where('protocolnum', $protocolnum)->where(function ($query) {
                    $query->ownOrAssigned(Auth::user()->id);   // D02
                })->count();
                if ($count) {
                    $protocol_id = Protocol::whereEtos($etos)->where('protocolnum', $protocolnum)->where(function ($query) {
                        $query->ownOrAssigned(Auth::user()->id);   // D02
                    })->first()->id;
                    return redirect("home/$protocol_id");
                }
            } else {
                if (Protocol::whereEtos($etos)->where('protocolnum', $protocolnum)->count()) {
                    $protocol_id = Protocol::whereEtos($etos)->where('protocolnum', $protocolnum)->first()->id;
                    return redirect("home/$protocol_id");
                }
            }
        } else {
            if ($step == 'b') {
                if ($limitProtocolAccessList) {
                    $protocol_id = Protocol::where(function ($query) {
                        $query->ownOrAssigned(Auth::user()->id);   // D02
                    })->where(function ($query) use ($protocolnum, $etos) {
                        $query->where([['protocolnum', '<', $protocolnum], ['etos', $etos]])->orwhere('etos', "<", $etos);
                    })->orderby('etos', 'DESC')->orderby('protocolnum', 'DESC')->take(1)->get('id');
                    if (count($protocol_id)) return redirect("home/" . $protocol_id[0]->id);
                    return redirect("home");
                } else {
                    $protocol_id = Protocol::where([['protocolnum', '<', $protocolnum], ['etos', $etos]])->orwhere('etos', "<", $etos)->orderby('etos', 'DESC')->orderby('protocolnum', 'DESC')->take(1)->get('id');
                    if (count($protocol_id)) return redirect("home/" . $protocol_id[0]->id);
                    return redirect("home");
                }
            } elseif ($step == 'f') {
                if ($limitProtocolAccessList) {
                    $protocol_id = Protocol::where(function ($query) {
                        $query->ownOrAssigned(Auth::user()->id);   // D02
                    })->where(function ($query) use ($protocolnum, $etos) {
                        $query->where([['protocolnum', '>', $protocolnum], ['etos', $etos]])->orwhere('etos', ">", $etos);
                    })->orderby('etos', 'ASC')->orderby('protocolnum', 'ASC')->take(1)->get('id');
                    if (count($protocol_id)) return redirect("home/" . $protocol_id[0]->id);
                    return redirect("home");
                } else {
                    $protocol_id = Protocol::where([['protocolnum', '>', $protocolnum], ['etos', $etos]])->orwhere('etos', ">", $etos)->orderby('etos', 'ASC')->orderby('protocolnum', 'ASC')->take(1)->get('id');
                    if (count($protocol_id)) return redirect("home/" . $protocol_id[0]->id);
                    return redirect("home");
                }
            } elseif ($step == 'bb') {
                if ($limitProtocolAccessList) {
                    $protocol_id = Protocol::where(function ($query) {
                        $query->ownOrAssigned(Auth::user()->id);   // D02
                    })->where(function ($query) use ($protocolnum, $etos) {
                        $query->where([['protocolnum', '<', $protocolnum], ['etos', $etos]])->orwhere('etos', "<", $etos);
                    })->orderby('etos', 'DESC')->orderby('protocolnum', 'DESC')->skip(Config::getConfigValueOf('protocolArrowStep') - 1)->take(1)->get('id');
                    if (count($protocol_id)) return redirect("home/" . $protocol_id[0]->id);
                    return redirect("home");
                } else {
                    $protocol_id = Protocol::where([['protocolnum', '<', $protocolnum], ['etos', $etos]])->orwhere('etos', "<", $etos)->orderby('etos', 'DESC')->orderby('protocolnum', 'DESC')->skip(Config::getConfigValueOf('protocolArrowStep') - 1)->take(1)->get('id');
                    if (count($protocol_id)) return redirect("home/" . $protocol_id[0]->id);
                    return redirect("home");
                }
            } elseif ($step == 'ff') {
                if ($limitProtocolAccessList) {
                    $protocol_id = Protocol::where(function ($query) {
                        $query->ownOrAssigned(Auth::user()->id);   // D02
                    })->where(function ($query) use ($protocolnum, $etos) {
                        $query->where([['protocolnum', '>', $protocolnum], ['etos', $etos]])->orwhere('etos', ">", $etos);
                    })->orderby('etos', 'ASC')->orderby('protocolnum', 'ASC')->skip(Config::getConfigValueOf('protocolArrowStep') - 1)->take(1)->get('id');
                    if (count($protocol_id)) return redirect("home/" . $protocol_id[0]->id);
                    return redirect("home");
                } else {
                    $protocol_id = Protocol::where([['protocolnum', '>', $protocolnum], ['etos', $etos]])->orwhere('etos', ">", $etos)->orderby('etos', 'ASC')->orderby('protocolnum', 'ASC')->skip(Config::getConfigValueOf('protocolArrowStep') - 1)->take(1)->get('id');
                    if (count($protocol_id)) return redirect("home/" . $protocol_id[0]->id);
                    return redirect("home");
                }
            }
        }
        $notification = array(
            'message' => 'Δεν βρέθηκε Πρωτόκολλο να ικανοποιεί τα στοιχεία που δώσατε.',
            'alert-type' => 'warning'
        );
        session()->flash('notification', $notification);
        return \App\Support\SafeBack::redirect();   // Z33 (C43): never to another site
    }

    /**
     * R4a: an attachment, for users who may see its protocol (S02; an attachment without protocol: administrators).
     * Safe headers and streaming: App\Support\SafeFile.
     */
    public function download(Attachment $attachment)
    {
        // AR01c: a file of a year detached to ΑΡΙΑΔΝΗ is not here, for anyone (before the administrators' fallback below)
        abort_if(\App\Services\Archive\DetachedYears::attachmentHidden($attachment), 404);
        $protocol = $attachment->protocol;
        $allowed = $protocol ? Gate::allows('view', $protocol) : Auth::user()->role->role === 'Διαχειριστής';
        abort_unless($allowed, 404);
        // R4f: with the stamp (made now, kept) unless the user chose the originals or asks for one (?original=1)
        $path = app(\App\Services\Stamp\StampedCopy::class)->pathFor($attachment, Auth::user(), request()->boolean('original'));
        if ($path !== null) {
            // AR01b: a download from a year being locked is recorded without its protocol: the year's history must stay
            // as its package has it (the lock compares every row of it), so the entry is the application's, not the year's
            $protocolId = $attachment->auditProtocolId();
            $frozen = \App\Services\Archive\DetachedYears::protocolFrozen($protocolId);
            \App\Services\Audit\AuditLog::record('downloaded', 'attachment', (int) $attachment->id, $frozen ? null : $protocolId, null,
                $attachment->auditContext() + array_filter(['stamped' => $path !== $attachment->storedFilePath(), 'frozen_year' => $frozen]));   // X01
            return \App\Support\SafeFile::download(Storage::path($path), $attachment->name ?: basename($path), $attachment->mimeType);
        }
        session()->flash('notification', [
            'message' => 'Το αρχείο «' . e($attachment->name) . '» δεν υπάρχει στον δίσκο. Πιθανόν να διαγράφηκε από άλλο πρόγραμμα.',
            'html' => true,   // Z33 (C20): the name is escaped here; the layout does not escape it again
            'alert-type' => 'info',
        ]);
        return \App\Support\SafeBack::redirect();   // Z33 (C43): never to another site
    }

    /** R4c: an attachment converted for the preview (Word, spreadsheets, text); same access as the download */
    public function preview(Attachment $attachment, \App\Services\Attachments\Preview $preview)
    {
        abort_if(\App\Services\Archive\DetachedYears::attachmentHidden($attachment), 404);   // AR01c
        $protocol = $attachment->protocol;
        $allowed = $protocol ? Gate::allows('view', $protocol) : Auth::user()->role->role === 'Διαχειριστής';
        abort_unless($allowed, 404);
        $path = $attachment->storedFilePath();
        abort_if($path === null, 404);
        return $preview->response(Storage::path($path), $attachment->name ?: basename($path));
    }

    public function about()
    {
        return view('about');
    }

    public static function limitProtocolAccessList()
    {
        $limitProtocolAccessList = 0;
        if (Config::getConfigValueOf('limitProtocolAccessList') && in_array(Auth::user()->role->role, ["Συγγραφέας",  "Αναγνώστης"])) {
            $limitProtocolAccessList = 1;
        }
        return $limitProtocolAccessList;
    }

}
