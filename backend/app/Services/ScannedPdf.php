<?php

namespace App\Services;

use RuntimeException;
use setasign\Fpdi\Fpdi;

/**
 * Applies a light scanner-bed and paper-skew treatment to a combined PDF while
 * keeping each imported page's text and vector content intact.
 */
class ScannedPdf
{
    /**
     * Rebuild a PDF from an existing file with a subtle, per-page scan effect.
     * The source stays on disk so large combined PDFs are not copied into PHP
     * memory before FPDI starts processing them.
     *
     * @param string $sourcePath
     * @return string
     */
    public static function applyToFile($sourcePath)
    {
        if (!is_string($sourcePath) || !is_file($sourcePath) || !is_readable($sourcePath)) {
            throw new RuntimeException('The source PDF for scan styling is unavailable.');
        }

        $sourceHeader = @file_get_contents($sourcePath, false, null, 0, 5);
        if ($sourceHeader !== '%PDF-') {
            throw new RuntimeException('The source document for scan styling is not a valid PDF.');
        }

        $pdf = new class extends Fpdi {
            /** Rotate subsequent page drawing around a point expressed in millimeters. */
            public function beginPageRotation($angle, $centerX, $centerY)
            {
                $radians = deg2rad((float) $angle);
                $cosine = cos($radians);
                $sine = sin($radians);
                $centerX = (float) $centerX * $this->k;
                $centerY = ($this->h - (float) $centerY) * $this->k;

                $this->_out(sprintf(
                    'q %.5F %.5F %.5F %.5F %.5F %.5F cm 1 0 0 1 %.5F %.5F cm',
                    $cosine,
                    $sine,
                    -$sine,
                    $cosine,
                    $centerX,
                    $centerY,
                    -$centerX,
                    -$centerY
                ));
            }

            /** Close the graphics state opened by beginPageRotation(). */
            public function endPageRotation()
            {
                $this->_out('Q');
            }
        };

        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pageCount = (int) $pdf->setSourceFile($sourcePath);
        if ($pageCount < 1) {
            throw new RuntimeException('The source PDF contains no pages to scan-style.');
        }

        for ($pageNumber = 1; $pageNumber <= $pageCount; $pageNumber++) {
            $templateId = $pdf->importPage($pageNumber);
            $pageSize = $pdf->getTemplateSize($templateId);
            $pageWidth = isset($pageSize['width']) ? (float) $pageSize['width'] : 0;
            $pageHeight = isset($pageSize['height']) ? (float) $pageSize['height'] : 0;

            if ($pageWidth <= 0 || $pageHeight <= 0) {
                throw new RuntimeException('A source PDF page has invalid dimensions.');
            }

            $orientation = isset($pageSize['orientation'])
                ? $pageSize['orientation']
                : ($pageWidth > $pageHeight ? 'L' : 'P');
            $pdf->AddPage($orientation, [$pageWidth, $pageHeight]);

            // A mild, non-zero skew plus a small scale-down keeps page edges
            // visible and avoids clipping the source text or QR codes.
            $rotation = (random_int(25, 85) / 100)
                * (random_int(0, 1) === 0 ? -1 : 1);
            $paperScale = 0.975;
            $contentScale = 0.96;
            $paperTone = random_int(249, 252);
            $scannerBedTone = random_int(240, 243);

            $pdf->SetFillColor($scannerBedTone, $scannerBedTone, max(0, $scannerBedTone - 1));
            $pdf->Rect(0, 0, $pageWidth, $pageHeight, 'F');

            $pdf->beginPageRotation($rotation, $pageWidth / 2, $pageHeight / 2);
            try {
                $paperWidth = $pageWidth * $paperScale;
                $paperHeight = $pageHeight * $paperScale;
                $paperX = ($pageWidth - $paperWidth) / 2;
                $paperY = ($pageHeight - $paperHeight) / 2;

                // Light gray-white paper against a slightly darker scanner bed.
                $pdf->SetFillColor($paperTone, $paperTone, max(0, $paperTone - 1));
                $pdf->Rect($paperX, $paperY, $paperWidth, $paperHeight, 'F');
                $pdf->SetDrawColor(231, 231, 229);
                $pdf->SetLineWidth(0.22);
                $pdf->Rect($paperX, $paperY, $paperWidth, $paperHeight, 'D');

                // Subtle center crease, a nearby highlight, and a faint lower
                // edge shadow echo the Epson scan without obscuring document text.
                $creaseX = $paperX + $paperWidth * (random_int(47, 53) / 100);
                $pdf->SetDrawColor(238, 238, 236);
                $pdf->SetLineWidth(0.22);
                $pdf->Line($creaseX, $paperY + 1, $creaseX, $paperY + $paperHeight - 1);
                $pdf->SetDrawColor(253, 253, 251);
                $pdf->SetLineWidth(0.18);
                $pdf->Line($creaseX + 0.55, $paperY + 1, $creaseX + 0.55, $paperY + $paperHeight - 1);

                $bandY = $paperY + $paperHeight * (random_int(25, 75) / 100);
                $pdf->SetDrawColor(247, 247, 245);
                $pdf->SetLineWidth(0.14);
                $pdf->Line($paperX + 1, $bandY, $paperX + $paperWidth - 1, $bandY);

                $pdf->SetFillColor(max(0, $paperTone - 4), max(0, $paperTone - 4), max(0, $paperTone - 5));
                $pdf->Rect(
                    $paperX + 1,
                    $paperY + $paperHeight - 1.35,
                    max(1, $paperWidth - 2),
                    0.45,
                    'F'
                );

                $contentWidth = $pageWidth * $contentScale;
                $contentHeight = $pageHeight * $contentScale;
                $contentX = ($pageWidth - $contentWidth) / 2;
                $contentY = ($pageHeight - $contentHeight) / 2;
                $pdf->useTemplate($templateId, $contentX, $contentY, $contentWidth, $contentHeight);
            } finally {
                $pdf->endPageRotation();
            }
        }

        $styledPdf = $pdf->Output('S');
        if (!is_string($styledPdf) || strncmp($styledPdf, '%PDF-', 5) !== 0) {
            throw new RuntimeException('The scan-styled PDF could not be generated.');
        }

        return $styledPdf;
    }
}
