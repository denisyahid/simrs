<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class TmTanggalPulangTest extends TestCase
{
    private function tmPageSource(): string
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/tm/index.php');
        $this->assertNotFalse($source);

        return $source;
    }

    public function testTanggalPulangColumnUsesIndonesianDayMonthFormat(): void
    {
        $source = $this->tmPageSource();

        // Kolom Tgl Pulang memakai helper format Indonesia ("20 - 12" menjadi "20 desember").
        $this->assertStringContainsString('function tmFormatTanggalId($value)', $source);
        $this->assertStringContainsString("tmFormatTanggalId(\$row['tglpulang'] ?? '')", $source);

        // Nama bulan Indonesia (huruf kecil) untuk ke-12 bulan.
        foreach ([
            "'januari'", "'februari'", "'maret'", "'april'", "'mei'", "'juni'",
            "'juli'", "'agustus'", "'september'", "'oktober'", "'november'", "'desember'",
        ] as $monthName) {
            $this->assertStringContainsString($monthName, $source);
        }

        // Hari tanpa nol di depan (format j) diikuti nama bulan; hasil kosong tetap "-".
        $this->assertStringContainsString("date('j', \$timestamp)", $source);
        $this->assertStringContainsString("date('n', \$timestamp)", $source);

        // Format angka lama "20 - 12" tidak dipakai lagi pada kolom tanggal pulang.
        $this->assertStringNotContainsString("date('d - m'", $source);
    }
}
