<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AR01c: the removal's working plan (App\Services\Archive\YearRemover::purgeFiles): every file of the year to delete,
 * with the SHA-256 its copy in the year package has. Committed before the point of no return (AR01b), rebuilt from the
 * year's rows and the package when lost; not kept across restores (a restore waits while it is in use).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('detached_year_files')) {
            return;
        }
        Schema::create('detached_year_files', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->index();
            $table->unsignedBigInteger('attachment_id')->nullable();
            $table->string('path', 1024);
            $table->char('sha256', 64)->nullable();
            $table->boolean('in_package')->default(true);
            $table->boolean('done')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detached_year_files');
    }
};
