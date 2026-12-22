<?php

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\ConfigController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\KeepvalueController;
use App\Http\Controllers\ProtocolFormController;
use App\Http\Controllers\PreferencesController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ProtocolController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;


// W01 (owner, 2026-12-01): the first page is the sign-in page (no extra click on «Είσοδος»); a signed-in user goes on
// to their landing page (the controller's «guest» middleware). /login shows the same page.
Route::get('/', [LoginController::class, 'showLoginForm']);
// W02 (owner, 2026-12-01): Πληροφορίες for every visitor, signed in or not (linked from the first page)
Route::get('/about', [ProtocolController::class, 'about']);

//Auth::routes();
// Authentication Routes...
Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('login', [LoginController::class, 'login']);
Route::post('logout', [LoginController::class, 'logout'])->name('logout');

// Registration Routes... (open only until the first administrator exists, see App\Support\Registration)
Route::get('register', [RegisterController::class, 'showRegistrationForm'])->name('register');
Route::post('register', [RegisterController::class, 'register'])->middleware('throttle:5,1,register');

// Password Reset Routes...
// Z02: each throttle has its own prefix: without one, Laravel counts every throttled route of a user (or an address) in
// one bucket, so e.g. typing in the search box used up the notepad's saves
// W03: the administrator's own logo and banner, for every visitor (the first page is the sign-in page)
Route::get('brand/{file}', \App\Http\Controllers\BrandImageController::class)
    ->where('file', '(logo-(48|96|144)|banner-(640|1200|2000)|background)\.webp');
Route::get('password/resetForm', [ForgotPasswordController::class, 'showLinkRequestForm']);
Route::post('password/email', [ForgotPasswordController::class, 'sendResetLinkEmail'])->middleware('throttle:5,1,reset-link');   // Z02
Route::get('password/reset', [ResetPasswordController::class, 'showResetForm'])->name('password.reset');
Route::post('password/reset', [ResetPasswordController::class, 'reset'])->name('password.update')->middleware('throttle:5,1,reset-password');   // Z02 (was a second «password.reset»)
// End Auth::routes();

// Everything below needs a logged-in user; each controller adds its role checks (HasMiddleware).
Route::middleware('auth')->group(function () {
    // S06: two-step sign-in (TwoFactorGate lets a user who owes the code reach only the first four)
    Route::get('two-factor', [\App\Http\Controllers\Auth\TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('two-factor', [\App\Http\Controllers\Auth\TwoFactorController::class, 'verify'])->name('two-factor.verify');
    Route::get('two-factor/setup', [\App\Http\Controllers\Auth\TwoFactorController::class, 'setup'])->name('two-factor.setup');
    Route::post('two-factor/setup', [\App\Http\Controllers\Auth\TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
    Route::get('account/two-factor', [\App\Http\Controllers\Auth\TwoFactorController::class, 'settings'])->name('two-factor.settings');
    Route::post('account/two-factor/disable', [\App\Http\Controllers\Auth\TwoFactorController::class, 'disable'])->name('two-factor.disable');

    // Z33 (C5): ids are at most 18 digits ([0-9]{1,18}, not whereNumber()): a longer number does not fit PHP's integer, and
    // a controller taking `int` answered it with a server error (TypeError) instead of «not found»
    Route::get('users', [UserController::class, 'index']);   // R6a: App\Livewire\UserAdmin (save/delete are its actions)
    Route::get('users/{user}', [UserController::class, 'index'])->where('user', '[0-9]{1,18}');

    Route::get('keep', [KeepvalueController::class, 'index']);   // R6b: App\Livewire\FolderAdmin (changes are its actions)
    Route::get('keep/{keepvalue}', [KeepvalueController::class, 'index'])->where('keepvalue', '[0-9]{1,18}');

    Route::get('/home', [ProtocolFormController::class, 'create']);   // R1b
    Route::get('/chkForUpdates', [ProtocolController::class, 'chkForUpdates']);
    Route::get('/home/list', [ProtocolFormController::class, 'list'])->middleware(['redirectAfterLogin']);   // R2
    Route::get('/home/list/{filter?}/{userId?}', [ProtocolFormController::class, 'list']);
    Route::get('/home/{protocol}/{copyAsNew?}', [ProtocolFormController::class, 'show'])   // R1b
        // AR01c: a protocol of a year detached to ΑΡΙΑΔΝΗ: the page that says so; any other missing id the usual 404
        ->missing(function (\Illuminate\Http\Request $request) {
            $id = $request->route('protocol');
            $row = ctype_digit((string) $id) ? \Illuminate\Support\Facades\DB::table('protocols')->where('id', (int) $id)->first(['protocolnum', 'etos']) : null;
            abort_unless($row !== null && \App\Services\Archive\DetachedYears::isHidden((int) $row->etos), 404);

            return ProtocolFormController::detached((int) $row->etos, (int) $row->protocolnum);
        });
    Route::get('/protocol/{num}/{year?}', [ProtocolFormController::class, 'link']);   // R3h: direct link
    // X03: the protocol's history under «Τελευταία αλλαγή» (Διαχειριστής, Υπεύθυνος Πρωτοκόλλου: the controller checks)
    Route::get('/protocol-history/{protocol}', \App\Http\Controllers\ProtocolHistoryController::class)
        ->where('protocol', '[0-9]{1,18}')->middleware('throttle:60,1,protocol-history');
    Route::get('/goto/{etos}/{protocolnum}/{step?}', [ProtocolController::class, 'gotonum']);
    Route::get('/download/{attachment}', [ProtocolController::class, 'download']);
    Route::get('/preview/{attachment}', [ProtocolController::class, 'preview'])->where('attachment', '[0-9]{1,18}');   // R4c
    Route::post('/attachments/{attachment}/stamp-place', [\App\Http\Controllers\StampPlaceController::class, 'update'])
        ->where('attachment', '[0-9]{1,18}')->middleware('throttle:60,1,stamp-place');   // R4n: the stamp's place on one file
    Route::get('/trash', [ProtocolFormController::class, 'trash']);   // R4b, R4h (writers, assigners: their own)
    Route::get('/trash/{attachment}/download', [ProtocolFormController::class, 'trashDownload'])->where('attachment', '[0-9]{1,18}');

    Route::view('/checks', 'checks');   // A01: App\Livewire\IntegrityChecks (its mount checks the role)
    // R6n (owner, 2026-12-02): these pages are sections of Ρυθμίσεις now (App\Support\SettingsCatalog::PAGES); old links
    // and bookmarks land there (/settings itself is for administrators: ConfigController)
    Route::redirect('/branding', '/settings?section=branding');   // W03: App\Livewire\BrandingPage
    Route::redirect('/folder-suggestions', '/settings?section=suggestions');   // FS02: App\Livewire\FolderSuggestions
    Route::redirect('/stamp', '/settings?section=stamp');   // R4e: App\Livewire\StampDesigner
    Route::view('/history', 'history');   // X02: App\Livewire\AuditHistory (administrators: its boot checks the role)
    // Z33 (C37): its «Εξαγωγή CSV», streamed (administrators: the controller checks the role)
    Route::get('/history/export', \App\Http\Controllers\AuditExportController::class)->middleware('throttle:10,1,history-export');
    Route::get('/find', [ProtocolFormController::class, 'search']);   // R3a (old /getFindData removed)
    Route::get('/search', [SearchController::class, 'results']);   // R3c: results of the top-bar box
    Route::get('/search/suggest', [SearchController::class, 'suggest'])->middleware('throttle:120,1,suggest');
    // AR05: the box of what ΑΡΙΑΔΝΗ finds in the old years, asked by the results page (App\Support\Ariadne)
    Route::get('/search/ariadne', \App\Http\Controllers\AriadneCountController::class)->middleware('throttle:60,1,ariadne-count')->name('search.ariadne');
    Route::post('/preferences', [PreferencesController::class, 'update'])->middleware('throttle:60,1,preferences');   // R3d
    Route::get('/notes', [\App\Http\Controllers\NotesController::class, 'show']);   // N05: the user's notepad
    Route::post('/notes', [\App\Http\Controllers\NotesController::class, 'update'])->middleware('throttle:120,1,notes');

    // R7: printing (App\Http\Controllers\PrintController, App\Livewire\PrintPage); the e-mail receipt is the protocol
    // form's action (ProtocolWriter::emailReceipt), the old POST receiptToEmail is gone
    Route::get('/print', [PrintController::class, 'page']);
    Route::match(['get', 'post'], '/printed', [PrintController::class, 'book']);
    Route::get('/printAttachments', [PrintController::class, 'attachmentsPage']);
    Route::match(['get', 'post'], '/printedAttachments', [PrintController::class, 'attachments']);
    Route::get('/receipt/{protocol}', [PrintController::class, 'receipt']);

    // R5c: the inbox (App\Livewire\EmailInbox); registering and "read" are actions of the page
    Route::get('/inbox', [InboxController::class, 'show']);
    Route::get('/inbox/count', [InboxController::class, 'count'])->middleware('throttle:30,1,inbox-count');   // R5f: the badge
    Route::get('/viewEmails', [InboxController::class, 'old']);
    Route::get('/viewEmailAttachment/{uid}/{key}', [InboxController::class, 'attachment']);
    Route::get('/previewEmailAttachment/{uid}/{key}', [InboxController::class, 'preview']);   // R4c
    Route::get('/viewEmailHtml/{uid}', [InboxController::class, 'html']);

    // R6c: Livewire pages; saving, creating and deleting are their actions (no more GET links that change things)
    Route::get('/settings', [ConfigController::class, 'index']);
    Route::get('/backups', [ConfigController::class, 'backups']);
    Route::view('/old-years', 'old-years');   // AR01a: App\Livewire\OldYearsPage (administrators: its boot checks the role)
    Route::view('/contacts', 'contacts');   // FR02: App\Livewire\ContactsPage (administrators, 404 while the setting is off: its boot)
    Route::view('/forwards', 'forwards');   // FR04: App\Livewire\ForwardsPage (administrators and Υπεύθυνος Πρωτοκόλλου, 404 while forwarding is off: its boot)
    Route::get('/logs', [ConfigController::class, 'logs']);   // R6e: log viewer (administrators)
    Route::get('/downloadFullBackup/{id}', [ConfigController::class, 'downloadFullBackup'])->where('id', '[0-9]{1,18}');   // R6q
    Route::post('/fullBackupSeen/{id}', [ConfigController::class, 'fullBackupSeen'])->where('id', '[0-9]{1,18}');   // R6q
    Route::get('/downloadYearArchive/{id}', [ConfigController::class, 'downloadYearArchive'])->where('id', '[0-9]{1,18}');   // R6r
    Route::post('/yearArchiveSeen/{id}', [ConfigController::class, 'yearArchiveSeen'])->where('id', '[0-9]{1,18}');   // R6r
    Route::post('/fullRestoreSeen/{id}', [ConfigController::class, 'fullRestoreSeen'])->where('id', '[0-9]{1,18}');   // R6s
    Route::post('/restoreTestSeen/{id}', [ConfigController::class, 'restoreTestSeen'])->where('id', '[0-9]{1,18}');   // R6v
    Route::post('/fullExportSeen/{id}', [ConfigController::class, 'fullExportSeen'])->where('id', '[0-9]{1,18}');   // P06
    Route::post('/fileProblemsSeen/{id}', [ConfigController::class, 'fileProblemsSeen'])->where('id', '[0-9]{1,18}');   // A15
    Route::post('/detachedYearSeen/{id}', [ConfigController::class, 'detachedYearSeen'])->where('id', '[0-9]{1,18}');   // AR01b
    Route::get('/downloadDailyBackup/{id}', [ConfigController::class, 'downloadDailyBackup'])->where('id', '[0-9]{1,18}');   // R6p
    Route::post('/dailyBackupSeen/{id}', [ConfigController::class, 'dailyBackupSeen'])->where('id', '[0-9]{1,18}');   // R6p
    Route::get('/arxeio', [ConfigController::class, 'arxeio']);
    Route::get('/expired/{deleted?}', [ConfigController::class, 'expired']);
});

// N04: the shared components in one page (browser tests, trying them out). Never in production.
if (app()->environment(['local', 'development', 'testing'])) {
    Route::view('/dev/ui', 'dev.ui')->middleware('auth');
}
