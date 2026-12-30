<?php

namespace App\Http\Requests;

use App\Support\ContactoInputSanitizer;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class ContactoSubmitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rejectInjection = static function (?string $value): ?string {
            if ($value === null) {
                return null;
            }
            if (ContactoInputSanitizer::containsLineBreaks($value)) {
                return $value;
            }

            return ContactoInputSanitizer::stripLineBreaks($value);
        };

        $emailRaw = $rejectInjection($this->input('email'));
        $email = is_string($emailRaw) ? ContactoInputSanitizer::normalizeEmail($emailRaw) : null;

        $phoneRaw = $rejectInjection($this->input('phone'));
        $phone = is_string($phoneRaw) ? ContactoInputSanitizer::sanitizePlainText($phoneRaw, 20) : null;

        $this->merge([
            'entidad' => ContactoInputSanitizer::sanitizePlainText($rejectInjection($this->input('entidad')), 50),
            'municipio' => ContactoInputSanitizer::sanitizePlainText($rejectInjection($this->input('municipio')), 100),
            'provincia' => ContactoInputSanitizer::sanitizePlainText($rejectInjection($this->input('provincia')), 100),
            'nombre' => ContactoInputSanitizer::sanitizePlainText($rejectInjection($this->input('nombre')), 150),
            'email' => $email,
            'phone' => $phone === '' ? null : $phone,
            'servicio' => ContactoInputSanitizer::sanitizePlainText($rejectInjection($this->input('servicio')), 80),
            'mensaje' => ContactoInputSanitizer::sanitizeMultilineMessage($this->input('mensaje'), 2000),
            'captchaToken' => is_string($this->input('captchaToken'))
                ? mb_substr(trim(ContactoInputSanitizer::stripLineBreaks($this->input('captchaToken')) ?? ''), 0, 4096)
                : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $noHeaders = static function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value)) {
                return;
            }
            if (ContactoInputSanitizer::containsLineBreaks($value)) {
                $fail('El campo contiene caracteres no permitidos.');

                return;
            }
            if (preg_match('/^(to|cc|bcc|from|reply-to|subject|content-type)\s*:/im', $value)) {
                $fail('El campo contiene caracteres no permitidos.');
            }
        };

        return [
            'entidad' => ['required', 'string', Rule::in(config('contacto.entidades')), $noHeaders],
            'municipio' => ['required', 'string', 'max:100', 'regex:/^[\p{L}\p{M}0-9\s.,()\-]+$/u', $noHeaders],
            'provincia' => ['required', 'string', 'max:100', 'regex:/^[\p{L}\p{M}0-9\s.,()\-]+$/u', $noHeaders],
            'nombre' => ['required', 'string', 'max:150', 'regex:/^[\p{L}\p{M}0-9\s.\x27\-]+$/u', $noHeaders],
            'email' => ['required', 'string', 'email:rfc,filter', 'max:254', $noHeaders],
            'phone' => ['nullable', 'string', 'max:20', $this->spanishMobileRule(), $noHeaders],
            'servicio' => ['required', 'string', Rule::in(config('contacto.servicios')), $noHeaders],
            'mensaje' => ['required', 'string', 'max:2000', $noHeaders],
            'cookiesAccepted' => ['required', 'accepted'],
            'captchaToken' => ['nullable', 'string', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'entidad.in' => 'Selecciona una entidad válida.',
            'servicio.in' => 'Selecciona una opción válida.',
            'cookiesAccepted.accepted' => 'Debes aceptar la política de cookies.',
            'required' => 'Campo obligatorio.',
            'email.email' => 'Introduce un correo válido.',
            'nombre.regex' => 'El nombre contiene caracteres no permitidos.',
            'municipio.regex' => 'El municipio contiene caracteres no permitidos.',
            'provincia.regex' => 'La provincia contiene caracteres no permitidos.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Revisa los campos del formulario.',
            'errors' => $validator->errors(),
        ], 422));
    }

    private function spanishMobileRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }
            $digits = preg_replace('/[\s\-().+]/', '', (string) $value) ?? '';
            $digits = preg_replace('/^(0034|34)(?=[6-9])/', '', $digits) ?? '';
            if (! preg_match('/^[6-9]\d{8}$/', $digits)) {
                $fail('Formato de teléfono no válido');
            }
        };
    }
}