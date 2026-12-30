<?php

namespace App\Services;

use App\Exceptions\ContactoMailException;
use App\Support\ContactoInputSanitizer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ContactoResendMailer
{
    /**
     * @param  array{subject: string, html: string, to: string, from_email: string, from_name?: string, reply_to_email?: string, reply_to_name?: string}  $message
     */
    public function send(array $message): void
    {
        $apiKey = config('services.resend.key');
        if (! is_string($apiKey) || $apiKey === '') {
            throw new ContactoMailException('configura RESEND_API_KEY en .env');
        }

        $fromEmail = ContactoInputSanitizer::normalizeEmail((string) $message['from_email']);
        $toEmail = ContactoInputSanitizer::normalizeEmail((string) $message['to']);
        if (! ContactoInputSanitizer::isValidHeaderEmail($fromEmail) || ! ContactoInputSanitizer::isValidHeaderEmail($toEmail)) {
            throw new ContactoMailException('Remitente o destinatario Resend no válido.');
        }

        $fromName = ContactoInputSanitizer::sanitizeReplyToName($message['from_name'] ?? config('app.name', 'Artecoin'), 80);
        $from = $fromName !== '' ? $fromName.' <'.$fromEmail.'>' : $fromEmail;
        $subject = ContactoInputSanitizer::sanitizeSubjectFragment((string) $message['subject'], 200);

        $body = [
            'from' => $from,
            'to' => [$toEmail],
            'subject' => $subject,
            'html' => $message['html'],
        ];

        $replyEmail = is_string($message['reply_to_email'] ?? null)
            ? ContactoInputSanitizer::normalizeEmail($message['reply_to_email'])
            : '';
        if ($replyEmail !== '' && ContactoInputSanitizer::isValidHeaderEmail($replyEmail)) {
            $body['reply_to'] = $replyEmail;
        }

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->asJson()
                ->timeout(20)
                ->post('https://api.resend.com/emails', $body);
        } catch (ConnectionException) {
            Log::warning('Resend API connection failed');
            throw new ContactoMailException('No se pudo conectar con Resend.');
        }

        if ($response->successful()) {
            return;
        }

        Log::warning('Resend API send failed', [
            'status' => $response->status(),
        ]);

        throw new ContactoMailException('Resend respondió con HTTP '.$response->status());
    }
}