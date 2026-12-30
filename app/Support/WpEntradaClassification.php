<?php

namespace App\Support;

final class WpEntradaClassification
{
    /**
     * @param  list<string>  $etiquetas
     * @return list<array{label: string, tagStyle: array{background: string, color: string}}>
     */
    public static function categoryTags(array $etiquetas): array
    {
        $out = [];
        foreach ($etiquetas as $label) {
            $label = trim($label);
            if ($label === '') {
                continue;
            }
            $out[] = [
                'label' => $label,
                'tagStyle' => WpEntradaPillStyles::forLabel($label),
            ];
        }

        return $out;
    }

    /**
     * @param  list<string>  $etiquetas
     */
    public static function primaryLabel(array $etiquetas): string
    {
        return $etiquetas[0] ?? '';
    }

    /**
     * @param  list<string>  $etiquetas
     * @return array{ca: string, pemis: string, prog: string, servicios: list<string>}
     */
    public static function hemerotecaFacet(array $etiquetas): array
    {
        $facet = [
            'ca' => '',
            'pemis' => '',
            'prog' => '',
            'servicios' => [],
        ];

        foreach ($etiquetas as $label) {
            $norm = WpEntradaPillStyles::normKey($label);
            if ($ca = self::caSlug($norm)) {
                $facet['ca'] = $ca;
            }
            if ($pemis = self::pemisSlug($norm)) {
                $facet['pemis'] = $pemis;
            }
            if ($prog = self::progSlug($norm, $label)) {
                $facet['prog'] = $prog;
            }
            if ($serv = self::servSlug($norm, $label)) {
                if (! in_array($serv, $facet['servicios'], true)) {
                    $facet['servicios'][] = $serv;
                }
            }
        }

        return $facet;
    }

    /**
     * @param  list<string>  $etiquetas
     */
    public static function programPill(array $etiquetas): string
    {
        foreach ($etiquetas as $label) {
            if (self::pemisSlug(WpEntradaPillStyles::normKey($label)) !== '') {
                return $label;
            }
        }
        foreach ($etiquetas as $label) {
            if (self::progSlug(WpEntradaPillStyles::normKey($label), $label) !== '') {
                return $label;
            }
        }

        return $etiquetas[0] ?? 'Programa';
    }

    /**
     * Agrupa una etiqueta WP para el catálogo admin (CA, PEMIS, programas, servicios).
     *
     * @return list<array{group: string, slug: string}>
     */
    public static function catalogBucketsForLabel(string $label): array
    {
        $label = trim($label);
        if ($label === '') {
            return [];
        }

        $norm = WpEntradaPillStyles::normKey($label);
        $buckets = [];

        if ($ca = self::caSlug($norm)) {
            $buckets[] = ['group' => 'ca', 'slug' => $ca];
        }
        if ($pemis = self::pemisSlug($norm)) {
            $buckets[] = ['group' => 'pemis', 'slug' => $pemis];
        }
        if ($prog = self::progSlug($norm, $label)) {
            $buckets[] = ['group' => 'programas', 'slug' => $prog];
        }
        if ($serv = self::servSlug($norm, $label)) {
            $buckets[] = ['group' => 'servicios', 'slug' => $serv];
        }

        return $buckets;
    }

    /** @return list<string> Slugs hemerotecaFacet.servicios conocidos en clasificación. */
    public static function knownServicioFacetSlugs(): array
    {
        static $slugs = null;
        if ($slugs !== null) {
            return $slugs;
        }

        $slugs = [
            'proyectos-sostenibles',
            'direccion-y-control-de-obra',
            'rehabilitacion-energetica-de-edificios',
            'plan-director-de-alumbrado-publico',
            'gestion-de-ayudas-y-subvenciones',
            'auditorias-energeticas',
            'plan-director-de-edificios',
            'geolumen360-mediciones-luminicas',
            'ese-empresa-de-servicios-energeticos',
            'estudio-y-gestion-juridico-financiera',
        ];

        return $slugs;
    }

    public static function servicioFacetSlugMatchesLabel(string $servicioSlug, string $label): bool
    {
        $target = ServicioFacetSlug::canonical($servicioSlug);
        $facet = self::hemerotecaFacet([$label]);

        foreach ($facet['servicios'] as $serv) {
            if (ServicioFacetSlug::canonical($serv) === $target) {
                return true;
            }
        }

        return false;
    }

    private static function caSlug(string $norm): string
    {
        return match ($norm) {
            'MADRID' => 'madrid',
            'ANDALUCIA' => 'andalucia',
            'CASTILLA Y LEON' => 'castilla-y-leon',
            'CASTILLA LA MANCHA' => 'castilla-la-mancha',
            'ISLAS BALEARES' => 'islas-baleares',
            'COMUNIDAD VALENCIANA' => 'comunidad-valenciana',
            'EXTREMADURA' => 'extremadura',
            'ARAGON' => 'aragon',
            'PAIS VASCO' => 'pais-vasco',
            'GALICIA' => 'galicia',
            'CATALUNA' => 'cataluna',
            'MURCIA' => 'murcia',
            'CANARIAS' => 'canarias',
            default => '',
        };
    }

    private static function pemisSlug(string $norm): string
    {
        if (str_contains($norm, 'PASSIVHAUS')) {
            return 'pemis-passivhaus';
        }
        if (str_contains($norm, 'ELEKTRON')) {
            return 'pemis-elektron';
        }
        if (str_contains($norm, 'THERMOS')) {
            return 'pemis-thermos';
        }
        if (str_contains($norm, 'PEMIS')) {
            return 'pemis-lumen';
        }

        return '';
    }

    private static function progSlug(string $norm, string $rawLabel): string
    {
        $lower = mb_strtolower($rawLabel);
        if (str_contains($norm, 'DUS 5000') || str_contains($lower, 'dus-5000')) {
            return 'dus-5000';
        }
        if (str_contains($norm, 'IDAE SINGULAR') || str_contains($lower, 'singular')) {
            return 'idae-singular';
        }
        if (str_contains($lower, 'innovae')) {
            return 'idae-singular';
        }
        if (str_contains($norm, 'FEDER')) {
            return 'feder';
        }
        if (str_contains($norm, 'DIPUTACION')) {
            return 'diputacion';
        }
        if (str_contains($norm, 'CONTRATACION DIRECTA')) {
            return 'contratacion-directa';
        }
        if ($norm === 'ESE' || str_contains($norm, 'EMPRESA DE SERVICIOS ENERGETICOS')) {
            return 'ese';
        }

        return '';
    }

    private static function servSlug(string $norm, string $rawLabel): string
    {
        $lower = mb_strtolower($rawLabel);
        if (str_contains($norm, 'PROYECTOS SOSTENIBLES')) {
            return 'proyectos-sostenibles';
        }
        if (str_contains($norm, 'DIRECCION Y CONTROL DE OBRA')) {
            return 'direccion-y-control-de-obra';
        }
        if (str_contains($norm, 'REHABILITACION ENERGETICA')) {
            return 'rehabilitacion-energetica-de-edificios';
        }
        if (str_contains($norm, 'PLAN DIRECTOR DE ALUMBRADO')) {
            return 'plan-director-de-alumbrado-publico';
        }
        if (str_contains($norm, 'GESTION DE AYUDAS') || str_contains($lower, 'subvenci')) {
            return 'gestion-de-ayudas-y-subvenciones';
        }
        if (str_contains($norm, 'AUDITORIA')) {
            return 'auditorias-energeticas';
        }
        if (str_contains($norm, 'PLAN DIRECTOR DE EDIFICIOS')) {
            return 'plan-director-de-edificios';
        }
        if (
            str_contains($norm, 'GEO LUMEN')
            || str_contains($norm, 'GEOLUMEN')
            || (str_contains($lower, 'geolumen') && str_contains($lower, 'lumin'))
        ) {
            return 'geolumen360-mediciones-luminicas';
        }
        if (str_contains($norm, 'ESE ') || str_contains($lower, 'servicios energeticos')) {
            return 'ese-empresa-de-servicios-energeticos';
        }
        if (str_contains($norm, 'JURIDICO FINANCIERA')) {
            return 'estudio-y-gestion-juridico-financiera';
        }
        if (str_contains($norm, 'CONSULTORIA') && str_contains($lower, 'sostenible')) {
            return 'consultoria-sostenible';
        }
        if (str_contains($norm, 'ECOSISTEMA') && str_contains($lower, 'tecnolog')) {
            return 'ecosistema-tecnologico';
        }

        return '';
    }
}