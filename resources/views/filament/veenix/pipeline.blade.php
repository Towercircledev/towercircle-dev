<x-filament-panels::page>
    <label style="display: inline-flex; align-items: center; gap: .5rem; font-size: .875rem;">
        <input type="checkbox" wire:model.live="mine"> Only my leads
    </label>

    <div style="display: flex; gap: 1rem; overflow-x: auto; padding-bottom: 1rem; scroll-snap-type: x mandatory;">
        @foreach ($columns as $stage => $col)
            <div style="flex: 0 0 17rem; scroll-snap-align: start; border-radius: .75rem; padding: .75rem; background: rgba(127,127,127,.08);">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: .75rem;">
                    <strong style="font-size: .875rem;">{{ $col['label'] }}</strong>
                    <span style="font-size: .75rem; padding: .1rem .5rem; border-radius: 9999px; background: rgba(127,127,127,.15);">{{ $col['leads']->count() }}</span>
                </div>
                <div style="display: flex; flex-direction: column; gap: .5rem; max-height: 70vh; overflow-y: auto;">
                    @forelse ($col['leads']->take(100) as $lead)
                        <a href="{{ $url($lead) }}" style="display: block; padding: .75rem; border-radius: .5rem; font-size: .875rem; background: rgba(127,127,127,.06); color: inherit; text-decoration: none; box-shadow: 0 1px 2px rgba(0,0,0,.06); border: 1px solid rgba(127,127,127,.2);">
                            <div style="font-weight: 500;">{{ $lead->clinic_name }}</div>
                            <div style="font-size: .75rem; opacity: .65; margin-top: .125rem;">{{ $lead->areaLabel() ?: '—' }}</div>
                            <div style="display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-top: .5rem; font-size: .75rem;">
                                <span style="padding: .05rem .4rem; border-radius: .25rem; font-weight: 500; {{ ['high' => 'background:#ecfdf5;color:#047857', 'medium' => 'background:#fffbeb;color:#b45309', 'low' => 'background:#f3f4f6;color:#4b5563'][$lead->priority] ?? '' }}">{{ ucfirst($lead->priority) }}</span>
                                @if ($due = $lead->dueAt())
                                    <span style="{{ $due->isPast() ? 'color:#dc2626;font-weight:500' : 'opacity:.65' }}">{{ $due->format('d M, h:i A') }}</span>
                                @endif
                                @if ($lead->owner)
                                    <span style="opacity: .5;">· {{ $lead->owner->name }}</span>
                                @endif
                            </div>
                        </a>
                    @empty
                        <p style="font-size: .75rem; opacity: .5; padding: 0 .25rem;">No leads</p>
                    @endforelse
                    @if ($col['leads']->count() > 100)
                        <p style="font-size: .75rem; opacity: .5; padding: 0 .25rem;">+ {{ $col['leads']->count() - 100 }} more — use Leads to filter</p>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
