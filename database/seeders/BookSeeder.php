<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class BookSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::all();
        if ($users->isEmpty()) {
            throw new RuntimeException('先に UserSeeder を実行してください。');
        }

        $books = [
            ['吾輩は猫である', '夏目漱石', '9784101010014', '1905-01-01', '猫の視点から、明治時代の人間社会や知識人たちの暮らしを風刺的に描いた小説です。', ['小説']],
            ['人を動かす', 'D・カーネギー', '9784422100524', '1936-10-01', '人間関係を築き、人に働きかけるための原則を具体例とともに解説する書籍です。', ['ビジネス', '自己啓発']],
            ['リーダブルコード', 'Dustin Boswell', '9784873115658', '2012-06-23', '読みやすく保守しやすいコードを書くための考え方と実践的な技法を紹介します。', ['技術書']],
            ['7つの習慣', 'スティーブン・R・コヴィー', '9784863940246', '2013-08-30', '個人と組織の効果性を高めるための七つの習慣を体系的に解説しています。', ['ビジネス', '自己啓発']],
            ['坊っちゃん', '夏目漱石', '9784101010021', '1906-04-01', '東京から四国の中学校へ赴任した青年教師、坊っちゃんの経験を描く小説です。', ['小説']],
            ['サピエンス全史', 'ユヴァル・ノア・ハラリ', '9784309226712', '2016-09-08', '認知革命から現代まで、人類の歴史を大きな視点でたどる歴史書です。', ['歴史', '科学']],
            ['Clean Code', 'Robert C. Martin', '9784048930598', '2017-12-18', 'ソフトウェア開発における命名、関数、テストなど、コード品質の原則を扱います。', ['技術書']],
            ['嫌われる勇気', '岸見一郎・古賀史健', '9784478025819', '2013-12-13', '青年と哲人の対話を通じて、アドラー心理学の考え方を紹介します。', ['自己啓発']],
            ['火花', '又吉直樹', '9784163902302', '2015-03-11', '売れない芸人と後輩芸人の交流を通じて、芸人として生きる姿を描いた小説です。', ['小説']],
            ['FACTFULNESS', 'ハンス・ロスリング', '9784822289607', '2019-01-11', '世界の現状をデータに基づいて捉えるための視点と具体例を紹介します。', ['ビジネス', '科学']],
            ['コンテナ物語', 'マルク・レビンソン', '9784822251468', '2007-01-18', '輸送用コンテナの普及が世界貿易や物流に与えた影響をたどる歴史書です。', ['ビジネス', '歴史']],
        ];

        foreach ($books as $index => [$title, $author, $isbn, $publishedDate, $description, $genres]) {
            $book = Book::firstOrCreate(
                ['isbn' => $isbn],
                [
                    'user_id' => $users->random()->id,
                    'title' => $title,
                    'author' => $author,
                    'published_date' => $publishedDate,
                    'description' => $description,
                    'image_url' => 'https://placehold.co/200x300/e2e8f0/475569?text='.($index + 1),
                ]
            );

            if (! $book->wasRecentlyCreated) {
                continue;
            }

            $genreIds = Genre::whereIn('name', $genres)->pluck('id')->all();
            if (count($genreIds) !== count($genres)) {
                throw new RuntimeException("ジャンルが見つかりません: {$title}");
            }
            $book->genres()->sync($genreIds);
        }
    }
}
