<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'phone', 'veenix_access'])]
#[Hidden(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLES = [
        'admin' => 'Admin (everything)',
        'staff' => 'Staff (leads, clients, tasks, content)',
        'veenix_sales' => 'Veenix sales (Veenix CRM only)',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'veenix_access' => 'boolean',
            'password' => 'hashed',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ];
    }

    /** Only people you create can log in (no public sign-up). Each panel then checks the role. */
    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'veenix' => $this->canUseVeenixCrm(),
            default => in_array($this->role, ['admin', 'staff'], true),
        };
    }

    /** Veenix CRM (crm.veenix.in): admins, anyone given Veenix access, and Veenix sales staff. */
    public function canUseVeenixCrm(): bool
    {
        return $this->role === 'admin' || $this->role === 'veenix_sales' || (bool) $this->veenix_access;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[\SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(#[\SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }
}
