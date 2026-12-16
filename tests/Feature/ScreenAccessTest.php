<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScreenAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_view_public_screens(): void
    {
        $book = Book::factory()->create();

        foreach (['/', '/books', "/books/{$book->id}", '/ranking', '/login', '/register'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_guests_are_redirected_from_protected_screens(): void
    {
        $owner = User::factory()->create();
        $book = Book::factory()->for($owner)->create();
        $review = Review::factory()->for($book)->for($owner)->create();
        $genre = Genre::factory()->create();
        $urls = [
            '/books/create',
            "/books/{$book->id}/edit",
            "/reviews/{$review->id}/edit",
            '/favorites',
            '/reports', '/reading-plans', '/reading-plans/create', '/notifications',
            '/genres',
            '/genres/create',
            "/genres/{$genre->id}",
            "/genres/{$genre->id}/edit",
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_authenticated_users_can_view_all_available_screens(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->for($user)->create();
        $review = Review::factory()->for($book)->for($user)->create();
        $genre = Genre::factory()->create();

        $this->actingAs($user);

        foreach ([
            '/',
            '/books',
            "/books/{$book->id}",
            '/books/create',
            "/books/{$book->id}/edit",
            "/reviews/{$review->id}/edit",
            '/favorites',
            '/reports', '/reading-plans', '/notifications',
            '/genres',
            "/genres/{$genre->id}",
            '/genres/create',
            "/genres/{$genre->id}/edit",
            '/ranking',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_authenticated_users_are_redirected_from_guest_auth_screens(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/login')->assertRedirect('/');
        $this->get('/register')->assertRedirect('/');
    }

    public function test_another_user_cannot_edit_someone_elses_book_or_review(): void
    {
        $owner = User::factory()->create();
        $book = Book::factory()->for($owner)->create();
        $review = Review::factory()->for($book)->for($owner)->create();
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser);
        $this->get("/books/{$book->id}/edit")->assertForbidden();
        $this->get("/reviews/{$review->id}/edit")->assertForbidden();
    }

    public function test_missing_and_non_numeric_model_ids_return_not_found(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->for($user)->create();
        $review = Review::factory()->for($book)->for($user)->create();

        $this->get('/books/999')->assertNotFound();
        $this->get('/books/abc')->assertNotFound();

        $this->actingAs($user);

        foreach ([
            '/books/999',
            '/books/abc',
            '/books/999/edit',
            '/books/abc/edit',
            '/genres/999/edit',
            '/genres/abc/edit',
            '/genres/999',
            '/genres/abc',
            '/reviews/999/edit',
            '/reviews/abc/edit',
        ] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_pages_show_the_application_name_in_the_title(): void
    {
        $this->get('/')->assertOk()->assertSee('<title>BookShelf</title>', false);
        $this->get('/login')->assertOk()->assertSee('<title>BookShelf</title>', false);
    }
}
