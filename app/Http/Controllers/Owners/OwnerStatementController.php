<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Actions\Owners\IssueAllOwnerStatements;
use App\Actions\Owners\IssueOwnerStatement;
use App\Actions\Owners\VoidOwnerStatement;
use App\Enums\Owners\OwnerPaymentMethod;
use App\Enums\Owners\OwnerPaymentStatus;
use App\Enums\Owners\OwnerStatementRowStatus;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owners\IssueOwnerStatementRequest;
use App\Http\Requests\Owners\VoidOwnerStatementRequest;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Owners\OwnerForecast;
use App\Services\Owners\OwnerStatementDetail;
use App\Services\Owners\OwnerStatementDirectory;
use App\Services\Owners\OwnerStatementMonth;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OwnerStatementController extends Controller
{
    public function index(Request $request, Property $property, OwnerStatementDirectory $directory): Response
    {
        $month = $request->query('month');
        abort_if($month !== null && ! is_string($month), 404);

        $page = $directory->index($property, $month);
        abort_if($page === null, 404);

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('finance/owner-statements/index', [
            'page' => $page,
            'statuses' => OwnerStatementRowStatus::options(),
            'canManage' => $user->can(PermissionEnum::OwnerStatementsManage->value),
        ]);
    }

    public function show(Request $request, Property $property, UnitOwner $unitOwner, string $month, OwnerStatementDetail $detail): Response
    {
        $date = OwnerStatementMonth::parse($month);
        abort_if($date === null, 404);

        $revision = $request->query('revision');
        abort_if($revision !== null && (! is_string($revision) || preg_match('/\A[1-9][0-9]{0,4}\z/', $revision) !== 1), 404);

        $data = $detail->for($property, $unitOwner, $date, $revision === null ? null : (int) $revision);
        abort_if($data === null, 404);

        /** @var User $user */
        $user = $request->user();
        $canManage = $user->can(PermissionEnum::OwnerStatementsManage->value);

        return Inertia::render('finance/owner-statements/show', [
            'detail' => $data,
            'bank' => $unitOwner->bankAccount === null ? null : [
                'bankName' => $unitOwner->bankAccount->bank_name,
                'accountName' => $unitOwner->bankAccount->account_name,
                // The full number is never sent: a payout is made from the bank's own records, not from this page.
                'accountNumberMasked' => $unitOwner->bankAccount->masked(),
            ],
            'paymentStatuses' => OwnerPaymentStatus::options(),
            'paymentMethods' => OwnerPaymentMethod::options(),
            'canManage' => $canManage,
        ]);
    }

    public function forecast(Property $property, UnitOwner $unitOwner, OwnerForecast $forecast): Response
    {
        return Inertia::render('finance/owner-statements/forecast', [
            'ownerName' => $unitOwner->name,
            'months' => $forecast->for($property, $unitOwner),
            'currency' => $property->settings->currency,
        ]);
    }

    public function issue(IssueOwnerStatementRequest $request, Property $property, UnitOwner $unitOwner, string $month, IssueOwnerStatement $issue): RedirectResponse
    {
        $date = OwnerStatementMonth::parse($month);
        abort_if($date === null, 404);

        /** @var User $actor */
        $actor = $request->user();

        $statement = $issue($actor, $property, $unitOwner, $date, $request->revision());

        Toast::success($statement->revision === 1 ? __('Owner statement issued.') : __('Owner statement reissued.'));

        return back();
    }

    public function issueAll(Request $request, Property $property, string $month, IssueAllOwnerStatements $issue): RedirectResponse
    {
        $date = OwnerStatementMonth::parse($month);
        abort_if($date === null, 404);

        /** @var User $actor */
        $actor = $request->user();

        $result = $issue($actor, $property, $date);
        $message = trans_choice(':count statement issued.|:count statements issued.', $result['issued']);

        foreach ($result['refusals'] as $refusal) {
            $message .= ' '.$refusal['ownerName'].': '.$refusal['message'];
        }

        $result['refusals'] === [] ? Toast::success($message) : Toast::warning($message);

        return back();
    }

    public function void(VoidOwnerStatementRequest $request, Property $property, UnitOwner $unitOwner, string $month, VoidOwnerStatement $void): RedirectResponse
    {
        $date = OwnerStatementMonth::parse($month);
        abort_if($date === null, 404);

        /** @var User $actor */
        $actor = $request->user();

        $void($actor, $property, $unitOwner, $date, $request->revision(), $request->reason());

        Toast::success(__('Owner statement voided.'));

        return back();
    }
}
