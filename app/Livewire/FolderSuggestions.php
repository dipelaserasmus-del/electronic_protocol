<?php

namespace App\Livewire;

use App\Models\User;
use App\Policies\ProtocolPolicy;
use App\Services\Folders\Suggestions\FolderSuggester;
use App\Support\DateInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * FS02: Φάκελοι → Προτεινόμενος φάκελος (/folder-suggestions, administrators): whether suggestions are on (the
 * settings are in Ρυθμίσεις), what the last learning run did, and «Εκμάθηση τώρα» for the last 360 days, every year, or
 * a range. Learning runs in the request itself (owner, 2026-11-30: it takes well under a second for months of protocols).
 */
class FolderSuggestions extends Component
{
    /** FS03: the acceptance of the last days, on the page */
    public const RECENT_DAYS = 30;

    /** 'days' (the last 360 days), 'all', 'range' */
    public string $period = 'days';

    public string $from = '';

    public string $to = '';

    /** The result line after «Εκμάθηση τώρα» */
    public ?string $done = null;

    public static function allowed(?User $user): bool
    {
        return $user !== null && ProtocolPolicy::role($user) === ProtocolPolicy::ADMIN;
    }

    public function boot(): void
    {
        abort_unless(self::allowed(Auth::user()), 403);
    }

    public function learn(): void
    {
        $this->done = null;
        $this->resetErrorBag();   // Livewire keeps the last request's errors: a corrected range must not stay refused
        [$from, $to] = match ($this->period) {
            'all' => [null, null],
            'range' => [$this->date('from'), $this->date('to')],
            default => [CarbonImmutable::today()->subDays(FolderSuggester::DEFAULT_DAYS)->format('Y-m-d'), null],
        };
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        if ($from !== null && $to !== null && $from > $to) {
            $this->addError('to', 'Η ημ/νία «έως» είναι πριν από την «από».');

            return;
        }
        $info = FolderSuggester::learn($from, $to, Auth::user());
        $this->done = $info['protocols'] === 0
            ? 'Δεν βρέθηκε κανένα πρωτόκολλο με φάκελο σε αυτό το διάστημα: η εφαρμογή δεν έχει τίποτα να προτείνει.'
            : sprintf('Η εκμάθηση ολοκληρώθηκε σε %s δευτ.: %s πρωτόκολλα, %s φάκελοι.', number_format($info['seconds'], 2, ',', '.'),
                number_format($info['protocols'], 0, ',', '.'), number_format($info['folders'], 0, ',', '.'));
    }

    /** A typed date of the range as Y-m-d, or an error at its field (empty: no limit on that side) */
    private function date(string $field): ?string
    {
        $typed = trim($this->{$field});
        if ($typed === '') {
            return null;
        }
        $value = DateInput::expand($typed);
        if (! $value) {
            $this->addError($field, 'Μη έγκυρη ημερομηνία.');

            return null;
        }
        $this->{$field} = $value;

        return CarbonImmutable::createFromFormat('!'.DateInput::FORMAT, $value)->format('Y-m-d');
    }

    public function render()
    {
        return view('livewire.folder-suggestions', [
            'mode' => FolderSuggester::mode(),
            'minConfidence' => FolderSuggester::minConfidence(),
            'onSave' => FolderSuggester::learnsOnSave(),
            'learned' => FolderSuggester::learned(),
            // FS03: how often the suggestion was taken
            'recent' => \App\Services\Folders\Suggestions\FolderSuggestion::acceptance(self::RECENT_DAYS),
            'ever' => \App\Services\Folders\Suggestions\FolderSuggestion::acceptance(),
        ]);
    }
}
