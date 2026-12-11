<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalogues;

use App\Data\Catalogues\TransactionCodeData;
use App\Http\Controllers\Controller;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use Inertia\Inertia;
use Inertia\Response;

final class TransactionCodeController extends Controller
{
    public function index(Property $property): Response
    {
        $codes = $property->transactionCodes()
            ->with(['versions.changedBy'])
            ->orderBy('kind')
            ->orderBy('code')
            ->get();

        return Inertia::render('catalogues/transaction-codes', [
            'codes' => $codes->map(static fn (TransactionCode $code): TransactionCodeData => TransactionCodeData::fromCode($code))->all(),
        ]);
    }
}
