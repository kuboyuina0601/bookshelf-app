<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;

class ReviewSeeder extends Seeder
{
    public function run(): void
    {
        $reviews = [
            ['9784101010014', 'suzuki@example.com', 5, '猫の語り口が軽妙で、明治の暮らしぶりも伝わってきました。'],
            ['9784101010014', 'tanaka@example.com', 4, '人間を観察する猫の視点が新鮮で、風刺の効いた会話が印象に残ります。'],
            ['9784101010014', 'sato@example.com', 4, '登場人物の議論に当時の知識人の雰囲気がよく表れています。'],
            ['9784101010014', 'takahashi@example.com', 5, '語り手の猫の皮肉な一言一言を楽しみながら読めました。'],
            ['9784422100524', 'yamada@example.com', 5, '相手の立場を考えて話す大切さが、具体例とともに理解できます。'],
            ['9784422100524', 'tanaka@example.com', 4, '人付き合いの原則が整理されていて、日々の会話を振り返れました。'],
            ['9784422100524', 'sato@example.com', 5, '相手を認めて耳を傾ける姿勢について、実践を考えるきっかけになりました。'],
            ['9784873115658', 'yamada@example.com', 5, '変数名やコメントの具体例が多く、読みやすさを考える助けになります。'],
            ['9784873115658', 'suzuki@example.com', 3, '基本的な内容が多く、すでに意識していることも多かったです。'],
            ['9784863940246', 'yamada@example.com', 5, '自分の行動を見直す枠組みが示され、目標を整理しやすくなりました。'],
            ['9784863940246', 'suzuki@example.com', 4, '七つの習慣が段階的に説明されていて、長期的な考え方を学べました。'],
            ['9784863940246', 'takahashi@example.com', 5, '日々の優先順位を決める方法を、具体的に考えることができました。'],
            ['9784101010021', 'suzuki@example.com', 5, '坊っちゃんのまっすぐな性格と歯切れのよい語りが魅力です。'],
            ['9784101010021', 'tanaka@example.com', 4, '四国の学校で起きる騒動がテンポよく描かれ、楽しく読めました。'],
            ['9784101010021', 'sato@example.com', 5, '赤シャツたちとの対立を通して、主人公の正直さが際立っていました。'],
            ['9784101010021', 'takahashi@example.com', 4, '明治の地方の学校生活を背景にした、痛快な物語でした。'],
            ['9784309226712', 'yamada@example.com', 4, '人類史を長い時間軸で見渡せる構成で、視野が広がりました。'],
            ['9784309226712', 'suzuki@example.com', 5, '農業革命や科学革命を扱う章が特に興味深く読めました。'],
            ['9784309226712', 'sato@example.com', 3, '視点は面白いものの、分量が多く読み通すのに時間がかかりました。'],
            ['9784048930598', 'tanaka@example.com', 5, '関数や名前の付け方の説明が具体的で、設計を見直す材料になりました。'],
            ['9784048930598', 'takahashi@example.com', 4, '保守しやすいコードを書くための原則が幅広くまとめられています。'],
            ['9784478025819', 'yamada@example.com', 4, '対話形式なので、アドラー心理学の考え方を追いやすかったです。'],
            ['9784478025819', 'suzuki@example.com', 5, '他者の課題と自分の課題を分ける考え方が印象に残りました。'],
            ['9784478025819', 'tanaka@example.com', 4, '青年の疑問を通して、承認や自由について考えられる内容でした。'],
            ['9784163902302', 'suzuki@example.com', 5, '芸人同士の会話に臨場感があり、二人の関係が心に残りました。'],
            ['9784163902302', 'sato@example.com', 4, '漫才に向き合う姿と日常の描写が自然につながっていました。'],
            ['9784163902302', 'takahashi@example.com', 5, '芸人としての苦悩が丁寧に描かれ、最後まで引き込まれました。'],
            ['9784822289607', 'yamada@example.com', 5, '思い込みを確かめるためにデータを見る姿勢を学べました。'],
            ['9784822289607', 'tanaka@example.com', 3, 'データの見方は参考になりましたが、知っている例も多くありました。'],
            ['9784822251468', 'suzuki@example.com', 5, 'コンテナ規格の普及が物流を変えた経緯がよく分かりました。'],
            ['9784822251468', 'sato@example.com', 4, '港や輸送網の変化を通じて、貿易の仕組みを知ることができました。'],
            ['9784822251468', 'takahashi@example.com', 5, '一つの技術革新が世界経済に及ぼした影響を追える本です。'],
        ];

        foreach ($reviews as [$isbn, $email, $rating, $comment]) {
            $book = Book::where('isbn', $isbn)->firstOrFail();
            $user = User::where('email', $email)->firstOrFail();

            if (! Review::where('user_id', $user->id)->where('book_id', $book->id)->exists()) {
                Review::create([
                    'user_id' => $user->id,
                    'book_id' => $book->id,
                    'rating' => $rating,
                    'comment' => $comment,
                ]);
            }
        }
    }
}
