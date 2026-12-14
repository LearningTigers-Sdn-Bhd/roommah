<?php

declare(strict_types=1);

namespace App\Http\Controllers\Commissions;

use App\Actions\Commissions\ChangeCommissionRate;
use App\Enums\Commissions\CommissionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Commissions\StoreCommissionRateRequest;
use App\Models\User;
use App\Services\Commissions\CommissionSettings;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class CommissionRateController extends Controller
{
    public function index(CommissionSettings $settings): Response
    {
        return Inertia::render('admin/settings/commissions', $settings->rates());
    }

    public function store(StoreCommissionRateRequest $request, ChangeCommissionRate $changeRate): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $changeRate($admin, CommissionService::from($request->validated('service')), (string) $request->validated('rate'), $request->validated('effective_from'));
        Toast::success(__('Commission rate saved.'));

        return to_route('admin.settings.commissions');
    }
}
