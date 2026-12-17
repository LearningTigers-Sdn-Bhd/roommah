<?php

declare(strict_types=1);

namespace App\Http\Controllers\Commissions;

use App\Actions\Commissions\AddVoucherAdjustment;
use App\Actions\Commissions\ApprovePayoutVoucher;
use App\Actions\Commissions\MarkPayoutVoucherPaid;
use App\Http\Requests\Commissions\MarkVoucherPaidRequest;
use App\Http\Requests\Commissions\VoucherAdjustmentRequest;
use App\Http\Requests\Commissions\VoucherIndexRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Commissions\AdminVoucherDetail;
use App\Services\Commissions\PayoutVoucherDirectory;
use App\Support\PageSize;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class AdminVoucherController
{
    public function index(VoucherIndexRequest $request, PayoutVoucherDirectory $directory): Response
    {
        $filters = $request->validated() + ['search' => null, 'status' => null];

        return Inertia::render('admin/commissions/vouchers/index', [
            'vouchers' => $directory->page(null, PageSize::from($request->integer('per_page')), $filters['search'], $filters['status']),
            'totals' => $directory->totals(null),
            'filters' => $filters,
        ]);
    }

    public function show(Request $request, string $voucher, AdminVoucherDetail $detail): Response
    {
        return Inertia::render('admin/commissions/vouchers/show', [
            ...$detail->props($voucher, PageSize::from($request->integer('per_page'), 50)),
            'adjustmentKey' => (string) Str::uuid(),
        ]);
    }

    public function approve(Request $request, string $voucher, AdminVoucherDetail $detail, ApprovePayoutVoucher $approve): RedirectResponse
    {
        $row = $detail->find($voucher);
        $approve($this->actor($request), Property::query()->findOrFail($row->property_id), $row->id);

        return $this->redirect($voucher);
    }

    public function paid(MarkVoucherPaidRequest $request, string $voucher, AdminVoucherDetail $detail, MarkPayoutVoucherPaid $pay): RedirectResponse
    {
        $row = $detail->find($voucher);
        $pay($this->actor($request), Property::query()->findOrFail($row->property_id), $row->id,
            CarbonImmutable::parse($request->validated('paid_on')), $request->validated('paid_reference'));

        return $this->redirect($voucher);
    }

    public function adjustment(VoucherAdjustmentRequest $request, string $voucher, AdminVoucherDetail $detail, AddVoucherAdjustment $add): RedirectResponse
    {
        $row = $detail->find($voucher);
        $property = Property::query()->findOrFail($row->property_id);
        $add($this->actor($request), $property, $row->id, Money::of($request->validated('amount'), $property->settings->currency),
            $request->validated('reason'), $request->validated('idempotency_key'));

        return $this->redirect($voucher);
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }

    private function redirect(string $voucher): RedirectResponse
    {
        return to_route('admin.commissions.vouchers.show', $voucher);
    }
}
