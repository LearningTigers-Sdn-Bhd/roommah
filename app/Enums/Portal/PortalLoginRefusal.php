<?php

declare(strict_types=1);

namespace App\Enums\Portal;

enum PortalLoginRefusal: string
{
    case CompanySuspended = 'company_suspended';
    case OtherKindOfAccount = 'other_kind_of_account';
    case NotAvailable = 'not_available';
    case TakenByOtherCompany = 'taken_by_other_company';

    public function message(): string
    {
        return match ($this) {
            self::CompanySuspended => __('This company is suspended. Reactivate it before changing its portal login.'),
            self::OtherKindOfAccount => __('This email belongs to another kind of account. Use a different email.'),
            self::NotAvailable => __('This login is not available.'),
            self::TakenByOtherCompany => __('This email is already the portal login of another company here.'),
        };
    }
}
