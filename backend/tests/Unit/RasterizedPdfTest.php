<?php

namespace Tests\Unit;

use App\Services\RasterizedPdf;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class RasterizedPdfTest extends TestCase
{
    public function testConvertsEachPageIntoOneImageAndRemovesSelectableText()
    {
        if (!RasterizedPdf::isAvailable()) {
            $this->markTestSkipped('Ghostscript and FPDF are required for the rasterization integration test.');
        }

        $sentinel = 'RASTERIZED_PDF_TEXT_LAYER_SENTINEL_71A9';
        $sourcePdf = new \FPDF('P', 'mm', 'A4');
        $sourcePdf->SetCompression(false);
        for ($page = 0; $page < 2; $page++) {
            $sourcePdf->AddPage();
            $sourcePdf->SetFont('Arial', '', 12);
            $sourcePdf->Text(20, 20, $sentinel);
        }
        $sourceContents = $sourcePdf->Output('S');
        $this->assertStringContainsString($sentinel, $sourceContents);

        $imageOnlyPdf = RasterizedPdf::convertContents($sourceContents);
        $this->assertStringStartsWith('%PDF-', $imageOnlyPdf);
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page\b/', $imageOnlyPdf));
        $this->assertSame(2, preg_match_all('/\/Subtype\s*\/Image\b/', $imageOnlyPdf));
        $this->assertStringNotContainsString($sentinel, $imageOnlyPdf);
    }

    public function testRejectsNonPdfInput()
    {
        $this->expectException(RuntimeException::class);
        RasterizedPdf::convertContents('this is not a PDF');
    }
}
