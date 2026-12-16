<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ReportLayoutTest extends TestCase
{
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

    public function testLaboratoryBarcodeNamesHaveLessSpacingAndTheStampIs25PercentLarger()
    {
        $view = $this->readReportView('laboratorium/hasil-lab-invitro.blade.php');
        $codeLayoutStyles = $this->cssRule($view, '.lab-code-layout');
        $stampOverlayStyles = $this->cssRule($view, '.lab-stamp-overlay');
        $signatureOverlayStyles = $this->cssRule($view, '.lab-verifier-signature-overlay');
        $stampStyles = $this->cssRule($view, '.lab-stamp-image');

        $this->assertMatchesRegularExpression('/height\s*:\s*115px\s*;/i', $codeLayoutStyles);
        $this->assertMatchesRegularExpression('/top\s*:\s*-45px\s*;/i', $stampOverlayStyles);
        $this->assertMatchesRegularExpression('/top\s*:\s*-45px\s*;/i', $signatureOverlayStyles);
        $this->assertMatchesRegularExpression('/width\s*:\s*187\.5px\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/height\s*:\s*187\.5px\s*;/i', $stampStyles);
        $this->assertSame(
            0,
            preg_match_all(
                '/<\/div>\s*<br>\s*<u>\{\{\s*isset\(\$dataRegis->(?:namapegawaiverif|dokterpemeriksa)/s',
                $view
            )
        );
    }

    public function testRadiologyStampIs25PercentLargerAndSignatureIsMovedTowardItsCenter()
    {
        $view = $this->readReportView('radiologi/expertise-manual.blade.php');
        $stampStyles = $this->cssRule($view, '.radiology-stamp');
        $signatureStyles = $this->cssRule($view, '.radiologist-signature');
        $dickySignatureStyles = $this->cssRule($view, '.radiologist-signature-dicky');

        $this->assertMatchesRegularExpression('/width\s*:\s*187\.5px\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/height\s*:\s*187\.5px\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/right\s*:\s*-18\.75px\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/bottom\s*:\s*-18\.75px\s*;/i', $stampStyles);
        $this->assertMatchesRegularExpression('/bottom\s*:\s*35px\s*;/i', $signatureStyles);
        $this->assertMatchesRegularExpression('/left\s*:\s*-18px\s*;/i', $dickySignatureStyles);
        $this->assertMatchesRegularExpression('/bottom\s*:\s*32px\s*;/i', $dickySignatureStyles);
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
        $pattern = '/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/s';
        $matchedRules = preg_match_all($pattern, $source, $matches);
        $this->assertGreaterThan(0, $matchedRules, 'Expected a CSS rule for ' . $selector . '.');

        $rules = $matches[1];
        return end($rules) ?: '';
    }
}
