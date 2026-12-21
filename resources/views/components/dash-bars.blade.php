@props(['items', 'color' => 'bg-indigo-500', 'empty' => 'No data yet.'])
@php $max = max(1, collect($items)->max('value')); @endphp
@if(collect($items)->sum('value') === 0)
    <p class="text-sm text-gray-500 py-6 text-center">{{ $empty }}</p>
@else
    <div class="flex items-end gap-1.5 sm:gap-2 h-40" role="img" aria-label="Bar chart">
        @foreach($items as $item)
            <div class="flex-1 min-w-0 flex flex-col items-center justify-end h-full">
                <span class="text-[10px] text-gray-500 mb-1">{{ $item['value'] ?: '' }}</span>
                <div class="w-full rounded-t {{ $color }}" style="height: {{ max(2, round($item['value'] / $max * 100)) }}%"></div>
                <span class="mt-1 text-[10px] text-gray-500 truncate w-full text-center">{{ $item['label'] }}</span>
            </div>
        @endforeach
    </div>
@endif
