<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR03: senders, with their designated name, addresses and other names (App\Services\Senders\SenderNames).
 * A new table: the old version never reads it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('known_senders')) {
            Schema::create('known_senders', function (Blueprint $table) {
                $table->id();
                $table->string('name', 191)->unique();   // the designated name
                $table->json('addresses');               // its e-mail addresses, lower case
                $table->json('aliases');                 // its other names, as its e-mails write them
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('known_senders');
    }
};
