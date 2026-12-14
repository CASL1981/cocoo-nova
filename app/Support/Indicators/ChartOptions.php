<?php

declare(strict_types=1);

namespace App\Support\Indicators;

/**
 * Opciones de ApexCharts para las pantallas de indicadores (las recibe el componente Alpine kpiChart, que agrega los
 * colores del tema, la cuadrícula y la escala en enteros).
 */
final class ChartOptions
{
    /**
     * Barras verticales u horizontales con una o varias series.
     *
     * @param  list<string>  $labels
     * @param  array<string, list<int>>  $series  nombre de la serie => valores
     * @return array<string, mixed>
     */
    public static function bar(array $labels, array $series, bool $horizontal = false, bool $money = false): array
    {
        return [
            'series' => array_map(fn (string $name, array $data): array => ['name' => $name, 'data' => $data], array_keys($series), array_values($series)),
            'xaxis' => ['categories' => $labels],
            'legend' => ['show' => count($series) > 1],
            'plotOptions' => ['bar' => ['borderRadius' => 3, 'columnWidth' => '55%', 'horizontal' => $horizontal, 'barHeight' => '65%']],
            'money' => $money,
        ];
    }

    /**
     * Dona con la cantidad por categoría.
     *
     * @param  list<string>  $labels
     * @param  list<int>  $values
     * @param  list<string>  $colors  colores del tema por categoría (success, danger, warning…); vacío = paleta por defecto
     * @return array<string, mixed>
     */
    public static function donut(array $labels, array $values, array $colors = []): array
    {
        return [
            'chart' => ['type' => 'donut'],
            'themeColors' => $colors,
            'series' => $values,
            'labels' => $labels,
            'legend' => ['position' => 'bottom'],
            'dataLabels' => ['enabled' => true],
        ];
    }
}
