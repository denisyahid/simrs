<?php

namespace Tests\Unit;

use App\Services\MonochromeReportImage;
use PHPUnit\Framework\TestCase;

class ReportLayoutTest extends TestCase
{
    public function testAssessmentAndOperationCheckboxesAreTransparentAndHaveNoPadding()
    {
        $backendRoot = dirname(__DIR__, 2);
        $resetPath = $backendRoot . '/resources/views/template/report-checkbox-reset.blade.php';
        $this->assertFileExists($resetPath);
        $resetStyles = file_get_contents($resetPath);
        $this->assertNotFalse($resetStyles);
        $this->assertMatchesRegularExpression(
            '/input\\[type="checkbox"\\]\\s*\\{[^}]*background-color\\s*:\\s*transparent\\s*!important;[^}]*padding\\s*:\\s*0\\s*!important;/s',
            $resetStyles
        );

        foreach (['head-emr.blade.php', 'layout-emr.blade.php'] as $layout) {
            $layoutSource = file_get_contents($backendRoot . '/resources/views/template/' . $layout);
            $this->assertNotFalse($layoutSource);
            $this->assertStringContainsString("@include('template.report-checkbox-reset')", $layoutSource);
        }

        foreach ([
            'AsesmenFisioterapi.blade.php',
            'AsesmenMedisRawatInap.blade.php',
            'AsesmenMedisRawatJalan.blade.php',
            'AssesmenPraOperasiLaki.blade.php',
            'AssesmenPraOperasiPerempuan.blade.php',
            'ChecklistPraOperasi.blade.php',
            'LaporanOperasi.blade.php',
        ] as $standaloneView) {
            $view = $this->readReportView('emr/' . $standaloneView);
            $this->assertStringContainsString("@include('template.report-checkbox-reset')", $view);
        }
    }

    public function testEmergencyAssessmentKeepsItsTransparentBodyDrawingOverTheOutline()
    {
        $view = $this->readReportView('emr/AsesmenAwalMedisGawatDarurat.blade.php');
        $drawingStyles = $this->cssRule($view, '.status-lokalis-drawing');

        $this->assertStringContainsString('img/outline-human-body-report-bw.jpg', $view);
        $this->assertMatchesRegularExpression(
            '/background-color\s*:\s*transparent\s*!important\s*;/i',
            $drawingStyles
        );
    }

    public function testLaboratoryStampIsFixedSizeAndNamesStayNearVerificationCodes()
    {
        $view = $this->readReportView('laboratorium/hasil-lab-invitro.blade.php');
        $signatureLayoutStyles = $this->cssRule($view, '.lab-signature-layout');
        $labCodeStyles = $this->cssRule($view, '.lab-code-image');
        $stampOverlayStyles = $this->cssRule($view, '.lab-stamp-overlay');
        $stampStyles = $this->cssRule($view, '.lab-stamp-image');
        $verifierSignatureStyles = $this->cssRule($view, '.lab-verifier-signature-overlay');
        $doctorSignatureOverlayStyles = $this->cssRule($view, '.lab-doctor-signature-overlay');
        $doctorSignatureStyles = $this->cssRule($view, '.lab-doctor-signature');
        $signatureIdentityStyles = $this->cssRule($view, '.lab-signature-identity');
        $signatureNameStyles = $this->cssRule($view, '.lab-signature-name');
        $signatureLicenseStyles = $this->cssRule($view, '.lab-signature-license');

        $this->assertMatchesRegularExpression('/height\s*:\s*191\.3px\s*;/i', $signatureLayoutStyles);
        $this->assertMatchesRegularExpression('/position\s*:\s*absolute\s*;/i', $signatureIdentityStyles);
        $this->assertMatchesRegularExpression('/top\s*:\s*91px\s*;/i', $signatureIdentityStyles);
        $this->assertMatchesRegularExpression('/z-index\s*:\s*1\s*;/i', $signatureIdentityStyles);
        $this->assertMatchesRegularExpression('/white-space\s*:\s*nowrap\s*;/i', $signatureIdentityStyles);
        $this->assertMatchesRegularExpression(
            '/background-color\s*:\s*transparent\s*!important\s*;/i',
            $signatureIdentityStyles
        );
        $this->assertMatchesRegularExpression(
            '/background-color\s*:\s*transparent\s*!important\s*;/i',
            $signatureNameStyles
        );
        $this->assertMatchesRegularExpression('/display\s*:\s*block\s*;/i', $signatureLicenseStyles);
        $this->assertMatchesRegularExpression(
            '/background-color\s*:\s*transparent\s*!important\s*;/i',
            $signatureLicenseStyles
        );
        $this->assertSame(2, substr_count($view, 'class="lab-signature-name"'));
        $this->assertMatchesRegularExpression(
            '/\.lab-verifier-code,\s*\.lab-doctor-code\s*\{\s*z-index\s*:\s*1\s*;/s',
            $view
        );
        $this->assertMatchesRegularExpression('/z-index\s*:\s*2\s*;/i', $stampOverlayStyles);
        $this->assertMatchesRegularExpression('/z-index\s*:\s*3\s*;/i', $verifierSignatureStyles);
        $this->assertMatchesRegularExpression('/z-index\s*:\s*3\s*;/i', $doctorSignatureOverlayStyles);
        $this->assertMatchesRegularExpression('/width\s*:\s*80px\s*;/i', $labCodeStyles);
        $this->assertMatchesRegularExpression('/height\s*:\s*90px\s*;/i', $labCodeStyles);
        $this->assertStringContainsString('class="lab-code-image lab-verifier-code"', $view);
        $this->assertStringContainsString('class="lab-code-image lab-doctor-code"', $view);
        $this->assertStringContainsString('data:image/svg+xml;base64, {!! $ttepegawaiverif !!}', $view);
        $this->assertStringContainsString('data:image/png;base64, {!! $ttedokterverif !!}', $view);
        $this->assertStringContainsString('class="lab-signature-license">NIP:', $view);
        $this->assertStringContainsString('class="lab-signature-license">SIP:', $view);

        $signatureMarkup = substr($view, strpos($view, '<footer>'));
        $examinerCode = strpos($signatureMarkup, 'class="lab-code-image lab-verifier-code"');
        $examinerIdentity = strpos($signatureMarkup, 'class="lab-signature-identity"', $examinerCode);
        $stampLayer = strpos($signatureMarkup, 'class="lab-stamp-overlay"', $examinerIdentity);
        $examinerSignature = strpos($signatureMarkup, 'class="lab-verifier-signature-overlay"', $stampLayer);
        $this->assertNotFalse($examinerCode);
        $this->assertNotFalse($examinerIdentity);
        $this->assertNotFalse($stampLayer);
        $this->assertNotFalse($examinerSignature);
        $this->assertTrue($examinerCode < $examinerIdentity && $examinerIdentity < $stampLayer && $stampLayer < $examinerSignature);

        $doctorCode = strpos($signatureMarkup, 'class="lab-code-image lab-doctor-code"');
        $doctorIdentity = strpos($signatureMarkup, 'class="lab-signature-identity"', $doctorCode);
        $doctorSignature = strpos($signatureMarkup, 'class="lab-doctor-signature-overlay"', $doctorIdentity);
        $this->assertNotFalse($doctorCode);
        $this->assertNotFalse($doctorIdentity);
        $this->assertNotFalse($doctorSignature);
        $this->assertTrue($doctorCode < $doctorIdentity && $doctorIdentity < $doctorSignature);

        $this->assertMatchesRegularExpression('/top\s*:\s*-6\.5px\s*;/i', $stampOverlayStyles);
        $this->assertMatchesRegularExpression('/left\s*:\s*-158\.5px\s*;/i', $stampOverlayStyles);
        $this->assertMatchesRegularExpression('/width\s*:\s*43mm\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/height\s*:\s*43mm\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/right\s*:\s*-57\.3px\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/top\s*:\s*-7\.2px\s*;/i', $verifierSignatureStyles);
        $this->assertMatchesRegularExpression('/top\s*:\s*8px\s*;/i', $doctorSignatureOverlayStyles);
        $this->assertMatchesRegularExpression(
            '/background-color\s*:\s*transparent\s*!important\s*;/i',
            $doctorSignatureOverlayStyles
        );
        $this->assertMatchesRegularExpression(
            '/background-color\s*:\s*transparent\s*!important\s*;/i',
            $doctorSignatureStyles
        );
        $this->assertSame(
            0,
            preg_match_all(
                '/<\/div>\s*<br>\s*<u>\{\{\s*isset\(\$dataRegis->(?:namapegawaiverif|dokterpemeriksa)/s',
                $view
            )
        );
    }

    public function testStampAndSignatureRotationOriginsUseTheImageCenter()
    {
        $reportImages = [
            [
                'radiologi/expertise-manual.blade.php',
                ['.radiology-stamp', '.radiologist-signature', '.radiographer-signature'],
            ],
            [
                'laboratorium/hasil-lab-invitro.blade.php',
                ['.lab-stamp-image', '.lab-verifier-signature', '.lab-doctor-signature'],
            ],
        ];

        foreach ($reportImages as [$viewPath, $selectors]) {
            $view = $this->readReportView($viewPath);
            foreach ($selectors as $selector) {
                $imageStyles = $this->cssRule($view, $selector);
                $this->assertMatchesRegularExpression('/transform-box\\s*:\\s*border-box\\s*;/i', $imageStyles);
                $this->assertMatchesRegularExpression('/transform-origin\\s*:\\s*50%\\s+50%\\s*;/i', $imageStyles);
            }
        }
    }

    public function testReportStampAndSignatureRotationsUseRequestedBounds()
    {
        $radiologyControllerPath = dirname(__DIR__, 2) . '/app/Http/Controllers/Radiologi/RadiologiCtrl.php';
        $radiologyController = file_get_contents($radiologyControllerPath);
        $this->assertNotFalse($radiologyController);
        $this->assertStringContainsString('$radiologyStampRotation = random_int(-60, 60);', $radiologyController);
        $this->assertStringContainsString('$radiologistSignatureRotation = random_int(-20, 20);', $radiologyController);
        $this->assertStringContainsString('$radiographerSignatureRotation = random_int(-20, 20);', $radiologyController);

        $radiologyView = $this->readReportView('radiologi/expertise-manual.blade.php');
        $this->assertStringContainsString('transform: rotate({{ (int) ($radiologyStampRotation ?? 0) }}deg);', $radiologyView);
        $this->assertStringContainsString('rotate({{ (int) ($radiologistSignatureRotation ?? 0) }}deg)', $radiologyView);

        $laboratoryControllerPath = dirname(__DIR__, 2) . '/app/Http/Controllers/Laboratorium/LaboratoriumCtrl.php';
        $laboratoryController = file_get_contents($laboratoryControllerPath);
        $this->assertNotFalse($laboratoryController);
        $this->assertSame(2, substr_count($laboratoryController, '$labStampRotation = random_int(-60, 60);'));
        $this->assertSame(2, substr_count($laboratoryController, '$examinerSignatureRotation = random_int(-20, 20);'));
        $this->assertSame(2, substr_count($laboratoryController, '$doctorSignatureRotation = random_int(-20, 20);'));

        $laboratoryView = $this->readReportView('laboratorium/hasil-lab-invitro.blade.php');
        $this->assertStringContainsString('transform: rotate({{ $labStampRotation }}deg);', $laboratoryView);
        $this->assertStringContainsString('rotate({{ $examinerSignatureRotation }}deg)', $laboratoryView);
        $this->assertStringContainsString('rotate({{ $doctorSignatureRotation }}deg)', $laboratoryView);

        $emrControllerPath = dirname(__DIR__, 2) . '/app/Http/Controllers/EMR/ReportEMRCtrl.php';
        $emrController = file_get_contents($emrControllerPath);
        $this->assertNotFalse($emrController);
        $this->assertStringContainsString('$admissionSignatureRotation = random_int(-20, 20);', $emrController);
        $this->assertStringContainsString('$referralSignatureRotation = random_int(-20, 20);', $emrController);

        $admissionView = $this->readReportView('emr/SuratPermintaanDirawat.blade.php');
        $this->assertStringContainsString('rotate({{ $admissionSignatureRotation ?? 0 }}deg)', $admissionView);
        $referralView = $this->readReportView('emr/RujukanPasien.blade.php');
        $this->assertStringContainsString('rotate({{ $referralSignatureRotation ?? 0 }}deg)', $referralView);

        $operationView = $this->readReportView('emr/LaporanOperasi.blade.php');
        $this->assertStringContainsString('$laporanOperasiDokterSignatureRotation = random_int(-20, 20);', $operationView);
        $this->assertStringContainsString('rotate({{ $laporanOperasiDokterSignatureRotation }}deg)', $operationView);
    }

    public function testReferralReasonHeadingIsNotPrintedTwice()
    {
        $view = $this->readReportView('emr/RujukanPasien.blade.php');
        $prefixPattern = '/^(?:\s*alasan\s+rujuk\s*:\s*)+/i';

        $this->assertStringContainsString($prefixPattern, $view);
        $this->assertStringContainsString('{{ $alasanRujuk }}', $view);
        $this->assertSame(
            'BNO 3 posisi dan USG abdomen cito',
            preg_replace(
                $prefixPattern,
                '',
                'Alasan rujuk : Alasan rujuk : BNO 3 posisi dan USG abdomen cito'
            )
        );
    }

    public function testDrKevinSignaturePngHasTransparentPixels()
    {
        $path = dirname(__DIR__, 2) . '/public/img/doctor-signatures/dr-kevin.png';
        $this->assertFileExists($path);
        $imageBytes = file_get_contents($path);
        $this->assertNotFalse($imageBytes);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($imageBytes, 0, 8));
        $this->assertContains(ord($imageBytes[25]), [4, 6], 'The PNG needs an alpha channel.');

        if (function_exists('imagecreatefrompng')) {
            $image = imagecreatefrompng($path);
            $this->assertNotFalse($image);
            $alpha = (imagecolorat($image, 0, 0) >> 24) & 0x7f;
            imagedestroy($image);

            $this->assertSame(127, $alpha, 'The image corner should remain fully transparent.');
        }
    }

    public function testDrDedenOperationSignatureKeepsItsTransparentBackgroundInMonochromeReports()
    {
        $view = $this->readReportView('emr/LaporanOperasi.blade.php');
        $signatureStyles = $this->cssRule($view, '.operator-signature-scan');

        $this->assertMatchesRegularExpression(
            '/background-color\s*:\s*transparent\s*!important\s*;/i',
            $signatureStyles
        );
        $this->assertStringContainsString('@if (!empty($monochrome))', $view);
        $this->assertStringContainsString('background-color: #fff !important;', $view);
        $this->assertStringContainsString('ReportImageDataUri::fromPath($laporanOperasiDokterSignaturePath)', $view);

        $signaturePath = dirname(__DIR__, 2) . '/public/img/doctor-signatures/dr-deden.png';
        $this->assertFileExists($signaturePath);
        $signatureBytes = file_get_contents($signaturePath);
        $this->assertNotFalse($signatureBytes);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($signatureBytes, 0, 8));
        $this->assertContains(ord($signatureBytes[25]), [4, 6], 'Dr Deden\'s signature PNG needs an alpha channel.');

        if (function_exists('imagecreatefrompng')) {
            $image = imagecreatefrompng($signaturePath);
            $this->assertNotFalse($image);
            $alpha = (imagecolorat($image, 0, 0) >> 24) & 0x7f;
            imagedestroy($image);

            $this->assertSame(127, $alpha, 'Dr Deden\'s signature background should remain transparent.');
        }
    }

    public function testAzriSpriSignatureKeepsItsTransparencyOverTheGarutLine()
    {
        $view = $this->readReportView('emr/SuratPermintaanDirawat.blade.php');
        $signatureOverlayStyles = $this->cssRule($view, '.doctor-signature-overlay');
        $signatureScanStyles = $this->cssRule($view, '.doctor-signature-scan');
        $signatureCodeStyles = $this->cssRule($view, '.doctor-signature-code');
        $this->assertStringContainsString('z-index: 3;', $signatureOverlayStyles);
        $this->assertStringContainsString('z-index: 3;', $signatureScanStyles);
        $this->assertStringContainsString('z-index: 1;', $signatureCodeStyles);

        foreach (['.doctor-signature-layout', '.doctor-signature-overlay', '.doctor-signature-scan'] as $selector) {
            $signatureStyles = $this->cssRule($view, $selector);
            $this->assertMatchesRegularExpression(
                '/background-color\s*:\s*transparent\s*!important\s*;/i',
                $signatureStyles
            );
        }

        $signaturePath = dirname(__DIR__, 2) . '/public/img/doctor-signatures/adrina.png';
        $this->assertFileExists($signaturePath);
        $signatureBytes = file_get_contents($signaturePath);
        $this->assertNotFalse($signatureBytes);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($signatureBytes, 0, 8));
        $this->assertContains(ord($signatureBytes[25]), [4, 6], 'Azri\'s signature PNG needs an alpha channel.');

        if (function_exists('imagecreatefrompng')) {
            $image = imagecreatefrompng($signaturePath);
            $this->assertNotFalse($image);
            $alpha = (imagecolorat($image, 0, 0) >> 24) & 0x7f;
            imagedestroy($image);

            $this->assertSame(127, $alpha, 'Azri\'s signature background should remain transparent.');
        }

        if (function_exists('imagecreatefromstring')
            && function_exists('getimagesizefromstring')
            && function_exists('imagefilter')) {
            $monochromeDataUri = MonochromeReportImage::asDataUri($signaturePath);
            $this->assertStringStartsWith('data:image/png;base64,', $monochromeDataUri);
            $monochromeBytes = base64_decode(substr($monochromeDataUri, strlen('data:image/png;base64,')), true);
            $this->assertNotFalse($monochromeBytes);

            $monochromeImage = imagecreatefromstring($monochromeBytes);
            $this->assertNotFalse($monochromeImage);
            $alpha = (imagecolorat($monochromeImage, 0, 0) >> 24) & 0x7f;
            imagedestroy($monochromeImage);

            $this->assertSame(127, $alpha, 'Monochrome conversion must preserve Azri\'s transparent pixels.');
        }
    }

    public function testAllBundledDoctorSignaturesHaveTransparentPngBackgrounds()
    {
        $signatureDirectory = dirname(__DIR__, 2) . '/public/img/doctor-signatures';
        $signaturePaths = glob($signatureDirectory . '/*.png') ?: [];
        $this->assertNotEmpty($signaturePaths);

        foreach ($signaturePaths as $signaturePath) {
            $signatureName = basename($signaturePath);
            $signatureBytes = file_get_contents($signaturePath);
            $this->assertNotFalse($signatureBytes);
            $this->assertSame(
                "\x89PNG\r\n\x1a\n",
                substr($signatureBytes, 0, 8),
                $signatureName . ' must remain PNG.'
            );
            $this->assertContains(ord($signatureBytes[25]), [4, 6], $signatureName . ' must retain an alpha channel.');

            if (function_exists('imagecreatefrompng')) {
                $image = imagecreatefrompng($signaturePath);
                $this->assertNotFalse($image);
                $width = imagesx($image);
                $height = imagesy($image);
                $transparentBackgroundCorners = [
                    [0, 0],
                    [$width - 1, 0],
                    [0, $height - 1],
                    [$width - 1, $height - 1],
                ];

                foreach ($transparentBackgroundCorners as [$x, $y]) {
                    $alpha = (imagecolorat($image, $x, $y) >> 24) & 0x7f;
                    $this->assertSame(127, $alpha, $signatureName . ' must have a transparent background.');
                }
                imagedestroy($image);
            }
        }
    }

    public function testBirthCertificateShowsTheAttendantSignatureBesideItsVerificationQrCode()
    {
        $view = $this->readReportView('registrasi/surat-keterangan-lahir.blade.php');
        $this->assertStringContainsString('class="birth-report-signature-layout"', $view);
        $this->assertStringContainsString('class="birth-report-qrcode"', $view);
        $this->assertStringContainsString('data:image/svg+xml;base64,{{ $qrcode }}', $view);
        $this->assertStringContainsString('class="birth-report-doctor-signature"', $view);
        $this->assertStringContainsString('src="{{ $doctorSignatureImage }}"', $view);
        $this->assertStringContainsString('alt="Tanda tangan dokter penolong"', $view);
        $this->assertStringNotContainsString('data:image/jpeg;base64,{{ $qrcode }}', $view);

        $signatureLayoutStart = strpos($view, 'class="birth-report-signature-layout"');
        $signatureRowStart = strpos($view, '<tr>', $signatureLayoutStart);
        $signatureRowEnd = strpos($view, '</tr>', $signatureRowStart);
        $qrCodePosition = strpos($view, 'class="birth-report-qrcode"', $signatureRowStart);
        $signaturePosition = strpos($view, 'class="birth-report-doctor-signature"', $signatureRowStart);
        $this->assertNotFalse($signatureLayoutStart);
        $this->assertNotFalse($signatureRowStart);
        $this->assertNotFalse($signatureRowEnd);
        $this->assertNotFalse($qrCodePosition);
        $this->assertNotFalse($signaturePosition);
        $this->assertTrue($qrCodePosition < $signatureRowEnd && $signaturePosition < $signatureRowEnd);

        $controllerPath = dirname(__DIR__, 2) . '/app/Http/Controllers/Laporan/LaporanKeteranganLahirCtrl.php';
        $controller = file_get_contents($controllerPath);
        $this->assertNotFalse($controller);
        $this->assertSame(2, substr_count($controller, "'doctorSignatureImage' => " . '$doctorSignatureImage'));
        $this->assertStringContainsString("->table('TandaTangan')", $controller);
        $this->assertStringContainsString('DoctorSignatureImage::forName($doctorName)', $controller);
    }

    public function testRadiographerSignatureRemainsTransparentOverItsPrintedName()
    {
        $view = $this->readReportView('radiologi/expertise-manual.blade.php');
        $layoutStyles = $this->cssRule($view, '.radiographer-signature-layout');
        $signatureStyles = $this->cssRule($view, '.radiographer-signature');
        foreach ([$layoutStyles, $signatureStyles] as $styles) {
            $this->assertMatchesRegularExpression(
                '/background-color\s*:\s*transparent\s*!important\s*;/i',
                $styles
            );
        }

        $templatePath = dirname(__DIR__, 2) . '/resources/views/template/layout-expertise.blade.php';
        $template = file_get_contents($templatePath);
        $this->assertNotFalse($template);
        $this->assertMatchesRegularExpression(
            '/\.radiographer-signature-layout,\s*\.radiographer-signature,\s*\.radiology-printed-identity\s*\{\s*background-color\s*:\s*transparent\s*!important\s*;/s',
            $template
        );

        $signaturePath = dirname(__DIR__, 2) . '/public/img/doctor-signatures/pandi.png';
        $this->assertFileExists($signaturePath);
        $signatureBytes = file_get_contents($signaturePath);
        $this->assertNotFalse($signatureBytes);
        $this->assertContains(ord($signatureBytes[25]), [4, 6], 'The radiographer signature PNG needs an alpha channel.');

        if (function_exists('imagecreatefrompng')) {
            $image = imagecreatefrompng($signaturePath);
            $this->assertNotFalse($image);
            $alpha = (imagecolorat($image, 0, 0) >> 24) & 0x7f;
            imagedestroy($image);

            $this->assertSame(127, $alpha, 'The radiographer signature background should remain transparent.');
        }
    }

    public function testRadiologyStampMatchesLaboratorySizeAndOverlapsDickySignature()
    {
        $view = $this->readReportView('radiologi/expertise-manual.blade.php');
        $layoutStyles = $this->cssRule($view, '.radiology-mark-layout');
        $overlayStyles = $this->cssRule($view, '.radiology-signature-overlay');
        $stampStyles = $this->cssRule($view, '.radiology-stamp');
        $dickyStampStyles = $this->cssRule($view, '.radiology-signature-overlay-dicky .radiology-stamp');
        $signatureStyles = $this->cssRule($view, '.radiologist-signature');
        $dickySignatureStyles = $this->cssRule($view, '.radiologist-signature-dicky');
        $radiographerLayoutStyles = $this->cssRule($view, '.radiographer-signature-layout');
        $radiographerSignatureStyles = $this->cssRule($view, '.radiographer-signature');
        $printedIdentitiesStyles = $this->cssRule($view, '.radiology-printed-identities');
        $printedIdentityStyles = $this->cssRule($view, '.radiology-printed-identity');

        $this->assertMatchesRegularExpression('/height\s*:\s*191\.3px\s*;/i', $layoutStyles);
        $this->assertMatchesRegularExpression('/margin\s*:\s*13px\s+auto\s+0\s*;/i', $layoutStyles);
        $this->assertMatchesRegularExpression('/position\s*:\s*relative\s*;/i', $layoutStyles);
        $this->assertMatchesRegularExpression('/position\s*:\s*absolute\s*;/i', $overlayStyles);
        $this->assertMatchesRegularExpression('/position\s*:\s*absolute\s*;/i', $printedIdentitiesStyles);
        $this->assertMatchesRegularExpression('/top\s*:\s*91px\s*;/i', $printedIdentitiesStyles);
        $this->assertMatchesRegularExpression('/left\s*:\s*-30px\s*;/i', $printedIdentitiesStyles);
        $this->assertMatchesRegularExpression('/width\s*:\s*250px\s*;/i', $printedIdentitiesStyles);
        $this->assertMatchesRegularExpression('/z-index\s*:\s*1\s*;/i', $printedIdentitiesStyles);
        $this->assertMatchesRegularExpression('/top\s*:\s*29px\s*;/i', $overlayStyles);
        $this->assertMatchesRegularExpression('/margin\s*:\s*0\s+0\s+0\s+-156px\s*;/i', $overlayStyles);
        $this->assertStringNotContainsString('.radiology-signature-overlay-dicky {', $view);
        $this->assertMatchesRegularExpression('/width\s*:\s*43mm\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/height\s*:\s*43mm\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/position\s*:\s*absolute\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/z-index\s*:\s*2\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/z-index\s*:\s*2\s*;/i', $overlayStyles);
        $this->assertMatchesRegularExpression('/right\s*:\s*-18\.75px\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/bottom\s*:\s*35px\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/right\s*:\s*-73px\s*;/i', $dickyStampStyles);
        $this->assertMatchesRegularExpression('/position\s*:\s*absolute\s*;/i', $signatureStyles);
        $this->assertMatchesRegularExpression('/z-index\s*:\s*3\s*;/i', $signatureStyles);
        $this->assertMatchesRegularExpression('/bottom\s*:\s*54px\s*;/i', $signatureStyles);
        $this->assertMatchesRegularExpression('/left\s*:\s*153px\s*;/i', $dickySignatureStyles);
        $this->assertMatchesRegularExpression('/bottom\s*:\s*94px\s*;/i', $dickySignatureStyles);
        $this->assertStringNotContainsString('radiologistSignatureLeft', $view);
        $this->assertStringNotContainsString('radiologistSignatureBottom', $view);
        $this->assertStringContainsString("{{ \$isDickyRadiologist ? '' : ' scale('", $view);
        $this->assertMatchesRegularExpression('/height\s*:\s*191\.3px\s*;/i', $radiographerLayoutStyles);
        $this->assertMatchesRegularExpression('/margin\s*:\s*13px\s+auto\s+0\s*;/i', $radiographerLayoutStyles);
        $this->assertMatchesRegularExpression('/position\s*:\s*relative\s*;/i', $radiographerLayoutStyles);
        $this->assertMatchesRegularExpression('/position\s*:\s*absolute\s*;/i', $radiographerSignatureStyles);
        $this->assertMatchesRegularExpression('/bottom\s*:\s*86px\s*;/i', $radiographerSignatureStyles);
        $this->assertMatchesRegularExpression('/height\s*:\s*90px\s*;/i', $radiographerSignatureStyles);
        $this->assertMatchesRegularExpression('/z-index\s*:\s*3\s*;/i', $radiographerSignatureStyles);
        $this->assertMatchesRegularExpression(
            '/background-color\s*:\s*transparent\s*!important\s*;/i',
            $radiographerLayoutStyles
        );
        $this->assertMatchesRegularExpression(
            '/background-color\s*:\s*transparent\s*!important\s*;/i',
            $radiographerSignatureStyles
        );
        $this->assertMatchesRegularExpression('/z-index\s*:\s*1\s*;/i', $printedIdentityStyles);
        $this->assertMatchesRegularExpression(
            '/background-color\s*:\s*transparent\s*!important\s*;/i',
            $printedIdentitiesStyles
        );
        $this->assertMatchesRegularExpression(
            '/background-color\s*:\s*transparent\s*!important\s*;/i',
            $printedIdentityStyles
        );
        $this->assertStringContainsString("radiology-signature-overlay-dicky' : ''", $view);
        $this->assertStringContainsString('!$isDickyRadiologist', $view);

        $doctorHeading = strpos($view, 'Penanggung Jawab,</span>');
        $doctorLayoutStart = strpos($view, '<div class="radiology-mark-layout">');
        $radiographerHeading = strpos($view, 'Radiografer,</span>');
        $radiographerLayoutStart = strpos($view, '<div class="radiographer-signature-layout">');
        $this->assertNotFalse($doctorHeading);
        $this->assertNotFalse($doctorLayoutStart);
        $this->assertNotFalse($radiographerHeading);
        $this->assertNotFalse($radiographerLayoutStart);
        $this->assertTrue($doctorHeading < $doctorLayoutStart);
        $this->assertTrue($radiographerHeading < $radiographerLayoutStart);

        $doctorLayoutMarkup = substr($view, $doctorLayoutStart);
        $doctorIdentities = strpos($doctorLayoutMarkup, 'class="radiology-printed-identities"');
        $doctorStamp = strpos($doctorLayoutMarkup, 'class="radiology-stamp"');
        $doctorSignature = strpos($doctorLayoutMarkup, 'class="radiologist-signature');
        $this->assertNotFalse($doctorIdentities);
        $this->assertNotFalse($doctorStamp);
        $this->assertNotFalse($doctorSignature);
        $this->assertTrue($doctorIdentities < $doctorStamp && $doctorStamp < $doctorSignature);

        $radiographerLayoutMarkup = substr($view, $radiographerLayoutStart);
        $radiographerIdentities = strpos($radiographerLayoutMarkup, 'class="radiology-printed-identities"');
        $radiographerSignature = strpos($radiographerLayoutMarkup, 'class="radiographer-signature"');
        $this->assertNotFalse($radiographerIdentities);
        $this->assertNotFalse($radiographerSignature);
        $this->assertTrue($radiographerIdentities < $radiographerSignature);

        $this->assertStringContainsString('alt="Tanda tangan radiografer"', $view);
        $this->assertStringContainsString('Radiografer,', $view);
        $this->assertStringNotContainsString('radiologist-code', $view);
        $this->assertStringNotContainsString('data:image/svg+xml', $view);
        $this->assertStringNotContainsString('qrcode', strtolower($view));
        $this->assertStringNotContainsString('barcode', strtolower($view));

        $controllerPath = dirname(__DIR__, 2) . '/app/Http/Controllers/Radiologi/RadiologiCtrl.php';
        $controller = file_get_contents($controllerPath);
        $this->assertNotFalse($controller);
        $this->assertStringContainsString('ppp.radiograferfk', $controller);
        $this->assertStringContainsString(
            'INNER JOIN pegawai_m AS pgr ON pgr.id = ppp.radiograferfk',
            $controller
        );
        $this->assertStringContainsString('AS radiografer', $controller);
        $this->assertStringContainsString('DoctorSignatureImage::forName($raw->radiografer', $controller);
        $this->assertStringNotContainsString('$radiologistSignatureLeft', $controller);
        $this->assertStringNotContainsString('$radiologistSignatureBottom', $controller);
        $this->assertStringNotContainsString("'radiologistSignatureLeft' =>", $controller);
        $this->assertStringNotContainsString("'radiologistSignatureBottom' =>", $controller);
        $this->assertStringContainsString('$radiologyStampRotation = random_int(-60, 60);', $controller);
        $this->assertStringContainsString('$radiologistSignatureRotation = random_int(-20, 20);', $controller);
        $this->assertStringContainsString('$radiographerSignatureRotation = random_int(-20, 20);', $controller);
        $this->assertStringContainsString(
            '$radiologistSignatureScale = $isDickyRadiologist ? 1 : random_int(100, 130) / 100;',
            $controller
        );

        $signatureMapPath = dirname(__DIR__, 2) . '/app/Services/DoctorSignatureImage.php';
        $signatureMap = file_get_contents($signatureMapPath);
        $this->assertNotFalse($signatureMap);
        $this->assertStringContainsString("'pandi' => 'pandi.png'", $signatureMap);
    }

    public function testStampedRadiologyAndLaboratoryPdfsAreRasterizedBeforeDelivery()
    {
        $radiologyControllerPath = dirname(__DIR__, 2) . '/app/Http/Controllers/Radiologi/RadiologiCtrl.php';
        $radiologyController = file_get_contents($radiologyControllerPath);
        $this->assertNotFalse($radiologyController);
        $this->assertStringContainsString('RasterizedPdf::convertContents($mergedPdf)', $radiologyController);

        $laboratoryControllerPath = dirname(__DIR__, 2) . '/app/Http/Controllers/Laboratorium/LaboratoriumCtrl.php';
        $laboratoryController = file_get_contents($laboratoryControllerPath);
        $this->assertNotFalse($laboratoryController);
        $this->assertSame(
            2,
            substr_count($laboratoryController, 'RasterizedPdf::convertContents($pdf->output())')
        );
    }

    public function testCombinedPdfAddsTheSelectedReferralDoctorsSignatureImmediatelyAfterSpri()
    {
        $controllerPath = dirname(__DIR__, 2) . '/app/Http/Controllers/EMR/ReportEMRCtrl.php';
        $controller = file_get_contents($controllerPath);
        $this->assertNotFalse($controller);
        $this->assertStringContainsString(
            "'SuratPermintaanDirawat',\n            'RujukanPasien'",
            $controller
        );
        $this->assertStringContainsString("->table('TandaTangan')", $controller);
        $this->assertStringContainsString('DoctorSignatureImage::referralAliasFor($referralDoctorName)', $controller);
        $this->assertStringContainsString('$referralSignatureAlias === null', $controller);
        $this->assertStringContainsString('is_numeric($referralDoctorId)', $controller);
        $this->assertStringContainsString('$referralDoctor[\'value\'] ?? $referralDoctor[\'id\'] ?? null', $controller);
        $this->assertStringContainsString('$referralDoctor->value ?? $referralDoctor->id ?? null', $controller);
        $this->assertStringContainsString('->where(\'pegawaifk\', (int) $referralDoctorId)', $controller);
        $this->assertStringContainsString('->where(\'namaLengkap\', trim($signatureDoctorName))', $controller);
        $this->assertStringContainsString('->where(\'kdprofile\', (int) $this->kdProfile)', $controller);
        $this->assertStringContainsString('data_get($data, \'TTDDokter\')', $controller);
        $this->assertStringContainsString('DoctorSignatureImage::forName($signatureDoctorName)', $controller);
        $this->assertStringContainsString("'doctorSignatureSource' => " . '$doctorSignatureSource', $controller);
        $this->assertStringContainsString('$monochrome = true;', $controller);
        $this->assertStringContainsString("'monochrome' => $monochrome", $controller);
        $this->assertStringContainsString("setOptions(['isRemoteEnabled' => false])", $controller);

        $referralView = $this->readReportView('emr/RujukanPasien.blade.php');
        $letterPageStyles = $this->cssRule($referralView, '.letter-page');
        $referralCodeStyles = $this->cssRule($referralView, '.doctor-signature-code');
        $referralSignatureOverlayStyles = $this->cssRule($referralView, '.doctor-signature-overlay');
        $referralSignatureStyles = $this->cssRule($referralView, '.doctor-signature-scan');
        $referralNameStyles = $this->cssRule($referralView, '.doctor-signature-name');

        $this->assertStringContainsString('UOBK RSUD Malangbong', $referralView);
        $this->assertStringContainsString('logo-rs-malangbong-report-bw.png', $referralView);
        $this->assertStringContainsString('margin: 0;', $referralView);
        $this->assertStringContainsString('<div class="letter-page">', $referralView);
        $this->assertMatchesRegularExpression('/padding\s*:\s*10mm\s+18mm\s+9mm\s*;/i', $letterPageStyles);
        $this->assertMatchesRegularExpression('/z-index\s*:\s*1\s*;/i', $referralCodeStyles);
        $this->assertMatchesRegularExpression('/z-index\s*:\s*3\s*;/i', $referralSignatureOverlayStyles);
        $this->assertMatchesRegularExpression('/z-index\s*:\s*3\s*;/i', $referralSignatureStyles);
        $this->assertMatchesRegularExpression('/z-index\s*:\s*1\s*;/i', $referralNameStyles);
        $this->assertStringContainsString('doctor-signature-layout', $referralView);
        $this->assertStringContainsString('doctor-signature-code', $referralView);
        $this->assertStringContainsString('!empty($doctorSignatureSource)', $referralView);
        $this->assertStringContainsString('doctor-signature-scan', $referralView);
        $this->assertStringContainsString('MonochromeReportImage::asDataUri($doctorSignatureSource)', $referralView);
        $this->assertStringContainsString('alt="Tanda tangan dokter"', $referralView);
        $this->assertStringNotContainsString('RSUD BALI MANDARA', $referralView);
        $this->assertStringNotContainsString('#00B0F0', $referralView);
        $this->assertStringNotContainsString('#d54242', $referralView);
        $this->assertStringNotContainsString('bg-blue', $referralView);
    }

    private function readReportView($relativePath)
    {
        $path = dirname(__DIR__, 2) . '/resources/views/report/' . $relativePath;
        $this->assertFileExists($path);

        $contents = file_get_contents($path);
        $this->assertNotFalse($contents);

        return $contents;
    }

    private function cssRule($source, $selector)
    {
        $pattern = '/^[ \t]*' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/m';
        $matchedRules = preg_match_all($pattern, $source, $matches);
        $this->assertGreaterThan(0, $matchedRules, 'Expected a CSS rule for ' . $selector . '.');

        $rules = $matches[1];
        return end($rules) ?: '';
    }
}
