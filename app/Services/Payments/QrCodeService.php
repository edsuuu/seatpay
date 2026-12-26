<?php

declare(strict_types=1);

namespace App\Services\Payments;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

final readonly class QrCodeService
{
    /**
     * Sem a declaração XML, que não vale dentro do HTML.
     */
    public function svg(string $content): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240, 4), new SvgImageBackEnd)))->writeString($content);

        return mb_trim(mb_substr($svg, (int) mb_strpos($svg, '<svg')));
    }
}
