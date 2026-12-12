<?php

declare(strict_types=1);

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf as DomPdfFacade;
use Barryvdh\DomPDF\PDF;
use Illuminate\Support\Str;

/**
 * Shared hardened PDF factory for all server-generated PDFs (closes SEC-16).
 * Disables remote resource fetching, embedded PHP, and JavaScript, restricts local chroot
 * to approved directories, and strips raw HTML from Markdown inputs.
 */
final class SafePdfFactory
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function fromView(string $view, array $data, string $paper = 'a4', string $orientation = 'portrait'): PDF
    {
        $pdf = DomPdfFacade::loadView($view, $data);
        $pdf->setPaper($paper, $orientation);
        $pdf->setOption([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'isHtml5ParserEnabled' => true,
            'chroot' => [
                resource_path('views'),
                public_path(),
                storage_path('app/public'),
            ],
            'allowedProtocols' => [
                'file://' => ['rules' => []],
                'data://' => ['rules' => []],
            ],
        ]);

        return $pdf;
    }

    /**
     * Render Markdown with raw HTML stripped and unsafe links blocked (SEC-16).
     */
    public function renderMarkdown(string $markdown): string
    {
        return Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }
}
