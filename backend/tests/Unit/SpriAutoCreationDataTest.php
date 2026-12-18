<?php

namespace Tests\Unit;

use App\Services\SpriAutoCreationData;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class SpriAutoCreationDataTest extends TestCase
{
    public function testBillingDateSelectsTheLatestDoctorCpptForTheSameJakartaCalendarDate()
    {
        $rows = [
            [
                'tgl' => '2026-12-09T05:00:00+07:00',
                'created_at' => '2026-12-09 05:10:00',
                'A' => 'Diagnosis lama',
                'P' => 'Rencana lama',
            ],
            [
                // This is Dec 9 in Jakarta even though the UTC date is Dec 8.
                'tgl' => '2026-12-08T23:00:00Z',
                'created_at' => '2026-12-09 08:10:00',
                'A' => 'Resiko Infeksi; Hipotermia',
                'P' => "Monitor tanda infeksi lokal/sistemik\nBatasi pengunjung\nCuci tangan",
            ],
            [
                'tgl' => '2026-12-10T02:00:00+07:00',
                'created_at' => '2026-12-10 02:10:00',
                'A' => 'Diagnosis hari berikutnya',
                'P' => 'Rencana hari berikutnya',
            ],
        ];

        $selected = SpriAutoCreationData::findDoctorCpptForDate($rows, '2026-12-09 06:12:58');

        $this->assertSame('2026-12-09', $selected['date']);
        $this->assertSame('Resiko Infeksi; Hipotermia', $selected['diagnosis']);
        $this->assertSame("Monitor tanda infeksi lokal/sistemik\nBatasi pengunjung\nCuci tangan", $selected['plan']);
    }

    public function testCpptCanUseItsCreatedAtWhenTheAuthoredDateIsMissing()
    {
        $selected = SpriAutoCreationData::findDoctorCpptForDate([
            [
                'tgl' => 'Invalid date',
                'created_at' => '2026-12-09 14:20:00',
                'A' => 'Diagnosis dari CPPT',
                'P' => 'Rencana dari CPPT',
            ],
        ], new DateTimeImmutable('2026-12-09T06:12:58+07:00'));

        $this->assertSame('2026-12-09', $selected['date']);
        $this->assertSame('Diagnosis dari CPPT', $selected['diagnosis']);
        $this->assertSame('Rencana dari CPPT', $selected['plan']);
    }

    public function testNoDoctorCpptOnTheBillingDateReturnsNullInsteadOfUsingAnotherDay()
    {
        $selected = SpriAutoCreationData::findDoctorCpptForDate([
            [
                'tgl' => '2026-12-08T10:00:00+07:00',
                'created_at' => '2026-12-08 10:00:00',
                'A' => 'Diagnosis dari hari lain',
                'P' => 'Rencana dari hari lain',
            ],
        ], '2026-12-09 06:12:58');

        $this->assertNull($selected);
        $this->assertSame('2026-12-09', SpriAutoCreationData::dateOnly('2026-12-08T23:00:00Z'));
    }

    public function testRekamMedisClickChecksForAnExistingSpriBeforeCreatingOne()
    {
        $backendRoot = dirname(__DIR__, 2);
        $repositoryRoot = dirname(__DIR__, 3);
        $controller = file_get_contents($backendRoot . '/app/Http/Controllers/EMR/EMRCtrl.php');
        $routes = file_get_contents($backendRoot . '/routes/web.php');
        $index = file_get_contents($repositoryRoot . '/tm/index.php');

        $this->assertNotFalse($controller);
        $this->assertNotFalse($routes);
        $this->assertNotFalse($index);

        $methodStart = strpos($controller, 'public function ensureSpriForRekamMedis');
        $methodEnd = strpos($controller, 'public function getEMR(Request $r)', $methodStart);
        $this->assertNotFalse($methodStart);
        $this->assertNotFalse($methodEnd);
        $method = substr($controller, $methodStart, $methodEnd - $methodStart);
        $existingCheck = strpos($method, '$existingSpri =');
        $existingBranch = strpos($method, 'if ($existingSpri)');
        $createCall = strpos($method, '$this->saveSuratKeterangan(');
        $this->assertNotFalse($existingCheck);
        $this->assertNotFalse($existingBranch);
        $this->assertNotFalse($createCall);
        $this->assertTrue($existingCheck < $existingBranch && $existingBranch < $createCall);

        $this->assertStringContainsString("->table('SuratPermintaanDirawat')", $method);
        $this->assertStringContainsString("->where('registrasi.norec_pd', \$norecPd)", $method);
        $this->assertStringContainsString("->where('registrasi.noregistrasi', \$noregistrasi)", $method);
        $this->assertStringContainsString('SpriAutoCreationData::findDoctorCpptForDate', $method);
        $this->assertStringContainsString("'diagnosa' => \$cppt['diagnosis'] ?? ''", $method);
        $this->assertStringContainsString("'rencanaTindakan' => \$cppt['plan'] ?? ''", $method);
        $this->assertStringContainsString("'kepalaPenanggungJawab' => \$patient->penanggungjawab ?: '-'", $method);
        $this->assertStringContainsString("'hubungan' => \$patient->hubungankeluarga ?: '-'", $method);
        $this->assertStringContainsString("Route::post('emr/ensure-spri-rekam-medis', 'ensureSpriForRekamMedis')", $routes);

        $ensureClick = strpos($index, 'await ensureSpriForRekamMedis(button, setStatus)');
        $assessmentClick = strpos($index, 'await ensureAsesmenSementaraIsGadar(button, setStatus)', $ensureClick);
        $this->assertNotFalse($ensureClick);
        $this->assertNotFalse($assessmentClick);
        $this->assertTrue($ensureClick < $assessmentClick);
    }
}
