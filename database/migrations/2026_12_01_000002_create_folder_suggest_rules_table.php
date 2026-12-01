<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FS04: the administrator's rules for the suggested folder (if this, then that), tried in `position` order before
 * learning; the first that matches suggests its folder. `conditions` is a JSON list of {field, op, value}
 * (App\Services\Folders\Suggestions\FolderRule). A table already there is left alone (migrate:adopt-legacy).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('folder_suggest_rules')) {
            Schema::create('folder_suggest_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('position')->default(0);
                $table->string('name', 100);
                $table->string('folder', 191);
                $table->string('match', 3)->default('all');   // all / any of the conditions
                $table->json('conditions');
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->index('position');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('folder_suggest_rules');
    }
};
