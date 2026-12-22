{{-- R6p: administrators see a failed daily backup (until «Το είδα» or a later good one), one written only to the app's
     folder, or one not made at all (App\Services\Backups\DailyBackups::alert()).
     R6q: then a failed full backup, or a check that found damage (App\Services\Backups\FullBackups::alert()).
     R6r: then a failed year archive, or a scheduled full backup not made (ScheduledFullBackups::alert()).
     R6s: first of all a restore waiting, done or failed (FullRestores::alert()).
     R6v: then a failed test restore (RestoreTests::alert()).
     P06: last, a failed export to folders (App\Services\Backups\FullExports::alert()).
     AR01b: after the scheduled backups', a year's removal that stopped, or a year hidden by a record that does not
     verify (App\Services\Archive\YearDetach::alert()), with a link to «Παλαιά έτη (ΑΡΙΑΔΝΗ)».
     P21: after all of them, a drive low on free space, the server's report gone old, or a forecast under 30 days
     (App\Services\Disks\HostDisks::alert(); no «Το είδα»: it goes when the space is there).
     Z57: last, backups not found on the disk, or a backup folder not available (App\Services\Backups\BackupPresence::alert();
     no «Το είδα»: it goes when the disk is back or the rows are deleted on the page).
     A15: and attachments' files missing or changed on the disk (App\Services\Attachments\FileChecks::alert()), with a link to «Έλεγχοι». --}}
@if ($user->role?->role === \App\Support\Roles::ADMIN
    && ($backupAlert = \App\Services\Backups\FullRestores::alert() ?? \App\Services\Backups\DailyBackups::alert() ?? \App\Services\Backups\FullBackups::alert()
        ?? \App\Services\Backups\ScheduledFullBackups::alert() ?? \App\Services\Archive\YearDetach::alert() ?? \App\Services\Backups\RestoreTests::alert()
        ?? \App\Services\Backups\FullExports::alert() ?? \App\Services\Disks\HostDisks::alert() ?? \App\Services\Backups\BackupPresence::alert()
        ?? \App\Services\Attachments\FileChecks::alert()))
    <div class="alert alert-{{ $backupAlert['type'] }} d-flex flex-wrap align-items-center gap-2 py-2" role="alert" id="daily-backup-alert">
        <i class="bi {{ ($backupAlert['kind'] ?? '') === 'disk' ? 'bi-device-hdd' : 'bi-database-exclamation' }}" aria-hidden="true"></i>
        <div class="me-auto">{{ $backupAlert['message'] }}
            @if (($backupAlert['kind'] ?? '') === 'detached')
                <a href="{{ url('/old-years') }}" class="alert-link">Παλαιά έτη (ΑΡΙΑΔΝΗ)</a>
            @elseif (($backupAlert['kind'] ?? '') === 'files')
                <a href="{{ url('/checks') }}#check-files" class="alert-link">Έλεγχοι</a>
            @else
                <a href="{{ url('/backups') }}" class="alert-link">Αντίγραφα ασφαλείας</a>
            @endif</div>
        @if ($backupAlert['id'])
            <form method="POST" action="{{ url((['full' => '/fullBackupSeen/', 'year' => '/yearArchiveSeen/', 'restore' => '/fullRestoreSeen/', 'test' => '/restoreTestSeen/', 'detached' => '/detachedYearSeen/', 'export' => '/fullExportSeen/', 'files' => '/fileProblemsSeen/'][$backupAlert['kind'] ?? 'daily'] ?? '/dailyBackupSeen/').$backupAlert['id']) }}" class="m-0">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-dark rounded-pill">Το είδα</button>
            </form>
        @endif
    </div>
@endif
