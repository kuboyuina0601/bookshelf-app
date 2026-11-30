<?php

namespace App\Http\Controllers;

use App\Models\Review;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewLikeController extends Controller
{
    public function toggle(Request $request, Review $review): RedirectResponse
    {
        try {
            $request->user()->likedReviews()->toggle($review->id);
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains($exception->getMessage(), 'review_likes_user_id_review_id_unique')) {
                throw $exception;
            }
        }

        return back();
    }
}
