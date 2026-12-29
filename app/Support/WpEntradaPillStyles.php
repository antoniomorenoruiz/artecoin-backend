<?php

namespace App\Support;

/** Colores de pastillas vivo (hemeroteca / und-tag / artc-act-card). */
final class WpEntradaPillStyles
{
    /**
     * @var array<string, array{background: string, color: string}>
     */
    private const STYLES = [
        'MADRID' => ['background' => '#9D1A1F', 'color' => '#fff'],
        'ANDALUCIA' => ['background' => '#4E8867', 'color' => '#fff'],
        'CASTILLA Y LEON' => ['background' => '#342648', 'color' => '#fff'],
        'CASTILLA LA MANCHA' => ['background' => '#782322', 'color' => '#fff'],
        'ISLAS BALEARES' => ['background' => '#14183C', 'color' => '#fff'],
        'COMUNIDAD VALENCIANA' => ['background' => '#FCDD09', 'color' => '#111'],
        'EXTREMADURA' => ['background' => '#020507', 'color' => '#fff'],
        'ARAGON' => ['background' => '#9B311A', 'color' => '#fff'],
        'PAIS VASCO' => ['background' => '#036C32', 'color' => '#fff'],
        'GALICIA' => ['background' => '#164774', 'color' => '#fff'],
        'CATALUNA' => ['background' => '#C5AA07', 'color' => '#fff'],
        'CANARIAS' => ['background' => '#5083A3', 'color' => '#fff'],
        'PEMIS LUMEN' => ['background' => '#FEC60A', 'color' => '#111'],
        'RENOVACION DEL ALUMBRADO PUBLICO' => ['background' => '#fff', 'color' => '#00E0D6'],
        'PEMIS ELEKTRON' => ['background' => '#8DC7F0', 'color' => '#111'],
        'PEMIS THERMOS' => ['background' => '#FD405F', 'color' => '#fff'],
        'PEMIS PASSIVHAUS' => ['background' => '#E8AF64', 'color' => '#111'],
        'FEDER' => ['background' => '#000094', 'color' => '#fff'],
        'DIPUTACION' => ['background' => '#8D1C26', 'color' => '#fff'],
        'IDAE SINGULAR' => ['background' => '#DB8036', 'color' => '#fff'],
        'DUS 5000' => ['background' => '#3A7388', 'color' => '#fff'],
        'CONTRATACION DIRECTA' => ['background' => '#A3B04D', 'color' => '#fff'],
        'PROYECTOS SOSTENIBLES' => ['background' => '#52A36F', 'color' => '#fff'],
        'DIRECCION Y CONTROL DE OBRA' => ['background' => '#653F42', 'color' => '#fff'],
        'REHABILITACION ENERGETICA DE EDIFICIOS' => ['background' => '#DB5C36', 'color' => '#fff'],
        'PLAN DIRECTOR DE ALUMBRADO PUBLICO' => ['background' => '#B4B933', 'color' => '#111'],
        'GESTION DE AYUDAS Y SUBVENCIONES' => ['background' => '#0037BC', 'color' => '#fff'],
        'AUDITORIA ENERGETICA' => ['background' => '#3A67A4', 'color' => '#fff'],
        'AUDITORIAS ENERGETICAS' => ['background' => '#3A67A4', 'color' => '#fff'],
        'PLAN DIRECTOR DE EDIFICIOS' => ['background' => '#164774', 'color' => '#fff'],
        'GEO LUMEN360 MEDICIONES LUMINICAS' => ['background' => '#6D4C93', 'color' => '#fff'],
        'ESE EMPRESA DE SERVICIOS ENERGETICOS' => ['background' => '#386539', 'color' => '#fff'],
        'ESTUDIO Y GESTION JURIDICO FINANCIERA' => ['background' => '#8B1F5A', 'color' => '#fff'],
        'SUBVENCIONES' => ['background' => '#0037BC', 'color' => '#fff'],
        'MUNICIPIO' => ['background' => '#52A36F', 'color' => '#fff'],
        'ENERGIA' => ['background' => '#3A67A4', 'color' => '#fff'],
        'ALUMBRADO' => ['background' => '#B4B933', 'color' => '#111'],
        'COMERCIO' => ['background' => '#3361e9', 'color' => '#fff'],
    ];

    /**
     * @return array{background: string, color: string}
     */
    public static function forLabel(string $label): array
    {
        $key = self::normKey($label);

        return self::STYLES[$key] ?? ['background' => '#3361e9', 'color' => '#fff'];
    }

    public static function normKey(string $label): string
    {
        $s = mb_strtoupper(trim($label), 'UTF-8');
        $s = str_replace(['·', '  '], ' ', $s);
        $s = self::foldSpanishAccents($s);
        $s = preg_replace('/[^A-Z0-9 ]+/u', ' ', $s) ?? $s;
        $s = preg_replace('/\s+/u', ' ', trim($s)) ?? trim($s);

        return $s;
    }

    private static function foldSpanishAccents(string $upper): string
    {
        return strtr($upper, [
            'Á' => 'A', 'À' => 'A', 'Ä' => 'A', 'Â' => 'A',
            'É' => 'E', 'È' => 'E', 'Ë' => 'E', 'Ê' => 'E',
            'Í' => 'I', 'Ì' => 'I', 'Ï' => 'I', 'Î' => 'I',
            'Ó' => 'O', 'Ò' => 'O', 'Ö' => 'O', 'Ô' => 'O',
            'Ú' => 'U', 'Ù' => 'U', 'Ü' => 'U', 'Û' => 'U',
            'Ñ' => 'N', 'Ç' => 'C',
        ]);
    }
}