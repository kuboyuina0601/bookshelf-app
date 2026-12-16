<?php

namespace App\Policies;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use App\Models\User;

class ReadingPlanPolicy
{
    /** 所有者の未完了計画だけ編集できる。 */
    public function update(User $user, ReadingPlan $readingPlan): bool
    {
        return $user->id === $readingPlan->user_id && $readingPlan->status !== ReadingPlanStatus::Completed;
    }

    /** 所有者だけ削除できる。 */
    public function delete(User $user, ReadingPlan $readingPlan): bool
    {
        return $user->id === $readingPlan->user_id;
    }

    /** 所有者の未完了計画だけ読了にできる。 */
    public function complete(User $user, ReadingPlan $readingPlan): bool
    {
        return $user->id === $readingPlan->user_id && $readingPlan->status !== ReadingPlanStatus::Completed;
    }
}
