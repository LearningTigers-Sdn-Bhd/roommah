<?php

declare(strict_types=1);

namespace App\Integrations\MyInvois;

use Carbon\CarbonImmutable;

/**
 * The calls Roommah makes to LHDN MyInvois. Each call may throw MyInvoisApiException.
 */
interface MyInvoisGateway
{
    /**
     * @param  list<array{format: string, document: string, documentHash: string, codeNumber: string}>  $documents
     * @return array<string, mixed> submissionUid, acceptedDocuments (uuid, invoiceCodeNumber), rejectedDocuments
     */
    public function submitDocuments(array $documents): array;

    /** @return array<string, mixed> */
    public function submission(string $submissionUid): array;

    /** @return array<string, mixed> */
    public function documentDetails(string $uuid): array;

    /** @return array<string, mixed> */
    public function cancelDocument(string $uuid, string $reason): array;

    /**
     * Documents this taxpayer sent in a window, used only to find one whose answer was lost.
     *
     * @return list<array<string, mixed>> Each has uuid and invoiceCodeNumber.
     */
    public function searchSent(CarbonImmutable $from, CarbonImmutable $to, string $documentTypeCode): array;
}
