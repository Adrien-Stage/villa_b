<?php

namespace App\Http\Controllers;

use App\Models\ShopProduct;
use App\Services\ShopQrCodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Génération et impression des codes QR seuls (PNG / SVG / PDF) et des
 * étiquettes complètes (nom, prix, SKU, code QR) des articles de la boutique.
 */
class ShopProductLabelController extends Controller
{
    public function __construct(private ShopQrCodeService $qrCodes)
    {
    }

    public function show(ShopProduct $product): View
    {
        $product->load('category');

        return view('shop.products.labels', [
            'product' => $product,
            'qrSvg' => $this->qrCodes->renderSvg($product->sku, 6),
        ]);
    }

    public function qr(Request $request, ShopProduct $product): Response
    {
        $format = strtolower((string) $request->query('format', 'png'));
        $filenameBase = 'qr-' . preg_replace('/[^A-Za-z0-9_-]/', '_', $product->sku);
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        if ($format === 'svg') {
            $svg = $this->qrCodes->renderSvg($product->sku, 8);

            return response($svg, 200, [
                'Content-Type' => 'image/svg+xml; charset=utf-8',
                'Content-Disposition' => "{$disposition}; filename=\"{$filenameBase}.svg\"",
            ]);
        }

        $png = $this->qrCodes->renderPngBinary($product->sku, 10);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => "{$disposition}; filename=\"{$filenameBase}.png\"",
        ]);
    }

    public function pdf(Request $request, ShopProduct $product): Response
    {
        $validated = $request->validate([
            'mode' => 'nullable|in:full,qr_only',
            'copies' => 'nullable|integer|min:1|max:60',
            'show_code' => 'nullable|boolean',
        ]);

        $mode = $validated['mode'] ?? 'full';
        $copies = (int) ($validated['copies'] ?? 12);
        $showCode = array_key_exists('show_code', $validated)
            ? (bool) $validated['show_code']
            : true;

        $product->load('category');
        $qrDataUri = $this->qrCodes->renderSvgDataUri($product->sku, 6);

        $pdf = Pdf::loadView('shop.products.labels_pdf', [
            'product' => $product,
            'mode' => $mode,
            'copies' => $copies,
            'showCode' => $showCode,
            'qrDataUri' => $qrDataUri,
        ])->setPaper('a4', 'portrait');

        $suffix = $mode === 'qr_only' ? 'qr-seul' : 'etiquettes';
        $filename = preg_replace('/[^A-Za-z0-9_-]/', '_', $product->sku) . "-{$suffix}.pdf";

        return $pdf->stream($filename);
    }
}
