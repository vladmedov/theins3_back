<?php

namespace App\Http\Controllers\Nova;

use App\Models\Post;
use App\Services\EditorDraftAccess;
use App\Services\PostPreviewTokenService;
use App\Support\EditorEnterUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PostPreviewController extends Controller
{
    public function redirect(
        Request $request,
        Post $post,
        PostPreviewTokenService $previewTokens,
        EditorDraftAccess $draftAccess
    ): RedirectResponse {
        $user = $request->user();
        if (!$user) {
            abort(403);
        }

        $post->loadMissing('category', 'columnist', 'owners');

        if (!$draftAccess->userCanOpenPost($user, $post, (string) $post->language_code)) {
            abort(403);
        }

        if (!$post->category) {
            abort(404);
        }

        $code = $previewTokens->createExchangeCode($post, (int) $user->id, (string) $request->ip());

        $redirect = $post->getPath();
        if ($post->status === Post::STATUS_DRAFT) {
            $redirect .= (str_contains($redirect, '?') ? '&' : '?').'preview=1';
        }

        return redirect()->away(
            EditorEnterUrl::make((string) $post->language_code, $code, $redirect)
        );
    }
}
