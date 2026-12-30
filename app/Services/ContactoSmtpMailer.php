<?php

namespace App\Services;

use App\Exceptions\ContactoMailException;
use App\Support\ContactoInputSanitizer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ContactoSmtpMailer
{
    /**
     * @param  array{subject: string, html: string, to: string, from_email: string, from_name?: string, reply_to_email?: string, reply_to_name?: string}  $message
     */
    public function send(array $message): void
    {
        $username = config('services.contacto_smtp.username');
        $password = config('services.contacto_smtp.password');

        if (! is_string($username) || $username === '' || ! is_string($password) || $password === '') {
            throw new ContactoMailException('SMTP contacto no configurado (CONTACT_SMTP_USERNAME / CONTACT_SMTP_PASSWORD).');
        }

        $fromEmail = ContactoInputSanitizer::normalizeEmail((string) ($message['from_email'] ?: $username));
        if (! ContactoInputSanitizer::isValidHeaderEmail($fromEmail)) {
            throw new ContactoMailException('Remitente SMTP no válido.');
        }

        $toEmail = ContactoInputSanitizer::normalizeEmail((string) $message['to']);
        if (! ContactoInputSanitizer::isValidHeaderEmail($toEmail)) {
            throw new ContactoMailException('Destinatario SMTP no válido.');
        }

        $fromName = ContactoInputSanitizer::sanitizeReplyToName($message['from_name'] ?? config('app.name', 'Artecoin'), 80);
        $subject = ContactoInputSanitizer::sanitizeSubjectFragment((string) $message['subject'], 200);

        try {
            Mail::mailer('contacto_smtp')->send([], [], function ($mail) use ($message, $fromEmail, $fromName, $toEmail, $subject): void {
                $mail->to($toEmail)
                    ->from($fromEmail, $fromName)
                    ->subject($subject)
                    ->html($message['html']);

                $replyEmail = is_string($message['reply_to_email'] ?? null)
                    ? ContactoInputSanitizer::normalizeEmail($message['reply_to_email'])
                    : '';
                if ($replyEmail !== '' && ContactoInputSanitizer::isValidHeaderEmail($replyEmail)) {
                    $replyName = ContactoInputSanitizer::sanitizeReplyToName($message['reply_to_name'] ?? null);
                    $mail->replyTo(
                        $replyEmail,
                        $replyName !== '' ? $replyName : $replyEmail,
                    );
                }
            });
        } catch (TransportExceptionInterface $e) {
            Log::warning('Contacto SMTP send failed', [
                'from' => $fromEmail,
            ]);
            throw new ContactoMailException('Envío SMTP contacto falló: '.$e->getMessage());
        }
    }
}