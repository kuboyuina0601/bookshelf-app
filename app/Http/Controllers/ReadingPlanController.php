<?php

namespace App\Http\Controllers;

use App\Enums\ReadingPlanStatus;
use App\Http\Requests\StoreReadingPlanRequest;
use App\Http\Requests\UpdateReadingPlanRequest;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Services\ReadingPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReadingPlanController extends Controller
{
    /** ログインユーザーの計画を状態指定に応じて表示する。 */
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $validStatus = is_string($status) ? ReadingPlanStatus::tryFrom($status) : null;
        if ($validStatus === null) {
            $request->query->remove('status');
        }

        $plans = $request->user()->readingPlans()->with('book');
        if ($validStatus !== null) {
            $plans->where('status', $validStatus->value);
        }

        return view('reading-plans.index', [
            'readingPlans' => $plans->orderBy('target_date')->orderBy('id')->get(),
            'currentStatus' => $validStatus?->value,
        ]);
    }

    /** 書籍を選べる計画登録画面を表示する。 */
    public function create(): View
    {
        return view('reading-plans.create', [
            'books' => Book::orderBy('title')->orderBy('id')->get(),
        ]);
    }

    /** 計画を登録する。 */
    public function store(StoreReadingPlanRequest $request, ReadingPlanService $service): RedirectResponse
    {
        $data = $request->validated();
        $status = $service->statusFor($data['target_date']);
        if ($status === ReadingPlanStatus::InProgress && $service->hasInProgressPlan($request->user()->id, (int) $data['book_id'])) {
            return back()->withInput()->withErrors(['book_id' => 'この書籍にはすでに進行中の読書計画があります。']);
        }

        DB::transaction(function () use ($request, $data, $status): void {
            $request->user()->readingPlans()->create([
                'book_id' => $data['book_id'],
                'target_date' => $data['target_date'],
                'status' => $status,
            ]);
        });

        return redirect()->route('reading-plans.index')->with('success', '読書計画を登録しました。');
    }

    /** 所有者の未完了計画を編集する画面を表示する。 */
    public function edit(ReadingPlan $readingPlan): View
    {
        $this->authorize('update', $readingPlan);
        $readingPlan->load('book');

        return view('reading-plans.edit', ['readingPlan' => $readingPlan]);
    }

    /** 計画の期日と状態を更新する。 */
    public function update(UpdateReadingPlanRequest $request, ReadingPlan $readingPlan, ReadingPlanService $service): RedirectResponse
    {
        $this->authorize('update', $readingPlan);
        $targetDate = $request->validated('target_date');
        $status = $service->statusFor($targetDate);

        if ($status === ReadingPlanStatus::InProgress && $service->hasInProgressPlan(
            $readingPlan->user_id,
            $readingPlan->book_id,
            $readingPlan->id,
        )) {
            return back()->withInput()->withErrors(['target_date' => 'この書籍にはすでに進行中の読書計画があります。']);
        }

        DB::transaction(function () use ($readingPlan, $targetDate, $status): void {
            $readingPlan->update(['target_date' => $targetDate, 'status' => $status]);
        });

        return redirect()->route('reading-plans.index')->with('success', '読書計画を更新しました。');
    }

    /** 計画を読了にする。 */
    public function complete(ReadingPlan $readingPlan): RedirectResponse
    {
        $this->authorize('complete', $readingPlan);
        $readingPlan->update(['status' => ReadingPlanStatus::Completed, 'completed_at' => now()]);

        return redirect()->route('reading-plans.index')->with('success', '読書計画を読了にしました。');
    }

    /** 計画を削除する。 */
    public function destroy(ReadingPlan $readingPlan): RedirectResponse
    {
        $this->authorize('delete', $readingPlan);
        $readingPlan->delete();

        return redirect()->route('reading-plans.index')->with('success', '読書計画を削除しました。');
    }
}
