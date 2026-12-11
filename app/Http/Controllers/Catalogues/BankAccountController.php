<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalogues;

use App\Actions\Catalogues\CreateBankAccount;
use App\Actions\Catalogues\DeleteBankAccount;
use App\Actions\Catalogues\ReorderBankAccounts;
use App\Actions\Catalogues\UpdateBankAccount;
use App\Data\Catalogues\BankAccountData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogues\BankAccountRequest;
use App\Http\Requests\Catalogues\ReorderBankAccountsRequest;
use App\Models\Catalogues\PropertyBankAccount;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class BankAccountController extends Controller
{
    public function index(Property $property): Response
    {
        $accounts = $property->bankAccounts()
            ->orderByDesc('active')
            ->ordered()
            ->get();

        return Inertia::render('catalogues/bank-accounts', [
            'accounts' => $accounts->map(static fn (PropertyBankAccount $account): BankAccountData => BankAccountData::fromModel($account))->all(),
        ]);
    }

    public function store(
        BankAccountRequest $request,
        Property $property,
        CreateBankAccount $createBankAccount,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{bank_name: string, account_name: string, account_number: string, swift_code?: string|null, active: bool} $validated */
        $validated = $request->validated();
        $createBankAccount($property, $actor, $validated);
        Toast::success(__('Bank account added.'));

        return to_route('catalogues.bank-accounts.index', ['property' => $property->code]);
    }

    public function update(
        BankAccountRequest $request,
        Property $property,
        PropertyBankAccount $bankAccount,
        UpdateBankAccount $updateBankAccount,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{bank_name: string, account_name: string, account_number: string, swift_code?: string|null, active: bool} $validated */
        $validated = $request->validated();
        $updateBankAccount($actor, $bankAccount, $validated);
        Toast::success(__('Bank account saved.'));

        return to_route('catalogues.bank-accounts.index', ['property' => $property->code]);
    }

    public function reorder(
        ReorderBankAccountsRequest $request,
        Property $property,
        ReorderBankAccounts $reorderBankAccounts,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $reorderBankAccounts($property, $actor, $request->orderedIds());
        Toast::success(__('Bank account order saved.'));

        return to_route('catalogues.bank-accounts.index', ['property' => $property->code]);
    }

    public function destroy(
        Request $request,
        Property $property,
        PropertyBankAccount $bankAccount,
        DeleteBankAccount $deleteBankAccount,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $deleteBankAccount($actor, $bankAccount);
        Toast::success(__('Bank account deleted.'));

        return to_route('catalogues.bank-accounts.index', ['property' => $property->code]);
    }
}
