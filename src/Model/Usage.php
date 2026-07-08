<?php

declare(strict_types=1);

namespace EmailZeno\Model;

/** Account usage from `getUsage()` — credits + plan + daily quota. */
final class Usage
{
    public function __construct(
        public readonly int|float|null $creditsBalance = null,
        public readonly ?UsagePlan $plan = null,
        public readonly ?UsageDailyQuota $dailyQuota = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $planRaw = $data['plan'] ?? null;
        $quotaRaw = $data['daily_quota'] ?? null;

        return new self(
            creditsBalance: $data['credits_balance'] ?? null,
            plan: is_array($planRaw) ? UsagePlan::fromArray($planRaw) : null,
            dailyQuota: is_array($quotaRaw) ? UsageDailyQuota::fromArray($quotaRaw) : null,
        );
    }
}
