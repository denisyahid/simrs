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
        $this->assertStringContainsString("BTRIM(self_sep.nosep) <> '-'", $tmSource);
        $this->assertStringContainsString("BTRIM(baby_sep.nosep) <> '-'", $tmSource);
        $this->assertStringContainsString("\$billingLabels[] = 'SHK';", $tmSource);
        $this->assertStringContainsString('DATE(baby_pd.tglpulang) = DATE(pd.tglpulang)', $tmSource);
    }

    public function testTmPatientSearchClearsDateFiltersAndSearchesAllPeriods()
    {
        $tmPath = dirname(__DIR__, 3) . '/tm/index.php';
        $tmSource = file_get_contents($tmPath);
        $this->assertNotFalse($tmSource);

        $this->assertStringContainsString('$searchAllPeriods = $search !== \'\';', $tmSource);
        $this->assertStringContainsString('$tgl_awal = \'\';', $tmSource);
        $this->assertStringContainsString('$tgl_akhir = \'\';', $tmSource);
        $this->assertStringContainsString('if (!$searchAllPeriods) {', $tmSource);
        $this->assertStringContainsString(
            "foreach (['filter_tipe', 'tgl_awal', 'tgl_akhir', 'tgl_pulang_filter'] as \$dateParam)",
            $tmSource
        );
        $this->assertStringContainsString(
            "foreach (['filter_tipe', 'tgl_awal', 'tgl_akhir', 'tgl_pulang_filter', 'search', 'page', 'action', 'export_excel'] as \$dateParam)",
            $tmSource
        );

        $searchModePosition = strpos($tmSource, '$searchAllPeriods = $search !== \'\';');
        $dateResetPosition = strpos($tmSource, 'if ($searchAllPeriods) {', $searchModePosition);
        $defaultDateRangePosition = strpos($tmSource, 'if (empty($tgl_awal) && empty($tgl_akhir))', $dateResetPosition);
        $this->assertNotFalse($searchModePosition);
        $this->assertNotFalse($dateResetPosition);
        $this->assertNotFalse($defaultDateRangePosition);
        $this->assertTrue($searchModePosition < $dateResetPosition && $dateResetPosition < $defaultDateRangePosition);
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

    public function testTmAddsAncForFemaleNonBabyInLavenderAndShkForDeliveryBilling()
    {
        $tmPath = dirname(__DIR__, 3) . '/tm/index.php';
        $tmSource = file_get_contents($tmPath);
        $this->assertNotFalse($tmSource);

        $this->assertStringContainsString('ru_akhir.namaruangan AS ruangan_akhir', $tmSource);
        $this->assertStringContainsString("stripos((string) (\$row['ruangan_akhir'] ?? ''), 'lavender') !== false", $tmSource);
        $this->assertStringContainsString('AS has_shk_delivery', $tmSource);
        $this->assertStringContainsString('pp.hargasatuan > 0', $tmSource);
        $this->assertStringContainsString("ILIKE '%PERSALINAN%'", $tmSource);
        $this->assertStringContainsString("ILIKE '%OPERASI%'", $tmSource);
        $this->assertStringContainsString('AS is_bayi', $tmSource);
        $this->assertStringContainsString("\$isFemaleNonBaby = empty(\$row['is_bayi'])", $tmSource);
        $this->assertStringContainsString("stripos((string) (\$row['jeniskelamin'] ?? ''), 'perempuan') !== false", $tmSource);
        $this->assertStringContainsString('if ($isFemaleNonBaby && $isInMaternityWard)', $tmSource);
        $this->assertStringContainsString("(\$isFemaleNonBaby && \$isInMaternityWard && !empty(\$billingFlags['has_shk_delivery']))", $tmSource);
        $this->assertStringContainsString("\$billingFlags['has_shk_delivery']", $tmSource);
        $this->assertStringContainsString("\$billingLabels[] = 'ANC';", $tmSource);
        $this->assertStringContainsString("\$billingLabels[] = 'SHK';", $tmSource);
        $this->assertStringNotContainsString('AS has_anc', $tmSource);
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
        $this->assertStringContainsString("->join('ruangan_m as baby_ru', 'baby_ru.id', '=', 'baby_pd.objectruanganlastfk')", $controller);
        $this->assertStringContainsString("->where('baby_ru.namaruangan', 'ilike', '%Perinatologi%')", $controller);
        $this->assertStringContainsString('->join(\'pasiendaftar_t as mother_pd\', function ($join) use ($motherRegistration)', $controller);
        $this->assertStringContainsString('->where(\'mother_pd.norec\', $motherRegistration->norec)', $controller);
        $this->assertStringContainsString("->join('pasien_m as mother', 'mother.id', '=', 'mother_pd.nocmfk')", $controller);
        $this->assertStringContainsString("->whereRaw('DATE(baby_pd.tglpulang) = DATE(mother_pd.tglpulang)')", $controller);
        $this->assertStringContainsString("BTRIM(baby.namapasien) ~* ',[[:space:]]*BY[[:space:]]'", $controller);
        $this->assertStringContainsString('REGEXP_REPLACE(UPPER(BTRIM(baby.namapasien))', $controller);
        $this->assertStringContainsString('REGEXP_REPLACE(UPPER(BTRIM(mother.namapasien))', $controller);
        $this->assertStringNotContainsString('baby.nocmfkibu', $controller);
        $this->assertStringNotContainsString('mother_ru.namaruangan', $controller);
        $this->assertStringContainsString('$billingController->cetakBilling(new Request($newbornBillingParams))', $controller);
        $this->assertStringContainsString("'newborn_billing_selection'", $controller);
        $motherBillingPosition = strpos($controller, "appendCombinedPdf(\$pdfMerger, \$billingPdf, 'Billing'");
        $newbornBillingPosition = strpos($controller, "appendCombinedPdf(\$pdfMerger, \$newbornBillingPdf, 'Billing bayi SHK'");
        $this->assertNotFalse($motherBillingPosition);
        $this->assertNotFalse($newbornBillingPosition);
        $this->assertTrue($motherBillingPosition < $newbornBillingPosition);
        $this->assertStringContainsString('->whereNotExists(function ($query)', $controller);
        $this->assertStringContainsString("->whereColumn('baby_sep.noregistrasifk', 'baby_pd.norec')", $controller);
        $this->assertStringContainsString('NULLIF(BTRIM(baby_sep.nosep), \'\') IS NOT NULL', $controller);
        $this->assertStringContainsString("BTRIM(baby_sep.nosep) <> '-'", $controller);
        $this->assertStringNotContainsString("->where('baby_sep.statusenabled', true)", $controller);
        $this->assertStringNotContainsString('->where(\'baby_sep.kdprofile\', $kdProfile)', $controller);
    }

    public function testStandaloneBillingViewPrintsPatientNameAndMedicalRecordNumber()
    {
        $billingViewPath = dirname(__DIR__, 2) . '/resources/views/report/kasir/billing.blade.php';
        $billingView = file_get_contents($billingViewPath);
        $this->assertNotFalse($billingView);

        $this->assertStringContainsString('$res[\'identitas\']->namapasien', $billingView);
        $this->assertStringContainsString('$res[\'identitas\']->nocm', $billingView);
    }
}
