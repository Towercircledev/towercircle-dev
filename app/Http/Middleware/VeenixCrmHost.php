<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Keeps crm.veenix.in and the Towercircle site apart, though both run from this one app:
 *  - on the CRM domain only the Veenix CRM panel, Livewire/Filament internals and the Veenix lead API answer;
 *    the Towercircle website, enquiry form and admin give 404, and search engines are told to stay out;
 *  - the Veenix panel itself is only registered on the CRM domain (VeenixCrmPanelProvider::domain()).
 */
class VeenixCrmHost
{
    public const ALLOWED_ROUTE_PREFIXES = ['filament.veenix.', 'livewire.', 'default-livewire.', 'veenix.', 'filament.exports.', 'filament.imports.'];

    public static function isCrmHost(Request $request): bool
    {
        return strcasecmp($request->getHost(), (string) config('app.veenix_crm_domain')) === 0;
    }

    public function handle(Request $request, Closure $next, string $mode = 'site')
    {
        if (! static::isCrmHost($request)) {
            return $next($request);
        }

        if ($request->is('robots.txt')) {
            return response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain']);
        }

        $name = (string) $request->route()?->getName();
        $allowed = $mode === 'panel' || collect(self::ALLOWED_ROUTE_PREFIXES)->contains(fn ($p) => str_starts_with($name, $p));
        if ($mode === 'block' || ! $allowed) {
            abort(404);
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
