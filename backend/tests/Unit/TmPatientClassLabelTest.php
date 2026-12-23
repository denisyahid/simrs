<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class TmPatientClassLabelTest extends TestCase
{
    private function tmPageSource(): string
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/tm/index.php');
        $this->assertNotFalse($source);

        return $source;
    }

    public function testPatientNameShowsClassFromFinalRoom(): void
    {
        $source = $this->tmPageSource();

        // Helper kelas dari ruangan akhir: Tulip = kls 1, Dahlia = kls 2, selainnya kls 3.
        $this->assertStringContainsString('function tmPatientClassLabel($ruanganAkhir)', $source);
        $this->assertStringContainsString("stripos(\$ruangan, 'tulip') !== false", $source);
        $this->assertStringContainsString("stripos(\$ruangan, 'dahlia') !== false", $source);
        $this->assertStringContainsString("return 'kls 1';", $source);
        $this->assertStringContainsString("return 'kls 2';", $source);
        $this->assertStringContainsString("return 'kls 3';", $source);

        // Label dihitung dari ruangan akhir pasien dan ditulis pada nama pasien
        // sebelum nama tampilan tabel No. RM dibentuk.
        $this->assertStringContainsString(
            "\$patientClassLabel = tmPatientClassLabel(\$row['ruangan_akhir'] ?? '');",
            $source
        );
        $this->assertStringContainsString(
            "\$patientName .= ' (' . \$patientClassLabel . ')';",
            $source
        );

        $appendPos = strpos($source, "\$patientName .= ' (' . \$patientClassLabel . ')';");
        $tableNamePos = strpos($source, "\$row['namapasien_tabel'] = \$patientName;");
        $this->assertNotFalse($appendPos);
        $this->assertNotFalse($tableNamePos);
        $this->assertLessThan(
            $tableNamePos,
            $appendPos,
            'Label kelas harus ditempel pada nama pasien sebelum nama tampilan tabel dibentuk.'
        );
    }
}
