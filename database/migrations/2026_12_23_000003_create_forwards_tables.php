<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR04: the outbox of forwarded e-mails (App\Services\Forwarding\Outbox). A forward, the messages it is sent in (batches) and whom
 * it goes to. New tables: the old version never reads them. The rows stay as the record of what was sent to whom.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('forwards')) {
            Schema::create('forwards', function (Blueprint $table) {
                $table->id();
                $table->uuid('token')->unique();              // names its copy of the e-mail (storage/app/forwards) and its Message-ID
                $table->string('open_key', 64)->nullable()->unique();   // the same e-mail to the same people, while it waits: once
                $table->string('source_key', 64)->index();    // which e-mail it is: forwarded before?
                $table->unsignedInteger('protocol_id')->nullable()->index();   // no key: the record outlives the protocol
                $table->string('label', 40)->nullable();      // number/year, as it was
                $table->string('subject', 500);
                $table->string('original_from', 500)->nullable();
                $table->text('note')->nullable();             // what the user wrote above the e-mail
                $table->json('groups');                       // the names of the groups chosen
                $table->unsignedInteger('total');
                $table->unsignedInteger('bytes');
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('user_name')->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
                $table->timestamp('send_after')->nullable();  // «Αναίρεση» until then
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('finished_at')->nullable(); // nothing of it waits
                $table->timestamp('seen_at')->nullable();     // «Εντάξει»: what was not sent, seen by a person
                $table->string('copy', 12)->default('none');  // the sent folder's copy: none, pending, done, failed
                $table->unsignedTinyInteger('copy_tries')->default(0);
                $table->timestamp('copy_next_at')->nullable();
                $table->string('copy_error', 500)->nullable();
            });
        }
        if (! Schema::hasTable('forward_batches')) {
            Schema::create('forward_batches', function (Blueprint $table) {
                $table->id();
                $table->foreignId('forward_id')->constrained('forwards')->cascadeOnDelete();
                $table->uuid('token')->unique();              // its permit's, kept outside the database
                $table->string('status', 12)->index();        // ForwardBatch::*
                $table->timestamp('next_try_at')->nullable();
                $table->timestamp('tried_at')->nullable()->index();   // for the limits: when, and to how many
                $table->unsignedInteger('tried')->default(0);
                $table->unsignedInteger('tried_other')->default(0);   // of them at other providers
                $table->string('error', 500)->nullable();
                $table->timestamp('finished_at')->nullable();
            });
        }
        if (! Schema::hasTable('forward_recipients')) {
            Schema::create('forward_recipients', function (Blueprint $table) {
                $table->id();
                $table->foreignId('forward_id')->constrained('forwards')->cascadeOnDelete();
                $table->foreignId('forward_batch_id')->nullable()->constrained('forward_batches')->nullOnDelete();
                $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
                $table->string('name', 191)->nullable();
                $table->string('address', 254)->index();
                $table->string('status', 12);                 // ForwardRecipient::*
                $table->unsignedTinyInteger('tries')->default(0);
                $table->string('error', 500)->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->unique(['forward_id', 'address']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('forward_recipients');
        Schema::dropIfExists('forward_batches');
        Schema::dropIfExists('forwards');
    }
};
