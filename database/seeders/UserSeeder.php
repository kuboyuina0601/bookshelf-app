<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string}> 名前とメールアドレス */
    private const USERS = [
        ['山田太郎', 'yamada@example.com'],
        ['鈴木花子', 'suzuki@example.com'],
        ['田中一郎', 'tanaka@example.com'],
        ['佐藤美咲', 'sato@example.com'],
        ['高橋健太', 'takahashi@example.com'],
    ];

    public function run(): void
    {
        foreach (self::USERS as [$name, $email]) {
            User::firstOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => Hash::make('password')]
            );
        }
    }
}
