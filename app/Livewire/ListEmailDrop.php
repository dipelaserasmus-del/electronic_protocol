<?php

namespace App\Livewire;

use App\Models\Protocol;
use App\Services\Mail\EmailUpload;
use App\Support\SafeFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * R7f (owner, 2026-12-08): an e-mail file (.eml) dropped on the protocol list. The page asks whether to make a new
 * protocol from it; on «yes» the file goes up here (a Livewire temporary upload, as on Νέο), its name is kept for the
 * user (handOver()), and the new protocol page opens and takes it as if the user had dropped it there (ProtocolForm::takeListEmail():
 * the same updatedPicked(), so the same checks, fields, attachments and note). Nothing is saved until Αποθήκευση.
 *
 * Only for users who may create protocols (not readers): the page shows the drop target only to them, and the upload
 * and the hand-over refuse anyone else.
 */
class ListEmailDrop extends Component
{
    use WithFileUploads {
        _startUpload as private traitStartUpload;
    }

    /**
     * Where the temporary file's name waits for the new protocol page (ProtocolFormController::create → take()): the
     * cache, one entry per user, for a day (as long as Livewire keeps the file). Review: not the session, which every
     * request writes back whole when it ends, so the list's refresh running alongside could drop the name or bring an
     * old one back.
     */
    public static function key(int $userId): string
    {
        return 'list-email-drop:'.$userId;
    }

    /** the name handed over by this user, taken once (null: none, or not a plain file name) */
    public static function take(): ?string
    {
        $name = Auth::id() ? Cache::pull(self::key((int) Auth::id())) : null;

        return is_string($name) && self::safeName($name) ? $name : null;
    }

    /** the dropped e-mail, while it goes up */
    public $email = null;

    /** Z17b: only users who may create a protocol upload (the endpoint would take a reader's file all the same) */
    public function _startUpload($name, $fileInfo, $isMultiple)
    {
        abort_unless(self::allowed(), 403);

        return $this->traitStartUpload($name, $fileInfo, $isMultiple);
    }

    public static function allowed(): bool
    {
        return (bool) Auth::user()?->can('create', Protocol::class);
    }

    public function updatedEmail(): void
    {
        abort_unless(self::allowed(), 403);
        $file = $this->email;
        $this->email = null;
        if (! $file instanceof TemporaryUploadedFile || ! EmailUpload::is($file)) {
            if ($file instanceof TemporaryUploadedFile) {
                $file->delete();
            }
            $this->dispatch('list-email-refused', message: 'Εδώ γίνεται δεκτό μόνο ένα email αποθηκευμένο ως αρχείο .eml.');
            return;
        }
        // R4a/R1y: the same refusals as on Νέο (size, files that run code), said here before the page changes
        if ($why = SafeFile::refuse($file)) {
            $file->delete();
            $this->dispatch('list-email-refused', message: $why);
            return;
        }
        // an earlier drop not taken yet (its page never opened) gives way to this one
        $key = self::key((int) Auth::id());
        if (is_string($old = Cache::get($key)) && $old !== $file->getFilename()) {
            self::discard($old);
        }
        Cache::put($key, $file->getFilename(), now()->addDay());
        $this->redirect(url('/home'));
    }

    /**
     * The temporary file handed over, or null when the name is not one or the file is gone (Livewire removes them after
     * a day). Looked for before the object is made: in tests its constructor touches the path, making an empty file.
     */
    public static function stored(string $filename): ?TemporaryUploadedFile
    {
        if (! self::safeName($filename) || ! FileUploadConfiguration::storage()->exists(FileUploadConfiguration::path($filename))) {
            return null;
        }

        return TemporaryUploadedFile::createFromLivewire($filename);
    }

    /** a temporary file handed over but no longer wanted */
    public static function discard(string $filename): void
    {
        self::stored($filename)?->delete();
    }

    /** a Livewire temporary file's name (no folders): only this class stores one, but it is checked all the same */
    public static function safeName(string $filename): bool
    {
        return $filename !== '' && basename($filename) === $filename && ! str_contains($filename, '..');
    }

    public function render()
    {
        return view('livewire.list-email-drop', [
            'maxBytes' => (int) config('attachments.max_kb', 65536) * 1024,
        ]);
    }
}
