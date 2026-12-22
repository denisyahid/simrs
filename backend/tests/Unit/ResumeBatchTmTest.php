<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/tm/batch_resume_helpers.php';

class ResumeBatchTmTest extends TestCase
{
    private function tmPageSource(): string
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/tm/index.php');
        $this->assertNotFalse($source);

        return $source;
    }

    public function testRowHasResumeButtonNextToRekamMedisOpeningPort8002ResumePdfInNewTab(): void
    {
        $source = $this->tmPageSource();

        $rekamLinkPos = strpos($source, 'target="_blank" rel="noopener noreferrer" class="btn-rekam-medis"');
        $resumeLinkPos = strpos($source, 'target="_blank" rel="noopener noreferrer" class="btn-resume"');
        $this->assertNotFalse($rekamLinkPos);
        $this->assertNotFalse($resumeLinkPos);
        $this->assertGreaterThan($rekamLinkPos, $resumeLinkPos, 'Tombol Resume harus berada di samping tombol Rekam Medis pada baris pasien.');

        $this->assertStringContainsString('<i class="fas fa-file-pdf"></i> Resume', $source);
        $this->assertStringContainsString('tmResumeBuildPdfUrl(', $source);
        $this->assertStringContainsString("'http://192.168.22.251:8002/service'", $source);

        $helperSource = file_get_contents(dirname(__DIR__, 3) . '/tm/batch_resume_helpers.php');
        $this->assertNotFalse($helperSource);
        $this->assertStringContainsString("'/emr/cetak/resumeMedis?'", $helperSource);
        $this->assertStringContainsString("'pdf' => 'true'", $helperSource);
    }

    public function testRowResumeButtonDoesNotReuseRekamMedisClickHandlerAndIsDisabledWithoutResume(): void
    {
        $source = $this->tmPageSource();
        $pos = strpos($source, '<i class="fas fa-file-pdf"></i> Resume');
        $this->assertNotFalse($pos);
        $rowButtonBlock = substr($source, $pos - 450, 1100);

        // Never use class btn-rekam-medis on Resume button (it would trigger SPRI / Asesmen Gadar repair).
        $this->assertStringNotContainsString('class="btn-rekam-medis"', $rowButtonBlock);
        // Only enabled when lookup found an active resumeMedis for this registration (or lookup unavailable fallback).
        $this->assertStringContainsString('if ($resumeButtonEnabled && $linkResume !== \'\')', $source);
        $this->assertStringContainsString('if ($resumeLookupReady && !isset($resumeRanapMap[$noregRowKey])) {', $source);
        $this->assertStringContainsString('Pasien tidak memiliki resume rawat inap', $source);

        // Existing Rekam Medis handler guard and SPRI test contract remain intact.
        $this->assertStringContainsString('await ensureSpriForRekamMedis(button, setStatus)', $source);
        $this->assertStringContainsString('await ensureAsesmenSementaraIsGadar(button, setStatus)', $source);
    }

    public function testGenerateAllResumeButtonAndModalSitBesideRekamMedisWithSeparateIdsAndDispatch(): void
    {
        $source = $this->tmPageSource();

        $buttonPos = strpos($source, 'id="generateAllResume"');
        $rmButtonPos = strpos($source, 'id="generateAllRekamMedis"');
        $this->assertNotFalse($buttonPos);
        $this->assertNotFalse($rmButtonPos);
        $this->assertGreaterThan($buttonPos, $rmButtonPos, 'Tombol Generate Semua Resume diletakkan bersebelahan dengan Generate Semua Rekam Medis.');
        $this->assertStringContainsString('Generate Semua Resume (ZIP)', $source);

        foreach ([
            'batchResumeModal',
            'batchResumeTitle',
            'batchResumeSummary',
            'batchResumeProgress',
            'batchResumeProgressBar',
            'batchResumeCurrentPatient',
            'batchResumeCurrentStep',
            'batchResumeLog',
            'batchResumeError',
            'closeBatchResume',
        ] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $source);
        }

        // Dedicated batch_resume_* endpoints and helper; existing batch_rm_* flow untouched.
        $this->assertStringContainsString("strpos(\$tmResumeBatchAction, 'batch_resume_') === 0", $source);
        $this->assertStringContainsString("'batch_resume_start', 'batch_resume_add_pdf', 'batch_resume_finish', 'batch_resume_download'", $source);
        $this->assertStringContainsString('tmResumeStartExport(', $source);
        $this->assertStringContainsString('tmResumeHandleAction(', $source);
        $this->assertStringNotContainsString('tmBatchHandleAction($tmResumeBatchAction', $source);

        // Resume batch does not call SPRI or Asesmen Gadar repair in its client flow.
        $scriptStart = strpos($source, 'const generateAllResumeButton = document.getElementById');
        $this->assertNotFalse($scriptStart);
        $resumeScript = substr($source, $scriptStart, 12000);
        $this->assertStringNotContainsString('ensureSpriForRekamMedis', $resumeScript);
        $this->assertStringNotContainsString('ensureAsesmenSementaraIsGadar', $resumeScript);
        $this->assertStringContainsString("itemResult.outcome === 'skipped'", $resumeScript);
        $this->assertStringContainsString('tidak memiliki resume rawat inap', $resumeScript);
    }

    public function testBackendResumeMedisReportIsAlreadyImageOnlyAndLookupEndpointIsRegistered(): void
    {
        $root = dirname(__DIR__, 3);
        $controller = file_get_contents($root . '/backend/app/Http/Controllers/EMR/ReportEMRCtrl.php');
        $routes = file_get_contents($root . '/backend/routes/web.php');
        $this->assertNotFalse($controller);
        $this->assertNotFalse($routes);

        // Image-only rendering: every page rasterized by Ghostscript into images inside the PDF.
        $rasterizePos = strpos($controller, "if (\$collection === 'resumeMedis') {\n                    \$imageOnlyPdf = RasterizedPdf::convertContents(\$pdf->output());");
        $this->assertNotFalse($rasterizePos);
        $after = substr($controller, $rasterizePos, 400);
        $this->assertStringContainsString('return $combinedPdf ? $imageOnlyPdf : response($imageOnlyPdf, 200, [', $after);
        $this->assertStringContainsString("'Content-Type' => 'application/pdf'", $after);
        $this->assertStringContainsString('filename="resume-medis.pdf"', $after);

        // Lookup endpoint lives inside the authenticated service group and filters by profile, active status and noregistrasi.
        $jwtGroupPos = strpos($routes, 'Route::middleware([\'jwt.auth\'])->prefix("service")');
        $lookupRoutePos = strpos($routes, "Route::post('emr/resume-medis-ranap/lookup', 'lookupResumeMedisRanap');");
        $unauthGroupEndCheck = strpos($routes, 'Route::get(\'emr/cetak/{collection}\', \'cetakEMR\');', $jwtGroupPos);
        $this->assertNotFalse($jwtGroupPos);
        $this->assertNotFalse($lookupRoutePos);
        $this->assertNotFalse($unauthGroupEndCheck);
        $this->assertLessThan($lookupRoutePos, $jwtGroupPos);

        $this->assertStringContainsString('function lookupResumeMedisRanap(Request $request)', $controller);
        $this->assertStringContainsString("->table('resumeMedis')", $controller);
        $this->assertStringContainsString("->where('profile.kdprofile', \$kdProfile)", $controller);
        $this->assertStringContainsString("->where('statusenabled', true)", $controller);
        $this->assertStringContainsString("->whereIn('registrasi.noregistrasi', \$chunk)", $controller);
    }

    public function testCandidateExtractionDeduplicatesAndNormalizesSep(): void
    {
        $candidates = tmResumeExtractCandidates([
            ['norec_pd' => 'PD1', 'noregistrasi' => 'REG001', 'nama_pasien' => 'Budi', 'nosep' => ' - ', 'bangsa' => 'WNI'],
            ['norec_pd' => 'PD1', 'noregistrasi' => 'REG001', 'namapasien' => 'Budi', 'nosep' => '0123456789012', 'bangsa' => 'WNI'],
            ['norec_pd' => 'PD2', 'noregistrasi' => 'REG002', 'namapasien' => 'Siti', 'nosep' => null, 'bangsa' => ''],
            ['norec_pd' => 'PD3', 'noregistrasi' => '', 'nama_pasien' => 'Tanpa Reg', 'nosep' => '123'],
            ['norec_pd' => '', 'noregistrasi' => 'REG004', 'nama_pasien' => 'Tanpa Norec'],
        ]);

        $this->assertCount(2, $candidates);
        $this->assertSame('PD1', $candidates[0]['norec_pd']);
        $this->assertSame('0123456789012', $candidates[0]['nosep'], 'Pasangan SEP kosong diganti SEP valid pada registrasi yang sama.');
        $this->assertSame('', $candidates[1]['nosep']);
        $this->assertSame('WNI', $candidates[1]['bangsa']);
    }

    public function testFilterPatientsWithResumeSkipsPatientsWithoutRawatInapResume(): void
    {
        $candidates = [
            ['norec_pd' => 'PD1', 'noregistrasi' => 'REG001', 'nama_pasien' => 'Budi'],
            ['norec_pd' => 'PD2', 'noregistrasi' => 'REG002', 'nama_pasien' => 'Siti'],
            ['norec_pd' => 'PD3', 'noregistrasi' => 'REG003', 'nama_pasien' => 'Andi'],
            ['norec_pd' => 'PD4', 'noregistrasi' => 'REG004', 'nama_pasien' => 'Rina'],
        ];
        $resumeMap = [
            'REG001' => ['emrid' => 'uuid-1', 'emrpasienfk' => 'EP-1'],
            'REG002' => ['emrid' => '', 'emrpasienfk' => 'EP-2'],
            'REG004' => ['emrid' => 'uuid-4', 'emrpasienfk' => 'EP-4'],
        ];

        $filtered = tmResumeFilterPatientsWithResume($candidates, $resumeMap);
        $this->assertCount(2, $filtered);
        $this->assertSame('REG001', $filtered[0]['noregistrasi']);
        $this->assertSame('uuid-1', $filtered[0]['emrid']);
        $this->assertSame('EP-1', $filtered[0]['emrpasienfk']);
        $this->assertSame('REG004', $filtered[1]['noregistrasi']);

        $this->assertSame([], tmResumeFilterPatientsWithResume($candidates, []));
    }

    public function testPdfUrlTargetsPort8002ResumeMedisImageReportWithExpectedParameters(): void
    {
        $patient = [
            'norec_pd' => 'PD/12',
            'noregistrasi' => 'REG 99',
            'emrid' => 'resume-uuid-1',
            'emrpasienfk' => 'EP1',
            'bangsa' => 'WNI',
        ];
        $url = tmResumeBuildPdfUrl('http://192.168.22.251:8002/service', $patient, 'Petugas TM', 1, 'jwt.token');

        $parts = parse_url($url);
        $this->assertSame('192.168.22.251', $parts['host']);
        $this->assertSame(8002, $parts['port']);
        $this->assertSame('/service/emr/cetak/resumeMedis', $parts['path']);
        parse_str($parts['query'], $query);
        $this->assertSame('true', $query['pdf']);
        $this->assertSame('REG 99', $query['noregistrasi']);
        $this->assertSame('PD/12', $query['norec_pd']);
        $this->assertSame('resume-uuid-1', $query['emrid']);
        $this->assertSame('1', (string) $query['kdprofile']);
        $this->assertSame('jwt.token', $query['token']);
        $this->assertArrayNotHasKey('combined_pdf', $query);

        $this->assertSame('012345.pdf', tmResumePdfFilename(['nosep' => '012345', 'noregistrasi' => 'REG1']));
        $this->assertSame('resume-REG-9.pdf', tmResumePdfFilename(['nosep' => '-', 'noregistrasi' => 'REG/9']));
    }

    public function testPdfClassifierSkipsMissingResumeAndNeverAcceptsNonPdfAsSuccess(): void
    {
        $pdfHeader = "%PDF-1.4\n%image-only\n";
        $htmlAlert = '<script>window.alert("Tidak ada data.");window.close()</script>';

        $this->assertSame('ok', tmResumeClassifyPdfResponse(false, 200, $pdfHeader));
        $this->assertSame('no_resume', tmResumeClassifyPdfResponse(false, 200, $htmlAlert));
        $this->assertSame('no_resume', tmResumeClassifyPdfResponse(false, 404, 'Data EMR tidak ditemukan.'));
        $this->assertSame('no_resume', tmResumeClassifyPdfResponse(false, 404, 'Data pendaftaran pasien tidak ditemukan.'));
        $this->assertSame('error', tmResumeClassifyPdfResponse(false, 500, 'Server error: gs timeout'));
        $this->assertSame('error', tmResumeClassifyPdfResponse(false, 200, '<html>Halaman login</html>'));
        $this->assertSame('error', tmResumeClassifyPdfResponse(true, 200, $pdfHeader), 'Gagal transport tidak boleh dianggap PDF valid.');
        $this->assertSame('error', tmResumeClassifyPdfResponse(false, 200, '{"metaData":{"code":401,"message":"Unauthorized"}}'));
    }
}
