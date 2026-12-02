<?php

namespace App\Livewire;

use App\Services\Branding\BrandImages;
use App\Support\Branding;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * W03 (owner, 2026-12-01): «Λογότυπο και banner» (administrators; R6n: a section of Ρυθμίσεις, /branding redirects there). What pictures are needed
 * (type, shape, size), the ones in use, and an upload for each: checked when chosen (with a preview), made into the
 * small WebP files on «Αποθήκευση» (BrandImages); «Επαναφορά» brings back the pictures that came with the application.
 */
class BrandingPage extends Component
{
    use WithFileUploads;

    public $logoUpload = null;

    public $bannerUpload = null;

    public static function allowed(?\App\Models\User $user): bool
    {
        return $user !== null && $user->role?->role === \App\Support\Navigation::ADMIN;
    }

    public function boot(): void
    {
        abort_unless(self::allowed(Auth::user()), 403);
    }

    public function updatedLogoUpload(): void
    {
        $this->check('logo');
    }

    public function updatedBannerUpload(): void
    {
        $this->check('banner');
    }

    public function save(string $kind): void
    {
        $field = $this->field($kind);
        if (! $this->$field || ! $this->check($kind)) {
            return;
        }
        BrandImages::store($this->$field->getRealPath(), $kind);
        $this->$field = null;
        $this->dispatch('toast', message: $kind === 'logo' ? 'Το λογότυπο αποθηκεύτηκε. Φαίνεται σε κάθε σελίδα που ανοίγει από τώρα.'
            : 'Το banner αποθηκεύτηκε. Φαίνεται στην πρώτη σελίδα.', type: 'success');
    }

    public function cancel(string $kind): void
    {
        $field = $this->field($kind);
        $this->$field = null;
        $this->resetErrorBag($field);
    }

    public function restore(string $kind): void
    {
        $this->cancel($kind);
        BrandImages::reset($kind);
        $this->dispatch('toast', message: 'Επαναφέρθηκε η αρχική εικόνα της εφαρμογής.', type: 'success');
    }

    private function field(string $kind): string
    {
        abort_unless(in_array($kind, ['logo', 'banner'], true), 404);

        return $kind.'Upload';
    }

    /** the chosen file can be used; otherwise it is dropped and the field says why */
    private function check(string $kind): bool
    {
        $field = $this->field($kind);
        $this->resetErrorBag($field);
        $this->validate([$field => 'required|file|max:'.BrandImages::MAX_KB], [
            $field.'.max' => 'Το αρχείο είναι μεγαλύτερο από 5 MB.',
            $field.'.*' => 'Επιλέξτε ένα αρχείο PNG, JPG ή WEBP.',
        ]);
        $problem = BrandImages::problem($this->$field->getRealPath(), $kind);
        if ($problem !== null) {
            $this->$field = null;
            $this->addError($field, $problem);

            return false;
        }

        return true;
    }

    public function render()
    {
        // the chosen picture as it will be, small (Livewire's own preview links are off for uploads: config/livewire.php)
        $preview = fn (string $kind) => $this->{$kind.'Upload'} && ! $this->getErrorBag()->has($kind.'Upload')
            ? BrandImages::preview($this->{$kind.'Upload'}->getRealPath(), $kind) : null;

        return view('livewire.branding-page', [
            'ownLogo' => Branding::own('logo') !== null,
            'ownBanner' => Branding::own('banner') !== null,
            'logoPreview' => $preview('logo'),
            'bannerPreview' => $preview('banner'),
            'showLogo' => Branding::showLogo(),
        ]);
    }
}
