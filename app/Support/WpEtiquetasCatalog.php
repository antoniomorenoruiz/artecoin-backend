<?php

namespace App\Support;

/**
 * Catálogo canónico de etiquetas WP (hemeroteca: CA, PEMIS, Programas, Servicios).
 */
final class WpEtiquetasCatalog
{
    /**
     * @return array{
     *     grupos: list<array{
     *         id: string,
     *         label: string,
     *         multiple: bool,
     *         opciones: list<array{slug: string, label: string, tagStyle: array{background: string, color: string}}>
     *     }>
     * }
     */
    public static function toApi(): array
    {
        return [
            'grupos' => [
                self::grupoCa(),
                self::grupoPemis(),
                self::grupoProgramas(),
                self::grupoServicios(),
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function managedLabels(): array
    {
        $labels = [];
        foreach (self::toApi()['grupos'] as $grupo) {
            foreach ($grupo['opciones'] as $op) {
                $labels[] = $op['label'];
            }
        }

        return array_values(array_unique($labels));
    }

    public static function isManagedLabel(string $label): bool
    {
        $key = WpEntradaPillStyles::normKey($label);
        foreach (self::managedLabels() as $managed) {
            if (WpEntradaPillStyles::normKey($managed) === $key) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{id: string, label: string, multiple: bool, opciones: list<array{slug: string, label: string, tagStyle: array{background: string, color: string}}>}
     */
    private static function grupoCa(): array
    {
        return [
            'id' => 'ca',
            'label' => 'Comunidad Autónoma',
            'multiple' => true,
            'opciones' => self::options([
                ['madrid', 'MADRID'],
                ['andalucia', 'ANDALUCÍA'],
                ['castilla-y-leon', 'CASTILLA Y LEÓN'],
                ['castilla-la-mancha', 'CASTILLA LA MANCHA'],
                ['islas-baleares', 'ISLAS BALEARES'],
                ['comunidad-valenciana', 'COMUNIDAD VALENCIANA'],
                ['extremadura', 'EXTREMADURA'],
                ['aragon', 'ARAGÓN'],
                ['pais-vasco', 'PAÍS VASCO'],
                ['galicia', 'GALICIA'],
                ['cataluna', 'CATALUÑA'],
                ['murcia', 'MURCIA'],
                ['canarias', 'CANARIAS'],
            ]),
        ];
    }

    private static function grupoPemis(): array
    {
        return [
            'id' => 'pemis',
            'label' => 'PEMIS',
            'multiple' => true,
            'opciones' => self::options([
                ['pemis-lumen', 'PEMIS Lumen'],
                ['pemis-elektron', 'PEMIS Elektron'],
                ['pemis-thermos', 'PEMIS Thermos'],
                ['pemis-passivhaus', 'PEMIS Passivhaus'],
            ]),
        ];
    }

    private static function grupoProgramas(): array
    {
        return [
            'id' => 'prog',
            'label' => 'Programas',
            'multiple' => true,
            'opciones' => self::options([
                ['feder', 'FEDER'],
                ['diputacion', 'DIPUTACIÓN'],
                ['idae-singular', 'IDAE SINGULAR'],
                ['dus-5000', 'DUS 5000'],
                ['contratacion-directa', 'CONTRATACIÓN DIRECTA'],
                ['ese', 'ESE'],
            ]),
        ];
    }

    private static function grupoServicios(): array
    {
        return [
            'id' => 'servicios',
            'label' => 'Servicios',
            'multiple' => true,
            'opciones' => self::options([
                ['proyectos-sostenibles', 'Proyectos sostenibles'],
                ['direccion-y-control-de-obra', 'Dirección y Control de Obra'],
                ['rehabilitacion-energetica-de-edificios', 'Rehabilitación Energética de Edificios'],
                ['plan-director-de-alumbrado-publico', 'Plan Director de Alumbrado Público'],
                ['gestion-de-ayudas-y-subvenciones', 'Gestión de ayudas y subvenciones'],
                ['auditorias-energeticas', 'Auditorías Energéticas'],
                ['plan-director-de-edificios', 'Plan director de edificios'],
                ['geolumen360-mediciones-luminicas', 'Geolumen360 · Mediciones lumínicas'],
                ['ese-empresa-de-servicios-energeticos', 'ESE · Empresa de Servicios Energéticos'],
                ['estudio-y-gestion-juridico-financiera', 'Estudio y Gestión Jurídico Financiera'],
            ]),
        ];
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     * @return list<array{slug: string, label: string, tagStyle: array{background: string, color: string}}>
     */
    private static function options(array $pairs): array
    {
        $out = [];
        foreach ($pairs as [$slug, $label]) {
            $out[] = [
                'slug' => $slug,
                'label' => $label,
                'tagStyle' => WpEntradaPillStyles::forLabel($label),
            ];
        }

        return $out;
    }
}