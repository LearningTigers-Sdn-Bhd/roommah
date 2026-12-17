<?php

declare(strict_types=1);

namespace App\Http\Controllers\Commissions;

use App\Actions\Commissions\CancelCommissionPeriod;
use App\Actions\Commissions\StartCommissionPeriod;
use App\Actions\Commissions\StopCommissionPeriod;
use App\Enums\Commissions\CommissionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Commissions\StartCommissionPeriodRequest;
use App\Http\Requests\Commissions\StopCommissionPeriodRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Commissions\CommissionSettings;
use App\Services\Property\PropertyNavigation;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PropertyCommissionController extends Controller
{
    public function index(Property $property, CommissionSettings $settings, PropertyNavigation $navigation): Response
    {
        return Inertia::render('admin/properties/commissions', ['propertyNav' => $navigation->for($property), ...$settings->periods($property)->toArray()]);
    }

    public function start(StartCommissionPeriodRequest $request, Property $property, StartCommissionPeriod $startPeriod): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $startPeriod($admin, $property, CommissionService::from($request->validated('service')), $request->validated('starts_on'));
        Toast::success(__('Commission period started.'));

        return to_route('admin.properties.commissions', $property);
    }

    public function stop(StopCommissionPeriodRequest $request, Property $property, string $commissionPeriod, StopCommissionPeriod $stopPeriod): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $stopPeriod($admin, $property, $this->periodId($commissionPeriod), $request->validated('ends_on'));
        Toast::success(__('Commission period stopped.'));

        return to_route('admin.properties.commissions', $property);
    }

    public function cancel(Request $request, Property $property, string $commissionPeriod, CancelCommissionPeriod $cancelPeriod): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $cancelPeriod($admin, $property, $this->periodId($commissionPeriod));
        Toast::success(__('Commission period cancelled.'));

        return to_route('admin.properties.commissions', $property);
    }

    private function periodId(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $id;
    }
}
