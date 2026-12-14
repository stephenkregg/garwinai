<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Gives admin accounts the same features as a paid Host account, on the hidden "admin" plan:
 * 100 GB of storage and up to 15 Team Members.
 */
final class AdminAccountService
{
    public const PLAN_KEY = 'admin';
    public const STORAGE_BYTES = 107374182400;
    public const TEAM_SEATS = 15;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Moves the account onto the admin plan. The team is created when the admin first opens Team. */
    public function applyAdminPlan(int $userId): void
    {
        $plan = (new MembershipPlanService($this->pdo))->get(self::PLAN_KEY);
        $now = gmdate('Y-m-d H:i:s');
        $this->pdo->prepare(
            'UPDATE memberships SET plan_key = :plan_key, status = :status, cancel_at_period_end = 0, updated_at = :updated_at
             WHERE user_id = :user_id'
        )->execute(['plan_key' => self::PLAN_KEY, 'status' => 'active', 'updated_at' => $now, 'user_id' => $userId]);
        (new MembershipPlanService($this->pdo))->synchronizeStorageQuota($userId, $plan['storage_quota_bytes']);
        $this->pdo->prepare('UPDATE ai_budgets SET budget_tokens = :tokens, updated_at = :updated_at WHERE user_id = :user_id')
            ->execute(['tokens' => $plan['ai_budget_tokens'], 'updated_at' => $now, 'user_id' => $userId]);
    }
}
