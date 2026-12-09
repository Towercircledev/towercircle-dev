<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sweeps started from the CRM: queued, then run in the background by the scheduler (vx:sweep-queued). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vx_sweep_runs', function (Blueprint $t) {
            $t->json('options')->nullable()->after('area');
            $t->string('phase', 20)->nullable()->after('status'); // find | identify | contact | done
            $t->foreignId('user_id')->nullable()->after('vx_import_id')->constrained()->nullOnDelete();
            $t->timestamp('started_at')->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('vx_sweep_runs', function (Blueprint $t) {
            $t->dropConstrainedForeignId('user_id');
            $t->dropColumn(['options', 'phase', 'started_at']);
        });
    }
};
