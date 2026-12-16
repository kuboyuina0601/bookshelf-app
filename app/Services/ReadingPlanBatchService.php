<?php

namespace App\Services;

use App\Enums\ReadingPlanStatus;
use App\Enums\ReminderTiming;
use App\Models\ReadingPlan;
use App\Notifications\ReadingPlanReminder;
use Carbon\Carbon;

class ReadingPlanBatchService
{
    /** 期限切れへの更新件数と送信通知数を返す。 */
    public function process(): array
    {
        $today = Carbon::today();
        $expiredCount = ReadingPlan::query()
            ->where('status', ReadingPlanStatus::InProgress->value)
            ->whereDate('target_date', '<', $today)
            ->update(['status' => ReadingPlanStatus::Expired->value, 'updated_at' => now()]);

        $notificationCount = 0;
        $notificationCount += $this->sendForDate($today->copy()->addDays(3), ReadingPlanStatus::InProgress, ReminderTiming::ThreeDaysBefore);
        $notificationCount += $this->sendForDate($today, ReadingPlanStatus::InProgress, ReminderTiming::OnDueDate);
        $notificationCount += $this->sendForDate($today->copy()->subDays(3), ReadingPlanStatus::Expired, ReminderTiming::ThreeDaysAfter);

        return ['expired' => $expiredCount, 'notifications' => $notificationCount];
    }

    /** 指定した状態と期日の計画に、未送信のリマインダーを送る。 */
    private function sendForDate(Carbon $date, ReadingPlanStatus $status, ReminderTiming $timing): int
    {
        $sent = 0;
        ReadingPlan::query()
            ->with(['user', 'book'])
            ->where('status', $status->value)
            ->whereDate('target_date', $date)
            ->chunkById(100, function ($plans) use ($timing, &$sent): void {
                $plans->each(function (ReadingPlan $plan) use ($timing, &$sent): void {
                    $alreadySent = $plan->user->notifications()
                        ->where('type', ReadingPlanReminder::class)
                        ->where('data->reading_plan_id', $plan->id)
                        ->where('data->timing', $timing->value)
                        ->where('data->target_date', $plan->target_date->format('Y-m-d'))
                        ->exists();

                    if (! $alreadySent) {
                        $plan->user->notify(new ReadingPlanReminder($plan, $timing->value));
                        $sent++;
                    }
                });
            });

        return $sent;
    }
}
