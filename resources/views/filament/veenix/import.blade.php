<x-filament-panels::page>
    <form wire:submit="import" style="display:flex;flex-direction:column;gap:1.5rem;">
        {{ $this->form }}
        <x-filament::button type="submit" icon="heroicon-o-arrow-up-tray" wire:loading.attr="disabled">Import</x-filament::button>
    </form>

    @if ($last && ($last->skipped || $last->errors))
        <x-filament::section heading="What was skipped in this import" collapsible>
            <div style="overflow-x:auto;">
                <table style="width:100%;font-size:.875rem;">
                    <thead><tr style="text-align:left;opacity:.65;"><th style="padding:.25rem 1rem .25rem 0;">Row</th><th style="padding:.25rem 1rem .25rem 0;">Clinic</th><th style="padding:.25rem 0;">Reason</th></tr></thead>
                    <tbody>
                        @foreach (array_merge($last->errors ?? [], $last->skipped ?? []) as $s)
                            <tr style="border-top:1px solid rgba(127,127,127,.15);">
                                <td style="padding:.25rem 1rem .25rem 0;">{{ $s['row'] }}</td>
                                <td style="padding:.25rem 1rem .25rem 0;">{{ $s['clinic'] ?? '—' }}</td>
                                <td style="padding:.25rem 0;">{{ $s['reason'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif

    @if ($recent->isNotEmpty())
        <x-filament::section heading="Recent imports">
            <div style="overflow-x:auto;">
                <table style="width:100%;font-size:.875rem;">
                    <thead><tr style="text-align:left;opacity:.65;"><th style="padding:.25rem 1rem .25rem 0;">When</th><th style="padding:.25rem 1rem .25rem 0;">File</th><th style="padding:.25rem 1rem .25rem 0;">Added</th><th style="padding:.25rem 1rem .25rem 0;">Skipped</th><th style="padding:.25rem 1rem .25rem 0;">Flagged</th><th style="padding:.25rem 0;">By</th></tr></thead>
                    <tbody>
                        @foreach ($recent as $r)
                            <tr style="border-top:1px solid rgba(127,127,127,.15);">
                                <td style="padding:.25rem 1rem .25rem 0;white-space:nowrap;">{{ $r->created_at->format('d M, h:i A') }}</td>
                                <td style="padding:.25rem 1rem .25rem 0;">{{ $r->file_name }}</td>
                                <td style="padding:.25rem 1rem .25rem 0;">{{ $r->created_count }}</td>
                                <td style="padding:.25rem 1rem .25rem 0;">{{ $r->skipped_count }}</td>
                                <td style="padding:.25rem 1rem .25rem 0;">{{ $r->flagged_count }}</td>
                                <td style="padding:.25rem 0;">{{ $r->user?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
