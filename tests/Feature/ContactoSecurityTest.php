<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class ContactoSecurityTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function validPayload(): array
    {
        return [
            'entidad' => 'Ayuntamiento',
            'municipio' => 'Liétor',
            'provincia' => 'Albacete',
            'nombre' => 'María García',
            'email' => 'maria@ayuntamiento-lietor.es',
            'phone' => '612345678',
            'servicio' => 'asesoramiento',
            'mensaje' => 'Mensaje de prueba desde PHPUnit.',
            'cookiesAccepted' => true,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('contacto.mail_transport', 'inbox');
        Config::set('contacto.captcha_disabled', true);
        Config::set('app.env', 'testing');
    }

    public function test_valid_contacto_submission_succeeds(): void
    {
        $response = $this->postJson('/api/contacto', $this->validPayload());

        $response->assertOk()
            ->assertJson(['success' => true]);
    }

    public function test_nombre_with_crlf_is_rejected(): void
    {
        $payload = $this->validPayload();
        $payload['nombre'] = "Evil\r\nBcc: spam@evil.test";

        $response = $this->postJson('/api/contacto', $payload);

        $response->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_contacto_rate_limit_returns_429(): void
    {
        Config::set('contacto.rate_limit_per_minute', 5);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/contacto', $this->validPayload())->assertOk();
        }

        $this->postJson('/api/contacto', $this->validPayload())
            ->assertStatus(429);
    }
}