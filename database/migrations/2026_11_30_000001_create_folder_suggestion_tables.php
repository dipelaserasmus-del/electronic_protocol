<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FS02: the learned folder suggestion (App\Services\Folders\Suggestions\FolderSuggester). Replaced as a whole on every
 * learning run. Binary strings (no collation): a word is looked up exactly as Features wrote it (already folded), and
 * every text column of the database keeps utf8mb4_general_ci (Utf8mb4ConversionTest). Up to 191 characters of UTF-8.
 * A table already there is left alone (a database adopted with migrate:adopt-legacy may have it).
 */
return new class extends Migration
{
    public function up(): void
    {
        // word × folder → in how many protocols the word came with the folder
        if (! Schema::hasTable('folder_suggest_words')) {
            Schema::create('folder_suggest_words', function (Blueprint $table) {
                $table->binary('feature', 764);
                $table->binary('folder', 256);
                $table->unsignedInteger('n');
                $table->primary(['feature', 'folder']);
            });
        }
        // folder → protocols learned and words counted
        if (! Schema::hasTable('folder_suggest_folders')) {
            Schema::create('folder_suggest_folders', function (Blueprint $table) {
                $table->binary('folder', 256)->primary();
                $table->unsignedInteger('docs');
                $table->unsignedInteger('words');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('folder_suggest_words');
        Schema::dropIfExists('folder_suggest_folders');
    }
};
