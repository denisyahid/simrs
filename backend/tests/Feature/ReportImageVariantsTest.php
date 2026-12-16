<?php

namespace Tests\Feature;

use App\Services\DoctorSignatureImage;
use App\Services\ReportStampImage;
use Tests\TestCase;

class ReportImageVariantsTest extends TestCase
{
    public function testItSelectsFromFiftyVariantsForEveryConfiguredSignature()
    {
        $signatures = [
            ['Adrina', 'Adrina_50', 'adrina'],
            ['Atep', 'Atep_50', 'atep'],
            ['dr. Asih', 'dr_Asih_50', 'dr.asih'],
            ['dr. Deden', 'dr_Deden_50', 'dr.deden'],
            ['dr. Dicky Radiologi', 'dr_Dicky_Radiologi_50', 'dr.dicky_radiologi'],
            ['dr. Ferry', 'dr_Ferry_50', 'dr.ferry'],
            ['dr. Hendi', 'dr_Hendi_50', 'dr.hendi'],
            ['dr. Kevin', 'dr_Kevin_50', 'dr.kevin'],
            ['dr. Neng', 'dr_Neng_50', 'dr.neng'],
            ['dr. Richard Laboratorium', 'dr_Richard_Laboratorium_50', 'dr.richard_laboratorium'],
            ['dr. Sandi', 'dr_Sandi_50', 'dr.sandi'],
            ['dr. Yayu', 'dr_Yayu_100', 'dr.yayu'],
            ['Firdaus', 'Firdaus_50', 'firdaus'],
            ['Nanda', 'Nanda_50', 'nanda'],
            ['Pandi', 'Pandi_50', 'pandi'],
            ['Panji', 'Panji_50', 'panji'],
            ['Reja', 'Reja_50', 'reja'],
            ['Rizki', 'Rizki_50', 'rizki'],
        ];

        foreach ($signatures as [$name, $directory, $prefix]) {
            $variantDirectory = public_path('img/doctor-signatures/variants/' . $directory);
            $variantFiles = glob($variantDirectory . '/' . $prefix . '_*.png');
            $resolvedPath = DoctorSignatureImage::forName($name);

            $this->assertCount(50, $variantFiles, $name . ' should have exactly 50 supplied variants.');
            $this->assertNotFalse(realpath($resolvedPath), $name . ' should resolve to a real image.');
            $this->assertSame(realpath($variantDirectory), dirname(realpath($resolvedPath)));
            $this->assertMatchesRegularExpression(
                '/^' . preg_quote($prefix, '/') . '_(?:[1-9]|[1-4][0-9]|50)\.png$/',
                basename($resolvedPath)
            );
        }
    }

    public function testItSelectsFromFiftyVariantsForBothReportStamps()
    {
        $stamps = [
            ['laboratory', 'Cap_RSUD_Laboratorium_50', 'cap_rsud_malangbong_laboratorium'],
            ['radiology', 'Cap_RSUD_Radiologi_50', 'cap_rsud_malangbong_radiologi'],
        ];

        foreach ($stamps as [$type, $directory, $prefix]) {
            $variantDirectory = public_path('img/report-stamps/variants/' . $directory);
            $variantFiles = glob($variantDirectory . '/' . $prefix . '_*.png');
            $resolvedPath = ReportStampImage::forType($type);

            $this->assertCount(50, $variantFiles, $type . ' should have exactly 50 supplied stamp variants.');
            $this->assertNotFalse(realpath($resolvedPath), $type . ' stamp should resolve to a real image.');
            $this->assertSame(realpath($variantDirectory), dirname(realpath($resolvedPath)));
            $this->assertMatchesRegularExpression(
                '/^' . preg_quote($prefix, '/') . '_(?:[1-9]|[1-4][0-9]|50)\.png$/',
                basename($resolvedPath)
            );
        }
    }

    public function testUnknownSignatureAndStampNamesDoNotResolve()
    {
        $this->assertNull(DoctorSignatureImage::forName('Unknown Person'));
        $this->assertNull(ReportStampImage::forType('other'));
    }
}
