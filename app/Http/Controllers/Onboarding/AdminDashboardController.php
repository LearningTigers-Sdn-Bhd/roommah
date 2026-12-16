<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Http\Requests\Onboarding\AdminDashboardSearchRequest;
use App\Models\User;
use App\Services\Commissions\DashboardFinance;
use App\Services\Onboarding\AdminDashboardSearch;
use App\Services\Onboarding\AdminDashboardSummary;
use App\Services\Onboarding\AdminDashboardTasks;
use App\Services\Platform\AdminTwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AdminDashboardController
{
    public function __invoke(Request $request, AdminDashboardSummary $summary, AdminDashboardTasks $tasks, DashboardFinance $finance, AdminTwoFactor $twoFactor): Response
    {
        $props = [
            'summary' => Inertia::defer(fn () => $summary()),
            'todo' => Inertia::defer(fn (): array => $tasks()),
        ];
        $user = $request->user();
        if ($user instanceof User && ! $twoFactor->isMissingFor($user)) {
            $props['finance'] = Inertia::defer(fn (): array => $finance(), 'finance');
        }

        return Inertia::render('admin/dashboard', $props);
    }

    public function search(AdminDashboardSearchRequest $request, AdminDashboardSearch $search): JsonResponse
    {
        return response()->json(['hits' => $search((string) $request->validated('q'))]);
    }
}
