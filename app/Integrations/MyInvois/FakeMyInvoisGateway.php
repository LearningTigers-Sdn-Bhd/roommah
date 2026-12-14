<?php

declare(strict_types=1);

namespace App\Integrations\MyInvois;

use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Str;

/**
 * An in-memory LHDN for tests and local runs. Nothing leaves the machine.
 */
#[Singleton]
final class FakeMyInvoisGateway implements MyInvoisGateway
{
    /** @var list<array{format: string, document: string, documentHash: string, codeNumber: string}> */
    public array $submitted = [];

    /** @var list<string> */
    public array $cancelled = [];

    /** Answer for the next call only. Set it to simulate a timeout or a refusal. */
    public ?MyInvoisApiException $nextFailure = null;

    /**
     * When set, the next submission is kept by LHDN but the answer is lost, as after a timeout.
     */
    public bool $loseNextAnswer = false;

    /** @var array<string, string> document uuid => status LHDN reports */
    public array $statuses = [];

    /** @var array<string, string> invoice code number => uuid */
    private array $uuids = [];

    public function submitDocuments(array $documents): array
    {
        $this->failIfAsked();
        $accepted = [];
        foreach ($documents as $document) {
            $this->submitted[] = $document;
            $uuid = (string) Str::uuid();
            $this->uuids[$document['codeNumber']] = $uuid;
            $this->statuses[$uuid] = 'Submitted';
            $accepted[] = ['uuid' => $uuid, 'invoiceCodeNumber' => $document['codeNumber']];
        }

        if ($this->loseNextAnswer) {
            $this->loseNextAnswer = false;

            throw new MyInvoisApiException('Timed out waiting for MyInvois.', 0);
        }

        return ['submissionUid' => (string) Str::uuid(), 'acceptedDocuments' => $accepted, 'rejectedDocuments' => []];
    }

    public function submission(string $submissionUid): array
    {
        $this->failIfAsked();

        return ['overallStatus' => 'Valid', 'documentSummary' => []];
    }

    public function documentDetails(string $uuid): array
    {
        $this->failIfAsked();

        return ['uuid' => $uuid, 'status' => $this->statuses[$uuid] ?? 'Submitted', 'validatedAt' => now()->toIso8601String()];
    }

    public function cancelDocument(string $uuid, string $reason): array
    {
        $this->failIfAsked();
        $this->cancelled[] = $uuid;
        $this->statuses[$uuid] = 'Cancelled';

        return ['uuid' => $uuid, 'status' => 'Cancelled'];
    }

    public function searchSent(CarbonImmutable $from, CarbonImmutable $to, string $documentTypeCode): array
    {
        $this->failIfAsked();
        $found = [];
        foreach ($this->uuids as $codeNumber => $uuid) {
            $found[] = ['uuid' => $uuid, 'invoiceCodeNumber' => (string) $codeNumber];
        }

        return $found;
    }

    /** Makes LHDN say a document is valid, as the sandbox would after its checks. */
    public function markValid(string $codeNumber): void
    {
        $this->statuses[$this->uuids[$codeNumber]] = 'Valid';
    }

    private function failIfAsked(): void
    {
        if ($this->nextFailure !== null) {
            $failure = $this->nextFailure;
            $this->nextFailure = null;

            throw $failure;
        }
    }
}
