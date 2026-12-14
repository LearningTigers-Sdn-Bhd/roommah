<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Http\Requests\Onboarding\AdminDashboardSearchRequest;
use App\Services\Onboarding\AdminDashboardSearch;
use App\Services\Onboarding\AdminDashboardSummary;
use App\Services\Onboarding\AdminDashboardTasks;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

final class AdminDashboardController
{
    public function __invoke(AdminDashboardSummary $summary, AdminDashboardTasks $tasks): Response
    {
        return Inertia::render('admin/dashboard', [
            'summary' => Inertia::defer(fn () => $summary()),
            'todo' => Inertia::defer(fn (): array => $tasks()),
        ]);
    }

    public function search(AdminDashboardSearchRequest $request, AdminDashboardSearch $search): JsonResponse
    {
        return response()->json(['hits' => $search((string) $request->validated('q'))]);
    }
}
