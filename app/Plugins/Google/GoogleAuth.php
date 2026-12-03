<?php

namespace App\Plugins\Google;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * OAuth for a Google "Desktop app" client, using Muster itself as the
 * loopback redirect. Tokens are stored encrypted with APP_KEY, readable only by you.
 */
class GoogleAuth
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function clientConfigured(): bool
    {
        return $this->client() !== null;
    }

    public function connected(): bool
    {
        return $this->token() !== null;
    }

    /** @return array{client_id: string, client_secret: string}|null */
    public function client(): ?array
    {
        $file = config('muster.google.client_file');
        if (! $file || ! is_readable($file)) {
            return null;
        }
        $json = json_decode((string) file_get_contents($file), true);
        $c = $json['installed'] ?? $json['web'] ?? null;

        return isset($c['client_id'], $c['client_secret']) ? ['client_id' => $c['client_id'], 'client_secret' => $c['client_secret']] : null;
    }

    public function authorizationUrl(string $redirectUri): string
    {
        $client = $this->client() ?? throw new RuntimeException('No Google client file at '.config('muster.google.client_file'));
        $state = Str::random(40);
        $verifier = Str::random(64);
        // State lives in the cache, not the session, so localhost vs 127.0.0.1 doesn't matter.
        Cache::put("google-oauth:{$state}", ['verifier' => $verifier, 'redirect' => $redirectUri], now()->addMinutes(15));

        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => $client['client_id'],
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', config('muster.google.scopes')),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
    }

    public function handleCallback(string $state, string $code): void
    {
        $pending = Cache::pull("google-oauth:{$state}") ?? throw new RuntimeException('Sign-in link expired. Start again.');
        $client = $this->client();

        $res = Http::asForm()->post(self::TOKEN_URL, [
            'client_id' => $client['client_id'],
            'client_secret' => $client['client_secret'],
            'code' => $code,
            'code_verifier' => $pending['verifier'],
            'grant_type' => 'authorization_code',
            'redirect_uri' => $pending['redirect'],
        ]);
        if ($res->failed()) {
            throw new RuntimeException('Google refused the code: '.($res->json('error_description') ?? $res->body()));
        }

        $token = $res->json();
        $token['expires_at'] = time() + (int) ($token['expires_in'] ?? 3600) - 60;
        $token['email'] = $this->emailFromIdToken($token['id_token'] ?? null);
        unset($token['id_token']);
        $this->store($token);
    }

    /** A valid access token, refreshed when needed. */
    public function accessToken(): string
    {
        $token = $this->token() ?? throw new RuntimeException('Google is not connected.');
        if (($token['expires_at'] ?? 0) > time()) {
            return $token['access_token'];
        }
        if (empty($token['refresh_token'])) {
            throw new RuntimeException('Google token expired and has no refresh token. Reconnect Google.');
        }

        $client = $this->client();
        $res = Http::asForm()->post(self::TOKEN_URL, [
            'client_id' => $client['client_id'],
            'client_secret' => $client['client_secret'],
            'refresh_token' => $token['refresh_token'],
            'grant_type' => 'refresh_token',
        ]);
        if ($res->failed()) {
            throw new RuntimeException('Google refresh failed ('.($res->json('error') ?? $res->status()).'). Reconnect Google from Settings.');
        }

        $token = array_merge($token, $res->json());
        $token['expires_at'] = time() + (int) ($token['expires_in'] ?? 3600) - 60;
        unset($token['id_token']);
        $this->store($token);

        return $token['access_token'];
    }

    public function account(): ?string
    {
        return $this->token()['email'] ?? null;
    }

    public function scopes(): array
    {
        return explode(' ', (string) ($this->token()['scope'] ?? ''));
    }

    public function disconnect(): void
    {
        $token = $this->token();
        if ($token) {
            Http::asForm()->post('https://oauth2.googleapis.com/revoke', ['token' => $token['refresh_token'] ?? $token['access_token']]);
        }
        @unlink(config('muster.google.token_file'));
        Cache::flush();
    }

    private function token(): ?array
    {
        $file = config('muster.google.token_file');
        if (! is_file($file)) {
            return null;
        }

        try {
            return json_decode(Crypt::decryptString(file_get_contents($file)), true);
        } catch (\Throwable) {
            return null;
        }
    }

    private function store(array $token): void
    {
        $file = config('muster.google.token_file');
        @mkdir(dirname($file), 0700, true);
        file_put_contents($file, Crypt::encryptString(json_encode($token)));
        chmod($file, 0600);
    }

    private function emailFromIdToken(?string $jwt): ?string
    {
        if (! $jwt || substr_count($jwt, '.') !== 2) {
            return null;
        }
        $payload = json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/')), true);

        return $payload['email'] ?? null;
    }
}
