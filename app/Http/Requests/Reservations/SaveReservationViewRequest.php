<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Enums\Reservations\RemarkKind;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\ReservationViewRule;
use App\Models\Property\Property;
use App\Services\Reservations\ReservationListFilters;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveReservationViewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'name' => ['required', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:40'],
            'position' => ['nullable', 'integer', 'between:0,999'],
            'is_hidden' => ['nullable', 'boolean'],
            'rule' => ['required', 'string', Rule::enum(ReservationViewRule::class)],
            'date_offset_days' => ['nullable', 'integer', 'between:-365,365'],
            'date_span_days' => ['nullable', 'integer', 'between:1,366'],
            'shows_everyone' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string', Rule::in(ReservationListFilters::ALLOWED_SORTS)],
            'status' => ['nullable', 'string', Rule::enum(ReservationStatus::class)],
            'booking_source_id' => ['nullable', 'integer', Rule::exists('booking_sources', 'id')->where('property_id', $property->id)],
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')->where('property_id', $property->id)],
            'sales_person_id' => ['nullable', 'integer', Rule::exists('property_memberships', 'user_id')->where('property_id', $property->id)],
            'market_segment_id' => ['nullable', 'integer', Rule::exists('market_segments', 'id')->where('property_id', $property->id)],
            'remark_kind' => ['nullable', 'string', Rule::enum(RemarkKind::class)],
        ];
    }
}
