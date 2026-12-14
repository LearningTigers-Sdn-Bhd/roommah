<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Data\Owners\StatementContentData;
use App\Models\Owners\OwnerStatement;
use App\Support\SafePdfFactory;

/**
 * Renders an issued statement from its frozen snapshot, through the shared hardened PDF factory (SEC-16). The view
 * escapes every value. Staff and owners get the same document: it never holds the operator amount.
 */
final class OwnerStatementPdf
{
    public function __construct(private readonly SafePdfFactory $pdfs) {}

    public function render(OwnerStatement $statement): string
    {
        return $this->pdfs->fromView('pdf.owner-statement', [
            'statement' => StatementContentData::fromSnapshot($statement->snapshot),
            'propertyCode' => $statement->snapshot['property']['code'],
            'revision' => $statement->revision,
            'status' => $statement->status->value,
            'issuedOn' => $statement->issued_at->format('j M Y'),
        ])->output();
    }
}
