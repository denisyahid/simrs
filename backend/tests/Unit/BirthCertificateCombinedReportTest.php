<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class BirthCertificateCombinedReportTest extends TestCase
{
    public function testCombinedRecordAddsTheBirthCertificateAtTheSpriSlotForTheCurrentBaby()
    {
        $controller = $this->readBackendFile('app/Http/Controllers/EMR/ReportEMRCtrl.php');

        $this->assertStringContainsString(
            "->select('pd.norec', 'pd.noregistrasi', 'pd.nocmfk', 'ps.nocm', 'kb.name as bangsa')",
            $controller
        );

        $loopStart = strpos($controller, 'foreach ($emrCollections as $collection)');
        $this->assertNotFalse($loopStart);
        $spriPdfPosition = strpos(
            $controller,
            '$this->appendCombinedPdf($pdfMerger, $emrPdf, $collection, $combinedPdfTempPaths)',
            $loopStart
        );
        $birthCertificatePosition = strpos(
            $controller,
            '$pdfCount += $this->appendBirthCertificatesForRegistration(',
            $loopStart
        );
        $this->assertNotFalse($spriPdfPosition);
        $this->assertNotFalse($birthCertificatePosition);
        $this->assertTrue($spriPdfPosition < $birthCertificatePosition);

        $loopEnd = strpos($controller, '// Death certificates', $loopStart);
        $this->assertNotFalse($loopEnd);
        $emrLoop = substr($controller, $loopStart, $loopEnd - $loopStart);
        $this->assertStringContainsString('if ($collection === \'SuratPermintaanDirawat\')', $emrLoop);
        $this->assertStringNotContainsString('continue;', $emrLoop);

        $birthCertificateHelper = $this->extractMethod(
            $controller,
            'private function appendBirthCertificatesForRegistration',
            'private function findEligibleNewbornBillingRegistrations'
        );
        $this->assertStringContainsString('->where(\'kl.nocmfk\', $registration->nocmfk)', $birthCertificateHelper);
        $this->assertStringContainsString('->where(\'kl.statusenabled\', true)', $birthCertificateHelper);
        $this->assertStringContainsString('\'norec\' => $birthCertificate->norec', $birthCertificateHelper);
        $this->assertStringContainsString(
            '->cetakKelahiran(new Request($birthCertificateParams))',
            $birthCertificateHelper
        );
    }

    public function testBirthCertificateUsesTheExactSelectedCertificateAndReturnsItsPdfForMerging()
    {
        $controller = $this->readBackendFile('app/Http/Controllers/Laporan/LaporanKeteranganLahirCtrl.php');

        $this->assertStringContainsString('if ($r->filled(\'norec\'))', $controller);
        $this->assertStringContainsString('$dataLahirQuery->where(\'kl.norec\', $r->get(\'norec\'));', $controller);
        $this->assertStringContainsString('return $combinedPdf ? $pdf : $pdf->stream();', $controller);
        $this->assertStringContainsString('abort(404, \'Surat keterangan lahir tidak ditemukan.\');', $controller);
    }

    public function testCombinedBirthCertificateImagesAreGrayscaledAndSignatureIsSmaller()
    {
        $emrController = $this->readBackendFile('app/Http/Controllers/EMR/ReportEMRCtrl.php');
        $birthController = $this->readBackendFile('app/Http/Controllers/Laporan/LaporanKeteranganLahirCtrl.php');
        $view = $this->readBackendFile('resources/views/report/registrasi/surat-keterangan-lahir.blade.php');

        $this->assertStringContainsString("'monochrome' => true", $emrController);
        $this->assertStringContainsString('MonochromeReportImage::asDataUri(public_path($background), 1400)', $birthController);
        $this->assertStringContainsString('MonochromeReportImage::asDataUri(public_path($logoImage), 400)', $birthController);
        $this->assertStringContainsString('MonochromeReportImage::asDataUri($doctorSignatureImage, 420)', $birthController);
        $this->assertStringContainsString('src="{{ $logoImage ?? \'img/logo-rs.png\' }}"', $view);
        $this->assertStringContainsString('max-width: 90px;', $view);
        $this->assertStringContainsString('max-height: 45px;', $view);
    }

    private function readBackendFile($relativePath)
    {
        $path = dirname(__DIR__, 2) . '/' . $relativePath;
        $this->assertFileExists($path);

        $contents = file_get_contents($path);
        $this->assertNotFalse($contents);

        return $contents;
    }

    private function extractMethod($source, $startMarker, $endMarker)
    {
        $start = strpos($source, $startMarker);
        $this->assertNotFalse($start);

        $end = strpos($source, $endMarker, $start);
        $this->assertNotFalse($end);

        return substr($source, $start, $end - $start);
    }
}
