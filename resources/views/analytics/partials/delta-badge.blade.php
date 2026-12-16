@props([
    'value' => null,
    'suffix' => '%',
])

@if($value === null)
    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-gray-100 text-gray-500">
        — vs préc.
    </span>
@elseif($value > 0)
    <span class="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700">
        ▲ +{{ number_format($value, 1, ',', ' ') }}{{ $suffix }}
    </span>
@elseif($value < 0)
    <span class="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-700">
        ▼ {{ number_format($value, 1, ',', ' ') }}{{ $suffix }}
    </span>
@else
    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-gray-100 text-gray-600">
        = 0{{ $suffix }}
    </span>
@endif
