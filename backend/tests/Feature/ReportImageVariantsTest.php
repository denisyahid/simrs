<?php

namespace Tests\Feature;

use App\Services\DoctorSignatureImage;
use App\Services\ReportStampImage;
use Tests\TestCase;

class ReportImageVariantsTest extends TestCase
{
    public function testItUsesTheOriginalDefaultImageForEveryConfiguredSignature()
    {
        $signatures = [
            ['Adrina', 'adrina.png'],
            ['Azri', 'adrina.png'],
            ['dr. Asih', 'dr-asih.png'],
            ['dr. Deden', 'dr-deden.png'],
            ['Atep', 'atep.png'],
            ['dr. Ferry', 'dr-ferry.png'],
            ['dr. Hendi', 'dr-hendi.png'],
            ['dr. Kevin', 'dr-kevin.png'],
            ['dr. Neng', 'dr-neng.png'],
            ['dr. Sandi', 'dr-sandi.png'],
            ['Sylvana', 'dr-sandi.png'],
            ['dr. Yayu', 'dr-yayu.png'],
            ['dr. Dicky Radiologi', 'dr-dicky-radiologi.png'],
            ['Firdaus', 'firdaus.png'],
            ['Nanda', 'nanda.png'],
            ['Pandi', 'pandi.png'],
            ['Panji', 'panji.png'],
            ['Reja', 'reja.png'],
            ['Rizki', 'rizki.png'],
            ['dr. Richard Laboratorium', 'dr-richard-laboratorium.png'],
        ];

        foreach ($signatures as [$name, $filename]) {
            $expectedPath = public_path('img/doctor-signatures/' . $filename);

            $this->assertFileExists($expectedPath);
            $this->assertSame($expectedPath, DoctorSignatureImage::forName($name));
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
