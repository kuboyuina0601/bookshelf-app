<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReadingPlanTest extends TestCase
{
    use RefreshDatabase;

    /** テスト間で日付固定を解除する。 */
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** 読書計画のすべての画面・操作で未認証ユーザーをログイン画面へ転送する。 */
    public function test_guest_is_redirected_for_every_reading_plan_route(): void
    {
        $plan = ReadingPlan::factory()->create();
        $this->get(route('reading-plans.index'))->assertRedirect('/login');
        $this->get(route('reading-plans.create'))->assertRedirect('/login');
        $this->post(route('reading-plans.store'))->assertRedirect('/login');
        $this->get(route('reading-plans.edit', $plan))->assertRedirect('/login');
        $this->put(route('reading-plans.update', $plan))->assertRedirect('/login');
        $this->post(route('reading-plans.complete', $plan))->assertRedirect('/login');
        $this->delete(route('reading-plans.destroy', $plan))->assertRedirect('/login');
    }

    /** 一覧は本人の計画だけを期日とIDの順で表示し、有効な状態だけで絞り込む。 */
    public function test_index_lists_owned_plans_in_order_and_filters_valid_statuses(): void
    {
        Carbon::setTestNow('2026-12-17');
        $user = User::factory()->create();
        $book = Book::factory()->create(['title' => 'My book']);
        $first = ReadingPlan::factory()->for($user)->for($book)->create(['target_date' => '2026-12-20', 'status' => ReadingPlanStatus::InProgress]);
        $second = ReadingPlan::factory()->for($user)->for($book)->create(['target_date' => '2026-12-20', 'status' => ReadingPlanStatus::Expired]);
        ReadingPlan::factory()->for($user)->for($book)->create(['target_date' => '2026-12-21', 'status' => ReadingPlanStatus::Completed]);
        ReadingPlan::factory()->create(['target_date' => '2026-12-18']);

        $response = $this->actingAs($user)->get(route('reading-plans.index'))->assertOk();
        $this->assertSame([$first->id, $second->id], $response->viewData('readingPlans')->take(2)->pluck('id')->all());
        foreach (ReadingPlanStatus::cases() as $status) {
            $response = $this->get(route('reading-plans.index', ['status' => $status->value]));
            $response->assertOk();
            $this->assertSame(1, $response->viewData('readingPlans')->count());
            $this->assertSame($status->value, $response->viewData('currentStatus'));
        }
        foreach ([['status' => 'bad'], ['status' => ''], ['status' => ['in_progress']]] as $query) {
            $response = $this->get(route('reading-plans.index', $query))->assertOk();
            $this->assertSame(3, $response->viewData('readingPlans')->count());
            $this->assertNull($response->viewData('currentStatus'));
        }
    }

    /** 作成画面では書籍をタイトル順で選択できる。 */
    public function test_create_lists_books_in_title_order(): void
    {
        $user = User::factory()->create();
        Book::factory()->create(['title' => 'Z book']);
        Book::factory()->create(['title' => 'A book']);
        $response = $this->actingAs($user)->get(route('reading-plans.create'))->assertOk();
        $this->assertSame(['A book', 'Z book'], $response->viewData('books')->pluck('title')->all());
    }

    /** 登録時に期日から状態を決め、重複と入力不備を検証する。 */
    public function test_store_sets_status_validates_and_blocks_duplicate_active_plans(): void
    {
        Carbon::setTestNow('2026-12-17');
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $this->actingAs($user)->post(route('reading-plans.store'), ['book_id' => $book->id, 'target_date' => '2026-12-17'])
            ->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を登録しました。');
        $this->assertDatabaseHas('reading_plans', ['user_id' => $user->id, 'book_id' => $book->id, 'status' => 'in_progress']);
        $this->from(route('reading-plans.create'))->post(route('reading-plans.store'), ['book_id' => $book->id, 'target_date' => '2026-12-18'])
            ->assertSessionHasErrors(['book_id' => 'この書籍にはすでに進行中の読書計画があります。']);
        $this->from(route('reading-plans.create'))->post(route('reading-plans.store'), ['book_id' => 'invalid', 'target_date' => '2024-02-30'])
            ->assertSessionHasErrors(['book_id' => '選択された書籍は存在しません。', 'target_date']);
        $this->post(route('reading-plans.store'), ['book_id' => $book->id, 'target_date' => '2026-12-16'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reading_plans', ['book_id' => $book->id, 'target_date' => '2026-12-16', 'status' => 'expired']);

        $expiredBook = Book::factory()->create();
        ReadingPlan::factory()->for($user)->for($expiredBook)->create(['status' => ReadingPlanStatus::Expired]);
        $this->post(route('reading-plans.store'), ['book_id' => $expiredBook->id, 'target_date' => '2026-12-19'])->assertSessionHasNoErrors();
        $completedBook = Book::factory()->create();
        ReadingPlan::factory()->for($user)->for($completedBook)->create(['status' => ReadingPlanStatus::Completed]);
        $this->post(route('reading-plans.store'), ['book_id' => $completedBook->id, 'target_date' => '2026-12-19'])->assertSessionHasNoErrors();
    }

    /** 編集・更新で所有権、重複、期日による状態変更を適用する。 */
    public function test_owner_can_edit_and_update_with_status_recalculation(): void
    {
        Carbon::setTestNow('2026-12-17');
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $expired = ReadingPlan::factory()->for($user)->for($book)->create(['target_date' => '2026-12-16', 'status' => ReadingPlanStatus::Expired]);
        $this->actingAs($user)->get(route('reading-plans.edit', $expired))->assertOk();
        $this->put(route('reading-plans.update', $expired), ['target_date' => '2026-12-18'])
            ->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を更新しました。');
        $this->assertDatabaseHas('reading_plans', ['id' => $expired->id, 'status' => 'in_progress']);
        $this->put(route('reading-plans.update', $expired), ['target_date' => '2026-12-16'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reading_plans', ['id' => $expired->id, 'status' => 'expired']);
        ReadingPlan::factory()->for($user)->for($book)->create(['status' => ReadingPlanStatus::InProgress]);
        $this->put(route('reading-plans.update', $expired), ['target_date' => '2026-12-18'])
            ->assertSessionHasErrors(['target_date' => 'この書籍にはすでに進行中の読書計画があります。']);
    }

    /** 他人と完了済みの計画への編集・更新・読了操作を拒否する。 */
    public function test_policy_forbids_other_users_and_completed_plan_operations(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $plan = ReadingPlan::factory()->for($owner)->create();
        $this->actingAs($other)->get(route('reading-plans.edit', $plan))->assertForbidden();
        $this->put(route('reading-plans.update', $plan), ['target_date' => '2027-01-01'])->assertForbidden();
        $this->post(route('reading-plans.complete', $plan))->assertForbidden();
        $this->delete(route('reading-plans.destroy', $plan))->assertForbidden();
        $plan->update(['status' => ReadingPlanStatus::Completed]);
        $this->actingAs($owner)->get(route('reading-plans.edit', $plan))->assertForbidden();
        $this->put(route('reading-plans.update', $plan), ['target_date' => '2027-01-01'])->assertForbidden();
        $this->post(route('reading-plans.complete', $plan))->assertForbidden();
    }

    /** 読了日時を記録し、所有者の計画を削除できる。 */
    public function test_owner_can_complete_and_delete_plan(): void
    {
        Carbon::setTestNow('2026-12-17 12:30:00');
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->for($user)->create();
        $this->actingAs($user)->post(route('reading-plans.complete', $plan))
            ->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を読了にしました。');
        $this->assertDatabaseHas('reading_plans', ['id' => $plan->id, 'status' => 'completed', 'completed_at' => '2026-12-17 12:30:00']);
        $this->delete(route('reading-plans.destroy', $plan))->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('success', '読書計画を削除しました。');
        $this->assertDatabaseMissing('reading_plans', ['id' => $plan->id]);
    }
}
