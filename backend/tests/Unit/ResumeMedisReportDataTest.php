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

    public function testProcedureRowsAreUsedOnlyWhenTheMongoSnapshotHasNoPrintableProcedures()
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
        $this->assertSame('85.21--Eksisi lokal lesi mama', $mapped[1]['diagnosaIcd9']['label']);
    }
}
