<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R7c (owner, 2026-12-05): config/imap.php no longer has the accounts 'gmail' and 'sch', whose server and password the
 * old version had written into that file; the only account is the one of .env (IMAP_…), 'default'. «Λογαριασμός
 * εισερχομένων» naming one of them now names 'default' (else the inbox would vanish after the move), and the old name
 * is kept in legacyImapAccount so that the way back (legacy:export) writes it again: the old code, with its own
 * config/imap.php, then opens the same account as before. Before the move the owner copies that account's server and
 * password into .env (DEPLOYMENT.md).
 */
return new class extends Migration
{
    public const OLD_ACCOUNTS = ['gmail', 'sch'];

    public const KEPT = 'legacyImapAccount';

    public function up(): void
    {
        $account = DB::table('configs')->where('key', 'defaultImapEmail')->value('value');
        if (! in_array($account, self::OLD_ACCOUNTS, true)) {
            return;   // '', 'default' or 'test': nothing to do (also when run again)
        }
        $now = now()->format('Y-m-d H:i:s');
        DB::table('configs')->updateOrInsert(['key' => self::KEPT], ['value' => $account, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('configs')->where('key', 'defaultImapEmail')->update(['value' => 'default', 'updated_at' => $now]);
    }

    public function down(): void
    {
        $old = DB::table('configs')->where('key', self::KEPT)->value('value');
        if (in_array($old, self::OLD_ACCOUNTS, true) && DB::table('configs')->where('key', 'defaultImapEmail')->value('value') === 'default') {
            DB::table('configs')->where('key', 'defaultImapEmail')->update(['value' => $old]);
        }
        DB::table('configs')->where('key', self::KEPT)->delete();
    }
};
