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
            ['dr. Peri Hidayat', 'dr-hendi.png'],
            ['dr. Kevin', 'dr-kevin.png'],
            ['dr. Neng', 'dr-neng.png'],
            ['dr. Sandi', 'dr-sandi.png'],
            ['Sylvana', 'dr-sandi.png'],
            ['dr. Yayu', 'dr-yayu.png'],
            ['dr. Yanuar', 'dr-yayu.png'],
            ['dr. Dicky Radiologi', 'dr-dicky-radiologi.png'],
            ['Firdaus', 'firdaus.png'],
            ['Nailah', 'nailah.png'],
            ['Nanda', 'nanda.png'],
            ['Ananda, A.Md.A.K', 'nanda.png'],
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

    public function testReferralYanuarUsesTheYayuSignatureAlias()
    {
        $yayuPath = public_path('img/doctor-signatures/dr-yayu.png');

        $this->assertFileExists($yayuPath);
        $this->assertSame('Yayu', DoctorSignatureImage::referralAliasFor('dr. Yanuar'));
        $this->assertNull(DoctorSignatureImage::referralAliasFor('dr. Sandi'));
        $this->assertSame($yayuPath, DoctorSignatureImage::forName('dr. Yanuar'));
    }

    public function testReferralPeriUsesTheHendiSignatureAlias()
    {
        $hendiPath = public_path('img/doctor-signatures/dr-hendi.png');
        $periName = 'Dr. Peri Hidayat';

        $this->assertFileExists($hendiPath);
        $this->assertSame('Hendi', DoctorSignatureImage::referralAliasFor($periName));
        $this->assertSame($hendiPath, DoctorSignatureImage::forName($periName));
        $this->assertSame($hendiPath, DoctorSignatureImage::forName(DoctorSignatureImage::referralAliasFor($periName)));
    }

    public function testLaboratoryNailahUsesHerOwnSignature()
    {
        $firdausPath = public_path('img/doctor-signatures/firdaus.png');
        $nailahPath = public_path('img/doctor-signatures/nailah.png');

        $this->assertFileExists($firdausPath);
        $this->assertFileExists($nailahPath);
        $this->assertSame($nailahPath, DoctorSignatureImage::forName('Nailah'));
        $this->assertSame($nailahPath, DoctorSignatureImage::forLaboratoryName('Nailah'));
        $this->assertSame($nailahPath, DoctorSignatureImage::forLaboratoryName('Nailah, A.Md.A.K'));
        $this->assertNotSame($firdausPath, $nailahPath);
        $this->assertNotSame(hash_file('sha256', $firdausPath), hash_file('sha256', $nailahPath));

        $controllerPath = dirname(__DIR__, 2) . '/app/Http/Controllers/Laboratorium/LaboratoriumCtrl.php';
        $controller = file_get_contents($controllerPath);
        $this->assertNotFalse($controller);
        $this->assertStringContainsString('DoctorSignatureImage::forLaboratoryName($dataRegis->dokterpemeriksa', $controller);
        $this->assertStringContainsString('DoctorSignatureImage::forLaboratoryName($dataRegis->namapegawaiverif', $controller);
    }

    public function testReportStampsUseDeterministicSourcesInsteadOfRandomSizedVariants()
    {
        $stamps = [
            ['laboratory', 'img/laboratory-stamp.png'],
            ['radiology', 'img/radiology-stamp.png'],
        ];

        foreach ($stamps as [$type, $relativePath]) {
            $expectedPath = public_path($relativePath);

            $this->assertFileExists($expectedPath);
            $this->assertSame($expectedPath, ReportStampImage::forType($type));
            $this->assertSame($expectedPath, ReportStampImage::forType($type));
        }

        $monochromeRadiologyPath = public_path('img/radiology-stamp-report-bw.png');
        $this->assertFileExists($monochromeRadiologyPath);
        $this->assertSame($monochromeRadiologyPath, ReportStampImage::forType('radiology', true));
    }

    public function testUnknownSignatureAndStampNamesDoNotResolve()
    {
        $this->assertNull(DoctorSignatureImage::forName('Unknown Person'));
        $this->assertNull(ReportStampImage::forType('other'));
    }
}
