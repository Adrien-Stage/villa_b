@props([
    'label' => '',
    'description' => '',
])

<span x-data="{ open: false }" class="relative inline-flex items-center align-middle ml-1">
    <button type="button"
            @mouseenter="open = true"
            @mouseleave="open = false"
            @click.stop.prevent="open = !open"
            @click.away="open = false"
            aria-label="Légende : {{ $label }}"
            class="inline-flex h-4 w-4 items-center justify-center rounded-full border border-primary/25 bg-accent/30 text-[10px] font-bold text-primary/70 hover:bg-primary hover:text-white transition-colors focus:outline-none">
        ?
    </button>
    <span x-show="open"
          x-transition
          style="display: none;"
          role="tooltip"
          class="absolute bottom-full left-1/2 -translate-x-1/2 mb-2 w-64 rounded-lg bg-primary px-3 py-2 text-[11px] font-normal normal-case tracking-normal leading-snug text-white shadow-xl z-50 pointer-events-none">
        <span class="block font-semibold text-secondary mb-0.5">{{ $label }}</span>
        <span>{{ $description }}</span>
    </span>
</span>
