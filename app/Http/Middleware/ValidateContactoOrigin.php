<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateContactoOrigin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('production')) {
            return $next($request);
        }

        /** @var list<string> $allowed */
        $allowed = config('contacto.allowed_origins', []);
        if ($allowed === []) {
            return $next($request);
        }

        $always = [
            'http://localhost:4200',
            'http://127.0.0.1:4200',
        ];
        $allowed = array_values(array_unique([...$allowed, ...$always]));

        $origin = $request->headers->get('Origin');
        $referer = $request->headers->get('Referer');

        if ($this->matchesAllowed($origin, $allowed) || $this->matchesAllowedReferer($referer, $allowed)) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'Origen de la solicitud no permitido.',
        ], 403);
    }

    /**
     * @param  list<string>  $allowed
     */
    private function matchesAllowed(?string $origin, array $allowed): bool
    {
        if (! is_string($origin) || $origin === '') {
            return false;
        }

        return in_array(rtrim($origin, '/'), array_map(static fn (string $o) => rtrim($o, '/'), $allowed), true);
    }

    /**
     * @param  list<string>  $allowed
     */
    private function matchesAllowedReferer(?string $referer, array $allowed): bool
    {
        if (! is_string($referer) || $referer === '') {
            return false;
        }

        foreach ($allowed as $base) {
            $base = rtrim($base, '/');
            if (str_starts_with($referer, $base.'/') || $referer === $base) {
                return true;
            }
        }

        return false;
    }
}