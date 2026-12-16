<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Rewrites a PDF through Ghostscript's grayscale output device while keeping
 * its vector text and page boundaries intact.
 */
class MonochromePdf
{
    /** Convert PDF bytes and return the converted PDF bytes. */
    public static function convertContents($pdfContents, $temporaryDirectory = null)
    {
        if (!is_string($pdfContents) || strncmp($pdfContents, '%PDF-', 5) !== 0) {
            throw new RuntimeException('The report attachment is not a valid PDF.');
        }

        $temporaryDirectory = $temporaryDirectory ?: sys_get_temp_dir();
        if (!is_dir($temporaryDirectory) || !is_writable($temporaryDirectory)) {
            throw new RuntimeException('A writable temporary directory is required to convert PDF attachments.');
        }

        $inputPath = tempnam($temporaryDirectory, 'mono-pdf-in-');
        $outputPath = tempnam($temporaryDirectory, 'mono-pdf-out-');
        if ($inputPath === false || $outputPath === false) {
            if (is_string($inputPath) && is_file($inputPath)) {
                @unlink($inputPath);
            }
            if (is_string($outputPath) && is_file($outputPath)) {
                @unlink($outputPath);
            }
            throw new RuntimeException('Unable to create temporary files for PDF conversion.');
        }

        try {
            if (file_put_contents($inputPath, $pdfContents) !== strlen($pdfContents)) {
                throw new RuntimeException('Unable to write a temporary PDF for grayscale conversion.');
            }

            self::convertFile($inputPath, $outputPath);
            $convertedContents = @file_get_contents($outputPath);
            if (!is_string($convertedContents) || strncmp($convertedContents, '%PDF-', 5) !== 0) {
                throw new RuntimeException('PDF grayscale conversion did not produce a valid PDF.');
            }

            return $convertedContents;
        } finally {
            if (is_file($inputPath)) {
                @unlink($inputPath);
            }
            if (is_file($outputPath)) {
                @unlink($outputPath);
            }
        }
    }

    /** Convert a PDF file into a grayscale PDF at the supplied path. */
    public static function convertFile($sourcePath, $destinationPath)
    {
        if (!is_string($sourcePath) || !is_file($sourcePath) || !is_readable($sourcePath)) {
            throw new RuntimeException('The source PDF for grayscale conversion is unavailable.');
        }

        $sourceHeader = @file_get_contents($sourcePath, false, null, 0, 5);
        if ($sourceHeader !== '%PDF-') {
            throw new RuntimeException('The report attachment is not a valid PDF.');
        }

        $destinationDirectory = dirname($destinationPath);
        if (!is_dir($destinationDirectory) || !is_writable($destinationDirectory)) {
            throw new RuntimeException('The destination directory for grayscale conversion is unavailable.');
        }

        $ghostscript = self::findGhostscript();
        if ($ghostscript === null) {
            throw new RuntimeException('Ghostscript is required to convert PDF attachments to monochrome.');
        }

        if (is_file($destinationPath)) {
            @unlink($destinationPath);
        }

        $process = new Process([
            $ghostscript,
            '-sDEVICE=pdfwrite',
            '-dCompatibilityLevel=1.4',
            '-dPDFSETTINGS=/prepress',
            '-dNOPAUSE',
            '-dBATCH',
            '-dSAFER',
            '-sColorConversionStrategy=Gray',
            '-dProcessColorModel=/DeviceGray',
            '-sOutputFile=' . $destinationPath,
            $sourcePath,
        ]);
        $process->setTimeout(300);
        $process->run();

        if (!$process->isSuccessful()) {
            if (is_file($destinationPath)) {
                @unlink($destinationPath);
            }
            throw new RuntimeException('Ghostscript failed to convert a report PDF to monochrome.');
        }

        $outputHeader = @file_get_contents($destinationPath, false, null, 0, 5);
        if (!is_file($destinationPath) || filesize($destinationPath) === 0 || $outputHeader !== '%PDF-') {
            if (is_file($destinationPath)) {
                @unlink($destinationPath);
            }
            throw new RuntimeException('PDF grayscale conversion did not produce a valid PDF.');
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
}
