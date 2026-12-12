<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R5zl (owner, 2026-12-12): receipts that could not be sent because the outgoing mail server did not answer: one row per
 * protocol and address, sent later by the scheduler (App\Services\Mail\ReceiptRetries). No foreign key: the row outlives
 * its protocol, to say that nothing was sent. A new table: the old version never reads it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('receipt_retries')) {
            return;   // back from the old version (legacy:export keeps the table)
        }
        Schema::create('receipt_retries', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();                       // kept in the cache once sent: a restored database does not send it again
            $table->string('open_key', 100)->nullable()->unique(); // protocol:sha1(address) while it waits: one at a time
            $table->unsignedBigInteger('protocol_id')->index();
            $table->string('label', 32)->nullable();               // number/year, when the protocol is gone
            $table->string('to_address', 320);
            $table->string('email_date', 64)->nullable();          // a registered e-mail's: its receipt has its own heading
            $table->unsignedInteger('user_id')->nullable();
            $table->string('user_name', 255)->nullable();
            $table->string('status', 16)->index();                 // pending | sending | sent | check | failed | closed
            $table->unsignedInteger('attempts')->default(0);       // refused for now, for this address
            $table->dateTime('next_try_at')->nullable();
            $table->dateTime('expires_at');
            $table->string('error', 500)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_retries');
    }
};
