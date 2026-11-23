<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('folders', function (Blueprint $table) {
            $table->string('intake_status', 20)->default('pending')->after('place');
            $table->timestamp('intake_approved_at')->nullable()->after('intake_status');
            $table->foreignId('intake_approved_by')->nullable()->after('intake_approved_at')->constrained('users')->nullOnDelete();
            $table->index('intake_status');
        });

        // Existing archive folders were already ingested — don't block them behind intake.
        DB::table('folders')->update([
            'intake_status' => 'approved',
            'intake_approved_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('folders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('intake_approved_by');
            $table->dropColumn(['intake_status', 'intake_approved_at']);
        });
    }
};
