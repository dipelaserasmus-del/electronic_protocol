<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** FR08 (review): what came with the e-mail a protocol was registered from; only that can be forwarded, never a file somebody added */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('attachments', 'from_email')) {
            Schema::table('attachments', fn (Blueprint $table) => $table->boolean('from_email')->default(false));
        }
    }

    public function down(): void
    {
        Schema::table('attachments', fn (Blueprint $table) => $table->dropColumn('from_email'));
    }
};
