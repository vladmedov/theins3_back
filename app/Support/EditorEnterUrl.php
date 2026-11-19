<?php

namespace App\Support;

class EditorEnterUrl
{
    /**
     * Frontend entry: /editor/enter?dashboard_code=…&redirect=…
     */
    public static function make(string $languageCode, string $dashboardCode, string $redirect): string
    {
        $baseUrl = $languageCode === 'ru'
            ? config('app.ru_edition_host')
            : config('app.en_edition_host');

        $enterPath = $languageCode === 'ru' ? '/editor/enter' : '/en/editor/enter';

        return rtrim((string) $baseUrl, '/').$enterPath
            .'?'.http_build_query([
                'dashboard_code' => $dashboardCode,
                'redirect' => $redirect,
            ]);
    }
}
