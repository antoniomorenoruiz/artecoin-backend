<?php

namespace App\Services;

use App\Exceptions\ContactoMailException;
use App\Support\ContactoInputSanitizer;
use Illuminate\Support\Facades\View;

class ContactoMailService
{
    public function __construct(
        private readonly MicrosoftGraphMailer $graph,
        private readonly ContactoSmtpMailer $smtp,
        private readonly ContactoResendMailer $resend,
        private readonly ContactoInboxStore $inbox,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Validated contacto payload
     */
    public function sendContactNotification(array $data, ?string $clientIp = null): void
    {
        $transport = config('contacto.mail_transport', 'graph');

        if ($transport === 'inbox' || $transport === 'file') {
            $this->inbox->store($data, $clientIp);

            return;
        }

        $fromMailbox = config('services.contacto_mail.from_mailbox');
        $to = config('services.contacto_mail.to');

        if (! is_string($fromMailbox) || $fromMailbox === '' || ! is_string($to) || $to === '') {
            throw new ContactoMailException('CONTACT_MAIL_FROM o CONTACT_MAIL_TO no configurados.');
        }

        $fromMailbox = ContactoInputSanitizer::normalizeEmail($fromMailbox);
        $to = ContactoInputSanitizer::normalizeEmail($to);

        if (! ContactoInputSanitizer::isValidHeaderEmail($fromMailbox) || ! ContactoInputSanitizer::isValidHeaderEmail($to)) {
            throw new ContactoMailException('CONTACT_MAIL_FROM o CONTACT_MAIL_TO no son correos válidos.');
        }

        $payload = $this->buildMailPayload($data, $to, $fromMailbox);

        if ($transport === 'resend') {
            $this->resend->send($payload);

            return;
        }

        if ($transport === 'smtp') {
            $this->smtp->send($payload);

            return;
        }

        if ($transport !== 'graph') {
            throw new ContactoMailException('CONTACT_MAIL_TRANSPORT no válido (usa graph, smtp, resend o inbox).');
        }

        $this->graph->sendFromMailbox($fromMailbox, [
            'subject' => $payload['subject'],
            'html' => $payload['html'],
            'to' => $payload['to'],
            'reply_to_email' => $payload['reply_to_email'] ?? null,
            'reply_to_name' => $payload['reply_to_name'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{subject: string, html: string, to: string, from_email: string, from_name: string, reply_to_email: string, reply_to_name: string}
     */
    private function buildMailPayload(array $data, string $to, string $fromMailbox): array
    {
        $servicioKey = (string) $data['servicio'];
        $servicioLabel = config('contacto.servicio_labels.'.$servicioKey, $servicioKey);

        $phone = trim((string) ($data['phone'] ?? ''));

        $rows = [
            'Entidad' => (string) $data['entidad'],
            'Municipio' => (string) $data['municipio'],
            'Provincia' => (string) $data['provincia'],
            'Nombre' => (string) $data['nombre'],
            'Email' => (string) $data['email'],
            'Teléfono' => $phone !== '' ? $phone : '—',
            'Servicio' => $servicioLabel,
            'Mensaje' => (string) $data['mensaje'],
        ];

        $html = View::make('emails.contacto-notification', ['rows' => $rows])->render();

        $municipio = ContactoInputSanitizer::sanitizeSubjectFragment((string) $data['municipio'], 80);
        $nombre = ContactoInputSanitizer::sanitizeSubjectFragment((string) $data['nombre'], 80);
        $subject = 'Contacto web: '.$municipio.' — '.$nombre;

        $replyEmail = ContactoInputSanitizer::normalizeEmail((string) $data['email']);
        if (! ContactoInputSanitizer::isValidHeaderEmail($replyEmail)) {
            throw new ContactoMailException('Correo del remitente no válido.');
        }

        $replyName = ContactoInputSanitizer::sanitizeReplyToName((string) $data['nombre']);

        return [
            'subject' => $subject,
            'html' => $html,
            'to' => $to,
            'from_email' => $fromMailbox,
            'from_name' => ContactoInputSanitizer::sanitizeReplyToName((string) config('app.name', 'Artecoin'), 80),
            'reply_to_email' => $replyEmail,
            'reply_to_name' => $replyName,
        ];
    }
}