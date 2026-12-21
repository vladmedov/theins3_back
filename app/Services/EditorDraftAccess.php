<?php

namespace App\Services;

use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class EditorDraftAccess
{
    /**
     * Whether the user may open this post via editor-session entry (Nova link).
     */
    public function userCanOpenPost(User $user, Post $post, string $languageCode): bool
    {
        if ($post->language_code !== $languageCode) {
            return false;
        }

        return $user->isAdmin()
            || $user->isEditor()
            || $post->isOwner($user->id);
    }

    /**
     * Whether the user may preview this draft in the given language edition.
     */
    public function userCanPreviewDraft(User $user, Post $post, string $languageCode): bool
    {
        if ($post->status !== Post::STATUS_DRAFT) {
            return false;
        }

        return $this->userCanOpenPost($user, $post, $languageCode);
    }

    /**
     * Apply Nova indexQuery-style ownership filter for drafts listing.
     */
    public function constrainDraftsQuery(Builder $query, User $user): Builder
    {
        if (! $user->isAdmin() && ! $user->isEditor()) {
            $query->whereHas('owners', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            });
        }

        return $query;
    }
}
