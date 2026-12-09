<x-filament-panels::page>
    @unless ($configured)
        <x-filament::section>
            <span style="color: rgb(220 38 38)">The Google Places key is not set on the server. Add <code>GOOGLE_PLACES_KEY=…</code> to <code>.env</code> and deploy.</span>
        </x-filament::section>
    @endunless

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); gap: 1rem;">
        @foreach ($usage as $u)
            @php($pct = $u['free'] ? min(100, round($u['used'] / $u['free'] * 100)) : 0)
            <x-filament::section>
                <div style="font-size: .875rem; opacity: .7;">{{ $u['label'] }}</div>
                <div style="margin-top: .25rem; font-size: 1.25rem; font-weight: 600;">
                    {{ number_format($u['used']) }} <span style="font-size: .875rem; font-weight: 400; opacity: .7;">of {{ number_format($u['free']) }} free</span>
                </div>
                <div style="margin-top: .5rem; height: .5rem; border-radius: 9999px; background: rgba(127,127,127,.18);">
                    <div style="height: .5rem; border-radius: 9999px; width: {{ max($pct, 1) }}%; background: {{ $pct >= 90 ? '#dc2626' : ($pct >= 70 ? '#d97706' : '#184455') }};"></div>
                </div>
            </x-filament::section>
        @endforeach
    </div>
    <p style="font-size: .75rem; opacity: .7;">Free amounts are Google's India monthly allowance; check Google Cloud → Billing for the real bill. Searching itself is always free.</p>

    {{ $this->table }}
</x-filament-panels::page>
