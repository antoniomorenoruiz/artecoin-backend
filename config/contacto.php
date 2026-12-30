<?php

return [

  'rate_limit_per_minute' => (int) env('CONTACTO_RATE_LIMIT_PER_MINUTE', 5),

  /**
   * Local/testing: omitir captcha aunque existan keys (recomendado en .env local).
   * En producción no aplica: si hay keys Turnstile, se verifica el token.
   */
  'captcha_disabled' => filter_var(
      env('CONTACTO_CAPTCHA_DISABLED', env('APP_ENV', 'production') === 'local' ? 'true' : 'false'),
      FILTER_VALIDATE_BOOLEAN,
  ),

  'turnstile_site_key' => env('TURNSTILE_SITE_KEY'),
  'turnstile_secret_key' => env('TURNSTILE_SECRET_KEY'),

  'recaptcha_site_key' => env('RECAPTCHA_SITE_KEY'),
  'recaptcha_secret_key' => env('RECAPTCHA_SECRET_KEY'),
  'recaptcha_min_score' => (float) env('RECAPTCHA_MIN_SCORE', 0.5),

  /**
   * Orígenes permitidos para POST /api/contacto (CSRF mitigation en API JSON).
   * Lista separada por comas. Usado por ValidateContactoOrigin en producción.
   */
  'allowed_origins' => array_values(array_filter(array_map(
      static fn (string $origin): string => rtrim(trim($origin), '/'),
      explode(',', (string) env('CONTACTO_ALLOWED_ORIGINS', 'https://artecoin.es,http://localhost:4200,http://127.0.0.1:4200')),
  ))),

  /** `graph` (default) | `resend` | `smtp` | `inbox` / `file` (solo dev local, no producción). */
  'mail_transport' => strtolower((string) env('CONTACT_MAIL_TRANSPORT', 'graph')),

  /** Solo `.env` local: mensajes 503 más explícitos (sin datos sensibles). */
  'debug_graph' => filter_var(env('CONTACTO_DEBUG_GRAPH', false), FILTER_VALIDATE_BOOLEAN),

  'entidades' => [
    'Ayuntamiento',
    'Diputación',
    'Mancomunidad',
    'Otro',
  ],

  'servicios' => [
    'asesoramiento',
    'auditorias-energeticas',
    'plan-director-edificios',
    'plan-director-alumbrado',
    'proyectos-sostenibles',
    'geolumen360',
    'direccion-control-obra',
    'gestion-ayudas-subvenciones',
    'ese',
    'rehabilitacion-energetica',
    'estudio-juridico-financiero',
  ],

  'servicio_labels' => [
    'asesoramiento' => 'No lo sé aún – necesito asesoramiento',
    'auditorias-energeticas' => 'Auditorías Energéticas',
    'plan-director-edificios' => 'Plan Director de Edificios',
    'plan-director-alumbrado' => 'Plan Director de Alumbrado Público',
    'proyectos-sostenibles' => 'Proyectos Sostenibles',
    'geolumen360' => 'Geolumen360',
    'direccion-control-obra' => 'Dirección y Control de obra',
    'gestion-ayudas-subvenciones' => 'Gestión de ayudas y subvenciones',
    'ese' => 'ESE',
    'rehabilitacion-energetica' => 'Rehabilitación Energética de edificios',
    'estudio-juridico-financiero' => 'Estudio y gestión Jurídico Financiera',
  ],

];