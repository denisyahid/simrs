<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/tm/batch_salinan_helpers.php';

class SalinanBatchTmTest extends TestCase
{
    private function tmPageSource(): string
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/tm/index.php');
        $this->assertNotFalse($source);

        return $source;
    }

    private function salinanHelperSource(): string
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/tm/batch_salinan_helpers.php');
        $this->assertNotFalse($source);

        return $source;
    }

    public function testExtractPatientsIncludesEverySalinanPrintablePatientOnce(): void
    {
        // Eligibility mirrors the per-row Rekam Medis Salinan button: registration
        // number + norec_pd present. Penjamin/SEP do not gate a salinan, so BPJS,
        // LAPAD and UMUM patients on the page are all included exactly once.
        $patients = tmSalinanExtractPatients([
            ['norec_pd' => 'PD1', 'noregistrasi' => 'REG001', 'namapasien' => 'Budi BPJS', 'nosep' => ' - ', 'bangsa' => 'WNI', 'penjamin' => 'BPJS KESEHATAN'],
            ['norec_pd' => 'PD1', 'noregistrasi' => 'REG001', 'nama_pasien' => 'Budi BPJS', 'nosep' => '0123456789012', 'bangsa' => 'WNI', 'penjamin' => 'BPJS KESEHATAN'],
            ['norec_pd' => 'PD2', 'noregistrasi' => 'REG002', 'namapasien' => 'Siti Umum', 'nosep' => null, 'bangsa' => '', 'penjamin' => 'Diri Sendiri'],
            ['norec_pd' => 'PD3', 'noregistrasi' => 'REG003', 'namapasien' => 'Andi Lapad', 'nosep' => '-', 'bangsa' => 'WNI', 'penjamin' => 'LAPAD RUHAMA'],
            ['norec_pd' => 'PD4', 'noregistrasi' => '', 'namapasien' => 'Tanpa Reg', 'nosep' => '123'],
            ['norec_pd' => '', 'noregistrasi' => 'REG005', 'namapasien' => 'Tanpa Norec'],
        ]);

        $this->assertCount(3, $patients);
        $this->assertSame('PD1', $patients[0]['norec_pd']);
        $this->assertSame('0123456789012', $patients[0]['nosep'], 'Duplikat pendaftaran memakai nomor SEP valid bila ada.');
        $this->assertSame('', $patients[1]['nosep']);
        $this->assertSame('WNI', $patients[1]['bangsa']);
        $this->assertSame('REG003', $patients[2]['noregistrasi']);

        $this->assertSame([], tmSalinanExtractPatients([]));
        $this->assertSame([], tmSalinanExtractPatients([['norec_pd' => '', 'noregistrasi' => '']]));
    }

    public function testSalinanPdfUrlTargetsSalinanEndpointWithExpectedParameters(): void
    {
        $patient = [
            'norec_pd' => 'PD/12',
            'noregistrasi' => 'REG 99',
            'bangsa' => 'WNI',
        ];
        $url = tmSalinanBuildPdfUrl('http://192.168.22.251:8002/service', $patient, 'Petugas TM', 1);

        $parts = parse_url($url);
        $this->assertSame('192.168.22.251', $parts['host']);
        $this->assertSame(8002, $parts['port']);
        $this->assertSame('/service/emr/cetak-salinan-rekam-medis', $parts['path']);
        parse_str($parts['query'], $query);
        $this->assertSame('REG 99', $query['noregistrasi']);
        $this->assertSame('PD/12', $query['norec_pd']);
        $this->assertSame('Petugas TM', $query['user']);
        $this->assertSame('1', (string) $query['kdprofile']);
        $this->assertSame('WNI', $query['bangsa']);
        // Token hanya lewat header pada fetch server-side, bukan query string.
        $this->assertArrayNotHasKey('token', $query);
        $this->assertArrayNotHasKey('combined_pdf', $query);
    }

    public function testSalinanPdfFilenameStripsBackendSalinanPrefixWithSepFallbacks(): void
    {
        // Backend salinan sends Content-Disposition: inline; filename="SALINAN-<nosep>.pdf",
        // but entries inside the batch ZIP drop the SALINAN- prefix:
        // SALINAN-0121R0101226V000693.pdf becomes 0121R0101226V000693.pdf.
        $this->assertSame(
            '0001234567890.pdf',
            tmSalinanPdfFilename('inline; filename="SALINAN-0001234567890.pdf"', ['nosep' => '999', 'noregistrasi' => 'REG1'])
        );
        $this->assertSame(
            '0121R0101226V000693.pdf',
            tmSalinanPdfFilename('inline; filename="SALINAN-0121R0101226V000693.pdf"', ['nosep' => '0121R0101226V000693', 'noregistrasi' => 'REG1'])
        );
        // Prefix stripping is case-insensitive; a header without the prefix is kept as-is.
        $this->assertSame(
            'XYZ9.pdf',
            tmSalinanPdfFilename('inline; filename="salinan-XYZ9.pdf"', ['nosep' => '999', 'noregistrasi' => 'REG1'])
        );
        $this->assertSame(
            'ABC123.pdf',
            tmSalinanPdfFilename('inline; filename="ABC123.pdf"', ['nosep' => '999', 'noregistrasi' => 'REG1'])
        );

        // Without a header filename, fall back to the bare SEP number like the backend identifier.
        $this->assertSame(
            '012345.pdf',
            tmSalinanPdfFilename('', ['nosep' => '012345', 'noregistrasi' => 'REG1'])
        );
        $this->assertSame(
            '0123-45.pdf',
            tmSalinanPdfFilename('', ['nosep' => '0123 45', 'noregistrasi' => 'REG1'])
        );

        // Truly without a SEP, mirror the backend rekam-medis-<noregistrasi> fallback (also without prefix).
        $this->assertSame(
            'rekam-medis-REG9.pdf',
            tmSalinanPdfFilename('inline', ['nosep' => '-', 'noregistrasi' => 'REG9'])
        );
    }

    public function testTmPageHasGenerateAllSalinanButtonModalAndDispatchBesideRekamMedis(): void
    {
        $source = $this->tmPageSource();

        $buttonPos = strpos($source, 'id="generateAllSalinanRekamMedis"');
        $rmButtonPos = strpos($source, 'id="generateAllRekamMedis"');
        $this->assertNotFalse($buttonPos);
        $this->assertNotFalse($rmButtonPos);
        $this->assertGreaterThan($rmButtonPos, $buttonPos, 'Tombol Generate Semua Rekam Medis Salinan diletakkan bersebelahan dengan Generate Semua Rekam Medis.');
        $this->assertStringContainsString('Generate Semua Rekam Medis Salinan (ZIP)', $source);
        $this->assertStringContainsString('<i class="fas fa-copy"></i> Generate Semua Rekam Medis Salinan (ZIP)', $source);

        foreach ([
            'batchSalinanModal',
            'batchSalinanTitle',
            'batchSalinanSummary',
            'batchSalinanProgress',
            'batchSalinanProgressBar',
            'batchSalinanCurrentPatient',
            'batchSalinanCurrentStep',
            'batchSalinanLog',
            'batchSalinanError',
            'closeBatchSalinan',
        ] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $source);
        }

        // Dedicated batch_salinan_* endpoints and helper; existing batch_rm_* flow untouched.
        $this->assertStringContainsString("require_once __DIR__ . '/batch_salinan_helpers.php';", $source);
        $this->assertStringContainsString("strpos(\$tmSalinanBatchAction, 'batch_salinan_') === 0", $source);
        $this->assertStringContainsString("'batch_salinan_start', 'batch_salinan_add_pdf', 'batch_salinan_skip', 'batch_salinan_finish', 'batch_salinan_download'", $source);
        $this->assertStringContainsString('tmSalinanStartExport(', $source);
        $this->assertStringContainsString('tmSalinanHandleAction(', $source);
        $this->assertStringNotContainsString('tmBatchHandleAction($tmSalinanBatchAction', $source);
        $this->assertStringContainsString("postBatchRekamMedisAction('batch_rm_start'", $source);

        // Salinan batch is fully separated from the Rekam Medis batch: endpoint,
        // ZIP filename, temp root and session namespace all differ.
        $helper = $this->salinanHelperSource();
        $this->assertStringContainsString("'/emr/cetak-salinan-rekam-medis?'", $helper);
        $this->assertStringNotContainsString("'/emr/cetak-all-rekam-medis?'", $helper);
        $this->assertStringContainsString("'Rekam_Medis_Salinan_'", $helper);
        $this->assertStringContainsString("'tm-rekam-medis-salinan-batch'", $helper);
        $this->assertStringContainsString("'tm_rekam_medis_salinan_jobs'", $helper);
        // Nama file di ZIP batch tanpa awalan SALINAN-.
        $this->assertStringContainsString("preg_replace('/^SALINAN-/i'", $helper);
        $this->assertStringContainsString("require_once __DIR__ . '/batch_rekam_medis_helpers.php';", $helper);
    }

    public function testSalinanBatchScriptReusesRepairStepsAndSalinanActions(): void
    {
        $source = $this->tmPageSource();

        $scriptStart = strpos($source, 'const generateAllSalinanRekamMedisButton = document.getElementById');
        $this->assertNotFalse($scriptStart);
        $salinanScript = substr($source, $scriptStart, 14000);

        // Same pre-print repair steps as Generate Semua Rekam Medis, because the
        // salinan contains the same combined documents.
        $this->assertStringContainsString('await ensureSpriForRekamMedis(patientContext', $salinanScript);
        $this->assertStringContainsString('await ensureAsesmenSementaraIsGadar(patientContext', $salinanScript);

        foreach (['batch_salinan_start', 'batch_salinan_skip', 'batch_salinan_add_pdf', 'batch_salinan_finish'] as $action) {
            $this->assertStringContainsString("'" . $action . "'", $salinanScript);
        }

        $this->assertStringContainsString('Generate Semua Rekam Medis Salinan', $salinanScript);
        $this->assertStringContainsString('Generate Rekam Medis Salinan selesai', $salinanScript);
        $this->assertStringContainsString('PDF Salinan', $salinanScript);
    }
}
