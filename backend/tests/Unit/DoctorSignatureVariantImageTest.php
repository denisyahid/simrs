<?php

namespace Tests\Unit;

use App\Services\DoctorSignatureVariantImage;
use Tests\TestCase;

class DoctorSignatureVariantImageTest extends TestCase
{
    public function testDemoSignatureArchiveContainsOneHundredImagesForEachOfEighteenSigners()
    {
        $root = public_path('img/doctor-signatures-v2');
        $directories = glob($root . '/*', GLOB_ONLYDIR);

        $this->assertIsArray($directories);
        $this->assertCount(18, $directories);
        foreach ($directories as $directory) {
            $files = glob($directory . '/*.png');
            $this->assertIsArray($files);
            $this->assertCount(100, $files);
        }
    }

    public function testRandomSignatureUsesOnlyTheMatchingSignerPool()
    {
        $signature = DoctorSignatureVariantImage::forName('Dr. Dicky Radiologi');

        $this->assertIsString($signature);
        $this->assertStringStartsWith('data:image/png;base64,', $signature);
        $imageBytes = base64_decode(substr($signature, strlen('data:image/png;base64,')), true);
        $this->assertIsString($imageBytes);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $imageBytes);
    }

    public function testUnknownOrAmbiguousSignerDoesNotBorrowAnotherPersonsSignature()
    {
        $this->assertNull(DoctorSignatureVariantImage::forName('Adrina'));
        $this->assertNull(DoctorSignatureVariantImage::forName('Dicky Deden'));
    }

    public function testSylvanaAndRejaUseReducedLinearDisplayScaleOnly()
    {
        $this->assertSame(0.8, DoctorSignatureVariantImage::displayScaleForName('Dr. Sylvana'));
        $this->assertSame(0.8, DoctorSignatureVariantImage::displayScaleForName('Reja'));
        $this->assertSame(1.0, DoctorSignatureVariantImage::displayScaleForName('Dr. Nanda'));
        $this->assertSame(1.0, DoctorSignatureVariantImage::displayScaleForName('Nanda Sylvana'));
    }
}
