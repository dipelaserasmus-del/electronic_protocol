{{-- R6p: administrators see a failed daily backup (until «Το είδα» or a later good one), one written only to the app's
     folder, or one not made at all (App\Services\Backups\DailyBackups::alert()).
     R6q: then a failed full backup, or a check that found damage (App\Services\Backups\FullBackups::alert()). --}}
@if ($user->role?->role === \App\Support\Roles::ADMIN
    && ($backupAlert = \App\Services\Backups\DailyBackups::alert() ?? \App\Services\Backups\FullBackups::alert()))
    <div class="alert alert-{{ $backupAlert['type'] }} d-flex flex-wrap align-items-center gap-2 py-2" role="alert" id="daily-backup-alert">
        <i class="bi bi-database-exclamation" aria-hidden="true"></i>
        <div class="me-auto">{{ $backupAlert['message'] }}
            <a href="{{ url('/backups') }}" class="alert-link">Αντίγραφα ασφαλείας</a></div>
        @if ($backupAlert['id'])
            <form method="POST" action="{{ url((($backupAlert['kind'] ?? 'daily') === 'full' ? '/fullBackupSeen/' : '/dailyBackupSeen/').$backupAlert['id']) }}" class="m-0">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-dark rounded-pill">Το είδα</button>
            </form>
        @endif
    </div>
@endif
