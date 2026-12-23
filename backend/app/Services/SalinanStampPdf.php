<?php

namespace App\Services;

use RuntimeException;
use setasign\Fpdi\Fpdi;

/**
 * Menambahkan tanda "SALINAN" (watermark diagonal lembut + label kecil di kaki halaman)
 * pada setiap halaman PDF Salinan Rekam Medis tanpa mengubah isi dokumen asli.
 * Memakai FPDI yang memang sudah menjadi dependensi wajib webklex/laravel-pdfmerger.
 */
class SalinanStampPdf extends Fpdi
{
    /**
     * Beri tanda SALINAN pada semua halaman PDF biner dan kembalikan PDF biner hasilnya.
     *
     * Bila $title diisi, judul internal PDF (metadata /Title) disamakan dengan
     * nama file unduhan sehingga nama dokumen yang tampil/disimpan dari
     * penampil PDF browser sama dengan nama file pada Content-Disposition.
     */
    public static function applyWatermark($pdfContents, $temporaryDirectory = null, $title = null)
    {
        if (!is_string($pdfContents) || strncmp($pdfContents, '%PDF-', 5) !== 0) {
            throw new RuntimeException('Data PDF Salinan Rekam Medis tidak valid.');
        }

        $tmpDir = is_string($temporaryDirectory) && is_dir($temporaryDirectory) && is_writable($temporaryDirectory)
            ? $temporaryDirectory
            : sys_get_temp_dir();

        $inputPath = tempnam($tmpDir, 'salinan-rm-');
        if ($inputPath === false) {
            throw new RuntimeException('Tidak dapat membuat file sementara untuk salinan rekam medis.');
        }

        try {
            if (file_put_contents($inputPath, $pdfContents) !== strlen($pdfContents)) {
                throw new RuntimeException('Gagal menulis file sementara salinan rekam medis.');
            }

            $stamper = new self('P', 'mm');
            if (is_string($title) && trim($title) !== '') {
                $stamper->SetTitle($title);
            }
            $stamper->SetMargins(0, 0, 0);
            $stamper->SetAutoPageBreak(false, 0);

            $pageCount = $stamper->setSourceFile($inputPath);
            for ($pageNum = 1; $pageNum <= $pageCount; $pageNum++) {
                $templateId = $stamper->importPage($pageNum);
                $tplSize = $stamper->getTemplateSize($templateId);
                $widthMm = (float) $tplSize['width'];
                $heightMm = (float) $tplSize['height'];
                if ($widthMm <= 0 || $heightMm <= 0) {
                    continue;
                }

                // FPDF mengharapkan ukuran array dalam urutan portrait (sisi pendek dulu).
                $portraitSize = $widthMm > $heightMm
                    ? [$heightMm, $widthMm]
                    : [$widthMm, $heightMm];
                $orientation = $widthMm > $heightMm ? 'L' : 'P';

                $stamper->AddPage($orientation, $portraitSize);
                $stamper->useTemplate($templateId, 0, 0, $widthMm, $heightMm);
                // Overlay SALINAN tidak digambar lagi (diminta hapus dari setiap halaman).
            }

            $stampedPdf = $stamper->Output('S');
            if (!is_string($stampedPdf) || strncmp($stampedPdf, '%PDF-', 5) !== 0) {
                throw new RuntimeException('Gagal membuat PDF bertanda salinan.');
            }

            return $stampedPdf;
        } finally {
            if (is_file($inputPath)) {
                @unlink($inputPath);
            }
        }
    }

    /** Gambar watermark diagonal SALINAN dan label kecil di bagian bawah halaman ini. */
    public function drawSalinanOverlay()
    {
        $text = 'SALINAN';
        $this->SetFont('Arial', 'B', 10);
        $widthAt10PtMm = $this->GetStringWidth($text);
        $widthAt10PtPt = $widthAt10PtMm * $this->k;

        $targetWidthPt = min((float) $this->w, (float) $this->h) * $this->k * 0.62;
        $sizePt = (int) round(10 * $targetWidthPt / max(1.0, $widthAt10PtPt));
        $sizePt = max(36, min(110, $sizePt));

        $this->SetFont('Arial', 'B', $sizePt);
        $textWidthPt = $this->GetStringWidth($text) * $this->k;

        // Rotasi -30 derajat di sekitar titik tengah halaman (sumbu PDF berorigin kiri bawah).
        $angle = -30;
        $radians = deg2rad($angle);
        $cos = cos($radians);
        $sin = sin($radians);
        $centerXPt = ((float) $this->w / 2) * $this->k;
        $centerYPt = ((float) $this->h / 2) * $this->k;

        $this->_out(sprintf(
            'q 0.90 0.90 0.90 rg %.4F %.4F %.4F %.4F %.2F %.2F cm BT /F%d %.2F Tf %.2F %.2F Td (%s) Tj ET Q',
            $cos,
            $sin,
            -$sin,
            $cos,
            $centerXPt,
            $centerYPt,
            (int) $this->CurrentFont['i'],
            (float) $this->FontSizePt,
            -($textWidthPt / 2),
            -((float) $this->FontSizePt * 0.34),
            $this->_escape($text)
        ));

        $this->SetFont('Arial', 'B', 9);
        $this->SetTextColor(30, 30, 30);
        $this->Text(10, ((float) $this->h) - 4.5, $text);
        $this->SetTextColor(0, 0, 0);
    }
}
