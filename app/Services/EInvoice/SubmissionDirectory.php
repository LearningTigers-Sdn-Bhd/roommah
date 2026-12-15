<?php

declare(strict_types=1);

namespace App\Services\EInvoice;

use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\Property\Property;
use Illuminate\Pagination\LengthAwarePaginator;

final class SubmissionDirectory
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, EInvoiceSubmission>
     */
    public function page(Property $property, array $filters): LengthAwarePaginator
    {
        $query = EInvoiceSubmission::query()->where('property_id', $property->id)
            ->select(['id', 'scope', 'type', 'status', 'document_number', 'folio_id', 'lhdn_uuid', 'total_amount', 'tax_amount', 'failure_reason', 'sent_at', 'validated_at']);
        foreach (['status', 'scope'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['search'])) {
            $query->whereLike('document_number', '%'.$filters['search'].'%');
        }

        return $query->orderByDesc('id')->paginate(25);
    }
}
