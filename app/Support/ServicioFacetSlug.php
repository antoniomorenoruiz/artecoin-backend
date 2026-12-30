<?php

namespace App\Support;

/**
 * Slugs de pestaña Servicios (paridad artcproy / hemerotecaFacet.servicios).
 */
final class ServicioFacetSlug
{
    /** Página servicio WP → slug hemerotecaFacet.servicios (WpEntradaClassification). */
    public const WP_ID_TO_SLUG = [
        8561 => 'gestion-de-ayudas-y-subvenciones',
        8748 => 'plan-director-de-alumbrado-publico',
        8688 => 'auditorias-energeticas',
        9150 => 'direccion-y-control-de-obra',
        9161 => 'ese-empresa-de-servicios-energeticos',
        8813 => 'geolumen360-mediciones-luminicas',
        10808 => 'plan-director-de-edificios',
        10820 => 'rehabilitacion-energetica-de-edificios',
        8989 => 'estudio-y-gestion-juridico-financiera',
        11598 => 'proyectos-sostenibles',
        9215 => 'consultoria-sostenible',
        10843 => 'ecosistema-tecnologico',
    ];

    public static function canonical(string $slug): string
    {
        $slug = trim($slug);
        $norm = mb_strtolower($slug);
        $normPlain = str_replace(' ', '-', $norm);

        if (in_array($normPlain, ['auditoria-energetica', 'auditorias-energeticas'], true)) {
            return 'auditorias-energeticas';
        }
        if (str_contains($normPlain, 'rehabilitacion-edificios')) {
            return 'rehabilitacion-energetica-de-edificios';
        }
        if (str_contains($normPlain, 'ese') && str_contains($normPlain, 'servicios-energeticos')) {
            return 'ese-empresa-de-servicios-energeticos';
        }
        if (str_contains($normPlain, 'geolumen')) {
            return 'geolumen360-mediciones-luminicas';
        }
        if (str_contains($normPlain, 'consultoria') && str_contains($normPlain, 'sostenible')) {
            return 'consultoria-sostenible';
        }
        if (str_contains($normPlain, 'ecosistema')) {
            return 'ecosistema-tecnologico';
        }

        return $slug;
    }

    /**
     * @param  list<string>  $servicios
     */
    public static function facetMatchesSlug(array $servicios, string $targetSlug): bool
    {
        $target = self::canonical($targetSlug);
        foreach ($servicios as $serv) {
            if (self::canonical((string) $serv) === $target) {
                return true;
            }
        }

        return false;
    }

    public static function resolveSlug(string $slugOrWpPath): ?string
    {
        $raw = trim($slugOrWpPath, " \t\n\r\0\x0B/");
        if ($raw === '') {
            return null;
        }
        if (ctype_digit($raw)) {
            return self::WP_ID_TO_SLUG[(int) $raw] ?? null;
        }

        return self::canonical($raw);
    }

    public static function slugForWpId(int $wpId): ?string
    {
        return self::WP_ID_TO_SLUG[$wpId] ?? null;
    }

    public static function wpIdForSlug(string $slug): ?int
    {
        $canonical = self::canonical($slug);
        foreach (self::WP_ID_TO_SLUG as $wpId => $mapped) {
            if (self::canonical($mapped) === $canonical) {
                return $wpId;
            }
        }

        return null;
    }

    /** @return array<int, string> */
    public static function allWpIdToSlug(): array
    {
        return self::WP_ID_TO_SLUG;
    }
}