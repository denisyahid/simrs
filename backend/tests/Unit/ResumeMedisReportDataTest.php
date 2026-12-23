<?php

namespace Tests\Unit;

use App\Services\ResumeMedisReportData;
use PHPUnit\Framework\TestCase;

class ResumeMedisReportDataTest extends TestCase
{
    public function testRegistrationDatesOverrideTheStaleMongoSnapshotWithoutLosingOtherFields()
    {
        $data = [
            'registrasi' => [
                'tglregistrasi' => '2026-12-09 06:12:07',
                'tglpulang' => '2026-12-11 01:12:05',
                'namaruangan' => 'LILY Kamar 3',
            ],
        ];
        $registration = (object) [
            'tglregistrasi' => '2026-12-09 06:12:58',
            'tglpulang' => '2026-12-11 01:12:05',
        ];

        $result = ResumeMedisReportData::withAuthoritativeRegistrationDates($data, $registration);

        $this->assertSame('2026-12-09 06:12:58', $result['registrasi']['tglregistrasi']);
        $this->assertSame('2026-12-11 01:12:05', $result['registrasi']['tglpulang']);
        $this->assertSame('LILY Kamar 3', $result['registrasi']['namaruangan']);
        $this->assertSame('2026-12-09 06:12:07', $data['registrasi']['tglregistrasi']);
    }

    public function testNoRegistrationLeavesTheReportDataUnchanged()
    {
        $data = ['registrasi' => ['tglregistrasi' => '2026-12-09 06:12:07']];

        $this->assertSame($data, ResumeMedisReportData::withAuthoritativeRegistrationDates($data, null));
    }

    public function testAuthoritativeDatesPreserveMongoDocumentObjects()
    {
        $data = new \ArrayObject([
            'registrasi' => new \ArrayObject([
                'tglregistrasi' => '2026-12-09 06:12:07',
                'namaruangan' => 'LILY Kamar 3',
            ]),
        ]);
        $registration = (object) [
            'tglregistrasi' => '2026-12-09 06:12:58',
            'tglpulang' => '2026-12-11 01:12:05',
        ];

        $result = ResumeMedisReportData::withAuthoritativeRegistrationDates($data, $registration);

        $this->assertSame('2026-12-09 06:12:58', $result['registrasi']['tglregistrasi']);
        $this->assertSame('2026-12-11 01:12:05', $result['registrasi']['tglpulang']);
        $this->assertSame('LILY Kamar 3', $result['registrasi']['namaruangan']);
    }

    public function testReportTemplateMatchesTheInpatientReferenceLayout()
    {
        $repositoryRoot = dirname(__DIR__, 3);
        $view = file_get_contents($repositoryRoot . '/backend/resources/views/report/emr/resumeMedis.blade.php');

        $this->assertNotFalse($view);
        $this->assertStringContainsString('RESUME MEDIS RAWAT INAP', $view);
        $this->assertStringContainsString("date('d/m/Y H:i:s'", $view);
        $this->assertStringContainsString('Cara Masuk :', $view);
        $this->assertStringContainsString('Perkembangan setelah perawatan', $view);
        $this->assertStringContainsString('Tindakan Dokter :', $view);
        $this->assertStringContainsString("'Sanationam' => 'prognosisAdSanationam'", $view);
        $this->assertStringContainsString('Prognosis Ad. {{ $prognosisType }}', $view);
        $this->assertStringNotContainsString('Hasil Konsultasi', $view);
        $this->assertStringNotContainsString('Lembar 1 : Pasien', $view);
        $this->assertStringNotContainsString("date('d/m/Y h:m:s'", $view);
    }

    public function testResumeTemplateUsesReferenceTypographyBordersAndAnEmbeddedSignatureImage()
    {
        $repositoryRoot = dirname(__DIR__, 3);
        $view = file_get_contents($repositoryRoot . '/backend/resources/views/report/emr/resumeMedis.blade.php');
        $controller = file_get_contents($repositoryRoot . '/backend/app/Http/Controllers/EMR/ReportEMRCtrl.php');

        $this->assertNotFalse($view);
        $this->assertNotFalse($controller);
        $this->assertStringContainsString("font-family: 'Times New Roman', Times, serif;", $view);
        $this->assertStringContainsString('font-size: 10.5pt;', $view);
        $this->assertStringContainsString('font-size: 12pt;', $view);
        $this->assertStringContainsString('font-size: 15pt;', $view);
        $this->assertStringContainsString('class="resume-header"', $view);
        $this->assertStringContainsString('class="section-table"', $view);
        $this->assertStringContainsString('class="diagnosis-table"', $view);
        $this->assertStringContainsString('class="procedure-table"', $view);
        $this->assertStringContainsString('src="data:image/png;base64,{{ $tte }}"', $view);
        $this->assertStringContainsString('class="doctor-signature-qr"', $view);
        $this->assertStringContainsString('alt="Kode QR tanda tangan elektronik dokter"', $view);
        $this->assertStringContainsString("\$canvasPNG->setSize(\$collection === 'resumeMedis' ? 140 : 130);", $controller);
    }

    public function testResumeEmbedsTheMonochromeLogoAndDoctorSignatureImage()
    {
        $repositoryRoot = dirname(__DIR__, 3);
        $view = file_get_contents($repositoryRoot . '/backend/resources/views/report/emr/resumeMedis.blade.php');
        $controller = file_get_contents($repositoryRoot . '/backend/app/Http/Controllers/EMR/ReportEMRCtrl.php');

        $this->assertNotFalse($view);
        $this->assertNotFalse($controller);
        $this->assertFileExists($repositoryRoot . '/backend/public/img/logo-rs-report-bw.png');
        $this->assertStringContainsString(
            "ReportImageDataUri::fromPath(public_path('img/logo-rs-report-bw.png'))",
            $view
        );
        $this->assertStringContainsString('@if (!empty($doctorSignatureImage) && !empty($resumeDoctorSignaturePlacement))', $view);
        $this->assertStringContainsString('src="{{ $doctorSignatureImage }}"', $view);
        $this->assertStringContainsString('class="doctor-signature-scan"', $view);
        $this->assertStringContainsString('alt="Tanda tangan dokter"', $view);
        $this->assertStringContainsString("->table('TandaTangan')", $controller);
        $this->assertStringContainsString('private function embedResumeDoctorSignature', $controller);
        $this->assertStringContainsString("'doctorSignatureImage' => \$resumeDoctorSignatureImage", $controller);
        $this->assertStringNotContainsString('src="{{ $doctorSignaturePath }}"', $view);
    }

    public function testResumeUsesRandomSignatureFromSignersHundredImagePoolWithRealSignatureFallback()
    {
        $repositoryRoot = dirname(__DIR__, 3);
        $controller = file_get_contents($repositoryRoot . '/backend/app/Http/Controllers/EMR/ReportEMRCtrl.php');
        $this->assertNotFalse($controller);

        // Resume selalu mencoba varian acak dari 100 gambar milik dokter
        // (pool public/img/doctor-signatures-v2), tidak lagi digerbang oleh
        // flag demo Rekam Medis 2.
        $this->assertStringContainsString(
            '$resumeDoctorSignatureImage = DoctorSignatureVariantImage::forName($resumeDoctorName);',
            $controller
        );
        $this->assertStringContainsString(
            '$usingResumeSignatureVariant = !empty($resumeDoctorSignatureImage);',
            $controller
        );
        $this->assertStringContainsString(
            '$resumeDoctorSignaturePlacement = $usingResumeSignatureVariant',
            $controller
        );
        $this->assertStringContainsString(
            '? $this->randomResumeDoctorSignaturePlacementOnQr($resumeDoctorSignatureImage, $resumeDoctorName)',
            $controller
        );

        // Dokter di luar pool tetap memakai tanda tangan aslinya sebagai fallback.
        $this->assertStringContainsString(
            '$resumeDoctorSignatureImage = $this->embedResumeDoctorSignature(',
            $controller
        );

        $resumeBlockStart = strpos($controller, "if (\$collection === 'resumeMedis' && !empty(\$data)) {");
        $this->assertNotFalse($resumeBlockStart);
        $resumeBlock = substr($controller, $resumeBlockStart, 4000);
        $this->assertStringContainsString('DoctorSignatureVariantImage::forName($resumeDoctorName)', $resumeBlock);
        $this->assertStringNotContainsString(
            'if ($this->useRekamMedis2DemoSignatureVariants) {' . "\n                \$resumeDoctorSignatureImage = DoctorSignatureVariantImage::forName",
            $resumeBlock
        );
    }

    public function testResumeDoctorSignatureOverlapsBarcodeByOnlyThirtyPercentOnRightEdge()
    {
        $repositoryRoot = dirname(__DIR__, 3);
        $view = file_get_contents($repositoryRoot . '/backend/resources/views/report/emr/resumeMedis.blade.php');
        $controller = file_get_contents($repositoryRoot . '/backend/app/Http/Controllers/EMR/ReportEMRCtrl.php');

        $this->assertNotFalse($view);
        $this->assertNotFalse($controller);

        $layoutStart = strpos($view, '<div class="doctor-signature-layout">');
        $this->assertNotFalse($layoutStart);
        $layoutEnd = strpos($view, '</div>', $layoutStart);
        $this->assertNotFalse($layoutEnd);
        $layoutMarkup = substr($view, $layoutStart, $layoutEnd - $layoutStart);

        $qrPosition = strpos($layoutMarkup, 'class="doctor-signature-qr"');
        $overlayPosition = strpos($layoutMarkup, 'class="doctor-signature-overlay"');
        $signaturePosition = strpos($layoutMarkup, 'class="doctor-signature-scan"');
        $this->assertNotFalse($qrPosition);
        $this->assertNotFalse($overlayPosition);
        $this->assertNotFalse($signaturePosition);
        $this->assertLessThan($overlayPosition, $qrPosition, 'The QR is rendered before the floating signature layer.');
        $this->assertLessThan($signaturePosition, $overlayPosition, 'The signature image sits inside its overlay layer.');

        $this->assertMatchesRegularExpression(
            '/\.doctor-signature-layout\s*\{[^}]*position:\s*relative;[^}]*width:\s*105pt;[^}]*height:\s*105pt;[^}]*margin:\s*0\s+auto;[^}]*overflow:\s*visible;/s',
            $view
        );
        $this->assertMatchesRegularExpression(
            '/\.doctor-signature-qr\s*\{[^}]*position:\s*absolute;[^}]*z-index:\s*1;[^}]*top:\s*0;[^}]*left:\s*0;[^}]*width:\s*105pt;[^}]*height:\s*105pt;/s',
            $view
        );
        $this->assertMatchesRegularExpression(
            '/\.doctor-signature-overlay\s*\{[^}]*position:\s*absolute;[^}]*z-index:\s*3;/s',
            $view
        );
        $this->assertMatchesRegularExpression(
            '/\.doctor-signature-scan\s*\{[^}]*position:\s*absolute;[^}]*z-index:\s*3;/s',
            $view
        );
        $this->assertStringContainsString('left:{{ $resumeDoctorSignaturePlacement[\'left\'] }}pt;', $layoutMarkup);
        $this->assertStringContainsString('top:{{ $resumeDoctorSignaturePlacement[\'top\'] }}pt;', $layoutMarkup);
        $this->assertStringContainsString('width:{{ $resumeDoctorSignaturePlacement[\'width\'] }}pt;', $layoutMarkup);
        $this->assertStringContainsString('height:{{ $resumeDoctorSignaturePlacement[\'height\'] }}pt;', $layoutMarkup);
        $this->assertStringContainsString('rotate({{ $resumeDoctorSignaturePlacement[\'rotation\'] }}deg)', $layoutMarkup);
        $this->assertStringContainsString('$qrLeft = 0', $controller);
        $this->assertStringContainsString('$targetArea = $qrSize * $qrSize * 0.24', $controller);
        $this->assertStringContainsString('$signatureScale = 1.5', $controller);
        $this->assertStringContainsString('112.5 / $signatureWidth', $controller);
        $this->assertStringContainsString('82.5 / $signatureHeight', $controller);
        // Tanda tangan asli: hanya 30% lebar (rotasi) ttd yang menimpa barcode
        // pada tepi kanannya; sisanya berada di samping barcode.
        $this->assertStringContainsString('$overlapWidth = $rotatedWidth * 0.30;', $controller);
        $this->assertStringContainsString('$signatureLeft = round($qrLeft + $qrSize - $overlapWidth, 2);', $controller);
        $this->assertStringNotContainsString('$signatureLeft = round($qrLeft + $overlap + $shiftRight', $controller);
        // Varian acak (ttd 100 variasi) memakai aturan 30% yang sama.
        $this->assertStringContainsString('$overlapWidth = $signatureWidth * 0.30;', $controller);
        $this->assertStringContainsString('$left = $qrSize - $overlapWidth;', $controller);
        $this->assertStringContainsString("'top' => round(($qrSize - $signatureHeight) / 2 + random_int(-8, 8), 2)", $controller);
        $this->assertStringContainsString('random_int(-8, 8)', $controller);
        $this->assertStringContainsString('randomResumeDoctorSignaturePlacement($resumeDoctorSignatureImage)', $controller);
        $this->assertStringContainsString("'resumeDoctorSignaturePlacement' => \$resumeDoctorSignaturePlacement", $controller);
        $this->assertStringContainsString('new ErrorCorrectionLevelHigh', $controller);
    }

    public function testResumePdfIsFlattenedToPageImagesBeforeStreaming()
    {
        $repositoryRoot = dirname(__DIR__, 3);
        $controller = file_get_contents($repositoryRoot . '/backend/app/Http/Controllers/EMR/ReportEMRCtrl.php');

        $this->assertNotFalse($controller);
        $this->assertStringContainsString('use App\\Services\\RasterizedPdf;', $controller);
        $this->assertStringContainsString("if (\$collection === 'resumeMedis')", $controller);
        $this->assertStringContainsString('RasterizedPdf::convertContents($pdf->output())', $controller);
        $this->assertStringContainsString("'Content-Type' => 'application/pdf'", $controller);
        $this->assertStringContainsString('filename="resume-medis.pdf"', $controller);
        $this->assertStringContainsString('return $combinedPdf ? $imageOnlyPdf : response($imageOnlyPdf, 200, [', $controller);
        $this->assertStringContainsString('elseif (is_string($result))', $controller);
    }

    public function testResumePrintPassesTheLoadedMongoRecordIdToTheGenericReport()
    {
        $repositoryRoot = dirname(__DIR__, 3);
        $resumePage = file_get_contents($repositoryRoot . '/frontend-v2/src/pages/module/emr/profile-pasien/page-emr/resume-medis.vue');
        $button = file_get_contents($repositoryRoot . '/frontend-v2/src/pages/module/emr/profile-pasien/page-emr-plugins/button-emr.vue');
        $controller = file_get_contents($repositoryRoot . '/backend/app/Http/Controllers/EMR/ReportEMRCtrl.php');

        $this->assertNotFalse($resumePage);
        $this->assertNotFalse($button);
        $this->assertNotFalse($controller);
        $this->assertStringContainsString(':ID="input.id"', $resumePage);
        $this->assertStringContainsString(':ID_EMR="input.id"', $resumePage);
        $this->assertStringContainsString('let id = props.ID ? `&id=${props.ID}` : \'\'', $button);
        $this->assertStringContainsString('let emrid = props.ID ? `&emrid=${props.ID_EMR}` : \'\'', $button);
        $this->assertStringContainsString('->where(\'id\', $r[\'id\'])', $controller);
        $this->assertStringContainsString('->where(\'id\', $r[\'emrid\'])', $controller);
    }

    public function testDatabaseProcedureNamesAreMappedToDoctorActions()
    {
        $this->assertFalse(ResumeMedisReportData::hasProcedureDetails([['no' => 1]]));
        $this->assertTrue(ResumeMedisReportData::hasProcedureDetails([
            ['ketTindakanDokter' => 'Eksisi'],
        ]));
        $this->assertTrue(ResumeMedisReportData::hasProcedureDetails([
            ['diagnosaIcd9' => ['label' => '85.21--Eksisi lokal lesi mama']],
        ]));

        $mapped = ResumeMedisReportData::mapProcedureRows([
            (object) [
                'keterangantindakan' => 'Eksisi',
                'kddiagnosatindakan' => '',
                'namadiagnosatindakan' => '',
            ],
            (object) [
                'keterangantindakan' => '',
                'kddiagnosatindakan' => '85.21',
                'namadiagnosatindakan' => 'Eksisi lokal lesi mama',
            ],
            (object) [
                'keterangantindakan' => '',
                'kddiagnosatindakan' => '',
                'namadiagnosatindakan' => '',
            ],
        ]);

        $this->assertCount(2, $mapped);
        $this->assertSame('Eksisi', $mapped[0]['ketTindakanDokter']);
        $this->assertArrayNotHasKey('diagnosaIcd9', $mapped[0]);
        $this->assertSame('Eksisi lokal lesi mama', $mapped[1]['ketTindakanDokter']);
        $this->assertSame('85.21--Eksisi lokal lesi mama', $mapped[1]['diagnosaIcd9']['label']);
    }

    public function testSqlProcedureDescriptionFillsAnIncompleteMongoRowWithoutDuplicatingIt()
    {
        $mongoDetails = [
            [
                'ketTindakanDokter' => '',
                'diagnosaIcd9' => ['label' => '85.21--Eksisi lokal lesi mama'],
            ],
        ];
        $databaseRows = [
            (object) [
                'keterangantindakan' => 'Eksisi',
                'kddiagnosatindakan' => '85.21',
                'namadiagnosatindakan' => 'Eksisi lokal lesi mama',
            ],
        ];

        $merged = ResumeMedisReportData::mergeProcedureRows($mongoDetails, $databaseRows);

        $this->assertCount(1, $merged);
        $this->assertSame('Eksisi', $merged[0]['ketTindakanDokter']);
        $this->assertSame('85.21--Eksisi lokal lesi mama', $merged[0]['diagnosaIcd9']['label']);
    }

    public function testIcd9OnlyResumeSnapshotUsesItsDescriptionAsTheDoctorAction()
    {
        $mongoDetails = [
            (object) [
                'ketTindakanDokter' => '',
                'diagnosaIcd9' => (object) [
                    'label' => '85.21--Eksisi lokal lesi mama',
                    'value' => 8521,
                ],
            ],
        ];

        $merged = ResumeMedisReportData::mergeProcedureRows($mongoDetails, []);

        $this->assertCount(1, $merged);
        $this->assertSame('Eksisi lokal lesi mama', $merged[0]['ketTindakanDokter']);
        $this->assertSame('85.21--Eksisi lokal lesi mama', $merged[0]['diagnosaIcd9']['label']);
        $this->assertSame(8521, $merged[0]['diagnosaIcd9']['value']);
    }

    public function testResumePageSavesIcd9OnlyActionsAndHistoryKeepsFreeTextRows()
    {
        $repositoryRoot = dirname(__DIR__, 3);
        $resumePage = file_get_contents($repositoryRoot . '/frontend-v2/src/pages/module/emr/profile-pasien/page-emr/resume-medis.vue');
        $diagnosisController = file_get_contents($repositoryRoot . '/backend/app/Http/Controllers/EMR/InputDiagnosaCtrl.php');

        $this->assertNotFalse($resumePage);
        $this->assertNotFalse($diagnosisController);
        $this->assertStringContainsString('const procedureDetails = currentProcedureDetails.filter(hasProcedureData)', $resumePage);
        $this->assertStringContainsString('if (procedureDetails.length > 0)', $resumePage);
        $this->assertStringContainsString('const loadRiwayat = async () =>', $resumePage);

        $historyStart = strpos($diagnosisController, 'public function riwayatDiagnosaIX(Request $request)');
        $historyEnd = strpos($diagnosisController, 'public function riwayatDiagnosaO(Request $request)', $historyStart);
        $this->assertNotFalse($historyStart);
        $this->assertNotFalse($historyEnd);
        $historyMethod = substr($diagnosisController, $historyStart, $historyEnd - $historyStart);
        $this->assertStringContainsString("->leftjoin('diagnosatindakan_m as dt'", $historyMethod);
    }

    public function testTherapyIsLeftAlignedAndResumeDatesUseTheExactRegistration()
    {
        $repositoryRoot = dirname(__DIR__, 3);
        $view = file_get_contents($repositoryRoot . '/backend/resources/views/report/emr/resumeMedis.blade.php');
        $controller = file_get_contents($repositoryRoot . '/backend/app/Http/Controllers/EMR/ReportEMRCtrl.php');
        $billingController = file_get_contents($repositoryRoot . '/backend/app/Http/Controllers/Kasir/BillingCtrl.php');

        $this->assertNotFalse($view);
        $this->assertNotFalse($controller);
        $this->assertNotFalse($billingController);
        $this->assertStringContainsString('white-space:pre-wrap;text-align:left;padding-left:2px', $view);
        $this->assertStringContainsString('ResumeMedisReportData::mergeProcedureRows(', $controller);
        $this->assertStringContainsString("->where('norec', \$r['norec_pd'])", $controller);
        $this->assertStringContainsString("->where('pd.norec', \$registration->norec)", $controller);
        $this->assertStringContainsString("->when(\$r->filled('norec_pd')", $billingController);
    }

    public function testResumeProcedureQueryUsesTheDirectDetailToApdLinkForLegacyRows()
    {
        $repositoryRoot = dirname(__DIR__, 3);
        $controller = file_get_contents($repositoryRoot . '/backend/app/Http/Controllers/EMR/ReportEMRCtrl.php');
        $sectionStart = strpos($controller, 'if ($collection === \'resumeMedis\'');
        $sectionEnd = strpos($controller, '// BEST PRACTICE nya masuk DB', $sectionStart);

        $this->assertNotFalse($sectionStart);
        $this->assertNotFalse($sectionEnd);
        $procedureQuery = substr($controller, $sectionStart, $sectionEnd - $sectionStart);
        $this->assertStringContainsString('->where(\'pd.norec\', $registrasi->norec)', $procedureQuery);
        $this->assertStringContainsString('->where(\'pd.kdprofile\', $this->kdProfile)', $procedureQuery);
        $this->assertStringContainsString('->join(\'detaildiagnosatindakanpasien_t as ddt\', \'ddt.noregistrasifk\', \'=\', \'apd.norec\')', $procedureQuery);
        $this->assertStringNotContainsString('->join(\'diagnosatindakanpasien_t as dtp\'', $procedureQuery);
        $this->assertStringNotContainsString('->where(\'apd.statusenabled\', true)', $procedureQuery);
        $this->assertStringNotContainsString('->where(\'ddt.statusenabled\', true)', $procedureQuery);
        $this->assertStringNotContainsString('->where(\'ddt.kdprofile\'', $procedureQuery);
    }
}
