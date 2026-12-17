<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Converts each PDF page into a single raster image embedded in a fresh PDF.
 * This removes the selectable/searchable text layer; it is not a substitute for
 * a cryptographic signature or a tamper-proof document workflow.
 */
class RasterizedPdf
{
    const DPI = 200;

    /** Return whether the server has the tools required for image-only output. */
    public static function isAvailable()
    {
        return self::findGhostscript() !== null && class_exists('FPDF');
    }

    /** Rasterize PDF bytes and return an image-only PDF with the same page count. */
    public static function convertContents($pdfContents, $temporaryDirectory = null)
    {
        if (!is_string($pdfContents) || strncmp($pdfContents, '%PDF-', 5) !== 0) {
            throw new RuntimeException('The report is not a valid PDF.');
        }

        $temporaryDirectory = $temporaryDirectory ?: sys_get_temp_dir();
        $temporaryDirectory = realpath($temporaryDirectory);
        if ($temporaryDirectory === false || !is_dir($temporaryDirectory) || !is_writable($temporaryDirectory)) {
            throw new RuntimeException('A writable temporary directory is required to rasterize the report.');
        }

        $workingDirectory = $temporaryDirectory . DIRECTORY_SEPARATOR . 'raster-pdf-' . bin2hex(random_bytes(12));
        if (!@mkdir($workingDirectory, 0700)) {
            throw new RuntimeException('Unable to create a temporary directory for PDF rasterization.');
        }

        try {
            $sourcePath = $workingDirectory . DIRECTORY_SEPARATOR . 'source.pdf';
            $imagePattern = $workingDirectory . DIRECTORY_SEPARATOR . 'page-%04d.png';
            if (file_put_contents($sourcePath, $pdfContents) !== strlen($pdfContents)) {
                throw new RuntimeException('Unable to write the temporary PDF for rasterization.');
            }

            self::renderPages($sourcePath, $imagePattern);
            $imagePaths = glob($workingDirectory . DIRECTORY_SEPARATOR . 'page-*.png');
            if (!is_array($imagePaths) || empty($imagePaths)) {
                throw new RuntimeException('PDF rasterization did not produce any page images.');
            }
            natsort($imagePaths);

            return self::buildImageOnlyPdf(array_values($imagePaths));
        } finally {
            self::removeWorkingDirectory($workingDirectory);
        }
    }

    /** Build a PDF where each supplied PNG is the sole page object. */
    private static function buildImageOnlyPdf(array $imagePaths)
    {
        if (!class_exists('FPDF')) {
            throw new RuntimeException('FPDF is required to create the image-only report PDF.');
        }

        $pdf = new \FPDF('P', 'mm');
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);

        foreach ($imagePaths as $imagePath) {
            $imageSize = @getimagesize($imagePath);
            if (!is_array($imageSize) || empty($imageSize[0]) || empty($imageSize[1])) {
                throw new RuntimeException('A rendered PDF page could not be read as a PNG image.');
            }

            $widthMm = $imageSize[0] * 25.4 / self::DPI;
            $heightMm = $imageSize[1] * 25.4 / self::DPI;
            $isLandscape = $widthMm > $heightMm;
            // FPDF expects its custom size in portrait order and swaps it for L.
            $pageSize = $isLandscape
                ? [$heightMm, $widthMm]
                : [$widthMm, $heightMm];

            $pdf->AddPage($isLandscape ? 'L' : 'P', $pageSize);
            $pdf->Image($imagePath, 0, 0, $widthMm, $heightMm, 'PNG');
        }

        $imageOnlyPdf = $pdf->Output('S');
        if (!is_string($imageOnlyPdf) || strncmp($imageOnlyPdf, '%PDF-', 5) !== 0) {
            throw new RuntimeException('Image-only PDF generation did not produce a valid PDF.');
        }

        return $imageOnlyPdf;
    }

    /** Render each input page to a full-page PNG at the configured resolution. */
    private static function renderPages($sourcePath, $imagePattern)
    {
        $ghostscript = self::findGhostscript();
        if ($ghostscript === null) {
            throw new RuntimeException('Ghostscript is required to rasterize report PDFs.');
        }

        $process = new Process([
            $ghostscript,
            '-dSAFER',
            '-dBATCH',
            '-dNOPAUSE',
            '-sDEVICE=png16m',
            '-r' . self::DPI,
            '-dTextAlphaBits=4',
            '-dGraphicsAlphaBits=4',
            '-sOutputFile=' . $imagePattern,
            $sourcePath,
        ]);
        $process->setTimeout(300);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new RuntimeException('Ghostscript failed to rasterize the report PDF.');
        }
    }

    /** Find Ghostscript without invoking a shell or trusting report data as a command. */
    private static function findGhostscript()
    {
        $executables = DIRECTORY_SEPARATOR === '\\'
            ? ['gswin64c.exe', 'gswin32c.exe', 'gs']
            : ['gs'];
        $searchPaths = explode(PATH_SEPARATOR, (string) getenv('PATH'));

        foreach ($searchPaths as $searchPath) {
            if ($searchPath === '') {
                continue;
            }
            foreach ($executables as $executable) {
                $candidate = rtrim($searchPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $executable;
                if (is_file($candidate) && is_executable($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /** Remove only the temporary files created for this conversion. */
    private static function removeWorkingDirectory($workingDirectory)
    {
        $files = glob($workingDirectory . DIRECTORY_SEPARATOR . '*');
        if (is_array($files)) {
            foreach ($files as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }

        @rmdir($workingDirectory);
    }
}
