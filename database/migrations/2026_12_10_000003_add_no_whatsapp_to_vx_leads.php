<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Veenix CRM: mark leads whose number is not on WhatsApp, so they move to a "call instead" list. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vx_leads', function (Blueprint $t) {
            $t->boolean('no_whatsapp')->default(false)->index()->after('is_mobile');
        });
    }

    public function down(): void
    {
        Schema::table('vx_leads', fn (Blueprint $t) => $t->dropColumn('no_whatsapp'));
    }
};
