@props([
    'routeName' => 'analytics.index',
    'title' => 'Tour de contrôle',
    'subtitle' => 'Supervision globale des performances de l\'hôtel',
    'period' => 'month',
    'year' => now()->year,
    'annees' => [],
    'isCustom' => false,
    'customFrom' => '',
    'customTo' => '',
    'periodLabel' => 'ce mois',
    'prevLabel' => 'mois précédent',
    'startDate' => null,
    'endDate' => null,
    'printSection' => 'overview',
    'exportDataset' => 'overview',
])

<div class="bg-white rounded-xl border border-secondary/15 shadow-sm p-4 sm:p-5 space-y-4">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="font-heading text-2xl font-semibold text-primary">{{ $title }}</h1>
            <p class="text-sm text-primary/60 mt-0.5">
                {{ $subtitle }}
                @if($startDate && $endDate)
                    <span class="text-primary/30 mx-1">·</span>
                    <span class="font-medium text-primary/80">
                        {{ $startDate->locale('fr')->isoFormat('D MMM YYYY') }} → {{ $endDate->locale('fr')->isoFormat('D MMM YYYY') }}
                    </span>
                @endif
                <span class="text-primary/30 mx-1">·</span>
                <span class="text-xs text-primary/50">Comparé à : {{ $prevLabel }}</span>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            {{-- Export CSV --}}
            <div x-data="{ open: false }" class="relative">
                <button type="button" @click="open = !open" @click.away="open = false"
                        class="flex items-center gap-2 px-3.5 py-2 text-xs font-medium rounded-lg bg-white border border-secondary/20 shadow-xs text-primary hover:bg-accent/20 transition-colors">
                    <i data-lucide="file-spreadsheet" class="w-4 h-4 text-emerald-700"></i>
                    Export CSV
                    <i data-lucide="chevron-down" class="w-3 h-3 opacity-50"></i>
                </button>
                <div x-show="open" x-transition style="display: none;"
                     class="absolute right-0 mt-2 w-56 bg-white rounded-lg shadow-xl border border-secondary/20 py-1 z-50">
                    @php
                        $baseExportParams = [
                            'period' => $period,
                            'year' => $year,
                            'from' => $isCustom ? $customFrom : null,
                            'to' => $isCustom ? $customTo : null,
                        ];
                    @endphp
                    <a href="{{ route('analytics.export', array_filter($baseExportParams + ['dataset' => 'overview'])) }}"
                       class="block px-4 py-2 text-xs text-primary hover:bg-accent/20">Synthèse financière (.csv)</a>
                    <a href="{{ route('analytics.export', array_filter($baseExportParams + ['dataset' => 'occupancy'])) }}"
                       class="block px-4 py-2 text-xs text-primary hover:bg-accent/20">Occupation par chambre (.csv)</a>
                    <a href="{{ route('analytics.export', array_filter($baseExportParams + ['dataset' => 'clients'])) }}"
                       class="block px-4 py-2 text-xs text-primary hover:bg-accent/20">Top Clients & Provenance (.csv)</a>
                    <a href="{{ route('analytics.export', array_filter($baseExportParams + ['dataset' => 'rankings'])) }}"
                       class="block px-4 py-2 text-xs text-primary hover:bg-accent/20">Palmarès & Rentabilité (.csv)</a>
                </div>
            </div>

            {{-- Impression --}}
            <div x-data="{ open: false }" class="relative">
                <button type="button" @click="open = !open" @click.away="open = false"
                        class="flex items-center gap-2 px-3.5 py-2 text-xs font-medium rounded-lg bg-white border border-secondary/20 shadow-xs text-primary hover:bg-accent/20 transition-colors">
                    <i data-lucide="printer" class="w-4 h-4 text-primary/70"></i>
                    Imprimer
                    <i data-lucide="chevron-down" class="w-3 h-3 opacity-50"></i>
                </button>
                <div x-show="open" x-transition style="display: none;"
                     class="absolute right-0 mt-2 w-52 bg-white rounded-lg shadow-xl border border-secondary/20 py-1 z-50">
                    @php
                        $basePrintParams = [
                            'period' => $period,
                            'year' => $year,
                            'from' => $isCustom ? $customFrom : null,
                            'to' => $isCustom ? $customTo : null,
                        ];
                    @endphp
                    <a href="{{ route('analytics.print', array_filter($basePrintParams + ['section' => $printSection, 'department' => 'all'])) }}" target="_blank"
                       class="block px-4 py-2 text-xs font-semibold text-primary hover:bg-accent/20">Rapport de cette vue</a>
                    <div class="border-t border-secondary/10 my-1"></div>
                    <a href="{{ route('analytics.print', array_filter($basePrintParams + ['section' => 'overview', 'department' => 'all'])) }}" target="_blank"
                       class="block px-4 py-2 text-xs text-primary hover:bg-accent/20">Rapport Global</a>
                    <a href="{{ route('analytics.print', array_filter($basePrintParams + ['section' => 'overview', 'department' => 'hotel'])) }}" target="_blank"
                       class="block px-4 py-2 text-xs text-primary hover:bg-accent/20">Rapport Hébergement</a>
                    <a href="{{ route('analytics.print', array_filter($basePrintParams + ['section' => 'overview', 'department' => 'restaurant'])) }}" target="_blank"
                       class="block px-4 py-2 text-xs text-primary hover:bg-accent/20">Rapport Restaurant</a>
                    <a href="{{ route('analytics.print', array_filter($basePrintParams + ['section' => 'overview', 'department' => 'shop'])) }}" target="_blank"
                       class="block px-4 py-2 text-xs text-primary hover:bg-accent/20">Rapport Boutique</a>
                </div>
            </div>
        </div>
    </div>

    {{-- Barre de périodes + plage personnalisée --}}
    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 pt-2 border-t border-secondary/10">
        <div class="flex flex-wrap items-center bg-accent/20 rounded-lg p-1 border border-secondary/15">
            @php
                $periods = [
                    'today' => "Aujourd'hui",
                    'week'  => 'Cette semaine',
                    'month' => 'Ce mois',
                ];
            @endphp
            @foreach($periods as $key => $label)
                <a href="{{ route($routeName, ['period' => $key]) }}"
                   class="px-3.5 py-1.5 text-xs font-medium rounded-md transition-colors
                   {{ $period === $key ? 'bg-primary text-white shadow-xs' : 'text-primary/70 hover:text-primary hover:bg-white/60' }}">
                    {{ $label }}
                </a>
            @endforeach

            <div class="relative">
                <select onchange="if (this.value) window.location.href = this.value"
                        aria-label="Année du rapport"
                        class="appearance-none cursor-pointer pl-3.5 pr-8 py-1.5 text-xs font-medium rounded-md border-0 outline-none transition-colors
                        {{ $period === 'year' ? 'bg-primary text-white shadow-xs' : 'bg-transparent text-primary/70 hover:text-primary hover:bg-white/60' }}">
                    @unless($period === 'year')
                        <option value="" selected class="bg-white text-primary">Par année</option>
                    @endunless
                    @foreach($annees as $annee)
                        <option value="{{ route($routeName, ['period' => 'year', 'year' => $annee]) }}"
                                class="bg-white text-primary"
                                @selected($period === 'year' && $year === $annee)>
                            {{ $annee === now()->year ? 'Cette année (' . $annee . ')' : 'Année ' . $annee }}
                        </option>
                    @endforeach
                </select>
                <i data-lucide="chevron-down"
                   class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 w-3 h-3 {{ $period === 'year' ? 'text-white/80' : 'text-primary/50' }}"></i>
            </div>
        </div>

        <form method="GET" action="{{ route($routeName) }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="period" value="custom">
            <label class="text-xs text-primary/60 flex items-center gap-1.5">
                <span>Du</span>
                <input type="date" name="from" value="{{ $customFrom }}"
                       class="px-2.5 py-1.5 text-xs rounded-lg border border-secondary/25 bg-white text-primary focus:ring-2 focus:ring-primary/20 focus:border-primary">
            </label>
            <label class="text-xs text-primary/60 flex items-center gap-1.5">
                <span>au</span>
                <input type="date" name="to" value="{{ $customTo }}"
                       class="px-2.5 py-1.5 text-xs rounded-lg border border-secondary/25 bg-white text-primary focus:ring-2 focus:ring-primary/20 focus:border-primary">
            </label>
            <button type="submit"
                    class="px-3.5 py-1.5 text-xs font-semibold rounded-lg transition-colors
                    {{ $isCustom ? 'bg-primary text-white' : 'bg-secondary/20 text-primary hover:bg-secondary/35' }}">
                Appliquer
            </button>
        </form>
    </div>
</div>
