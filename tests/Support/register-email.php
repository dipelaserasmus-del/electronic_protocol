<?php

/**
 * R5zk: one request of a user registering an inbox e-mail without the mail server, as a process of its own
 * (InboxMoveLaterParallelTest). Arguments: user id, UID, time to start (microtime), the storage folder; DIE=1 in the
 * environment: killed while the first file is being recorded. Prints: ok <number> | already | error <message>.
 */
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[, $user, $uid, $start, $root] = $argv;
config(['filesystems.disks.local.root' => $root, 'cache.default' => 'array', 'mail.default' => 'array']);   // a cache of its own: only the database can stop it
$user = App\Models\User::findOrFail($user);
auth()->login($user);
$files = glob(__DIR__.'/../fixtures/emails/synthetic/*.eml');
$raw = file_get_contents($files[((int) $uid - 1) % count($files)]);
if (getenv('DIE')) {
    App\Models\Attachment::creating(fn () => posix_kill(getmypid(), SIGKILL));
}
$ticket = App\Services\Mail\InboxMoves::ticket('default/INBOX', '1001', (int) $uid, $raw, 'θέμα', $user);
usleep(max(0, (int) (((float) $start - microtime(true)) * 1e6)));
try {
    $result = app(App\Services\Mail\EmailRegistration::class)->register($user, $raw,
        ['fakelos' => 'Φ.1', 'thema' => 'Παράλληλη καταχώριση '.$uid, 'diekperaiosi' => []], [], null, ticket: $ticket);
    echo 'ok '.$result->protocol->protocolnum;
} catch (App\Services\Mail\EmailAlreadyRegistered) {
    echo 'already';
} catch (Throwable $e) {
    echo 'error '.get_class($e).' '.$e->getMessage();
}
