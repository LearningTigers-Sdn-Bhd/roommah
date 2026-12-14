<?php

declare(strict_types=1);

namespace App\Enums\Reports;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ReportCategory: string
{
    case FrontDesk = 'front_desk';
    case Revenue = 'revenue';
    case Finance = 'finance';
    case Legal = 'legal';
    case Audit = 'audit';

    public function label(): string
    {
        return match ($this) {
            self::FrontDesk => __('Front desk'),
            self::Revenue => __('Revenue'),
            self::Finance => __('Finance'),
            self::Legal => __('Legal'),
            self::Audit => __('Audit'),
        };
    }
}
