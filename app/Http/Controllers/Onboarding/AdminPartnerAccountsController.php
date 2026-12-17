<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Platform\BulkCreatePartners;
use App\Actions\Platform\CreatePartnerWithTemporaryPassword;
use App\Data\Platform\PartnerSignInData;
use App\Http\Requests\Onboarding\AddPartnerRequest;
use App\Http\Requests\Onboarding\BulkAddPartnersRequest;
use App\Http\Requests\Onboarding\ImportPartnersRequest;
use App\Models\User;
use App\Services\Platform\PartnerSpreadsheets;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdminPartnerAccountsController
{
    public function store(AddPartnerRequest $request, CreatePartnerWithTemporaryPassword $create): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        return $this->signIns([$create(
            $admin,
            (string) $request->validated('partner_name'),
            (string) $request->validated('name'),
            (string) $request->validated('email'),
        )]);
    }

    public function bulk(): Response
    {
        return Inertia::render('admin/partners/bulk', ['maxRows' => PartnerSpreadsheets::MAX_ROWS]);
    }

    public function bulkStore(BulkAddPartnersRequest $request, BulkCreatePartners $create): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        return $this->signIns($create($admin, $request->validated('rows')));
    }

    public function import(ImportPartnersRequest $request, PartnerSpreadsheets $sheets): JsonResponse
    {
        return response()->json(['rows' => $sheets->read($request->file('file'))]);
    }

    public function template(PartnerSpreadsheets $sheets): StreamedResponse
    {
        return response()->streamDownload(static function () use ($sheets): void {
            echo $sheets->template();
        }, 'partners.csv', ['Content-Type' => 'text/csv']);
    }

    /** @param  list<PartnerSignInData>  $signIns */
    private function signIns(array $signIns): JsonResponse
    {
        return response()->json(['message' => PartnerSignInData::message($signIns)], headers: ['Cache-Control' => 'no-store, private']);
    }
}
