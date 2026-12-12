<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R5zk (owner, 2026-12-12): an e-mail registered (or marked read) without waiting for the mail server: one row per
 * e-mail, written with its protocol, moved later by the scheduler (App\Services\Mail\InboxMoves, InboxMover). The unique
 * key is what keeps two users from registering the same e-mail. No foreign key: the row outlives a deleted protocol
 * until the e-mail is given back to the inbox. A new table: the old version never reads it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inbox_moves')) {
            return;   // back from the old version (legacy:export keeps the table)
        }
        Schema::create('inbox_moves', function (Blueprint $table) {
            $table->id();
            $table->string('message_key', 100)->unique();         // sha1(mailbox):UIDVALIDITY:UID (InboxClaims::key)
            $table->string('account', 64);                         // the mailbox it was registered from, not the one set now
            $table->string('folder', 500);
            $table->string('uid_validity', 20);
            $table->unsignedBigInteger('uid');
            $table->string('action', 16);                          // registered | read
            $table->unsignedBigInteger('protocol_id')->nullable()->index();
            $table->string('label', 32)->nullable();               // number/year, when the protocol is gone
            $table->unsignedInteger('user_id')->nullable();
            $table->string('user_name', 255)->nullable();
            $table->string('subject', 255)->nullable();
            $table->char('sha256', 64)->nullable()->index();       // of the raw e-mail: the same one under another UID
            $table->text('message_id')->nullable();
            $table->string('status', 16)->index();                 // saving | pending | check | moved | gone | closed
            $table->unsignedInteger('attempts')->default(0);       // the server stopped answering on this e-mail
            $table->unsignedInteger('refusals')->default(0);       // the server answered «no» for it
            $table->dateTime('sent_at')->nullable();               // a move was asked of the server (its answer may be lost)
            $table->dateTime('next_try_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_moves');
    }
};
