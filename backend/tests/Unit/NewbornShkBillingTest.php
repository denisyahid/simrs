<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class NewbornShkBillingTest extends TestCase
{
    public function testTmAddsShkToByNyBabyAndMotherNamesAccordingToSepStatus()
    {
        $tmPath = dirname(__DIR__, 3) . '/tm/index.php';
        $tmSource = file_get_contents($tmPath);
        $this->assertNotFalse($tmSource);

        $this->assertStringContainsString("baby.namapasien ILIKE '%By Ny%'", $tmSource);
        $this->assertStringContainsString("ps.namapasien ILIKE '%By Ny%'", $tmSource);
        $this->assertStringContainsString('AS has_shk_self', $tmSource);
        $this->assertStringContainsString('AS has_shk_baby_sep', $tmSource);
        $this->assertStringContainsString('AS has_shk_baby_no_sep', $tmSource);
        $this->assertStringContainsString("\$billingLabels[] = 'SHK';", $tmSource);
        $this->assertStringContainsString('DATE(baby_pd.tglpulang) = DATE(pd.tglpulang)', $tmSource);
    }

    public function testTmAddsTransfusiLabelWhenBillingContainsTransfusionProduct()
    {
        $tmPath = dirname(__DIR__, 3) . '/tm/index.php';
        $tmSource = file_get_contents($tmPath);
        $this->assertNotFalse($tmSource);

        $this->assertStringContainsString("ILIKE '%TRANSFUSI%'", $tmSource);
        $this->assertStringContainsString("ILIKE '%TRANFUSI%'", $tmSource);
        $this->assertStringContainsString('AS has_transfusi', $tmSource);
        $this->assertStringContainsString("'has_transfusi' => 'TRANSFUSI'", $tmSource);
    }

    public function testTmAddsAncOnlyForFemaleNonBabyWithMaternityBilling()
    {
        $tmPath = dirname(__DIR__, 3) . '/tm/index.php';
        $tmSource = file_get_contents($tmPath);
        $this->assertNotFalse($tmSource);

        $this->assertStringContainsString('AS has_anc', $tmSource);
        $this->assertStringContainsString("ru.namaruangan ILIKE '%Lavender%'", $tmSource);
        $this->assertStringContainsString('pp.hargasatuan > 0', $tmSource);
        $this->assertStringContainsString('LEFT JOIN ruangan_m ru ON ru.id = apd.objectruanganfk', $tmSource);
        $this->assertStringContainsString("ILIKE '%PERSALINAN%'", $tmSource);
        $this->assertStringContainsString("ILIKE '%OPERASI%'", $tmSource);
        $this->assertStringContainsString('AS is_bayi', $tmSource);
        $this->assertStringContainsString("empty(\$row['is_bayi'])", $tmSource);
        $this->assertStringContainsString("stripos((string) (\$row['jeniskelamin'] ?? ''), 'perempuan') !== false", $tmSource);
        $this->assertStringContainsString("\$billingLabels[] = 'ANC';", $tmSource);
    }

    public function testCombinedRecordAppendsEligibleNewbornBilling()
    {
        $controllerPath = dirname(__DIR__, 2) . '/app/Http/Controllers/EMR/ReportEMRCtrl.php';
        $controller = file_get_contents($controllerPath);
        $this->assertNotFalse($controller);

        $this->assertStringContainsString(
            '$this->findEligibleNewbornBillingRegistrations($registration, $kdProfile)',
            $controller
        );
        $this->assertStringContainsString("\$newbornBillingParams['noregistrasi'] = \$newbornBillingRegistration->noregistrasi;", $controller);
        $this->assertStringContainsString("\$newbornBillingParams['norec_pd'] = \$newbornBillingRegistration->norec;", $controller);
        $this->assertStringContainsString("'Billing bayi SHK'", $controller);
        $this->assertStringContainsString("->where('baby.isbayi', true)", $controller);
        $this->assertStringContainsString("->join('pasien_m as mother', 'mother.nocm', '=', 'baby.nocmfkibu')", $controller);
        $this->assertStringContainsString('DATE(baby_pd.tglpulang) = DATE(mother_pd.tglpulang)', $controller);
        $this->assertStringContainsString("->where('birth_ru.namaruangan', 'ilike', '%Lavender%')", $controller);
        $this->assertStringContainsString("'%PERSALINAN%'", $controller);
        $this->assertStringContainsString("'%OPERASI%'", $controller);
        $this->assertStringContainsString('->whereNotExists(function ($query) use ($kdProfile)', $controller);
        $this->assertStringContainsString("BTRIM(baby_sep.nosep) <> '-'", $controller);
    }
}
