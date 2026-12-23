<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** FR08: users of the application who got the protocol (Διεκπεραίωση, Ενημέρωση) in the same step: their e-mail has its link */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('forward_recipients', 'linked')) {
            Schema::table('forward_recipients', fn (Blueprint $table) => $table->boolean('linked')->default(false)->after('address'));
        }
    }

    public function down(): void
    {
        Schema::table('forward_recipients', fn (Blueprint $table) => $table->dropColumn('linked'));
    }
};
