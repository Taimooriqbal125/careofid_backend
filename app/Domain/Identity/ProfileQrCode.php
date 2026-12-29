<?php
declare(strict_types=1);
namespace CareOfID\Domain\Identity;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QRMarkupSVG;
use RuntimeException;
final class ProfileQrCode
{
    public function svg(string $url, string $displayCoid): string
    {
        $probe = new QRCode(new QROptions(['eccLevel' => 'H']));
        $coreSize = $probe->getQRMatrix($url)->getSize();
        $logoModules = max(7, (int) floor($coreSize * 0.25));
        if ($logoModules % 2 === 0) {
            $logoModules--;
        }

        $svg = (new QRCode(new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'eccLevel' => 'H',
            'addQuietzone' => true,
            'quietzoneSize' => 4,
            'addLogoSpace' => true,
            'logoSpaceWidth' => $logoModules,
            'logoSpaceHeight' => $logoModules,
        ])))->render($url);

        if (!preg_match('/viewBox="0 0 (\d+) (\d+)"/', $svg, $size) || !preg_match('/<svg[^>]*>(.*)<\/svg>/s', $svg, $contents)) {
            throw new RuntimeException('Generated QR SVG could not be composed.');
        }
        $width = (int) $size[1];
        $header = 4.25;
        $footer = 4.25;
        $logoSize = $width * 0.25;
        $logoX = ($width - $logoSize) / 2;
        $logoY = $header + (($width - $logoSize) / 2);
        $logo = false;
        $logoPaths = [
            dirname(__DIR__, 3) . '/public/assets/careofid-logo.png',
            dirname(__DIR__, 4) . '/public_html/assets/careofid-logo.png',
        ];
        foreach ($logoPaths as $logoPath) {
            if (is_file($logoPath)) {
                $logo = file_get_contents($logoPath);
                break;
            }
        }
        if (!is_string($logo)) {
            throw new RuntimeException('CareOfID QR logo is unavailable.');
        }
        $encodedLogo = base64_encode($logo);
        $urlLabel = htmlspecialchars($url, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $coidLabel = htmlspecialchars('COID: '.$displayCoid, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $totalHeight = $width + $header + $footer;
        $captionSize = $this->fitFontSize('COID: '.$displayCoid, $width);
        $urlSize = $this->fitFontSize($url, $width);
        $footerBaseline = $header + $width + 3;
        $center = $width / 2;
        $widthMinusBorder = $width - 0.5;
        $heightMinusBorder = $totalHeight - 0.5;

        return <<<SVG
<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" role="img" aria-labelledby="title description" viewBox="0 0 {$width} {$totalHeight}">
<title id="title">COID Profile QR code</title>
<desc id="description">Scan to open {$urlLabel}</desc>
<rect width="{$width}" height="{$totalHeight}" fill="#fff"/>
<text x="{$center}" y="3" text-anchor="middle" font-family="Arial, sans-serif" font-size="{$captionSize}" font-weight="600" fill="#13233a">{$coidLabel}</text>
<svg x="0" y="{$header}" width="{$width}" height="{$width}" viewBox="0 0 {$width} {$width}">{$contents[1]}</svg>
<image x="{$logoX}" y="{$logoY}" width="{$logoSize}" height="{$logoSize}" href="data:image/png;base64,{$encodedLogo}" xlink:href="data:image/png;base64,{$encodedLogo}" preserveAspectRatio="xMidYMid meet"/>
<text x="{$center}" y="{$footerBaseline}" text-anchor="middle" font-family="Arial, sans-serif" font-size="{$urlSize}" font-weight="500" fill="#13233a">{$urlLabel}</text>
<rect id="qr-frame" x="0.25" y="0.25" width="{$widthMinusBorder}" height="{$heightMinusBorder}" fill="none" stroke="#000" stroke-width="0.5"/>
</svg>
SVG;
    }

    private function fitFontSize(string $text, int $width): string
    {
        $characters = max(1, mb_strlen($text));
        $size = min(3.0, max(1.15, ($width - 3) / ($characters * 0.58)));
        return number_format($size, 2, '.', '');
    }
}
