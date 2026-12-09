<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Veenix CRM (crm.veenix.in): sales leads for the Veenix clinic software.
 * Kept in their own vx_* tables so Towercircle's agency leads are never mixed in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vx_leads', function (Blueprint $t) {
            $t->id();
            $t->string('clinic_name');
            $t->string('clinic_type', 30)->default('dental')->index();
            $t->string('segment', 20)->default('independent');
            $t->string('locality')->nullable();
            $t->string('city')->nullable()->index();
            $t->string('district')->nullable()->index();
            $t->string('state', 30)->default('telangana')->index();
            $t->text('address')->nullable();
            $t->string('maps_url', 500)->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->string('google_place_id')->nullable()->unique();
            $t->string('phone', 20)->nullable()->index();
            $t->boolean('is_mobile')->default(false);
            $t->string('website')->nullable();
            $t->decimal('rating', 2, 1)->nullable();
            $t->unsignedInteger('review_count')->nullable();
            $t->unsignedSmallInteger('doctors_count')->nullable();
            $t->unsignedSmallInteger('branches_count')->nullable();
            $t->string('current_software', 30)->nullable();
            $t->string('current_software_other')->nullable();
            $t->string('plan_interest', 20)->nullable();
            $t->string('priority', 10)->default('medium')->index();
            $t->string('stage', 20)->default('new')->index();
            $t->timestamp('stage_changed_at')->nullable();
            $t->string('lost_reason', 30)->nullable();
            $t->string('lost_reason_other')->nullable();
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('source', 20)->default('other')->index();
            $t->string('utm_source')->nullable();
            $t->string('utm_medium')->nullable();
            $t->string('utm_campaign')->nullable();
            $t->string('utm_term')->nullable();
            $t->string('gclid')->nullable();
            $t->string('fbclid')->nullable();
            $t->string('partner_name')->nullable();
            $t->text('opener_en')->nullable();
            $t->text('opener_te')->nullable();
            $t->timestamp('next_follow_up_at')->nullable()->index();
            $t->timestamp('call_back_at')->nullable()->index();
            $t->timestamp('demo_at')->nullable()->index();
            $t->text('notes')->nullable();
            $t->timestamp('archived_at')->nullable()->index();
            $t->boolean('do_not_contact')->default(false)->index();
            $t->timestamps();
        });

        Schema::create('vx_contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vx_lead_id')->constrained('vx_leads')->cascadeOnDelete();
            $t->string('name');
            $t->string('role', 20)->default('owner_doctor');
            $t->string('phone', 20)->nullable();
            $t->string('whatsapp', 20)->nullable();
            $t->string('email')->nullable();
            $t->boolean('is_decision_maker')->default(false);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('vx_imports', function (Blueprint $t) {
            $t->id();
            $t->string('file_name');
            $t->string('source', 20)->default('google_sweep');
            $t->unsignedInteger('rows_read')->default(0);
            $t->unsignedInteger('created_count')->default(0);
            $t->unsignedInteger('skipped_count')->default(0);
            $t->unsignedInteger('flagged_count')->default(0);
            $t->json('skipped')->nullable();
            $t->json('errors')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('vx_leads', function (Blueprint $t) {
            $t->boolean('possible_duplicate')->default(false)->after('do_not_contact');
            $t->foreignId('vx_import_id')->nullable()->after('possible_duplicate')->constrained('vx_imports')->nullOnDelete();
        });

        Schema::table('tasks', function (Blueprint $t) {
            $t->foreignId('vx_lead_id')->nullable()->after('lead_id')->constrained('vx_leads')->cascadeOnDelete();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->boolean('veenix_access')->default(false)->after('role');
        });

        Schema::table('activities', function (Blueprint $t) {
            $t->string('outcome', 20)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('activities', fn (Blueprint $t) => $t->dropColumn('outcome'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('veenix_access'));
        Schema::table('tasks', function (Blueprint $t) {
            $t->dropConstrainedForeignId('vx_lead_id');
        });
        Schema::table('vx_leads', function (Blueprint $t) {
            $t->dropConstrainedForeignId('vx_import_id');
        });
        Schema::dropIfExists('vx_contacts');
        Schema::dropIfExists('vx_imports');
        Schema::dropIfExists('vx_leads');
    }
};
