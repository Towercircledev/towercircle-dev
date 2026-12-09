<x-filament-panels::page>
    <form wire:submit="import" class="space-y-6">
        {{ $this->form }}
        <x-filament::button type="submit" icon="heroicon-o-arrow-up-tray" wire:loading.attr="disabled">Import</x-filament::button>
    </form>

    @if ($last && ($last->skipped || $last->errors))
        <x-filament::section heading="What was skipped in this import" collapsible>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-gray-500"><th class="py-1 pe-4">Row</th><th class="py-1 pe-4">Clinic</th><th class="py-1">Reason</th></tr></thead>
                    <tbody>
                        @foreach (array_merge($last->errors ?? [], $last->skipped ?? []) as $s)
                            <tr class="border-t border-gray-100 dark:border-white/5">
                                <td class="py-1 pe-4">{{ $s['row'] }}</td>
                                <td class="py-1 pe-4">{{ $s['clinic'] ?? '—' }}</td>
                                <td class="py-1">{{ $s['reason'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif

    @if ($recent->isNotEmpty())
        <x-filament::section heading="Recent imports">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-gray-500"><th class="py-1 pe-4">When</th><th class="py-1 pe-4">File</th><th class="py-1 pe-4">Added</th><th class="py-1 pe-4">Skipped</th><th class="py-1 pe-4">Flagged</th><th class="py-1">By</th></tr></thead>
                    <tbody>
                        @foreach ($recent as $r)
                            <tr class="border-t border-gray-100 dark:border-white/5">
                                <td class="py-1 pe-4 whitespace-nowrap">{{ $r->created_at->format('d M, h:i A') }}</td>
                                <td class="py-1 pe-4">{{ $r->file_name }}</td>
                                <td class="py-1 pe-4">{{ $r->created_count }}</td>
                                <td class="py-1 pe-4">{{ $r->skipped_count }}</td>
                                <td class="py-1 pe-4">{{ $r->flagged_count }}</td>
                                <td class="py-1">{{ $r->user?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
