<?php

namespace App\Services;

use App\Models\SpecialMorowaliInvoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\Process\Process;

class SpecialMorowaliPdfRenderer
{
    /**
     * Render PDF dari HTML mockup yang sama persis.
     * Utamakan headless Edge/Chrome agar hasil PDF identik dengan tampilan mockup di browser.
     */
    public function render(SpecialMorowaliInvoice $invoice): string
    {
        $invoice->loadMissing('items');
        $html = view('tax.special-morowali.mockup', compact('invoice'))->render();

        $browser = $this->browserPath();
        if ($browser !== null && function_exists('proc_open')) {
            try {
                $pdf = $this->renderWithBrowser($browser, $html, $invoice);
                if ($pdf !== null) {
                    return $pdf;
                }
            } catch (\Throwable) {
                // Lanjut ke fallback dompdf di bawah.
            }
        }

        return Pdf::loadView('tax.special-morowali.pdf', compact('invoice'))
            ->setPaper('A4', 'portrait')
            ->output();
    }

    private function renderWithBrowser(string $browser, string $html, SpecialMorowaliInvoice $invoice): ?string
    {
        $base = storage_path('app');
        $token = 'sm-pdf-' . $invoice->id . '-' . uniqid('', true);
        $htmlPath = $base . DIRECTORY_SEPARATOR . $token . '.html';
        $pdfPath = $base . DIRECTORY_SEPARATOR . $token . '.pdf';
        $profileDir = $base . DIRECTORY_SEPARATOR . $token . '-profile';

        if (! is_dir($base)) {
            mkdir($base, 0775, true);
        }
        if (! is_dir($profileDir)) {
            mkdir($profileDir, 0775, true);
        }

        try {
            file_put_contents($htmlPath, $html);

            $normalized = str_replace('\\', '/', $htmlPath);
            $fileUrl = 'file:///' . ltrim(
                str_replace(['%', '#', '?', ' '], ['%25', '%23', '%3F', '%20'], $normalized),
                '/'
            );

            $process = new Process([
                $browser,
                '--headless=new',
                '--disable-gpu',
                '--no-sandbox',
                '--no-pdf-header-footer',
                '--run-all-compositor-stages-before-draw',
                '--virtual-time-budget=2000',
                '--user-data-dir=' . $profileDir,
                '--print-to-pdf=' . $pdfPath,
                $fileUrl,
            ]);

            $process->setTimeout(90);
            $process->run();

            clearstatcache(true, $pdfPath);
            if (! is_file($pdfPath) || filesize($pdfPath) === 0) {
                return null;
            }

            return (string) file_get_contents($pdfPath);
        } finally {
            @unlink($htmlPath);
            @unlink($pdfPath);
            $this->removeDirectory($profileDir);
        }
    }

    private function browserPath(): ?string
    {
        $configured = trim((string) env('SPECIAL_MOROWALI_BROWSER_PATH', ''));
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }

        $candidates = array_filter([
            getenv('ProgramFiles') . '\\Microsoft\\Edge\\Application\\msedge.exe',
            getenv('ProgramFiles(x86)') . '\\Microsoft\\Edge\\Application\\msedge.exe',
            getenv('ProgramFiles') . '\\Google\\Chrome\\Application\\chrome.exe',
            getenv('ProgramFiles(x86)') . '\\Google\\Chrome\\Application\\chrome.exe',
            getenv('LOCALAPPDATA') . '\\Google\\Chrome\\Application\\chrome.exe',
            '/usr/bin/google-chrome',
            '/usr/bin/google-chrome-stable',
            '/usr/bin/chromium',
            '/usr/bin/chromium-browser',
            '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
            '/Applications/Microsoft Edge.app/Contents/MacOS/Microsoft Edge',
        ]);

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = @scandir($directory) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $directory . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($directory);
    }
}
