<section class="bg-white border border-secondary/20 rounded-xl p-5 shadow-sm" aria-labelledby="approval-timeline-title">
    <div class="flex flex-wrap items-start justify-between gap-2 mb-4">
        <div>
            <h2 id="approval-timeline-title" class="text-sm font-semibold text-primary">Circuit de validation</h2>
            <p class="text-xs text-primary/50 mt-0.5">Observations et signatures conservées à chaque étape.</p>
        </div>
        <span class="inline-flex items-center rounded-full border border-secondary/20 bg-gray-50 px-2.5 py-1 text-[11px] font-semibold text-primary">
            {{ $document->approvalStatusLabel() }}
        </span>
    </div>
    <ol class="grid gap-3 md:grid-cols-2">
        @foreach($steps as $step => $label)
            @php
                $approval = $document->approvalForStep($step);
                $validated = $approval?->decision === \App\Models\ProcurementApproval::DECISION_APPROVED;
                $refused = $approval?->decision === \App\Models\ProcurementApproval::DECISION_REJECTED;
                $current = $document->approval_step === $step && $document->approval_status === $document::APPROVAL_IN_PROGRESS;
            @endphp
            <li class="rounded-lg border {{ $validated ? 'border-emerald-200 bg-emerald-50/50' : ($refused ? 'border-red-200 bg-red-50/50' : ($current ? 'border-amber-200 bg-amber-50/50' : 'border-secondary/15 bg-gray-50/50')) }} p-3">
                <div class="flex items-start justify-between gap-2">
                    <h3 class="text-xs font-semibold text-primary">{{ $label }}</h3>
                    <span class="text-[10px] font-semibold {{ $validated ? 'text-emerald-700' : ($refused ? 'text-red-700' : ($current ? 'text-amber-700' : 'text-primary/40')) }}">
                        {{ $validated ? 'Validé' : ($refused ? 'Refusé' : ($current ? 'À valider' : 'À venir')) }}
                    </span>
                </div>
                @if($approval)
                    <p class="mt-1 text-[11px] text-primary/70">
                        {{ $approval->approver?->name ?? $approval->signed_name ?? 'Utilisateur supprimé' }}
                        · {{ $approval->acted_at?->format('d/m/Y à H:i') }}
                    </p>
                    @if($approval->note)
                        <p class="mt-2 border-t border-secondary/10 pt-2 text-xs text-primary/70">
                            <strong>Observation :</strong> {{ $approval->note }}
                        </p>
                    @endif
                @elseif($current)
                    <p class="mt-1 text-[11px] text-primary/50">Le document attend cette validation.</p>
                @endif
            </li>
        @endforeach
    </ol>
</section>
