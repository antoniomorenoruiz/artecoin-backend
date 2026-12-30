<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ContactoCaptchaService
{
    /**
     * Captcha opcional: solo obligatorio en producción cuando hay secret configurado
     * y no está desactivado para entornos locales.
     */
    public function isSkipped(): bool
    {
        if (! $this->isConfigured()) {
            return true;
        }

        if (app()->environment(['local', 'testing'])) {
            return (bool) config('contacto.captcha_disabled');
        }

        return false;
    }

    public function isRequired(): bool
    {
        return $this->isConfigured() && ! $this->isSkipped();
    }

    public function isConfigured(): bool
    {
        return $this->turnstileSecret() !== null || $this->recaptchaSecret() !== null;
    }

    /**
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    public function verify(?string $token, ?string $remoteIp): void
    {
        if ($this->isSkipped()) {
            return;
        }

        $token = is_string($token) ? trim($token) : '';
        if ($token === '') {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Completa la verificación anti-spam antes de enviar.',
            ], 422));
        }

        $ok = $this->turnstileSecret() !== null
            ? $this->verifyTurnstile($token, $remoteIp)
            : $this->verifyRecaptchaV3($token, $remoteIp);

        if (! $ok) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                'success' => false,
                'message' => 'No hemos podido verificar el envío. Recarga la página e inténtalo de nuevo.',
            ], 422));
        }
    }

    public function publicSiteKey(): ?string
    {
        $turnstile = config('contacto.turnstile_site_key');
        if (is_string($turnstile) && $turnstile !== '') {
            return $turnstile;
        }

        $recaptcha = config('contacto.recaptcha_site_key');
        if (is_string($recaptcha) && $recaptcha !== '') {
            return $recaptcha;
        }

        return null;
    }

    public function provider(): ?string
    {
        if ($this->turnstileSecret() !== null) {
            return 'turnstile';
        }
        if ($this->recaptchaSecret() !== null) {
            return 'recaptcha';
        }

        return null;
    }

    private function turnstileSecret(): ?string
    {
        $secret = config('contacto.turnstile_secret_key');

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    private function recaptchaSecret(): ?string
    {
        $secret = config('contacto.recaptcha_secret_key');

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    private function verifyTurnstile(string $token, ?string $remoteIp): bool
    {
        $secret = $this->turnstileSecret();
        if ($secret === null) {
            return false;
        }

        $payload = [
            'secret' => $secret,
            'response' => $token,
        ];
        if (is_string($remoteIp) && $remoteIp !== '') {
            $payload['remoteip'] = $remoteIp;
        }

        try {
            $response = Http::asForm()->timeout(10)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', $payload);
        } catch (ConnectionException) {
            return false;
        }

        return $response->successful() && $response->json('success') === true;
    }

    private function verifyRecaptchaV3(string $token, ?string $remoteIp): bool
    {
        $secret = $this->recaptchaSecret();
        if ($secret === null) {
            return false;
        }

        $payload = [
            'secret' => $secret,
            'response' => $token,
        ];
        if (is_string($remoteIp) && $remoteIp !== '') {
            $payload['remoteip'] = $remoteIp;
        }

        try {
            $response = Http::asForm()->timeout(10)->post('https://www.google.com/recaptcha/api/siteverify', $payload);
        } catch (ConnectionException) {
            return false;
        }

        if (! $response->successful() || $response->json('success') !== true) {
            return false;
        }

        $score = $response->json('score');
        $minScore = (float) config('contacto.recaptcha_min_score', 0.5);

        return ! is_numeric($score) || (float) $score >= $minScore;
    }
}