# COACHTECH 書籍レビューアプリ（BookShelf）

## 開発環境URL

- 書籍一覧画面: `http://localhost/`</br>
- ログイン画面: `http://localhost/login`</br>
- 会員登録画面: `http://localhost/register`</br>
- 公開API: `http://localhost/api/v1/books`</br>
- phpMyAdmin: `http://localhost:8080`</br>

### ログイン情報

<ins>一般ユーザー</ins>
<br>
メールアドレス：yamada@example.com
パスワード：password
APIトークン：yamada-api-token

メールアドレス：suzuki@example.com
パスワード：password
APIトークン：suzuki-api-token

メールアドレス：tanaka@example.com
パスワード：password
APIトークン：tanaka-api-token

メールアドレス：sato@example.com
パスワード：password
APIトークン：sato-api-token

メールアドレス：takahashi@example.com
パスワード：password
APIトークン：takahashi-api-token
<br>

- シーディングで登録される書籍11冊の登録者はランダムです。書籍の編集・削除ボタンは、登録者本人にだけ表示されます
- APIトークンは開発・動作確認用の固定値です。公開APIの登録・更新・削除で使います

## 作者

- 久保 唯菜

## 使用技術（環境・技術構成）

- OS: Linux (Docker環境)
- バックエンド: PHP 8.5.13 / Laravel 10.50.4
- 認証: Laravel Fortify / Laravel Sanctum（公開API）
- データベース: MySQL 8.4（テストも MySQL の `testing` データベースを使用）
- Webサーバー: PHP ビルトインサーバー（Laravel Sail 標準）
- フロントエンド: Blade / Tailwind CSS 3.4.19 / Alpine.js 3.17.5 / Vite 5.4.21
- 開発ツール: Docker, Laravel Sail, phpMyAdmin, VS Code
- バージョン管理: Git, GitHub

## 実装したAPIのエンドポイント一覧

| メソッド | パス                   | 概要                                                               |
| :------- | :--------------------- | :----------------------------------------------------------------- |
| `GET`    | `/api/v1/books`        | 書籍一覧取得（キーワード・ジャンルでの検索、ページネーション対応） |
| `POST`   | `/api/v1/books`        | 書籍の新規登録（APIトークン必須）                                  |
| `GET`    | `/api/v1/books/{book}` | 書籍詳細取得（レビューを含む）                                     |
| `PUT`    | `/api/v1/books/{book}` | 書籍の更新（APIトークン必須・登録者本人のみ）                      |
| `DELETE` | `/api/v1/books/{book}` | 書籍の削除（APIトークン必須・登録者本人のみ）                      |

- 登録・更新・削除では、`Authorization: Bearer yamada-api-token` のようにヘッダーでAPIトークンを指定してください
- 公開APIの動作は `tests/Feature/Api/BookApiTest.php` で確認しています（各エンドポイント、トークンなしの401、登録者以外の403、入力エラーの422、存在しない書籍の404）

## 外部API（Google Books API）

書籍登録画面の「ISBN書籍情報自動入力」で、[Google Books API](https://developers.google.com/books) を使用しています。

| 項目             | 内容                                                                                   |
| :--------------- | :------------------------------------------------------------------------------------- |
| 呼び出し元       | 書籍登録画面 → `GET /books/isbn/{isbn}`（ログイン必須）                                |
| 使用するAPI      | `GET https://www.googleapis.com/books/v1/volumes?q=isbn:{ISBN}`                        |
| 取得する情報     | タイトル、著者（複数の場合は「, 」区切り）、出版日、説明、表紙画像URL（httpsに変換）   |
| APIキー          | `.env` の `GOOGLE_BOOKS_API_KEY`（未設定でも動作するが、利用上限に達しやすい）         |
| 実装             | `app/Services/GoogleBooksService.php`、`app/Http/Controllers/BookIsbnController.php` |

- 出版日が年だけ・年月だけの場合は、出版日を空欄にします
- エラー時の応答は次のとおりです
  - ISBNが13桁の数字でない：422「ISBNは13桁の数字で入力してください。」
  - 該当する書籍がない：404「該当する書籍が見つかりませんでした。」
  - Google Books APIへの接続失敗・エラー応答：502「書籍情報を取得できませんでした。時間をおいて再度お試しください。」

## 環境構築手順

動作確認の際は、以下の手順でローカル環境の構築を行ってください。

1. リポジトリからダウンロード

```bash
git clone git@github.com:kuboyuina0601/bookshelf-app.git
cd bookshelf-app
```

2. 環境変数を設定

```bash
cp .env.example .env
```

3. 環境変数（.env）の調整
   .env ファイルを開き、データベース接続情報が以下になっているか確認・修正します。

```bash
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password
```

書籍登録画面のISBN検索（Google Books API）を使う場合は、Google Cloud で Books API のAPIキーを作成し、次のように設定します。APIキーがないと、Google Books API の利用上限により書籍情報を取得できないことがあります。

```bash
GOOGLE_BOOKS_API_KEY=取得したAPIキー
```

4. Laravel Sailを含むパッケージのインストール

```bash
docker run --rm \
-u "$(id -u):$(id -g)" \
-v "$(pwd):/var/www/html" \
-w /var/www/html \
-e COMPOSER_CACHE_DIR=/tmp/composer_cache \
laravelsail/php82-composer:latest \
composer install
```

5. Dockerコンテナの起動

```bash
./vendor/bin/sail up -d
```

6. アプリケーションキー生成とマイグレーション&シーディングの実行

```bash
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate:fresh --seed
```

7. フロントエンド用パッケージのインストールとビルド

```bash
./vendor/bin/sail npm install
./vendor/bin/sail npm run build
```

開発中に画面の変更をすぐ反映したい場合は、`npm run build` の代わりに `./vendor/bin/sail npm run dev` を実行してください。

8. テストプログラムの実行

```bash
./vendor/bin/sail artisan test
```

テスト用の `testing` データベースは、MySQL コンテナの初回起動時に自動で作成されます。
