<?php

namespace Tests\Feature\Veenix;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class VeenixCrmTestCase extends TestCase
{
    use RefreshDatabase;

    protected string $crm = 'http://crm.veenix.in';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.admin_2fa_required' => false]);
    }

    protected function crmUser(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['role' => 'staff', 'veenix_access' => true]);
    }

    protected function usePanel(string $id = 'veenix'): void
    {
        Filament::setCurrentPanel(Filament::getPanel($id));
    }
}
