<?php

declare(strict_types=1);

namespace App\Http\Requests\Folio;

use App\Enums\Catalogues\DiscountType;
use App\Enums\Staff\PermissionEnum;
use App\Models\Catalogues\Discount;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreFolioDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        /** @var Property $property */
        $property = $this->route('property');
        $discountId = $this->input('discount_id');

        if (! is_numeric($discountId)) {
            return true;
        }

        $discount = Discount::query()->where('property_id', $property->id)->find((int) $discountId);

        if ($discount === null) {
            return true;
        }

        $given = $this->input('amount');
        $isOpenOrOverride = $discount->type === DiscountType::Open
            || ($discount->type === DiscountType::Fixed
                && is_string($given)
                && $given !== ''
                && ($discount->value === null || (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $given) === 1 && ! BigDecimal::of($given)->isEqualTo($discount->value))));

        return ! $isOpenOrOverride || ($user !== null && $user->can(PermissionEnum::FolioDiscountOpen->value));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'discount_id' => ['required', 'integer', Rule::exists('discounts', 'id')->where('property_id', $property->id)->where('active', true)],
            'amount' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'fingerprint' => ['required', 'string', 'size:64'],
        ];
    }
}
