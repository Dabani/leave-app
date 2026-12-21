@props(['label', 'value', 'hint' => null, 'tone' => 'indigo', 'href' => null])
@php
    $tones = [
        'indigo' => 'bg-indigo-50 text-indigo-700',
        'amber'  => 'bg-amber-50 text-amber-700',
        'green'  => 'bg-emerald-50 text-emerald-700',
        'red'    => 'bg-rose-50 text-rose-700',
        'slate'  => 'bg-slate-100 text-slate-700',
    ];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif
    class="block bg-white rounded-xl shadow-sm border border-gray-100 p-4 sm:p-5 {{ $href ? 'hover:shadow-md hover:-translate-y-0.5 transition' : '' }}">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-medium uppercase tracking-wide text-gray-500 truncate">{{ $label }}</p>
            <p class="mt-1 text-2xl sm:text-3xl font-bold text-gray-900">{{ $value }}</p>
        </div>
        <span class="shrink-0 inline-flex h-9 w-9 items-center justify-center rounded-lg {{ $tones[$tone] ?? $tones['indigo'] }} text-sm font-bold">●</span>
    </div>
    @if($hint)<p class="mt-2 text-xs text-gray-500">{{ $hint }}</p>@endif
</{{ $tag }}>
