<?php

namespace App\Exceptions;

use App\Models\Book;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->renderable(function (NotFoundHttpException $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            // 書籍が見つからない場合だけ書籍のメッセージにし、存在しない URL などは一般的なメッセージにする
            $message = $e->getPrevious() instanceof ModelNotFoundException && $e->getPrevious()->getModel() === Book::class
                ? '指定された書籍が見つかりません。'
                : __('Not Found');

            return response()->json(['message' => $message], 404);
        });

        // 公開APIで、トークンがない・無効な場合
        $this->renderable(function (AuthenticationException $e, Request $request): ?JsonResponse {
            return $request->is('api/*') ? response()->json(['message' => '認証が必要です。'], 401) : null;
        });

        // 公開APIで、他人の書籍を更新・削除しようとした場合
        $this->renderable(function (AccessDeniedHttpException $e, Request $request): ?JsonResponse {
            return $request->is('api/*')
                ? response()->json(['message' => 'この書籍を操作する権限がありません。'], 403)
                : null;
        });

        $this->reportable(function (Throwable $e) {
            //
        });
    }

    protected function shouldReturnJson($request, Throwable $e): bool
    {
        return $request->is('api/*') || parent::shouldReturnJson($request, $e);
    }
}
