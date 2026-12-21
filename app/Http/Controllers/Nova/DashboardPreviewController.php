<?php

namespace App\Http\Controllers\Nova;

use App\Services\PostPreviewTokenService;
use App\Support\EditorEnterUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class DashboardPreviewController extends Controller
{
    public function redirect(Request $request, PostPreviewTokenService $previewTokens): RedirectResponse
    {
        $user = $request->user();
        if (!$user) {
            abort(403);
        }

        $locale = app()->getLocale();
        if (!in_array($locale, ['ru', 'en'], true)) {
            $locale = 'ru';
        }

        $path = $previewTokens->mainPagePath($locale);
        $code = $previewTokens->createEditorExchangeCode(
            (int) $user->id,
            $locale,
            $path,
            (string) $request->ip()
        );

        return redirect()->away(EditorEnterUrl::make($locale, $code, $path));
    }
}
