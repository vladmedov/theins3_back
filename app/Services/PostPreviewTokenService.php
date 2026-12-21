<?php

namespace App\Services;

use App\Models\Post;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class PostPreviewTokenService
{
    public const EXCHANGE_PREFIX = 'post_preview_exchange:';
    public const ACCESS_PREFIX = 'post_preview_access:';

    public const TYPE_EXCHANGE = 'exchange';
    public const TYPE_ACCESS = 'access';

    public const SCOPE_EDITOR_SESSION = 'editor_session';

    public const EXCHANGE_TTL_SECONDS = 5;
    public const ACCESS_TTL_MINUTES = 240;

    /**
     * One-time exchange JWT for an editor session (all drafts in scope).
     * $ip is stored for audit only (Nova click IP), not validated later.
     */
    public function createEditorExchangeCode(
        int $userId,
        string $languageCode,
        string $defaultPath,
        string $ip
    ): string {
        $ttl = self::EXCHANGE_TTL_SECONDS;
        $token = $this->mintJwt([
            'typ' => self::TYPE_EXCHANGE,
            'scope' => self::SCOPE_EDITOR_SESSION,
            'user_id' => $userId,
            'language_code' => $languageCode,
            'ip' => $ip,
            'jti' => Str::random(32),
            'iat' => time(),
            'exp' => time() + $ttl,
        ]);

        Cache::put($this->cacheKey(self::EXCHANGE_PREFIX, $token), [
            'scope' => self::SCOPE_EDITOR_SESSION,
            'user_id' => $userId,
            'language_code' => $languageCode,
            'default_path' => $defaultPath,
            'ip' => $ip,
        ], now()->addSeconds($ttl));

        return $token;
    }

    /**
     * One-time exchange JWT for a post preview entry point.
     * Session-scoped (all drafts); default_path points at the post.
     */
    public function createExchangeCode(Post $post, int $userId, string $ip): string
    {
        $post->loadMissing('category', 'columnist');

        $path = $post->getPath();
        if ($post->status === Post::STATUS_DRAFT) {
            $path .= (str_contains($path, '?') ? '&' : '?').'preview=1';
        }

        return $this->createEditorExchangeCode(
            $userId,
            (string) $post->language_code,
            $path,
            $ip
        );
    }

    /**
     * Burn exchange JWT and issue access JWT. Returns null on failure.
     *
     * @return array{token: string, user_id: int, language_code: string, path: string, expires_in: int}|null
     */
    public function exchangeCode(string $code): ?array
    {
        $claims = $this->parseAndVerifyJwt($code);
        if (!$claims || ($claims['typ'] ?? null) !== self::TYPE_EXCHANGE) {
            return null;
        }

        $key = $this->cacheKey(self::EXCHANGE_PREFIX, $code);
        $payload = Cache::get($key);
        if (!is_array($payload) || empty($payload['user_id']) || empty($payload['language_code'])) {
            return null;
        }
        if (($payload['scope'] ?? null) !== self::SCOPE_EDITOR_SESSION) {
            return null;
        }

        Cache::forget($key);

        $userId = (int) $payload['user_id'];
        $languageCode = (string) $payload['language_code'];
        $defaultPath = (string) ($payload['default_path'] ?? $this->mainPagePath($languageCode));
        $ip = (string) ($payload['ip'] ?? '');
        $expiresIn = self::ACCESS_TTL_MINUTES * 60;

        $token = $this->mintJwt([
            'typ' => self::TYPE_ACCESS,
            'scope' => self::SCOPE_EDITOR_SESSION,
            'user_id' => $userId,
            'language_code' => $languageCode,
            'ip' => $ip,
            'jti' => Str::random(32),
            'iat' => time(),
            'exp' => time() + $expiresIn,
        ]);

        Cache::put($this->cacheKey(self::ACCESS_PREFIX, $token), [
            'scope' => self::SCOPE_EDITOR_SESSION,
            'user_id' => $userId,
            'language_code' => $languageCode,
            'ip' => $ip,
        ], now()->addMinutes(self::ACCESS_TTL_MINUTES));

        return [
            'token' => $token,
            'user_id' => $userId,
            'language_code' => $languageCode,
            'path' => $defaultPath,
            'expires_in' => $expiresIn,
        ];
    }

    /**
     * Validate access JWT via Redis (+ signature/exp).
     *
     * @return array{user_id: int, language_code: string}|null
     */
    public function validateAccessToken(string $token): ?array
    {
        $claims = $this->parseAndVerifyJwt($token);
        if (!$claims || ($claims['typ'] ?? null) !== self::TYPE_ACCESS) {
            return null;
        }

        $payload = Cache::get($this->cacheKey(self::ACCESS_PREFIX, $token));
        if (!is_array($payload) || empty($payload['user_id']) || empty($payload['language_code'])) {
            return null;
        }
        if (($payload['scope'] ?? null) !== self::SCOPE_EDITOR_SESSION) {
            return null;
        }

        return [
            'user_id' => (int) $payload['user_id'],
            'language_code' => (string) $payload['language_code'],
        ];
    }

    public function mainPagePath(string $languageCode): string
    {
        return $languageCode === 'ru' ? '/' : '/'.$languageCode;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function mintJwt(array $claims): string
    {
        $header = $this->base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payload = $this->base64UrlEncode(json_encode($claims, JSON_THROW_ON_ERROR));
        $signature = $this->base64UrlEncode(
            hash_hmac('sha256', $header.'.'.$payload, $this->secret(), true)
        );

        return $header.'.'.$payload.'.'.$signature;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseAndVerifyJwt(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;
        $expected = $this->base64UrlEncode(
            hash_hmac('sha256', $headerB64.'.'.$payloadB64, $this->secret(), true)
        );
        if (!hash_equals($expected, $signatureB64)) {
            return null;
        }

        $headerJson = $this->base64UrlDecode($headerB64);
        $payloadJson = $this->base64UrlDecode($payloadB64);
        if ($headerJson === null || $payloadJson === null) {
            return null;
        }

        try {
            $header = json_decode($headerJson, true, 512, JSON_THROW_ON_ERROR);
            $claims = json_decode($payloadJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (!is_array($header) || ($header['alg'] ?? null) !== 'HS256') {
            return null;
        }
        if (!is_array($claims)) {
            return null;
        }

        $exp = (int) ($claims['exp'] ?? 0);
        if ($exp < time()) {
            return null;
        }

        return $claims;
    }

    private function cacheKey(string $prefix, string $token): string
    {
        return $prefix.hash('sha256', $token);
    }

    private function secret(): string
    {
        return (string) config('app.key');
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): ?string
    {
        $remainder = strlen($value) % 4;
        if ($remainder) {
            $value .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
