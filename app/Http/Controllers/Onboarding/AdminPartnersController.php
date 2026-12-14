<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Platform\IssuePartnerInvitation;
use App\Actions\Platform\SetPartnerStatus;
use App\Enums\Platform\PartnerStatus;
use App\Http\Requests\Onboarding\InvitePartnerRequest;
use App\Models\Platform\Partner;
use App\Models\User;
use App\Services\Platform\PartnerDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AdminPartnersController
{
    public function index(PartnerDirectory $directory): Response
    {
        return Inertia::render('admin/partners/index', ['partners' => $directory()]);
    }

    public function invite(InvitePartnerRequest $request, IssuePartnerInvitation $invite): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $invite($admin, (string) $request->validated('name'), (string) $request->validated('email'));

        return to_route('admin.partners.index');
    }

    public function resend(Request $request, Partner $partner, IssuePartnerInvitation $invite): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $invite->resend($admin, $partner);

        return to_route('admin.partners.index');
    }

    public function status(Request $request, Partner $partner, PartnerStatus $status, SetPartnerStatus $change): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $change($admin, $partner, $status);

        return to_route('admin.partners.index');
    }
}
