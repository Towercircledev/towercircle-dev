<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Google Places clinic sweep for the Veenix CRM: one row per run, one per place found. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vx_sweep_runs', function (Blueprint $t) {
            $t->id();
            $t->string('area', 40)->index();
            $t->string('status', 20)->default('running'); // running | finished | stopped | failed
            $t->json('stats')->nullable();      // cells, capped cells, ids found, clinics, imported…
            $t->json('requests')->nullable();   // request counts per Google SKU
            $t->decimal('estimated_cost_usd', 8, 2)->default(0);
            $t->text('message')->nullable();
            $t->foreignId('vx_import_id')->nullable()->constrained('vx_imports')->nullOnDelete();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });

        Schema::create('vx_sweep_places', function (Blueprint $t) {
            $t->id();
            $t->string('place_id')->unique();
            $t->string('area', 40)->index();
            $t->foreignId('vx_sweep_run_id')->nullable()->constrained('vx_sweep_runs')->nullOnDelete();
            $t->string('status', 20)->default('found')->index(); // found | rejected | clinic | imported | skipped
            $t->string('name')->nullable();
            $t->string('reason')->nullable();
            $t->json('details')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vx_sweep_places');
        Schema::dropIfExists('vx_sweep_runs');
    }
};
