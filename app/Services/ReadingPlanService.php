<?php

namespace App\Services;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use Carbon\Carbon;

class ReadingPlanService
{
    /** 期日から読書計画の状態を決める。 */
    public function statusFor(string $targetDate): ReadingPlanStatus
    {
        return Carbon::parse($targetDate)->lt(Carbon::today())
            ? ReadingPlanStatus::Expired
            : ReadingPlanStatus::InProgress;
    }

    /** 同じユーザーと書籍に別の進行中計画があるか調べる。 */
    public function hasInProgressPlan(int $userId, int $bookId, ?int $exceptPlanId = null): bool
    {
        return ReadingPlan::query()
            ->where('user_id', $userId)
            ->where('book_id', $bookId)
            ->where('status', ReadingPlanStatus::InProgress->value)
            ->when($exceptPlanId !== null, fn ($query) => $query->where('id', '<>', $exceptPlanId))
            ->exists();
    }
}
