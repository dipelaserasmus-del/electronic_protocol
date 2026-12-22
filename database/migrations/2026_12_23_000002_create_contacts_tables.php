<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR02: the directory of contacts and their groups (App\Services\Contacts\Directory). New tables: the old version never reads them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contacts')) {
            Schema::create('contacts', function (Blueprint $table) {
                $table->id();
                $table->string('name', 191)->index();         // two persons may have the same name
                $table->string('kind', 16)->default('other'); // Contact::KINDS
                $table->string('code', 32)->nullable()->unique();   // a school unit's code
                $table->json('addresses');                    // lower case; e-mails go to the first
                $table->json('aliases');                      // other names and short ones, to find it by
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();   // the user of the application it is
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('contact_groups')) {
            Schema::create('contact_groups', function (Blueprint $table) {
                $table->id();
                $table->string('name', 191)->unique();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('contact_group_members')) {
            Schema::create('contact_group_members', function (Blueprint $table) {
                $table->foreignId('contact_group_id')->constrained('contact_groups')->cascadeOnDelete();
                $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
                $table->primary(['contact_group_id', 'contact_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_group_members');
        Schema::dropIfExists('contact_groups');
        Schema::dropIfExists('contacts');
    }
};
