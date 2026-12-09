<x-filament-panels::page>
    <label class="inline-flex items-center gap-2 text-sm">
        <input type="checkbox" wire:model.live="mine" class="rounded border-gray-300"> Only my leads
    </label>

    <div class="flex gap-4 overflow-x-auto pb-4" style="scroll-snap-type: x mandatory;">
        @foreach ($columns as $stage => $col)
            <div class="shrink-0 rounded-xl bg-gray-50 p-3 dark:bg-white/5" style="width: 17rem; scroll-snap-align: start;">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $col['label'] }}</h3>
                    <span class="rounded-full bg-white px-2 py-0.5 text-xs font-medium text-gray-600 ring-1 ring-gray-200 dark:bg-gray-900 dark:text-gray-300 dark:ring-white/10">{{ $col['leads']->count() }}</span>
                </div>
                <div class="space-y-2" style="max-height: 70vh; overflow-y: auto;">
                    @forelse ($col['leads']->take(100) as $lead)
                        <a href="{{ $url($lead) }}" class="block rounded-lg bg-white p-3 text-sm shadow-sm ring-1 ring-gray-200 transition hover:ring-primary-500 dark:bg-gray-900 dark:ring-white/10">
                            <div class="font-medium text-gray-950 dark:text-white">{{ $lead->clinic_name }}</div>
                            <div class="mt-0.5 text-xs text-gray-500">{{ $lead->areaLabel() ?: '—' }}</div>
                            <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                                <span @class([
                                    'rounded px-1.5 py-0.5 font-medium',
                                    'bg-green-50 text-green-700' => $lead->priority === 'high',
                                    'bg-amber-50 text-amber-700' => $lead->priority === 'medium',
                                    'bg-gray-100 text-gray-600' => $lead->priority === 'low',
                                ])>{{ ucfirst($lead->priority) }}</span>
                                @if ($due = $lead->dueAt())
                                    <span @class(['text-danger-600 font-medium' => $due->isPast(), 'text-gray-500' => ! $due->isPast()])>{{ $due->format('d M, h:i A') }}</span>
                                @endif
                                @if ($lead->owner)
                                    <span class="text-gray-400">· {{ $lead->owner->name }}</span>
                                @endif
                            </div>
                        </a>
                    @empty
                        <p class="px-1 text-xs text-gray-400">No leads</p>
                    @endforelse
                    @if ($col['leads']->count() > 100)
                        <p class="px-1 text-xs text-gray-400">+ {{ $col['leads']->count() - 100 }} more — use Leads to filter</p>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
