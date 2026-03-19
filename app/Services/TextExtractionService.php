<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * TextExtractionService
 *
 * Extracts raw text from uploaded documents.
 * Supports: PDF (via pdftotext), DOCX (via phpoffice/phpword), TXT/MD (direct read).
 */
class TextExtractionService
{
    /**
     * Extract plain text from a stored file.
     *
     * @param  string $storagePath  Path relative to storage disk
     * @param  string $mimeType
     * @return string               Raw text content
     * @throws \RuntimeException    If extraction fails or mime type unsupported
     */
    public function extract(string $storagePath, string $mimeType): string
    {
        $absolutePath = Storage::disk('local')->path($storagePath);

        return match (true) {
            str_contains($mimeType, 'pdf')  => $this->extractPdf($absolutePath),
            str_contains($mimeType, 'word') => $this->extractDocx($absolutePath),
            default                          => $this->extractPlainText($absolutePath),
        };
    }

    private function extractPdf(string $path): string
    {
        // Requires pdftotext (poppler-utils) installed on the server
        $output = shell_exec(sprintf('pdftotext -enc UTF-8 %s -', escapeshellarg($path)));

        if ($output === null) {
            throw new \RuntimeException("PDF extraction failed for: {$path}");
        }

        return $this->cleanText($output);
    }

    private function extractDocx(string $path): string
    {
        // Requires phpoffice/phpword: composer require phpoffice/phpword
        $phpWord = \PhpOffice\PhpWord\IOFactory::load($path);
        $text    = '';

        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                if (method_exists($element, 'getText')) {
                    $text .= $element->getText() . "\n";
                }
            }
        }

        return $this->cleanText($text);
    }

    private function extractPlainText(string $path): string
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new \RuntimeException("Could not read file: {$path}");
        }

        // Normalize encoding to UTF-8
        $encoding = mb_detect_encoding($content, ['UTF-8', 'ISO-8859-1', 'UTF-16'], true);
        if ($encoding && $encoding !== 'UTF-8') {
            $content = mb_convert_encoding($content, 'UTF-8', $encoding);
        }

        return $this->cleanText($content);
    }

    /**
     * Normalize whitespace and remove control characters.
     */
    private function cleanText(string $text): string
    {
        // Remove null bytes and control characters (except \n, \t)
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        // Collapse multiple blank lines
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        // Normalize whitespace within lines
        $text = preg_replace('/[ \t]+/', ' ', $text);

        return trim($text);
    }
}
