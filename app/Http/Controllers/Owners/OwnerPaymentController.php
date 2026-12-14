<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Actions\Owners\RecordOwnerPayment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owners\OwnerPaymentRequest;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Owners\OwnerStatementMonth;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class OwnerPaymentController extends Controller
{
    public function store(OwnerPaymentRequest $request, Property $property, UnitOwner $unitOwner, string $month, RecordOwnerPayment $record): RedirectResponse
    {
        $date = OwnerStatementMonth::parse($month);
        abort_if($date === null, 404);

        /** @var User $actor */
        $actor = $request->user();

        $record($actor, $property, $unitOwner, $date, $request->payment())
            ? Toast::success(__('Payment recorded.'))
            : Toast::info(__('Nothing changed.'));

        return back();
    }
}
