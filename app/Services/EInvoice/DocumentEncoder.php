<?php

declare(strict_types=1);

namespace App\Services\EInvoice;

/**
 * Turns a built document into what the submit call takes: the JSON in base64, its SHA-256 hash and LHDN's code number.
 */
final class DocumentEncoder
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{format: string, document: string, documentHash: string, codeNumber: string}
     */
    public function encode(array $payload, string $codeNumber): array
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return [
            'format' => 'JSON',
            'document' => base64_encode($json),
            'documentHash' => hash('sha256', $json),
            'codeNumber' => $codeNumber,
        ];
    }
}
