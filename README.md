# BookShelf 書籍レビューアプリ

## 概要

BookShelf は、ユーザーが書籍を登録・管理し、レビューや評価、お気に入り登録を行える書籍レビューアプリです。
Laravel を使い、実務を想定して要件の確認・設計・実装・テストまでを行うことを目的に開発しました。

### 実装した機能

- 会員登録・ログイン・ログアウト（Laravel Fortify）
- 書籍の一覧（10件ずつ）・詳細・登録・編集・削除（編集・削除は登録者本人のみ）
- 書籍への複数ジャンルの設定
- ジャンルの一覧（書籍数つき）・詳細（書籍を10件ずつ）・登録・編集・削除（書籍が紐づくジャンルは削除不可）
- レビューの投稿・編集・削除（評価は1〜5、編集・削除は投稿者本人のみ、同じ書籍にも何度でも投稿可能（コメント必須））
- レビューへのいいね（追加・解除の切り替え）
- 書籍のお気に入り登録・解除と、お気に入り一覧（10件ずつ）
- 平均評価、レビュー数、id の順で並ぶ書籍 TOP10 のランキング（レビューがない書籍は対象外）
- 書籍の公開API（一覧・詳細・登録・更新・削除）

## 日次バッチ

日次バッチは読書計画の期限切れ処理と期日前後のリマインダー通知を行います。手動実行は `./vendor/bin/sail artisan reading-plans:process`、ローカルでスケジューラーを動かす場合は `./vendor/bin/sail artisan schedule:work` です。本番環境では次のcronを設定してください。

```cron
* * * * * php artisan schedule:run
```

## 開発環境URL

- 書籍一覧画面: `http://localhost/`
- ログイン画面: `http://localhost/login`
- 会員登録画面: `http://localhost/register`
- ランキング画面: `http://localhost/ranking`
- 公開API: `http://localhost/api/v1/books`
- phpMyAdmin: `http://localhost:8080`

### ログイン情報

シーディングで、次の5人のユーザーが登録されます。パスワードはすべて `password` です。

| 名前     | メールアドレス        | パスワード | APIトークン |
| :------- | :-------------------- | :--------- | :----------- |
| 山田太郎 | yamada@example.com    | password   | yamada-api-token |
| 鈴木花子 | suzuki@example.com    | password   | suzuki-api-token |
| 田中一郎 | tanaka@example.com    | password   | tanaka-api-token |
| 佐藤美咲 | sato@example.com      | password   | sato-api-token |
| 高橋健太 | takahashi@example.com | password   | takahashi-api-token |

- 初期データの書籍11冊の登録者はランダムです。書籍詳細ページでは、登録者本人にだけ編集・削除ボタンが表示されます。
- APIの書き込みには `Authorization: Bearer <token>` が必要です。トークンは開発・テスト用の固定値で、各ユーザーのAPIトークン欄を使います。

## 作者

- 久保 唯菜

## 使用技術（環境・技術構成）

- 開発環境: Docker / Laravel Sail
- バックエンド: PHP 8.5 / Laravel 10.50
- 認証: Laravel Fortify
- データベース: MySQL 8.4（テストも MySQL の `testing` データベースを使用）
- フロントエンド: Blade / Tailwind CSS 3.4 / Alpine.js 3.17 / Vite 5.4
- テスト: PHPUnit
- コード整形: Laravel Pint
- 開発ツール: phpMyAdmin
- バージョン管理: Git / GitHub

## 実装したAPIのエンドポイント一覧

一覧・詳細は認証なしで利用できます。書き込みにはログイン情報表のAPIトークンが必要で、更新・削除は書籍の所有者のみ実行できます。

| メソッド   | パス                     | 概要                                                               |
| :--------- | :----------------------- | :----------------------------------------------------------------- |
| `GET`    | `/api/v1/books`        | 書籍一覧取得（キーワード・ジャンルでの検索、ページネーション対応） |
| `POST`   | `/api/v1/books`        | 書籍の新規登録（Bearerトークン必須）                              |
| `GET`    | `/api/v1/books/{book}` | 書籍詳細取得（レビューを含む）                                     |
| `PUT`    | `/api/v1/books/{book}` | 書籍の更新（Bearerトークン・所有者のみ）                           |
| `DELETE` | `/api/v1/books/{book}` | 書籍の削除（Bearerトークン・所有者のみ）                           |

- 一覧取得では、`keyword`（タイトル・著者の部分一致）、`genre_id`、`page`、`per_page`（1〜100、初期値20）を指定できます。
- 書き込み時は `Authorization: Bearer yamada-api-token` のように指定します。例：

```bash
curl -X POST http://localhost/api/v1/books \
  -H "Authorization: Bearer yamada-api-token" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"title":"API登録書籍","author":"著者","genres":[]}'
```

- 存在しない書籍を指定した場合は404、認証がない場合は401、所有者以外の更新・削除は403、入力エラーは422を返します。

## 環境構築手順

動作確認の際は、以下の手順でローカル環境を構築してください。

1. リポジトリをクローンする

```bash
git clone git@github.com:kuboyuina0601/bookshelf-app.git
cd bookshelf-app
```

2. Composer のパッケージ（Laravel Sail を含む）をインストールする

```bash
docker run --rm \
-u "$(id -u):$(id -g)" \
-v "$(pwd):/var/www/html" \
-w /var/www/html \
-e COMPOSER_CACHE_DIR=/tmp/composer_cache \
laravelsail/php82-composer:latest \
composer install
```

3. 環境変数ファイルを作成する

```bash
cp .env.example .env
```

4. 環境変数（.env）を調整する

.env ファイルを開き、データベースの接続情報を以下のように修正します。

```bash
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password
```

書籍登録画面のISBN検索（Google Books API）を使う場合は、Google Cloud で Books API のAPIキーを作成し、次のように設定します。APIキーがないと、Google Books API の利用上限によって書籍情報を取得できないことがあります。

```bash
GOOGLE_BOOKS_API_KEY=取得したAPIキー
```

5. Docker コンテナを起動する

```bash
./vendor/bin/sail up -d
```

※ M1/M2/M3 Mac（Apple Silicon）で `no matching manifest for linux/arm64/v8` のエラーが出た場合は、`compose.yaml` の mysql サービスに `platform: 'linux/amd64'` を追加してください。

6. アプリケーションキーを生成し、マイグレーションとシーディングを実行する

```bash
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate:fresh --seed
```

7. フロントエンドのパッケージをインストールし、ビルドする

```bash
./vendor/bin/sail npm install
./vendor/bin/sail npm run build
```

開発中に画面の変更をすぐ反映したい場合は、`npm run build` の代わりに `./vendor/bin/sail npm run dev` を実行してください。

8. テストを実行する

```bash
./vendor/bin/sail artisan test
```

テスト用の `testing` データベースは、MySQL コンテナの初回起動時に自動で作成されます。

9. コード整形を確認する（任意）

```bash
./vendor/bin/sail pint --test
```
