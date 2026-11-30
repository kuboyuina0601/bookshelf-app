<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenreTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_for_genre_routes(): void
    {
        $genre = Genre::factory()->create();

        $this->get(route('genres.index'))->assertRedirect('/login');
        $this->get(route('genres.create'))->assertRedirect('/login');
        $this->post(route('genres.store'), ['name' => '新ジャンル'])->assertRedirect('/login');
        $this->get(route('genres.show', $genre))->assertRedirect('/login');
        $this->get(route('genres.edit', $genre))->assertRedirect('/login');
        $this->put(route('genres.update', $genre), ['name' => '変更'])->assertRedirect('/login');
        $this->delete(route('genres.destroy', $genre))->assertRedirect('/login');
        $this->assertDatabaseCount('genres', 1);
    }

    public function test_index_shows_genres_with_book_counts_in_id_order(): void
    {
        $first = Genre::create(['name' => '小説']);
        $second = Genre::create(['name' => '歴史']);
        Book::factory()->count(2)->create()->each(function (Book $book) use ($first): void {
            $book->genres()->attach($first);
        });

        $this->actingAs(User::factory()->create())->get(route('genres.index'))
            ->assertOk()
            ->assertSeeInOrder(['小説', '2冊', '歴史', '0冊']);
    }

    public function test_user_can_create_a_genre(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('genres.create'))->assertOk();
        $this->actingAs($user)->post(route('genres.store'), ['name' => '哲学'])
            ->assertRedirect(route('genres.index'))
            ->assertSessionHas('success', 'ジャンルを登録しました。');

        $this->assertDatabaseHas('genres', ['name' => '哲学']);
    }

    public function test_genre_validation_uses_japanese_messages(): void
    {
        $user = User::factory()->create();
        Genre::create(['name' => '小説']);

        $cases = [
            [['name' => ''], 'ジャンル名は必須です。'],
            [['name' => ['x']], 'ジャンル名は文字列で入力してください。'],
            [['name' => str_repeat('あ', 51)], 'ジャンル名は50文字以内で入力してください。'],
            [['name' => '小説'], 'このジャンル名はすでに登録されています。'],
        ];

        foreach ($cases as [$input, $message]) {
            $this->actingAs($user)->post(route('genres.store'), $input)
                ->assertSessionHasErrors(['name' => $message]);
        }

        $this->actingAs($user)->post(route('genres.store'), ['name' => str_repeat('あ', 50)])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('genres', 2);
    }

    public function test_names_that_differ_only_by_notation_are_different_genres(): void
    {
        $user = User::factory()->create();

        foreach (['ハンド', 'バンド', 'はんど', 'Novel', 'novel', 'Ｎｏｖｅｌ'] as $name) {
            $this->actingAs($user)->post(route('genres.store'), ['name' => $name])
                ->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('genres', 6);
    }

    public function test_user_can_update_a_genre_and_is_sent_to_its_detail_page(): void
    {
        $user = User::factory()->create();
        $genre = Genre::create(['name' => '科学']);
        Genre::create(['name' => '芸術']);

        $this->actingAs($user)->get(route('genres.edit', $genre))->assertOk()->assertSee('科学');

        $this->actingAs($user)->put(route('genres.update', $genre), ['name' => '芸術'])
            ->assertSessionHasErrors(['name' => 'このジャンル名はすでに登録されています。']);

        $this->actingAs($user)->put(route('genres.update', $genre), ['name' => '科学'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('genres.show', $genre));

        $this->actingAs($user)->put(route('genres.update', $genre), ['name' => '自然科学'])
            ->assertRedirect(route('genres.show', $genre))
            ->assertSessionMissing('success');

        $this->assertSame('自然科学', $genre->fresh()->name);
    }

    public function test_show_lists_only_books_of_the_genre_ten_per_page(): void
    {
        $user = User::factory()->create();
        $genre = Genre::create(['name' => '技術書']);
        $other = Genre::create(['name' => '料理']);
        $books = collect(range(1, 11))->map(function (int $number) use ($genre): Book {
            $book = Book::factory()->create(['title' => sprintf('技術書籍%02d', $number)]);
            $book->genres()->attach($genre);

            return $book;
        });
        $otherBook = Book::factory()->create(['title' => '料理の本']);
        $otherBook->genres()->attach($other);

        $this->actingAs($user)->get(route('genres.show', $genre))
            ->assertOk()
            ->assertSeeInOrder([$books[0]->title, $books[1]->title])
            ->assertDontSee($books[10]->title)
            ->assertDontSee('料理の本');
        $this->actingAs($user)->get(route('genres.show', ['genre' => $genre, 'page' => 2]))
            ->assertOk()->assertSee($books[10]->title);
        $this->actingAs($user)->get(route('genres.show', ['genre' => $genre, 'page' => 3]))
            ->assertNotFound();
    }

    public function test_show_for_empty_genre_and_invalid_ids(): void
    {
        $user = User::factory()->create();
        $genre = Genre::create(['name' => '旅行']);

        $this->actingAs($user)->get(route('genres.show', $genre))
            ->assertOk()->assertSee('このジャンルの書籍はまだ登録されていません。');
        $this->actingAs($user)->get('/genres/abc')->assertNotFound();
        $this->actingAs($user)->get('/genres/999')->assertNotFound();
    }

    public function test_genre_with_books_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $genre = Genre::create(['name' => '小説']);
        Book::factory()->create()->genres()->attach($genre);

        $this->actingAs($user)->delete(route('genres.destroy', $genre))
            ->assertRedirect(route('genres.index'))
            ->assertSessionHas('error', 'このジャンルには書籍が登録されているため、削除できません。');

        $this->assertDatabaseHas('genres', ['id' => $genre->id]);
    }

    public function test_genre_without_books_can_be_deleted(): void
    {
        $user = User::factory()->create();
        $genre = Genre::create(['name' => '料理']);

        $this->actingAs($user)->delete(route('genres.destroy', $genre))
            ->assertRedirect(route('genres.index'))
            ->assertSessionHas('success', 'ジャンルを削除しました。');

        $this->assertDatabaseMissing('genres', ['id' => $genre->id]);
    }
}
