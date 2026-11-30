{{-- Tickets in one order, shown from Admin → Orders → Tickets. Read only. --}}
<div class="space-y-4">
    @forelse ($rows as $r)
        <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <strong>{{ $r['title'] }}</strong>
                <span class="text-sm text-gray-500">{{ $r['price'] }}</span>
            </div>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                {{ $r['quantity'] }} {{ $r['quantity'] === 1 ? 'ticket' : 'tickets' }}:
                {{ $r['paid'] }} paid
                @if ($r['free']) · {{ $r['free'] }} free with {{ $r['bundle'] ?: 'the bundle' }} @endif
                @if ($r['bonus']) · {{ $r['bonus'] }} Gimme Box bonus @endif
                @if ($r['source']) · from {{ str_replace('_', ' ', $r['source']) }} @endif
            </p>
            @if (count($r['tickets']))
                <p class="mt-2 text-xs font-medium uppercase tracking-wide text-gray-500">Ticket numbers ({{ count($r['tickets']) }})</p>
                <div class="mt-1 max-h-48 overflow-y-auto font-mono text-sm leading-6">{{ implode(', ', $r['tickets']) }}</div>
            @else
                <p class="mt-2 text-sm text-gray-500">No ticket numbers yet.</p>
            @endif
        </div>
    @empty
        <p class="text-sm text-gray-500">This order has no tickets.</p>
    @endforelse
</div>
