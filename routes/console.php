<?php

use App\Models\ClientSite;
use App\Models\Payment;
use App\Models\Renewal;
use App\Models\Task;
use App\Services\Notify;
use App\Services\SiteMonitor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
 | These run automatically once the server cron is set up (see README):
 |   * * * * * cd /var/www/towercircle && php artisan schedule:run >> /dev/null 2>&1
 */

Artisan::command('tc:check-sites', function () {
    $sites = ClientSite::with('client')->where('monitor', true)->get();
    foreach ($sites as $site) {
        SiteMonitor::check($site);
    }
    $this->info("Checked {$sites->count()} sites.");
})->purpose('Check every monitored client website is online');

Artisan::command('tc:check-ssl', function () {
    $soon = collect();
    foreach (ClientSite::with('client')->where('monitor', true)->get() as $site) {
        SiteMonitor::checkSsl($site);
        if ($site->ssl_expires_on && $site->ssl_expires_on->lte(today()->addDays(10))) {
            $soon->push($site->domain.' ('.$site->client->name.') – SSL expires '.$site->ssl_expires_on->format('d M Y'));
        }
    }
    if ($soon->isNotEmpty()) {
        Notify::team('⚠️ SSL certificates expiring soon', $soon->implode("\n")."\n\nUsually this means auto-renewal failed on the hosting.");
    }
})->purpose('Read SSL expiry dates and warn about ones expiring within 10 days');

Artisan::command('tc:daily-digest', function () {
    $lines = [];

    foreach ([30 => 'reminded_30_on', 7 => 'reminded_7_on'] as $days => $col) {
        $due = Renewal::with(['client', 'site'])->where('is_active', true)->whereNull($col)
            ->whereDate('due_on', '<=', today()->addDays($days))->orderBy('due_on')->get();
        foreach ($due as $r) {
            $lines[] = ($r->due_on->isPast() ? '❗ OVERDUE ' : "⏰ {$days}-day: ").$r->client->name.' – '.$r->label()
                .' – due '.$r->due_on->format('d M Y').($r->amount ? ' – '.inr($r->amount).' + GST' : '');
            $r->forceFill([$col => today(), ...($days === 30 ? [] : ['reminded_30_on' => $r->reminded_30_on ?? today()])])->save();
        }
    }

    $overdue = Payment::with('client')->where('status', 'pending')->whereDate('due_on', '<', today())->get();
    if ($overdue->isNotEmpty()) {
        $lines[] = '';
        $lines[] = '💰 Overdue payments: '.inr($overdue->sum('total'));
        foreach ($overdue as $p) {
            $lines[] = '  • '.$p->client->name.' – '.$p->number.' – '.inr($p->total).' (due '.$p->due_on->format('d M').')';
        }
    }

    $tasks = Task::with('client')->where('status', '!=', 'done')->whereDate('due_on', '<=', today())->orderBy('due_on')->get();
    if ($tasks->isNotEmpty()) {
        $lines[] = '';
        $lines[] = '✅ Tasks due today or late: '.$tasks->count();
        foreach ($tasks->take(15) as $t) {
            $lines[] = '  • '.$t->title.($t->client ? ' ('.$t->client->name.')' : '').($t->due_on->lt(today()) ? ' – late' : '');
        }
    }

    $down = ClientSite::with('client')->where('monitor', true)->where('uptime_status', 'down')->get();
    if ($down->isNotEmpty()) {
        $lines[] = '';
        $lines[] = '🔴 Sites down: '.$down->map(fn ($s) => $s->domain)->implode(', ');
    }

    // Veenix CRM (crm.veenix.in): what each person has due today.
    $vx = \App\Models\VeenixLead::query()->dueBy(today())->with('owner')->get()
        ->sortBy(fn ($l) => $l->dueAt());
    if ($vx->isNotEmpty()) {
        $lines[] = '';
        $lines[] = '🦷 Veenix CRM – due today: '.$vx->count().' ('.$vx->filter(fn ($l) => $l->dueAt()?->lt(today()))->count().' overdue)';
        foreach ($vx->groupBy(fn ($l) => $l->owner?->name ?? 'No owner') as $owner => $items) {
            $lines[] = '  '.$owner.':';
            foreach ($items->take(20) as $l) {
                $what = \App\Filament\Veenix\Pages\Today::reason($l);
                $lines[] = '   • '.($l->dueAt()->isToday() ? $l->dueAt()->format('h:i A') : $l->dueAt()->format('d M')).' – '.$l->clinic_name
                    .($l->areaLabel() ? ' ('.$l->areaLabel().')' : '').' – '.$what;
            }
            if ($items->count() > 20) {
                $lines[] = '   … and '.($items->count() - 20).' more';
            }
        }
        $lines[] = '  Open: https://'.config('app.veenix_crm_domain');
    }

    if ($lines) {
        Notify::team('Towercircle daily summary – '.today()->format('d M'), implode("\n", $lines)."\n\nOpen admin: ".url(admin_path()));
    }
    $this->info(count($lines).' lines sent.');
})->purpose('Morning summary: renewals due in 30/7 days, overdue payments, tasks and down sites');

Artisan::command('tc:service-content {--force : Overwrite pages you already edited}', function () {
    foreach (\App\Support\ServiceContent::all() as $slug => $c) {
        $s = \App\Models\Service::firstOrNew(['slug' => $slug]);
        if ($s->exists && empty($s->sections) && ($sections = \App\Support\ServiceSections::for($slug))) {
            $s->update(['sections' => $sections]);
            $this->info("sections added  $slug");
        }
        $placeholder = ! $s->exists || mb_strlen(strip_tags((string) $s->body)) < 400;
        if (! $placeholder && ! $this->option('force')) {
            $this->line("skip  $slug (already has content)");
            continue;
        }
        $s->fill([
            'title' => $c['title'], 'short_description' => $c['short'], 'body' => $c['body'],
            'features' => $c['features'], 'faqs' => $c['faqs'],
            'sections' => \App\Support\ServiceSections::for($slug) ?: $s->sections,
            'seo_title' => $s->seo_title ?: $c['seo_title'], 'seo_description' => $s->seo_description ?: $c['seo_description'],
        ]);
        if (! $s->exists) {
            $s->fill(['is_featured' => true, 'is_visible' => true, 'sort' => $c['sort']]);
        }
        $s->save();
        $this->info(($s->wasRecentlyCreated ? 'added ' : 'filled ').$slug);
    }
})->purpose('Fill service pages with the written starter content (skips pages you have edited)');

Artisan::command('tc:blog-content {--force : Overwrite articles that already exist}', function () {
    $i = 0;
    foreach (\App\Support\BlogContent::all() as $slug => $m) {
        $post = \App\Models\Post::firstOrNew(['slug' => $slug]);
        if ($post->exists && ! $this->option('force')) {
            $this->line("skip  $slug (already exists)");
            continue;
        }
        $post->fill([
            'title' => $m['title'], 'excerpt' => $m['excerpt'], 'body' => \App\Support\BlogContent::body($slug),
            'tags' => $m['tags'], 'cover' => $post->cover ?: $m['cover'], 'author' => 'Team '.site('name'),
            'seo_title' => $m['seo_title'], 'seo_description' => $m['excerpt'],
            'is_published' => true,
            'published_at' => $post->published_at ?? now()->subDays(3 * $i + 1)->setTime(10, 0),
        ])->save();
        $i++;
        $this->info("added $slug");
    }
})->purpose('Add the starter blog articles (skips ones that already exist)');

Artisan::command('tc:landing-ecommerce {--force : Reset the page content to the default text}', function () {
    $lp = \App\Models\LandingPage::firstOrNew(['slug' => 'ecommerce-store']);
    if ($lp->exists && ! $this->option('force')) {
        $this->line('skip  /lp/ecommerce-store already exists (use --force to reset its content)');

        return;
    }
    $d = \App\Support\EcomLanding::defaults();
    $lp->fill([
        'title' => 'E-commerce Store – Ads', 'template' => 'ecommerce', 'content' => $d, 'heading' => $d['hero']['heading'],
        'seo_title' => 'Online Store in 7–10 Days | Shopify, WooCommerce, Custom',
        'seo_description' => 'Brand, store and launch — done for you. Shopify, WooCommerce or custom e-commerce with UPI, COD, shipping and GST ready. Starting at ₹14,999.',
        'is_visible' => true, 'noindex' => true, 'show_projects' => true, 'show_testimonials' => true,
        'service_id' => \App\Models\Service::where('slug', 'shopify-store-development')->value('id'),
    ])->save();
    $this->info('ready  '.route('landing', $lp));
})->purpose('Create the e-commerce landing page at /lp/ecommerce-store');

Schedule::command('tc:check-sites')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('tc:check-ssl')->dailyAt('06:30');
Schedule::command('tc:daily-digest')->dailyAt('09:00');
Schedule::command('vx:callback-alerts')->everyFifteenMinutes()->between('08:00', '21:00')->withoutOverlapping();

Artisan::command('tc:projects {--force : Overwrite projects that already exist}', function () {
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    foreach (\App\Support\ProjectContent::all() as $slug => $p) {
        $existing = \App\Models\Project::where('slug', $slug)->first();
        if ($existing && ! $this->option('force')) {
            $existing->update(['sort' => $p['sort']]);
            $this->line("skip  {$slug} (already exists, order updated)");
            continue;
        }
        $paths = [];
        foreach ($p['images'] as $img) {
            $path = "projects/{$img}.webp";
            $disk->put($path, file_get_contents(resource_path("content/projects/{$img}.webp")));
            $paths[] = $path;
        }
        \App\Models\Project::updateOrCreate(['slug' => $slug], [
            'title' => $p['title'], 'client' => $p['client'], 'category' => $p['category'],
            'cover' => $paths[0], 'gallery' => array_slice($paths, 1),
            'summary' => $p['summary'], 'body' => trim($p['body']), 'highlights' => $p['highlights'],
            'live_url' => $p['live_url'], 'location' => $p['location'], 'completed_on' => $p['completed_on'],
            'is_featured' => $p['featured'], 'is_visible' => true, 'sort' => $p['sort'],
            'seo_title' => \Illuminate\Support\Str::limit($p['title'], 60, ''), 'seo_description' => \Illuminate\Support\Str::limit($p['summary'], 155),
        ]);
        $this->info("saved {$slug}");
    }
    \Illuminate\Support\Facades\Cache::flush();
})->purpose('Import portfolio case studies (Mihira, Tongue To Tail, Chahhat, GetShuddh)');

Artisan::command('vx:callback-alerts', function () {
    // Telegram ping about 15 minutes before each Veenix call-back or demo, once per lead and time.
    $from = now();
    $to = now()->addMinutes(20);
    $due = \App\Models\VeenixLead::query()->active()->with('owner')
        ->where(fn ($w) => $w->whereBetween('call_back_at', [$from, $to])->orWhereBetween('demo_at', [$from, $to]))->get();
    $sent = 0;
    foreach ($due as $l) {
        $isDemo = $l->demo_at && $l->demo_at->between($from, $to);
        $at = $isDemo ? $l->demo_at : $l->call_back_at;
        $key = 'vx-alert:'.$l->id.':'.($isDemo ? 'demo' : 'cb').':'.$at->timestamp;
        if (! \Illuminate\Support\Facades\Cache::add($key, true, now()->addDay())) {
            continue;
        }
        Notify::team(
            ($isDemo ? '📅 Demo at ' : '📞 Call back at ').$at->format('h:i A').' – '.$l->clinic_name,
            trim(($l->areaLabel() ? $l->areaLabel()."\n" : '').($l->phone ? 'Phone: '.$l->phone."\n" : '').'Owner: '.($l->owner?->name ?? '—'))
                ."\nOpen: https://".config('app.veenix_crm_domain').'/leads/'.$l->id.'/edit',
            email: false,
        );
        $sent++;
    }
    $this->info("{$sent} alerts sent.");
})->purpose('Veenix CRM: Telegram reminder shortly before each call-back and demo');

Artisan::command('vx:sweep {area? : Area key from config/veenix_sweep.php, e.g. hyd-test, hyderabad, warangal}
    {--list : Show the areas and stop}
    {--terms= : Comma-separated search terms instead of the full list (quicker test)}
    {--set= : Search term set from config: standard (default), dental, wide}
    {--skip-find : Only finish identifying and importing places found earlier}
    {--owner= : Email of the CRM user who owns the new leads (default nikhil@veenix.in)}
    {--max= : Stop after this many paid Google requests}', function () {
    if ($this->option('list') || ! $this->argument('area')) {
        $this->table(['Area', 'Name', 'Wave', 'Cells to start'], collect(config('veenix_sweep.areas'))->map(fn ($a, $k) => [
            $k, $a['name'], $a['wave'], count(\App\Services\Veenix\ClinicSweep::cells($a + ['key' => $k])),
        ])->values());
        $this->line('Run one with: php artisan vx:sweep hyd-test');

        return;
    }
    if (! config('services.google_places.key')) {
        $this->error('Add GOOGLE_PLACES_KEY=… to .env first (a key restricted to Places API (New)).');

        return 1;
    }

    $owner = \App\Models\User::where('email', $this->option('owner') ?: 'nikhil@veenix.in')->value('id')
        ?? \App\Models\User::where('role', 'admin')->orderBy('id')->value('id');
    $client = new \App\Services\Veenix\PlacesClient(maxRequests: $this->option('max') ? (int) $this->option('max') : null);
    $sweep = new \App\Services\Veenix\ClinicSweep($client, fn ($m) => $this->line($m));

    $run = $sweep->run($this->argument('area'), array_filter([
        'terms' => $this->option('terms') ? array_map('trim', explode(',', $this->option('terms'))) : null,
        'term_set' => $this->option('set'),
        'find' => ! $this->option('skip-find'),
        'owner_id' => $owner,
    ], fn ($v) => $v !== null));

    $s = $run->stats;
    $this->newLine();
    $this->table(['', ''], [
        ['Status', $run->status.($run->message ? ' – '.$run->message : '')],
        ['Cells searched (split when full)', $s['cells'].' ('.$s['cells_split'].' split)'],
        ['Places found / new', $s['ids_found'].' / '.$s['new_places']],
        ['Clinics / not clinics', $s['clinics'].' / '.$s['rejected']],
        ['Added to CRM', $s['imported'].' ('.$s['no_mobile'].' without a mobile number)'],
        ['Skipped (already in CRM)', $s['skipped']],
        ['Google requests', collect($run->requests)->map(fn ($n, $k) => "$k: $n")->implode(', ')],
        ['Estimated cost if beyond free tier', '$'.number_format($run->estimated_cost_usd, 2)],
    ]);
    if ($s['capped_at_min_size'] ?? []) {
        $this->warn(count($s['capped_at_min_size']).' tiny cells still hit Google\'s limit (very dense spots). First few: '.implode(' | ', array_slice($s['capped_at_min_size'], 0, 5)));
    }

    return $run->status === 'failed' ? 1 : 0;
})->purpose('Veenix CRM: find every clinic on Google Maps in an area and add them as leads');

Artisan::command('vx:sweep-queued', function () {
    // Runs clinic sweeps started from the CRM's Find clinics page, one at a time, in the background.
    // A run left "running" for over 30 minutes without progress (server restart) is marked failed so it can be continued.
    \App\Models\VeenixSweepRun::whereIn('status', ['running', 'stopping'])->where('updated_at', '<', now()->subMinutes(30))
        ->update(['status' => 'failed', 'message' => 'Interrupted (server restart?). Use Continue — nothing is fetched twice.', 'finished_at' => now()]);
    if (\App\Models\VeenixSweepRun::whereIn('status', ['running', 'stopping'])->exists()) {
        return;
    }
    $run = \App\Models\VeenixSweepRun::where('status', 'queued')->orderBy('id')->first();
    if (! $run) {
        return;
    }
    if (! config('services.google_places.key')) {
        $run->update(['status' => 'failed', 'message' => 'GOOGLE_PLACES_KEY is not set in .env', 'finished_at' => now()]);

        return;
    }

    $this->line("Sweep #{$run->id}: {$run->area}");
    $client = new \App\Services\Veenix\PlacesClient;
    $done = (new \App\Services\Veenix\ClinicSweep($client, fn ($m) => $this->line($m)))->run($run->area, (array) $run->options, $run);

    $s = $done->stats ?? [];
    Notify::team(
        ($done->status === 'finished' ? '✅ ' : '⚠️ ').'Clinic sweep '.$done->status.': '.$done->areaName(),
        ($s['imported'] ?? 0).' clinics added to the Veenix CRM ('.($s['skipped'] ?? 0).' already there, '.($s['rejected'] ?? 0).' places were not clinics).'
            .($done->message ? "\n".$done->message : '')
            ."\nGoogle lookups: ".(($done->requests['details_pro'] ?? 0) + ($done->requests['details_enterprise'] ?? 0))
            ."\nOpen: https://".config('app.veenix_crm_domain').'/find-clinics'
    );
})->purpose('Veenix CRM: run the next clinic sweep queued from the Find clinics page');

Schedule::command('vx:sweep-queued')->everyMinute()->withoutOverlapping(720)->runInBackground();

Artisan::command('vx:sweep-recheck {area}', function () {
    // Free: applies the current clinic rules to places already checked (saved details), shows what would be added.
    $sweep = new \App\Services\Veenix\ClinicSweep(new \App\Services\Veenix\PlacesClient, fn ($m) => $this->line($m));
    $sweep->recheck($this->argument('area'));
    $q = \App\Models\VeenixSweepPlace::where('area', $this->argument('area'));
    $this->info('Clinics waiting to be added: '.(clone $q)->where('status', 'clinic')->count()
        .' · not clinics: '.(clone $q)->where('status', 'rejected')->count()
        .' · not checked yet: '.(clone $q)->where('status', 'found')->count());
    $this->line('Top reasons for leaving out:');
    (clone $q)->where('status', 'rejected')->selectRaw('reason, count(*) as n')->groupBy('reason')->orderByDesc('n')->limit(12)
        ->get()->each(fn ($r) => $this->line("  {$r->n}  {$r->reason}"));
})->purpose('Veenix CRM: re-apply the clinic rules to an area\'s checked places (free)');
