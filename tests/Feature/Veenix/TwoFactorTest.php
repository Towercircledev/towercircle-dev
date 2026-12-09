<?php

namespace Tests\Feature\Veenix;

use Filament\Facades\Filament;

class TwoFactorTest extends VeenixCrmTestCase
{
    public function test_crm_does_not_force_2fa_by_default(): void
    {
        $this->assertFalse(config('app.veenix_crm_2fa_required'));
        $this->assertFalse(Filament::getPanel('veenix')->isMultiFactorAuthenticationRequired());
    }
}
