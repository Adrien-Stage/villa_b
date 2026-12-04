<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $mode === 'qr_only' ? 'Code QR' : 'Étiquettes' }} — {{ $product->name }}</title>
    <style>
        @page { margin: 10mm; size: A4 portrait; }
        body { font-family: DejaVu Sans, sans-serif; color: #1f1b18; margin: 0; padding: 0; font-size: 10px; }
        .header { margin-bottom: 10px; border-bottom: 1px solid #d6cfc7; padding-bottom: 6px; font-size: 9px; color: #6b625b; }
        .grid { width: 100%; border-collapse: separate; border-spacing: 6px; table-layout: fixed; }
        .cell { border: 1px dashed #bfb5aa; border-radius: 6px; padding: 8px; vertical-align: middle; background: #ffffff; page-break-inside: avoid; }
        .cell.empty { border: none; background: transparent; }
        .qr-only { text-align: center; }
        .qr-only img { width: 88px; height: 88px; display: block; margin: 0 auto; }
        .qr-code-text { margin-top: 4px; font-family: DejaVu Sans Mono, monospace; font-size: 8px; color: #4a433d; }
        .label-table { width: 100%; border-collapse: collapse; }
        .label-info { vertical-align: middle; padding-right: 6px; }
        .label-name { font-weight: bold; font-size: 10px; line-height: 1.25; margin-bottom: 4px; }
        .label-price { font-weight: bold; font-size: 12px; color: #111827; margin-bottom: 3px; }
        .label-sku { font-family: DejaVu Sans Mono, monospace; font-size: 8px; color: #5c534b; }
        .label-qr { width: 72px; text-align: right; vertical-align: middle; }
        .label-qr img { width: 68px; height: 68px; display: block; }
    </style>
</head>
<body>
    <div class="header">
        <strong>{{ $product->name }}</strong> · SKU : {{ $product->sku }}
        @if($product->barcode) · Code-barres : {{ $product->barcode }} @endif
        · {{ $copies }} exemplaire(s) ({{ $mode === 'qr_only' ? 'QR code seul' : 'Étiquette complète' }})
    </div>

    @php
        $cols = $mode === 'qr_only' ? 4 : 3;
        $rows = (int) ceil($copies / $cols);
    @endphp

    <table class="grid">
        @for($r = 0; $r < $rows; $r++)
            <tr>
                @for($c = 0; $c < $cols; $c++)
                    @php $index = ($r * $cols) + $c; @endphp
                    @if($index < $copies)
                        <td class="cell {{ $mode === 'qr_only' ? 'qr-only' : '' }}">
                            @if($mode === 'qr_only')
                                <img src="{{ $qrDataUri }}" alt="QR {{ $product->sku }}">
                                @if($showCode)
                                    <div class="qr-code-text">{{ $product->sku }}</div>
                                @endif
                            @else
                                <table class="label-table">
                                    <tr>
                                        <td class="label-info">
                                            <div class="label-name">{{ \Illuminate\Support\Str::limit($product->name, 38) }}</div>
                                            <div class="label-price">{{ number_format($product->price / 100, 0, ',', ' ') }} FCFA</div>
                                            <div class="label-sku">{{ $product->sku }}</div>
                                            @if($product->barcode)
                                                <div class="label-sku">CB {{ $product->barcode }}</div>
                                            @endif
                                        </td>
                                        <td class="label-qr">
                                            <img src="{{ $qrDataUri }}" alt="QR {{ $product->sku }}">
                                        </td>
                                    </tr>
                                </table>
                            @endif
                        </td>
                    @else
                        <td class="cell empty"></td>
                    @endif
                @endfor
            </tr>
        @endfor
    </table>
</body>
</html>
