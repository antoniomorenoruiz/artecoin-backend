<?php

namespace App\Services;

use App\Exceptions\ContactoMailException;
use App\Support\ContactoInputSanitizer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MicrosoftGraphMailer
{
    private const TOKEN_CACHE_KEY = 'microsoft_graph_app_access_token';

    /**
     * @param  array{subject: string, html: string, to: string, reply_to_email?: string, reply_to_name?: string}  $message
     */
    public function sendFromMailbox(string $mailboxUpn, array $message): void
    {
        $tenantId = config('services.azure.tenant_id');
        $clientId = config('services.azure.client_id');
        $clientSecret = config('services.azure.client_secret');

        if (! $tenantId || ! $clientId || ! $clientSecret) {
            throw new ContactoMailException('Microsoft Graph no está configurado (faltan AZURE_* en .env).');
        }

        $token = $this->accessToken($tenantId, $clientId, $clientSecret);
        $toAddress = ContactoInputSanitizer::normalizeEmail((string) $message['to']);
        if (! ContactoInputSanitizer::isValidHeaderEmail($toAddress)) {
            throw new ContactoMailException('Destinatario de correo no válido.');
        }

        $subject = ContactoInputSanitizer::sanitizeSubjectFragment((string) $message['subject'], 200);

        $payload = [
            'message' => [
                'subject' => $subject,
                'body' => [
                    'contentType' => 'HTML',
                    'content' => $message['html'],
                ],
                'toRecipients' => [
                    [
                        'emailAddress' => [
                            'address' => $toAddress,
                        ],
                    ],
                ],
            ],
            'saveToSentItems' => true,
        ];

        $replyEmail = is_string($message['reply_to_email'] ?? null)
            ? ContactoInputSanitizer::normalizeEmail($message['reply_to_email'])
            : '';
        if ($replyEmail !== '' && ContactoInputSanitizer::isValidHeaderEmail($replyEmail)) {
            $replyName = ContactoInputSanitizer::sanitizeReplyToName($message['reply_to_name'] ?? null);
            $payload['message']['replyTo'] = [
                [
                    'emailAddress' => [
                        'address' => $replyEmail,
                        'name' => $replyName !== '' ? $replyName : $replyEmail,
                    ],
                ],
            ];
        }

        $url = 'https://graph.microsoft.com/v1.0/users/'.rawurlencode($mailboxUpn).'/sendMail';

        try {
            $response = $this->httpClient()
                ->withToken($token)
                ->acceptJson()
                ->asJson()
                ->timeout(20)
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            Log::warning('Microsoft Graph sendMail connection failed', [
                'mailbox' => $mailboxUpn,
            ]);
            throw new ContactoMailException('No se pudo conectar con Microsoft Graph (red o certificados SSL).');
        }

        if ($response->successful() || $response->status() === 202) {
            return;
        }

        $graphError = $response->json('error.code');
        $graphMessage = $response->json('error.message');
        Log::warning('Microsoft Graph sendMail failed', [
            'status' => $response->status(),
            'mailbox' => $mailboxUpn,
            'error_code' => is_string($graphError) ? $graphError : null,
            'error_message' => is_string($graphMessage) ? $graphMessage : null,
        ]);

        $hint = $response->status() === 403 ? ' (comprueba buzón remitente y Application access policy)' : '';
        throw new ContactoMailException('Graph sendMail responded with HTTP '.$response->status().$hint);
    }

    private function accessToken(string $tenantId, string $clientId, string $clientSecret): string
    {
        /** @var string|null $cached */
        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $tokenUrl = 'https://login.microsoftonline.com/'.rawurlencode($tenantId).'/oauth2/v2.0/token';

        try {
            $response = $this->httpClient()
                ->asForm()
                ->timeout(15)
                ->post($tokenUrl, [
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'grant_type' => 'client_credentials',
                    'scope' => config('services.azure.graph_scope'),
                ]);
        } catch (ConnectionException $e) {
            Log::warning('Microsoft Graph token connection failed');
            throw new ContactoMailException('No se pudo conectar con Microsoft Graph (red o certificados SSL).');
        }

        if (! $response->successful()) {
            Log::warning('Microsoft Graph token request failed', [
                'status' => $response->status(),
            ]);
            throw new ContactoMailException('No se pudo obtener token de Microsoft Graph.');
        }

        $body = $response->json();
        $accessToken = is_array($body) ? ($body['access_token'] ?? null) : null;
        $expiresIn = is_array($body) ? (int) ($body['expires_in'] ?? 3600) : 3600;

        if (! is_string($accessToken) || $accessToken === '') {
            throw new ContactoMailException('Respuesta de token Graph inválida.');
        }

        $ttl = max(60, $expiresIn - 120);
        Cache::put(self::TOKEN_CACHE_KEY, $accessToken, $ttl);

        return $accessToken;
    }

    private function httpClient(): PendingRequest
    {
        return Http::withOptions([
            'verify' => $this->tlsVerifyPath(),
        ]);
    }

    /**
     * @return string|bool
     */
    private function tlsVerifyPath(): string|bool
    {
        $configured = config('services.azure.ca_bundle');
        if (is_string($configured) && $configured !== '' && is_file($configured)) {
            return $configured;
        }

        $bundled = storage_path('app/private/cacert.pem');
        if (is_file($bundled)) {
            return $bundled;
        }

        return true;
    }
}