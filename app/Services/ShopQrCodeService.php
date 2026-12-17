<?php

namespace App\Services;

use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Génération déterministe de codes QR (SVG vectoriel / PNG) pour les articles
 * de la boutique et l'appairage du scanner mobile.
 */
class ShopQrCodeService
{
    public function renderSvg(string $payload, int $scale = 6): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'scale' => $scale,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
        ]);

        return (new QRCode($options))->render($payload);
    }

    public function renderSvgDataUri(string $payload, int $scale = 6): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode($this->renderSvg($payload, $scale));
    }

    public function renderPngBinary(string $payload, int $scale = 8): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputBase64' => false,
            'scale' => $scale,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
        ]);

        return (new QRCode($options))->render($payload);
    }
}
