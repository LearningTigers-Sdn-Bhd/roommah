<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Platform\ResetPartnerTemporaryPassword;
use App\Data\Platform\PartnerSignInData;
use App\Models\Platform\Partner;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AdminPartnerPasswordsController
{
    public function reset(Request $request, Partner $partner, ResetPartnerTemporaryPassword $reset): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        return response()->json(
            ['message' => PartnerSignInData::message([$reset($admin, $partner)])],
            headers: ['Cache-Control' => 'no-store, private'],
        );
    }
}
