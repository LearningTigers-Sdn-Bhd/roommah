<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Models\Folio\FolioRoutingRule;

/**
 * Result of creating or removing a folio routing rule.
 */
final readonly class RoutingRuleResult
{
    public const string REFUSAL_RULE_EXISTS = 'rule_exists';

    public const string REFUSAL_RULE_NOT_FOUND = 'rule_not_found';

    public const string REFUSAL_RULE_NOT_MANUAL = 'rule_not_manual';

    public const string REFUSAL_TARGET_FOLIO_NOT_OPEN = 'target_folio_not_open';

    public const string REFUSAL_INVALID_TARGET = 'invalid_target';

    public const string REFUSAL_INVALID_SELECTOR = 'invalid_selector';

    private function __construct(
        public ?FolioRoutingRule $rule,
        public ?string $refusal,
    ) {}

    public static function created(FolioRoutingRule $rule): self
    {
        return new self($rule, null);
    }

    public static function removed(FolioRoutingRule $rule): self
    {
        return new self($rule, null);
    }

    public static function refused(string $refusal): self
    {
        return new self(null, $refusal);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
