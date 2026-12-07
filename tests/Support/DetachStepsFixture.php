<?php

namespace Tests\Support;

use App\Models\DetachedYear;
use App\Models\FullBackup;
use App\Models\User;
use App\Models\YearPackage;
use App\Services\Archive\YearDetach;
use App\Services\Archive\YearPackages;
use App\Services\Backups\FullBackups;
use Carbon\CarbonImmutable;

/**
 * AR01b: the invented years of DetachedYearsFixture (2019 old, 2025 open) made ready for the two steps: a real year
 * package of 2019 written and checked by the application in a temporary archive folder, and a full backup made and
 * checked just now.
 */
trait DetachStepsFixture
{
    use DetachedYearsFixture;

    protected array $y;

    protected User $boss;

    protected function setUpDetach(): void
    {
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $this->setting('yearInUse', 2026);
        $this->setting('ariadneUrl', 'https://ariadne.example.test');
        $this->useArchive();
        $this->y = $this->twoYears();
        $this->boss = $this->y['admin'];
        YearDetach::$budget = YearDetach::BUDGET_SECONDS;
    }

    protected function tearDownDetach(): void
    {
        YearDetach::$budget = YearDetach::BUDGET_SECONDS;
        \App\Services\Archive\YearRemover::$afterFile = null;
        \App\Services\Archive\YearRemover::$afterUnlink = null;
        \App\Services\Archive\YearRemover::$afterChunk = null;
        \App\Services\Archive\YearRemover::$duringChunk = null;
        $this->dropArchive();
    }

    protected function writePackage(int $year = 2019): YearPackage
    {
        $this->assertNull(app(YearPackages::class)->request($year, $this->boss->id));
        app(YearPackages::class)->work();
        $p = YearPackage::where('year', $year)->orderByDesc('id')->first();
        $this->assertSame(YearPackage::OK, $p->status, (string) $p->error);
        $this->travel(1)->seconds();

        return $p;
    }

    protected function checkedBackup(): FullBackup
    {
        $b = app(FullBackups::class)->makeNow();
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
        $this->assertTrue(app(FullBackups::class)->requestVerify($b));
        app(FullBackups::class)->work();
        $b->refresh();
        $this->assertSame(FullBackup::OK, $b->verify_status, (string) $b->verify_error);
        $this->travel(1)->seconds();

        return $b;
    }

    /** A checked package and a checked backup of now: every gate of the lock passes */
    protected function ready(int $year = 2019): void
    {
        $this->writePackage($year);
        $this->checkedBackup();
    }

    protected function detacher(): YearDetach
    {
        return app(YearDetach::class);
    }

    protected function requestLock(int $year = 2019, array $override = []): ?string
    {
        $a = $override + ['user' => $this->boss, 'password' => 'password', 'typed' => (string) $year, 'ariadne' => true, 'copy' => true];

        return $this->detacher()->requestLock($year, $a['user'], $a['password'], $a['typed'], $a['ariadne'], $a['copy']);
    }

    /** Step 1 done: asked, checked by the scheduler, locked */
    protected function locked(int $year = 2019): DetachedYear
    {
        $this->ready($year);
        $this->assertNull($this->requestLock($year));
        $this->detacher()->work();
        $row = DetachedYear::where('year', $year)->first();
        $this->assertSame(DetachedYear::LOCKED, $row->state, (string) $row->error);

        return $row;
    }

    protected function requestRemove(int $year = 2019, array $override = []): ?string
    {
        $a = $override + ['user' => $this->boss, 'password' => 'password', 'typed' => (string) $year, 'understood' => true];

        return $this->detacher()->requestRemove($year, $a['user'], $a['password'], $a['typed'], $a['understood']);
    }

    protected function row(int $year = 2019): ?DetachedYear
    {
        return DetachedYear::where('year', $year)->first();
    }

    /** @return list<string> the subjects of the e-mails sent */
    protected function subjects(): array
    {
        return $this->sentMails('intra-mail')->map(fn ($m) => $m->getOriginalMessage()->getSubject())->values()->all();
    }
}
