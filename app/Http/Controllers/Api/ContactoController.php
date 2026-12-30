<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ContactoMailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ContactoSubmitRequest;
use App\Services\ContactoCaptchaService;
use App\Services\ContactoMailService;
use Illuminate\Http\JsonResponse;

class ContactoController extends Controller
{
    public function __construct(
        private readonly ContactoMailService $mail,
        private readonly ContactoCaptchaService $captcha,
    ) {}

    public function config(): JsonResponse
    {
        $siteKey = $this->captcha->publicSiteKey();
        $provider = $this->captcha->provider();

        return response()->json([
            'captcha' => [
                'required' => ! $this->captcha->isSkipped() && $this->captcha->isConfigured(),
                'provider' => $provider,
                'siteKey' => $siteKey,
            ],
        ]);
    }

    public function store(ContactoSubmitRequest $request): JsonResponse
    {
        $this->captcha->verify(
            $request->input('captchaToken'),
            $request->ip(),
        );

        try {
            $validated = $request->validated();
            unset($validated['captchaToken']);
            $this->mail->sendContactNotification($validated, $request->ip());
        } catch (ContactoMailException $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => $this->contactoFailureMessage($e),
            ], 503);
        }

        return response()->json([
            'success' => true,
            'message' => 'Gracias. Hemos recibido tu mensaje y te responderemos en un plazo máximo de 24 horas laborables.',
        ]);
    }

    private function contactoFailureMessage(ContactoMailException $e): string
    {
        $default = 'No hemos podido enviar tu mensaje. Inténtalo más tarde o contáctanos por teléfono.';

        $detail = $e->getMessage();
        if (str_contains($detail, 'RESEND_API_KEY')) {
            return 'No hemos podido enviar tu mensaje. Configura RESEND_API_KEY en .env.';
        }

        if (! config('contacto.debug_graph')) {
            return $default;
        }

        if (str_contains($detail, 'SMTP')) {
            return $default.' (depuración: revisa CONTACT_MAIL_TRANSPORT=smtp y credenciales SMTP; ver internal/contacto-smtp-pasos-simples.md)';
        }
        if (str_contains($detail, '403')) {
            return $default.' (depuración: falta autorizar la app en Exchange para el buzón remitente; ver internal/contacto-exchange-policy-pasos.md)';
        }
        if (str_contains($detail, '404') || str_contains($detail, 'ErrorInvalidUser')) {
            return $default.' (depuración: el buzón CONTACT_MAIL_FROM no existe en Microsoft 365.)';
        }
        if (str_contains($detail, 'SSL') || str_contains($detail, 'certificados')) {
            return $default.' (depuración: revisa CURL_CA_BUNDLE / certificados SSL en el servidor.)';
        }

        return $default.' (depuración: fallo en la configuración del servidor de correo Graph.)';
    }
}