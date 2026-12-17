<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcessReadingPlansCommandTest extends TestCase
{
    use RefreshDatabase;

    /** テスト後に固定日付を解除する。 */
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** 失効処理後に各タイミングの通知を送り、対象外計画を変更しない。 */
    public function test_command_expires_plans_and_sends_eligible_reminders(): void
    {
        Carbon::setTestNow('2026-12-17 20:00:00');
        $user = User::factory()->create();
        $make = fn (string $date, ReadingPlanStatus $status = ReadingPlanStatus::InProgress): ReadingPlan => ReadingPlan::factory()
            ->for($user)->for(Book::factory()->create())->create(['target_date' => $date, 'status' => $status]);
        $yesterday = $make('2026-12-16');
        $today = $make('2026-12-17');
        $before = $make('2026-12-20');
        $after = $make('2026-12-14');
        $make('2026-12-15');
        $make('2026-12-19');
        $make('2026-12-21');
        $completed = $make('2026-12-16', ReadingPlanStatus::Completed);

        $this->artisan('reading-plans:process')->expectsOutput('期限切れにした計画: 3件')->expectsOutput('送信した通知: 3件')->assertSuccessful();

        $this->assertSame(ReadingPlanStatus::Expired, $yesterday->fresh()->status);
        $this->assertSame(ReadingPlanStatus::InProgress, $today->fresh()->status);
        $this->assertSame(ReadingPlanStatus::Completed, $completed->fresh()->status);
        $this->assertDatabaseCount('notifications', 3);
        $expected = [[$before, 'three_days_before', '2026-12-20'], [$today, 'on_due_date', '2026-12-17'], [$after, 'three_days_after', '2026-12-14']];
        foreach ($expected as [$plan, $timing, $date]) {
            $notification = $user->notifications()->where('type', ReadingPlanReminder::class)->where('data->reading_plan_id', $plan->id)->first();
            $this->assertSame($timing, $notification->data['timing']);
            $this->assertSame($date, $notification->data['target_date']);
            $this->assertSame($plan->book->title, $notification->data['book_title']);
            $this->assertSame($plan->book_id, $notification->data['book_id']);
        }
    }

    /** 再実行では重複せず、期日変更後は新しい通知を送る。 */
    public function test_command_avoids_duplicates_and_sends_again_after_date_change(): void
    {
        Carbon::setTestNow('2026-12-17');
        $plan = ReadingPlan::factory()->create(['target_date' => '2026-12-17']);
        $this->artisan('reading-plans:process')->assertSuccessful();
        $this->artisan('reading-plans:process')->expectsOutput('送信した通知: 0件')->assertSuccessful();
        $plan->update(['target_date' => '2026-12-20']);
        $this->artisan('reading-plans:process')->expectsOutput('送信した通知: 1件')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 2);
    }

    /** スケジュールは毎日20時にコマンドを実行する。 */
    public function test_command_is_scheduled_daily_at_eight_pm(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains($event->command, 'reading-plans:process'));
        $this->assertNotNull($event);
        $this->assertSame('0 20 * * *', $event->expression);
    }
}
