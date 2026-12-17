<style>
    .approval-signatures { width: 100%; margin-top: 24px; border-collapse: collapse; page-break-inside: avoid; }
    .approval-signatures td { width: {{ 100 / count($steps) }}%; border: 1px solid #cbd5e1; padding: 9px; vertical-align: top; height: 110px; }
    .approval-signatures-title { font-size: 8.5px; font-weight: 700; text-transform: uppercase; color: #334155; }
    .approval-signatures-name { margin-top: 8px; font-weight: 700; font-size: 9px; }
    .approval-signatures-script { margin: 8px 0 2px; color: #1e3a8a; font-family: 'Qwigley', cursive, 'Brush Script MT', sans-serif; font-size: 28px; line-height: 1; }
    .approval-signatures-meta { color: #64748b; font-size: 7.5px; }
    .approval-signatures-note { margin-top: 6px; border-top: 1px solid #e2e8f0; padding-top: 5px; color: #475569; font-size: 8px; }
</style>
<table class="approval-signatures">
    <tr>
        @foreach($steps as $step => $label)
            @php $approval = $document->approvalForStep($step); @endphp
            <td>
                <div class="approval-signatures-title">{{ $label }}</div>
                @if($approval?->decision === \App\Models\ProcurementApproval::DECISION_APPROVED)
                    <div class="approval-signatures-script">{{ $approval->signed_name }}</div>
                    <div class="approval-signatures-name">{{ $approval->approver?->name ?? $approval->signed_name }}</div>
                    <div class="approval-signatures-meta">Validé le {{ $approval->acted_at?->format('d/m/Y à H:i') }}</div>
                @elseif($approval?->decision === \App\Models\ProcurementApproval::DECISION_REJECTED)
                    <div class="approval-signatures-meta">Refusé le {{ $approval->acted_at?->format('d/m/Y à H:i') }}</div>
                    <div class="approval-signatures-name">{{ $approval->approver?->name ?? $approval->signed_name }}</div>
                @else
                    <div class="approval-signatures-meta" style="margin-top: 10px;">En attente du visa</div>
                    <div class="approval-signatures-name" style="margin-top: 24px;">Nom et signature : __________________</div>
                @endif
                @if($approval?->note)
                    <div class="approval-signatures-note"><strong>Observation :</strong> {{ $approval->note }}</div>
                @endif
            </td>
        @endforeach
    </tr>
</table>
