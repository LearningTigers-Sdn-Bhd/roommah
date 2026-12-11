<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalogues;

use App\Actions\Catalogues\CreatePaymentMethod;
use App\Actions\Catalogues\ReorderPaymentMethods;
use App\Actions\Catalogues\UpdatePaymentMethod;
use App\Data\Catalogues\ChargeItemOptionData;
use App\Data\Catalogues\PaymentMethodData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SurchargeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogues\CatalogueRules;
use App\Http\Requests\Catalogues\PaymentMethodRequest;
use App\Http\Requests\Catalogues\ReorderPaymentMethodsRequest;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PaymentMethodController extends Controller
{
    public function index(Property $property): Response
    {
        $methods = $property->paymentMethods()
            ->visible()
            ->with(['transactionCode.versions.changedBy', 'surchargeChargeItem'])
            ->orderByDesc('active')
            ->ordered()
            ->get();

        return Inertia::render('catalogues/payment-methods', [
            'methods' => $methods->map(static fn (PaymentMethod $method): PaymentMethodData => PaymentMethodData::fromModel($method))->all(),
            'types' => PaymentMethodType::addableOptions(),
            'surchargeTypes' => SurchargeType::options(),
            'chargeItems' => $property->chargeItems()->active()->ordered()->get()
                ->map(static fn ($item): ChargeItemOptionData => ChargeItemOptionData::fromItem($item))->all(),
            'currency' => $property->settings()->value('currency'),
            'currencyDecimals' => CatalogueRules::currencyDecimals($property),
        ]);
    }

    public function store(
        PaymentMethodRequest $request,
        Property $property,
        CreatePaymentMethod $createPaymentMethod,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{name: string, code: string, type: string, surcharge_type: string, surcharge_value?: string|null, surcharge_charge_item_id?: int|null, requires_reference: bool, active: bool} $validated */
        $validated = $request->validated();
        $createPaymentMethod($property, $actor, $validated);
        Toast::success(__('Payment method added.'));

        return to_route('catalogues.payment-methods.index', ['property' => $property->code]);
    }

    public function update(
        PaymentMethodRequest $request,
        Property $property,
        PaymentMethod $paymentMethod,
        UpdatePaymentMethod $updatePaymentMethod,
    ): RedirectResponse {
        abort_if(in_array($paymentMethod->type, [PaymentMethodType::OldSystem, PaymentMethodType::Online], true), 404);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $updatePaymentMethod($actor, $paymentMethod, $validated);
        Toast::success(__('Payment method saved.'));

        return to_route('catalogues.payment-methods.index', ['property' => $property->code]);
    }

    public function reorder(
        ReorderPaymentMethodsRequest $request,
        Property $property,
        ReorderPaymentMethods $reorderPaymentMethods,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $reorderPaymentMethods($property, $actor, $request->orderedIds());
        Toast::success(__('Payment method order saved.'));

        return to_route('catalogues.payment-methods.index', ['property' => $property->code]);
    }
}
