<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Actions\Owners\SaveOwnerBankAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owners\OwnerBankAccountRequest;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class UnitOwnerBankController extends Controller
{
    public function update(OwnerBankAccountRequest $request, Property $property, UnitOwner $unitOwner, SaveOwnerBankAccount $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $save($actor, $unitOwner, $request->accountAttributes())
            ? Toast::success(__('Bank details saved.'))
            : Toast::info(__('Nothing changed.'));

        return to_route('settings.unit-owners.index', ['property' => $property->code]);
    }
}
