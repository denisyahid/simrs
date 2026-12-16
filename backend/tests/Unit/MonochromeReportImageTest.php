<?php

namespace Tests\Unit;

use App\Services\MonochromeReportImage;
use PHPUnit\Framework\TestCase;

class MonochromeReportImageTest extends TestCase
{
    public function testItGrayscalesAndDownsamplesAnEmbeddedImage()
    {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagecreatefromstring') || !function_exists('getimagesizefromstring')) {
            $this->markTestSkipped('The GD extension is required to process report images.');
        }

        $source = imagecreatetruecolor(12, 6);
        $red = imagecolorallocate($source, 240, 20, 20);
        imagefilledrectangle($source, 0, 0, 11, 5, $red);
        ob_start();
        imagepng($source);
        $sourceBytes = ob_get_clean();
        imagedestroy($source);

        $result = MonochromeReportImage::asDataUri(
            'data:image/png;base64,' . base64_encode($sourceBytes),
            4
        );

        $this->assertStringStartsWith('data:image/', $result);
        $processedBytes = base64_decode(substr($result, strpos($result, ',') + 1), true);
        $imageInfo = getimagesizefromstring($processedBytes);
        $image = imagecreatefromstring($processedBytes);
        $pixel = imagecolorat($image, 0, 0);
        $redChannel = ($pixel >> 16) & 0xff;
        $greenChannel = ($pixel >> 8) & 0xff;
        $blueChannel = $pixel & 0xff;
        imagedestroy($image);

        $this->assertSame(4, $imageInfo[0]);
        $this->assertSame(2, $imageInfo[1]);
        $this->assertLessThanOrEqual(2, abs($redChannel - $greenChannel));
        $this->assertLessThanOrEqual(2, abs($greenChannel - $blueChannel));
    }

    public function testItRejectsRemoteImageUrlsInsteadOfFetchingThem()
    {
        $this->expectException(\RuntimeException::class);

        MonochromeReportImage::asDataUri('https://images.invalid/report-logo.png');
    }

    public function testItGrayscalesSvgPaintColorsWithoutRemoteRequests()
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">'
            . '<rect width="10" height="10" fill="#ff0000" stroke="rgb(0, 0, 255)" />'
            . '<circle style="fill:#00ff00;stroke:#0000ff" />'
            . '</svg>';
        $result = MonochromeReportImage::asDataUri(
            'data:image/svg+xml;base64,' . base64_encode($svg)
        );
        $processedSvg = base64_decode(substr($result, strpos($result, ',') + 1), true);

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $result);
        $this->assertStringNotContainsString('#ff0000', $processedSvg);
        $this->assertStringContainsString('#4c4c4c', $processedSvg);
        $this->assertStringContainsString('rgb(29, 29, 29)', $processedSvg);
        $this->assertStringNotContainsString('#00ff00', $processedSvg);
        $this->assertStringContainsString('#969696', $processedSvg);
        $this->assertStringNotContainsString('#0000ff', $processedSvg);

        $uriEncodedResult = MonochromeReportImage::asDataUri('data:image/svg+xml,' . rawurlencode($svg));
        $uriEncodedSvg = base64_decode(substr($uriEncodedResult, strpos($uriEncodedResult, ',') + 1), true);
        $this->assertStringContainsString('#4c4c4c', $uriEncodedSvg);

        $rawSvgResult = MonochromeReportImage::asDataUri($svg);
        $rawSvg = base64_decode(substr($rawSvgResult, strpos($rawSvgResult, ',') + 1), true);
        $this->assertStringContainsString('#4c4c4c', $rawSvg);

        $bareBase64Result = MonochromeReportImage::asDataUri(base64_encode($svg));
        $bareBase64Svg = base64_decode(substr($bareBase64Result, strpos($bareBase64Result, ',') + 1), true);
        $this->assertStringContainsString('#4c4c4c', $bareBase64Svg);
    }
}
