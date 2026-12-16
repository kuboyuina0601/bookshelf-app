<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;

class ApiTokenSeeder extends Seeder
{
    /** @var array<string, string> メールアドレスと開発用APIトークン */
    public const TOKENS = [
        'yamada@example.com' => 'yamada-api-token',
        'suzuki@example.com' => 'suzuki-api-token',
        'tanaka@example.com' => 'tanaka-api-token',
        'sato@example.com' => 'sato-api-token',
        'takahashi@example.com' => 'takahashi-api-token',
    ];

    /** 初期ユーザーに再実行可能なAPIトークンを登録する。
     *
     */
    public function run(): void
    {
        /** @var Collection<int, User> $users */
        $users = User::query()->whereIn('email', array_keys(self::TOKENS))->get();

        $users->each(function (User $user): void {
            $plainToken = self::TOKENS[$user->email];
            $user->tokens()->firstOrCreate(
                ['name' => 'seed'],
                ['token' => hash('sha256', $plainToken), 'abilities' => ['*']]
            );
        });
    }
}
