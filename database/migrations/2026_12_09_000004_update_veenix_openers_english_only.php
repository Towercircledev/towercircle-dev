<?php

use App\Models\Setting;
use App\Services\Veenix\Openers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Veenix CRM openers: English only, and they now offer "a short video" instead of "a 2-minute video".
 * Updates saved openers on existing leads and the templates in CRM settings. The opener_te column stays
 * (unused) so nothing is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('vx_leads')->where('opener_en', 'like', '%'.Openers::OLD_ENDING.'%')
            ->update(['opener_en' => DB::raw("REPLACE(opener_en, '".Openers::OLD_ENDING."', '".Openers::NEW_ENDING."')")]);
        DB::table('vx_leads')->whereNotNull('opener_te')->update(['opener_te' => null]);

        $saved = (array) Setting::get('veenix_crm', []);
        if ($saved) {
            unset($saved['opener_te_dental'], $saved['opener_te_general']);
            foreach (['opener_en_dental', 'opener_en_general'] as $k) {
                if (isset($saved[$k])) {
                    $saved[$k] = str_replace(Openers::OLD_ENDING, Openers::NEW_ENDING, $saved[$k]);
                }
            }
            Setting::put('veenix_crm', $saved);
        }
    }

    public function down(): void
    {
        DB::table('vx_leads')->where('opener_en', 'like', '%'.Openers::NEW_ENDING.'%')
            ->update(['opener_en' => DB::raw("REPLACE(opener_en, '".Openers::NEW_ENDING."', '".Openers::OLD_ENDING."')")]);
    }
};
