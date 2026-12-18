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

    public function testBirthCertificateKeepsCombinedMonochromeAndUsesCompressedReportAssets()
    {
        $emrController = $this->readBackendFile('app/Http/Controllers/EMR/ReportEMRCtrl.php');
        $birthController = $this->readBackendFile('app/Http/Controllers/Laporan/LaporanKeteranganLahirCtrl.php');
        $imageService = $this->readBackendFile('app/Services/ReportImageDataUri.php');
        $signatureResolver = $this->readBackendFile('app/Services/DoctorSignatureImage.php');
        $view = $this->readBackendFile('resources/views/report/registrasi/surat-keterangan-lahir.blade.php');

        $this->assertStringContainsString("'yanuar' => 'dr-yayu.png'", $signatureResolver);
        $this->assertStringContainsString("'monochrome' => true", $emrController);
        $this->assertStringContainsString("'img/skl-lakik-report-bw.jpg'", $birthController);
        $this->assertStringContainsString("'img/skl-cewek-report-bw.jpg'", $birthController);
        $this->assertStringContainsString("'img/logo-rs-report-bw.png'", $birthController);
        $this->assertStringContainsString('MonochromeReportImage::asDataUri($signatureImage, 260)', $birthController);
        $this->assertStringContainsString('ReportImageDataUri::optimize($signatureImage, 260)', $birthController);
        $this->assertStringContainsString('public static function optimize($source, $maxDimension = 1200, $quality = 84)', $imageService);
        $this->assertStringContainsString('imagesavealpha($image, true);', $imageService);
        $this->assertStringContainsString('src="{{ $logoImage ?? \'img/logo-rs.png\' }}"', $view);
        $this->assertStringContainsString('max-width: 64pt;', $view);
        $this->assertStringContainsString('max-height: 3cm;', $view);
        $this->assertSame(2, substr_count($birthController, '->size(100)'));
        $this->assertStringContainsString('width: 100px;', $view);
        $this->assertStringContainsString('page-break-inside: avoid;', $view);
        $this->assertStringContainsString('size: A4 portrait;', $view);
        $this->assertStringNotContainsString('media="print"', $view);
        $this->assertStringNotContainsString('padding: 50px', $view);
        $this->assertStringNotContainsString('asset(\'css/style.css\')', $view);

        foreach (['skl-lakik-report.jpg', 'skl-cewek-report.jpg', 'skl-lakik-report-bw.jpg', 'skl-cewek-report-bw.jpg'] as $assetName) {
            $assetPath = dirname(__DIR__, 2) . '/public/img/' . $assetName;
            $sourceName = strpos($assetName, 'cewek') !== false ? 'skl-cewek.png' : 'skl-lakik.png';
            $sourcePath = dirname(__DIR__, 2) . '/public/img/' . $sourceName;
            $this->assertFileExists($assetPath);
            $this->assertLessThan(filesize($sourcePath), filesize($assetPath), $assetName . ' should be smaller than its PNG source.');
        }
    }

    public function testAttendantNameAndRolesStayBelowTheBarcodeAndSignatureHasItsOwnAnchor()
    {
        $view = $this->readBackendFile('resources/views/report/registrasi/surat-keterangan-lahir.blade.php');
        $qrColumn = strpos($view, 'class="birth-report-qr-cell"');
        $qrCode = strpos($view, 'class="birth-report-qrcode"', $qrColumn);
        $doctorDetails = strpos($view, 'class="birth-report-doctor-details"', $qrCode);
        $doctorName = strpos($view, '{{ $dataLahir->dokterPenolong }}', $doctorDetails);
        $attendantRole = strpos($view, 'Penolong Persalinan', $doctorDetails);
        $englishRole = strpos($view, 'Attending physician', $doctorDetails);
        $signatureCell = strpos($view, 'class="birth-report-doctor-signature-cell"', $englishRole);
        $signatureImage = strpos($view, 'class="birth-report-doctor-signature"', $signatureCell);

        $this->assertNotFalse($qrColumn);
        $this->assertNotFalse($qrCode);
        $this->assertNotFalse($doctorDetails);
        $this->assertNotFalse($doctorName);
        $this->assertNotFalse($attendantRole);
        $this->assertNotFalse($englishRole);
        $this->assertNotFalse($signatureCell);
        $this->assertNotFalse($signatureImage);
        $this->assertTrue($qrColumn < $qrCode && $qrCode < $doctorDetails);
        $this->assertTrue($doctorName < $attendantRole && $attendantRole < $englishRole && $englishRole < $signatureCell);

        $signatureCellStyles = $this->extractCssRule($view, '.birth-report-doctor-signature-cell');
        $signatureStyles = $this->extractCssRule($view, '.birth-report-doctor-signature');
        $this->assertMatchesRegularExpression('/height\s*:\s*3cm\s*;/i', $signatureCellStyles);
        $this->assertMatchesRegularExpression('/vertical-align\s*:\s*top/i', $signatureCellStyles);
        $this->assertMatchesRegularExpression('/position\s*:\s*static\s*;/i', $signatureStyles);
        $this->assertMatchesRegularExpression('/max-height\s*:\s*3cm\s*;/i', $signatureStyles);
    }

    public function testTmIndexExcludesOnlyByNyBabiesWithoutAValidSep()
    {
        $indexPath = dirname(__DIR__, 3) . '/tm/index.php';
        $this->assertFileExists($indexPath);
        $index = file_get_contents($indexPath);
        $this->assertNotFalse($index);

        $this->assertStringContainsString('ps.isbayi IS TRUE', $index);
        $this->assertStringContainsString("COALESCE(ps.namapasien, '') ILIKE '%By Ny%'", $index);
        $this->assertStringContainsString("AND NOT EXISTS (\n          SELECT 1\n          FROM pemakaianasuransi_t baby_sep", $index);
        $this->assertStringContainsString("UPPER(BTRIM(baby_sep.nosep)) NOT IN ('-', 'NULL', 'N/A')", $index);
        $this->assertStringContainsString('NULLIF(BTRIM(baby_sep.nosep), \'\') IS NOT NULL', $index);
    }

    private function extractCssRule($source, $selector)
    {
        $quotedSelector = preg_quote($selector, '/');
        $this->assertSame(1, preg_match('/' . $quotedSelector . '\\s*\\{([^}]*)\\}/s', $source, $matches));

        return $matches[1];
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
