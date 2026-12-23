<?php

namespace Tests\Unit;

use App\Services\DoctorSignatureImage;
use App\Services\SalinanStampPdf;
use PHPUnit\Framework\TestCase;

class RekamMedisSalinanTest extends TestCase
{
    public function testTmButtonOpensSalinanOfFullMedicalRecordBesideOriginalRekamMedisButton(): void
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/tm/index.php');
        $this->assertNotFalse($source);

        $rmPos = strpos($source, '<i class="fas fa-file-medical-alt"></i> Rekam Medis');
        $salinanAnchorPos = strpos($source, 'target="_blank" rel="noopener noreferrer" class="btn-rekam-medis-salinan"');
        $salinanPos = strpos($source, '<i class="fas fa-copy"></i> Rekam Medis Salinan', $salinanAnchorPos !== false ? $salinanAnchorPos : 0);
        $resumePos = strpos($source, '<i class="fas fa-file-pdf"></i> Resume');
        $this->assertNotFalse($rmPos);
        $this->assertNotFalse($salinanAnchorPos);
        $this->assertNotFalse($salinanPos);
        $this->assertNotFalse($resumePos);
        $this->assertTrue($rmPos < $salinanPos);
        $this->assertTrue($salinanPos < $resumePos);

        $paramsBlock = $this->sliceBetween(
            $source,
            '$salinanNoreg = trim((string) ($row[\'noregistrasi\']',
            '$linkResume = \'\';'
        );
        $this->assertStringContainsString('http://192.168.22.251:8002/service/emr/cetak-salinan-rekam-medis?', $paramsBlock);
        $this->assertStringContainsString("'noregistrasi' => $salinanNoreg", $paramsBlock);
        $this->assertStringContainsString("'norec_pd' => $salinanNorecPd", $paramsBlock);
        $this->assertStringContainsString("'kdprofile' => $kdProfile", $paramsBlock);
        $this->assertStringContainsString("'token' => $token", $paramsBlock);

        $salinanHtmlBlock = $this->sliceBetween(
            $source,
            '<!-- Tombol Rekam Medis Salinan:',
            '<!-- Tombol Resume:'
        );
        $this->assertStringContainsString('target="_blank" rel="noopener noreferrer" class="btn-rekam-medis-salinan"', $salinanHtmlBlock);
        $this->assertStringContainsString('<i class="fas fa-copy"></i> Rekam Medis Salinan', $salinanHtmlBlock);

        // Tidak menggunakan token class btn-rekam-medis supaya JS SPRI/Rekam Medis asli tidak ikut terpanggil.
        $this->assertStringNotContainsString('class="btn-rekam-medis"', $salinanHtmlBlock);
    }

    private function sliceBetween($source, $startMarker, $endMarker)
    {
        $start = strpos($source, $startMarker);
        $this->assertNotFalse($start, 'Penanda awal tidak ditemukan: ' . $startMarker);
        $end = strpos($source, $endMarker, $start + strlen($startMarker));
        $this->assertNotFalse($end, 'Penanda akhir tidak ditemukan: ' . $endMarker);

        return substr($source, $start, $end - $start);
    }

    public function testSalinanRouteIsRegisteredInsideAuthenticatedServiceGroup(): void
    {
        $routes = file_get_contents(dirname(__DIR__, 2) . '/routes/web.php');
        $this->assertNotFalse($routes);

        $jwtGroup = strpos($routes, 'Route::middleware([\'jwt.auth\'])->prefix("service")');
        $controllerGroup = strpos($routes, 'Route::controller(ReportEMRCtrl::class)->group(function () {', $jwtGroup);
        $salinanRoute = strpos($routes, "Route::get('emr/cetak-salinan-rekam-medis', 'cetakSalinanRekamMedis');");
        $originalRoute = strpos($routes, "Route::get('emr/cetak-all-rekam-medis', 'cetakAllRekamMedis');");

        $this->assertNotFalse($jwtGroup);
        $this->assertNotFalse($controllerGroup);
        $this->assertNotFalse($salinanRoute);
        $this->assertNotFalse($originalRoute);
        $this->assertTrue($jwtGroup < $controllerGroup);
        $this->assertTrue($controllerGroup < $originalRoute);
        $this->assertTrue($originalRoute < $salinanRoute);
        $this->assertStringContainsString(
            "Route::get('emr/cetak-all-rekam-medis', 'cetakAllRekamMedis');\n            Route::get('emr/cetak-salinan-rekam-medis', 'cetakSalinanRekamMedis');",
            $routes
        );
    }

    public function testBundledSignaturePoolFromGoogleDriveLinkHas18FoldersOf100TransparentPngs(): void
    {
        $root = $this->poolRoot();
        $expectedFolders = [
            '01_dr_Dicky_Radiologi',
            '02_dr_Richard_Laboratorium',
            '03_dr_Yayu',
            '04_dr_Deden',
            '05_dr_Sandi',
            '06_dr_Asih',
            '07_dr_Ferry',
            '08_dr_Hendi',
            '09_dr_Neng',
            '10_dr_Kevin',
            '11_Nailah',
            '12_Reja',
            '13_Sylvana',
            '14_Nanda',
            '15_Atep',
            '16_Rizki',
            '17_Pandi',
            '18_Panji',
        ];

        $total = 0;
        foreach ($expectedFolders as $folder) {
            $dir = $root . '/' . $folder;
            $this->assertDirectoryExists($dir);
            $pngs = glob($dir . '/*.png') ?: [];
            $this->assertCount(100, $pngs, 'Folder ' . $folder . ' harus berisi 100 variasi ttd.');
            $total += count($pngs);
        }
        $this->assertSame(1800, $total);

        $hendiSample = $root . '/08_dr_Hendi/dr_Hendi_001_r01c01.png';
        $this->assertFileExists($hendiSample);
        $bytes = (string) file_get_contents($hendiSample);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($bytes, 0, 8));
        $this->assertSame(6, ord($bytes[25]), 'PNG tanda tangan harus punya kanal alpha (color type 6).');
    }

    public function testRandomSignaturesForDoctorComeOnlyFromThatDoctorsOwnFolder(): void
    {
        $hendiDir = realpath($this->poolRoot() . '/08_dr_Hendi');
        $this->assertNotFalse($hendiDir);

        // Contoh user: pada hasil/laporan operasi dr. Hendi biasanya ttd ke dr-hendi.png,
        // di Salinan memakai ttd random milik dr. Hendi dari folder 08_dr_Hendi.
        $picked = [];
        for ($i = 0; $i < 40; $i++) {
            $path = DoctorSignatureImage::randomSalinanPathForName('dr. Hendi, Sp.B');
            $this->assertNotNull($path);
            $this->assertSame($hendiDir, realpath(dirname((string) $path)));
            $this->assertMatchesRegularExpression('/^dr_Hendi_\d{3}_r\d{2}c\d{2}\.png$/', basename((string) $path));
            $picked[basename((string) $path)] = true;
        }
        $this->assertGreaterThan(5, count($picked), 'Pemilihan ttd random harus memberi variasi berbeda-beda.');

        $folderCases = [
            'dr. Hendi' => '08_dr_Hendi',
            'dr. Peri Hidayat' => '08_dr_Hendi',
            'dr. Dicky Radiologi' => '01_dr_Dicky_Radiologi',
            'dr. Richard' => '02_dr_Richard_Laboratorium',
            'dr. Yayu' => '03_dr_Yayu',
            'dr. Yanuar' => '03_dr_Yayu',
            'dr. Deden' => '04_dr_Deden',
            'dr. Sandi' => '05_dr_Sandi',
            'dr. Asih' => '06_dr_Asih',
            'dr. Ferry' => '07_dr_Ferry',
            'dr. Neng' => '09_dr_Neng',
            'dr. Kevin' => '10_dr_Kevin',
            'Nailah, A.Md.Kep' => '11_Nailah',
            'Reja' => '12_Reja',
            'Sylvana' => '13_Sylvana',
            'Nanda' => '14_Nanda',
            'Ananda, A.Md.A.K' => '14_Nanda',
            'Atep' => '15_Atep',
            'Rizki' => '16_Rizki',
            'Pandi' => '17_Pandi',
            'Panji' => '18_Panji',
        ];
        foreach ($folderCases as $name => $expectedFolder) {
            $this->assertSame($expectedFolder, DoctorSignatureImage::salinanPoolFolderForName($name), 'Nama: ' . $name);
        }

        // Orang yang tidak ada dalam 18 folder di link memakai perilaku ttd normal.
        $this->assertNull(DoctorSignatureImage::randomSalinanPathForName('Firdaus'));
        $this->assertNull(DoctorSignatureImage::randomSalinanPathForName('Adrina'));
        $this->assertNull(DoctorSignatureImage::randomSalinanPathForName('dr. Nama Lain Sama Sekali'));
    }

    public function testOriginalMedicalRecordSignaturesAreUntouchedByDefaultAndBySalinanMode(): void
    {
        $this->assertFalse(DoctorSignatureImage::isSalinanRandomPoolEnabled(), 'Mode ttd salinan harus nonaktif secara bawaan.');

        $sigSource = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/DoctorSignatureImage.php');
        $this->assertStringContainsString('private static $salinanPoolEnabled = false;', $sigSource);
        $this->assertStringContainsString('public static function disableSalinanRandomPool()', $sigSource);
        $this->assertStringContainsString("'hendi' => 'dr-hendi.png'", $sigSource);
        $this->assertStringContainsString("'sylvana' => 'dr-sandi.png'", $sigSource);
        $this->assertStringContainsString("public_path('img/doctor-signatures/' . $filename)", $sigSource);

        $emrSource = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Http/Controllers/EMR/ReportEMRCtrl.php');
        $this->assertStringContainsString('return $this->renderCombinedRekamMedisPdf($request, false);', $emrSource);
        $this->assertStringContainsString('return $this->renderCombinedRekamMedisPdf($request, true);', $emrSource);
        $this->assertStringContainsString('DoctorSignatureImage::enableSalinanRandomPool();', $emrSource);
        $this->assertStringContainsString('DoctorSignatureImage::disableSalinanRandomPool();', $emrSource);
        $this->assertStringContainsString('SalinanStampPdf::applyWatermark($mergedPdf, $pdfTempDirectory, $safeFilename);', $emrSource);
        $this->assertStringContainsString("'SALINAN-'", $emrSource);

        // Seluruh 5 koleksi EMR utama dan penunjang rekam medis lengkap tetap digabung.
        foreach ([
            'SuratPermintaanDirawat',
            'RujukanPasien',
            'laporanOperasi',
            'TriagePasienIGD',
            'AsesmenAwalMedisGawatDarurat',
            'appendBirthCertificatesForRegistration',
            'cetakHasilLabManualAll',
            'cetakExpertiseManual',
            'cetakBilling',
        ] as $needle) {
            $this->assertStringContainsString($needle, $emrSource);
        }

        // Template Laporan Operasi asli tidak diubah strukturnya; ia memanggil DoctorSignatureImage::forName.
        $operasiBlade = (string) file_get_contents(
            dirname(__DIR__, 2) . '/resources/views/report/emr/LaporanOperasi.blade.php'
        );
        $this->assertStringContainsString('DoctorSignatureImage::forName($laporanOperasiDokterNama)', $operasiBlade);
    }

    public function testCombinedPdfFilenameUsesSepNumberWithFallbacks(): void
    {
        $emrSource = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Http/Controllers/EMR/ReportEMRCtrl.php');

        // Nomor SEP pendaftaran dipakai sebagai nama file bila tersedia.
        $this->assertStringContainsString(
            '$sepNumber = $this->resolveSepNumberForCombinedPdfFilename($registration->norec, $kdProfile);',
            $emrSource
        );
        $this->assertStringContainsString(
            "            ? \$sepNumber\n            : 'rekam-medis-' . \$registration->noregistrasi;",
            $emrSource
        );

        // Lookup SEP: baris aktif pada profil ini diutamakan, lalu fallback ke
        // nomor SEP mana pun milik pendaftaran yang sama; baris kosong/placeholder
        // '-' tidak dipakai dan tanggal SEP kosong tidak mendahului yang bertanggal.
        $this->assertStringContainsString("NULLIF(BTRIM(pa.nosep), '') IS NOT NULL", $emrSource);
        $this->assertStringContainsString("BTRIM(pa.nosep) <> '-'", $emrSource);
        $this->assertStringContainsString("orderByRaw('pa.tglsep DESC NULLS LAST')", $emrSource);
        $this->assertStringContainsString(
            "            ->where('pa.statusenabled', true)\n            ->value('pa.nosep');",
            $emrSource
        );
        $this->assertStringContainsString('$sepNumber = $query->value(\'pa.nosep\');', $emrSource);

        // Karakter di luar nama file aman (misalnya '/' pada nomor SEP) menjadi '-'.
        $this->assertStringContainsString(
            "trim(preg_replace('/[^A-Za-z0-9_-]/', '-', \$filenameIdentifier), '-')",
            $emrSource
        );
        $this->assertStringContainsString("'SALINAN-' . \$safeFilename", $emrSource);
        $this->assertStringContainsString(
            "'Content-Disposition' => 'inline; filename=\"' . \$safeFilename . '.pdf\"'",
            $emrSource
        );

        // Judul internal PDF hasil watermark disamakan dengan nama file unduhan.
        $stampSource = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/SalinanStampPdf.php');
        $this->assertStringContainsString(
            'applyWatermark($pdfContents, $temporaryDirectory = null, $title = null)',
            $stampSource
        );
        $this->assertStringContainsString('$stamper->SetTitle($title);', $stampSource);
    }

    public function testSalinanStampPdfEmbedsWatermarkWithoutChangingPageCount(): void
    {
        if (!class_exists(\FPDF::class) || !class_exists(\setasign\Fpdi\Fpdi::class)) {
            $this->markTestSkipped('FPDF / FPDI dari composer vendor tidak tersedia di environment ini.');
        }

        $pdf = new \FPDF('P', 'mm');
        $pdf->SetMargins(0, 0, 0);
        $pdf->AddPage('P', 'A4');
        $pdf->SetFont('Arial', '', 12);
        $pdf->Text(20, 25, 'Dokumen uji salinan');
        $pdf->AddPage('L', 'A4');
        $pdf->SetFont('Arial', '', 12);
        $pdf->Text(20, 25, 'Halaman kedua lanskap');
        $raw = $pdf->Output('S');

        $this->assertIsString($raw);
        $stamped = SalinanStampPdf::applyWatermark($raw, sys_get_temp_dir());
        $this->assertIsString($stamped);
        $this->assertSame('%PDF-', substr($stamped, 0, 5));
        $this->assertGreaterThan(1000, strlen($stamped));

        // Salinan bercap juga harus bisa dihitung ulang halamannya (2 halaman, potrait & lanskap terjaga).
        $stamper = new SalinanStampPdf('P', 'mm');
        $tmp = tempnam(sys_get_temp_dir(), 'salinan-test-');
        $this->assertNotFalse($tmp);
        try {
            file_put_contents($tmp, $stamped);
            $count = $stamper->setSourceFile($tmp);
            $this->assertSame(2, $count);
            $tpl1 = $stamper->importPage(1);
            $size1 = $stamper->getTemplateSize($tpl1);
            $this->assertEqualsWithDelta(210.0, (float) $size1['width'], 1.0);
            $this->assertEqualsWithDelta(297.0, (float) $size1['height'], 1.0);
        } finally {
            @unlink($tmp);
        }
    }

    private function poolRoot(): string
    {
        return dirname(__DIR__, 2) . '/resources/ttd-salinan';
    }
}
