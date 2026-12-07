<?php

namespace Database\Seeders;

use App\Models\Attachment;
use App\Models\Config;
use App\Models\DetachedYear;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Archive\DetachedYears;
use App\Services\Archive\YearDetach;
use App\Services\Archive\YearPackages;
use App\Services\Backups\FullBackups;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * AR01b, development and browser tests only: an invented old year (2015) ready to be detached — a dozen protocols with
 * files, a protocol of the year in use that refers to 1/2015, the year's package written and checked in the archive
 * folder, and a full backup made and checked now (the lock needs one of the last 24 hours). Run it right before
 * e2e/tests/old-years-detach.spec.js:
 *
 *     php artisan db:seed --force --class=OldYearSeeder
 *
 * Never in production. Idempotent: the protocols once; the package and the backup again only when the lock would not
 * accept the ones there are.
 */
class OldYearSeeder extends Seeder
{
    public const YEAR = 2015;

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('OldYearSeeder must not run in production.');
        }
        $year = self::YEAR;
        DetachedYears::forget();
        if (DetachedYears::state($year) !== DetachedYear::OPEN) {
            $this->command?->warn("Το $year δεν είναι ανοιχτό (".DetachedYears::state($year).'): «Επαναφορά» πρώτα.');

            return;
        }
        if (! DB::table('protocols')->where('etos', $year)->exists()) {
            $this->protocols($year);
        }
        $detach = app(YearDetach::class);
        $admin = User::whereUsername('admin')->first();
        if ($detach->packageProblem($year)[0] !== null) {
            $problem = app(YearPackages::class)->request($year, $admin?->id);
            if ($problem !== null) {
                throw new \RuntimeException($problem);
            }
            app(YearPackages::class)->work();
        }
        if ($detach->backupProblem($year)[0] !== null) {
            $backups = app(FullBackups::class);
            $b = $backups->makeNow($admin?->id);
            if ($b === null || $b->status !== FullBackup::OK) {
                throw new \RuntimeException('Το πλήρες αντίγραφο δεν έγινε: '.($b?->error ?? 'γίνεται ήδη ένα'));
            }
            $backups->requestVerify($b);
            $backups->work();
        }
        foreach ($detach->lockProblems($year) as $gate) {
            $this->command?->line(($gate['problem'] === null ? '✓ ' : '✗ ').$gate['label'].($gate['problem'] ? ': '.$gate['problem'] : ''));
        }
    }

    private function protocols(int $year): void
    {
        fake()->seed($year);
        $users = User::all();
        $folder = DB::table('keepvalues')->orderBy('fakelos')->value('fakelos') ?? '';
        for ($n = 1; $n <= 12; $n++) {
            $date = sprintf('%d%02d%02d', $year, min(12, $n), 10);
            $p = Protocol::factory()->number($n, $year)->onDate($date)->incoming()
                ->state(['user_id' => $users->random()->id, 'fakelos' => $folder, 'thema' => "Φάρος Ανεμόμυλου, αρχειακό θέμα $n"])->create();
            if ($n % 3 === 1) {
                $name = "Παλαιό_έγγραφο_$n.pdf";
                $path = "arxeio/$folder/$year-$n-$name";
                Storage::put($path, "%PDF-1.4\n% synthetic attachment of $n/$year\n");
                Attachment::create(['protocol_id' => $p->id, 'name' => $name, 'mimeType' => 'application/pdf', 'savedPath' => $path]);
            }
        }
        // a protocol of the year in use refers to 1/2015 (Σχετικοί αριθμοί)
        $inUse = (int) Config::getConfigValueOf('yearInUse') ?: (int) date('Y');
        DB::table('protocols')->where('etos', $inUse)->orderByDesc('protocolnum')->limit(1)->update(['sxetiko' => "1/$year"]);
    }
}
