# Towercircle app — project notes

Laravel 13 + Filament 5 (PHP 8.3+). Two Filament panels in one app:
- **Towercircle admin** (`/admin` on towercircle.in): `app/Providers/Filament/AdminPanelProvider.php`, screens in `app/Filament/{Resources,Pages,Widgets}`.
- **Veenix CRM** (crm.veenix.in): `app/Providers/Filament/VeenixCrmPanelProvider.php`, screens only in `app/Filament/Veenix/`. Models `VeenixLead`, `VeenixContact`, `VeenixImport` (tables `vx_*`), services in `app/Services/Veenix/`. `App\Http\Middleware\VeenixCrmHost` keeps the two domains apart — any new route that must work on crm.veenix.in needs a name starting with an allowed prefix there.

Conventions: Filament closures get values by parameter **name** (`$query`, `$record`, `$state`, `$get`), so use those names. Plain-English labels and helper text. Shared timeline = `activities` (polymorphic), tasks = `tasks`. Alerts go through `App\Services\Notify::team()`. Scheduled jobs live in `routes/console.php`.

Tests: `php artisan test` (SQLite in memory, 2FA off via phpunit.xml). Veenix CRM tests in `tests/Feature/Veenix/`. Deploy: `deploy/deploy.sh` (migrate, filament:assets, caches).

<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>
