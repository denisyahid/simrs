<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/tm/rekam_medis_salinan_helpers.php';

class RekamMedisSalinanTest extends TestCase
{
    public function testTmIndexHasRekamMedisSalinanButtonBesideRekamMedisInNewTab(): void
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/tm/index.php');
        $this->assertNotFalse($source);

        $rmPos = strpos($source, '<i class="fas fa-file-medical-alt"></i> Rekam Medis');
        $salinanPos = strpos($source, '<i class="fas fa-copy"></i> Rekam Medis Salinan');
        $resumePos = strpos($source, '<i class="fas fa-file-pdf"></i> Resume');
        $this->assertNotFalse($rmPos);
        $this->assertNotFalse($salinanPos);
        $this->assertNotFalse($resumePos);
        $this->assertLessThan($salinanPos, $rmPos);
        $this->assertLessThan($resumePos, $salinanPos);

        $this->assertStringContainsString('rekam_medis_salinan.php', $source);
        $this->assertStringContainsString('target="_blank" rel="noopener noreferrer" class="btn-rekam-medis-salinan"', $source);
        $this->assertStringContainsString('$salinanParams[\'norec_pd\']', $source);
        $this->assertStringContainsString('$salinanParams[\'noregistrasi\']', $source);

        // Button does not use the exact class token btn-rekam-medis (which runs SPRI / Asesmen repair JS).
        $pos = strpos($source, 'class="btn-rekam-medis-salinan"');
        $buttonTag = substr($source, $pos - 10, 60);
        $this->assertStringNotContainsString('class="btn-rekam-medis"', $buttonTag);
    }

    public function testSignatureCollectionFromGoogleDriveZipIsBundledLocally(): void
    {
        $root = dirname(__DIR__, 3) . '/tm/ttd';
        $groups = tmSalinanTtdGroups();
        $this->assertCount(18, $groups);

        $dokterCount = 0;
        $petugasCount = 0;
        $totalPng = 0;
        foreach ($groups as $slug => $info) {
            $folderPath = $root . '/' . $slug;
            $this->assertDirectoryExists($folderPath);
            $pngs = tmSalinanListSignatureFiles($slug, $root);
            $this->assertCount(100, $pngs, 'Setiap orang di link punya 100 variasi tanda tangan: ' . $slug);
            $totalPng += count($pngs);
            if ($info['group'] === 'dokter') {
                $dokterCount++;
            } else {
                $petugasCount++;
            }
        }
        $this->assertSame(10, $dokterCount);
        $this->assertSame(8, $petugasCount);
        $this->assertSame(1800, $totalPng);

        $sample = $root . '/04_dr_Deden/dr_Deden_001_r01c01.png';
        $this->assertFileExists($sample);
        $bytes = file_get_contents($sample);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr((string) $bytes, 0, 8));
        $this->assertSame(6, ord((string) $bytes[25]), 'PNG tanda tangan transparan memakai alpha channel (color type 6).');
        $this->assertFileExists(dirname(__DIR__, 3) . '/tm/logo-rs.png');
    }

    public function testNameMatchingUsesWholeTokensAndKnowsThe18Signers(): void
    {
        $this->assertSame('04_dr_Deden', tmSalinanMatchTtdFolder('dr. Deden, M.Kes'));
        $this->assertSame('01_dr_Dicky_Radiologi', tmSalinanMatchTtdFolder('dr. Dicky'));
        $this->assertSame('02_dr_Richard_Laboratorium', tmSalinanMatchTtdFolder('dr. Richard'));
        $this->assertSame('11_Nailah', tmSalinanMatchTtdFolder('Nailah'));
        $this->assertSame('13_Sylvana', tmSalinanMatchTtdFolder('Sylvana'));
        $this->assertSame('17_Pandi', tmSalinanMatchTtdFolder('Pandi'));
        $this->assertSame('18_Panji', tmSalinanMatchTtdFolder('Panji'));
        // Ananda is a different token from Nanda.
        $this->assertSame('', tmSalinanMatchTtdFolder('Ananda Putra'));
        $this->assertSame('', tmSalinanMatchTtdFolder('Budi Santoso'));
        $this->assertSame('04_dr_Deden', tmSalinanMatchTtdFolder('dr. Deden Pratama', 'dokter'));
        $this->assertSame('', tmSalinanMatchTtdFolder('Nailah', 'dokter'));
    }

    public function testSourceModeWhitelistRejectsArbitraryPaths(): void
    {
        $this->assertSame('random_all', tmSalinanNormalizeSourceMode('../../../../etc/passwd'));
        $this->assertSame('random_all', tmSalinanNormalizeSourceMode('99_folder_palsu'));
        $this->assertSame('author', tmSalinanNormalizeSourceMode('../../tm', 'author'));
        $this->assertSame('04_dr_Deden', tmSalinanNormalizeSourceMode('04_dr_Deden'));
        $this->assertSame('random_dokter', tmSalinanNormalizeSourceMode('random_dokter'));
    }

    public function testRandomSignatureComesFromItsOwnFolderInTheLink(): void
    {
        $groups = tmSalinanTtdGroups();
        $parafFiles = tmSalinanListSignatureFiles('11_Nailah');
        $this->assertCount(100, $parafFiles);

        // Fixed person folder -> 100% pilihan dari folder orang itu saja, variasi berubah-ubah.
        $pickedNames = array();
        for ($i = 0; $i < 30; $i++) {
            $sig = tmSalinanPickSignature('04_dr_Deden', '', 40, 20);
            $this->assertNotNull($sig);
            $this->assertSame('04_dr_Deden', $sig['folder']);
            $this->assertStringStartsWith('ttd/04_dr_Deden/', $sig['src']);
            $this->assertFileExists(dirname(__DIR__, 3) . '/tm/' . $sig['src']);
            $this->assertGreaterThan(0, $sig['width_mm']);
            $this->assertGreaterThan(0, $sig['height_mm']);
            $this->assertLessThanOrEqual(20.01, $sig['height_mm']);
            $this->assertLessThanOrEqual(40.01, $sig['width_mm']);
            $this->assertContains($sig['filename'], tmSalinanListSignatureFiles('04_dr_Deden'));
            $pickedNames[$sig['filename']] = true;
        }
        $this->assertGreaterThan(1, count($pickedNames), 'Tanda tangan acak harus menghasilkan variasi yang berbeda-beda.');

        // Match dokter / author menggunakan ttd orang yang sesuai namanya di link.
        $matchDokter = tmSalinanPickSignature('match_dokter', 'dr. Deden', 40, 20);
        $this->assertSame('04_dr_Deden', $matchDokter['folder']);
        $matchPetugas = tmSalinanPickSignature('author', 'Nailah', 20, 9.5);
        $this->assertSame('11_Nailah', $matchPetugas['folder']);

        // random_all mengambil dari banyak orang/folder berbeda di kumpulan link.
        $randomAllFolders = array();
        for ($i = 0; $i < 60; $i++) {
            $sig = tmSalinanPickSignature('random_all', '', 30, 12);
            $this->assertArrayHasKey($sig['folder'], $groups);
            $randomAllFolders[$sig['folder']] = true;
        }
        $this->assertGreaterThan(1, count($randomAllFolders));

        // random_dokter hanya mengambil dari kelompok dokter (10 orang pertama), random_petugas dari petugas.
        for ($i = 0; $i < 30; $i++) {
            $dokterSig = tmSalinanPickSignature('random_dokter', '', 40, 20);
            $this->assertSame('dokter', $groups[$dokterSig['folder']]['group']);
            $petugasSig = tmSalinanPickSignature('random_petugas', '', 40, 20);
            $this->assertSame('petugas', $groups[$petugasSig['folder']]['group']);
        }
    }

    public function testPageUsesPortAndLocalTtdImagesWithSalinanStampAndPrintRules(): void
    {
        $page = file_get_contents(dirname(__DIR__, 3) . '/tm/rekam_medis_salinan.php');
        $this->assertNotFalse($page);
        $this->assertStringContainsString('<title>Rekam Medis Salinan', $page);
        $this->assertStringContainsString('rekam_medis_salinan_helpers.php', $page);
        $this->assertStringContainsString('class="salinan-stamp">SALINAN<', $page);
        $this->assertStringContainsString('tmSalinanPickSignature(', $page);
        $this->assertStringContainsString('tmSalinanFetchPatient(', $page);
        $this->assertStringContainsString('tmSalinanFetchDocuments(', $page);
        $this->assertStringContainsString('logo-rs.png', $page);
        $this->assertStringContainsString('@page {', $page);
        $this->assertStringContainsString('A4 portrait', $page);
        $this->assertStringContainsString('@media print', $page);
        $this->assertStringContainsString('window.print()', $page);
        $this->assertStringNotContainsString('btn-rekam-medis"', $page);
    }

    public function testHumanizeAndDateHelpersProduceCleanLabels(): void
    {
        $this->assertSame('Resume Medis', tmSalinanHumanizeDocumentName('resumeMedis'));
        $this->assertSame('Surat Permintaan Dirawat (SPRI)', tmSalinanHumanizeDocumentName('SuratPermintaanDirawat'));
        $this->assertSame('22 Desember 2026', tmSalinanFormatTanggalIndo('2026-12-22'));
        $this->assertSame('-', tmSalinanFormatTanggalIndo(''));
    }
}
