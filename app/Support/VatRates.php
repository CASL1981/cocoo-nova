<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CharacteristicOption;

/**
 * Tarifas de IVA vigentes, administradas en Utilidades → Características ("Tarifas de IVA", código
 * vat_rates) para no tocar el código si el Gobierno las cambia. Cada opción activa es un porcentaje
 * escrito como número (ej. 0, 5, 19); las opciones que no son números se ignoran.
 *
 * Lo usan las listas de precios y, más adelante, las órdenes de compra. Cada registro guarda el
 * porcentaje aplicado, así un cambio de tarifa no altera lo ya registrado.
 */
final class VatRates
{
    public const CHARACTERISTIC_CODE = 'vat_rates';

    /**
     * Tarifas activas, más la ya guardada ($keep) aunque se haya inactivado, ordenadas de menor a mayor.
     *
     * @return list<float>
     */
    public static function values(float|int|string|null $keep = null): array
    {
        $rates = CharacteristicOption::forCharacteristicCode(self::CHARACTERISTIC_CODE)->keys()
            ->map(fn ($name) => str_replace(['%', ' ', ','], ['', '', '.'], (string) $name))
            ->filter(fn (string $value) => is_numeric($value) && (float) $value >= 0 && (float) $value <= 100)
            ->map(fn (string $value) => round((float) $value, 2));

        if ($keep !== null && $keep !== '' && is_numeric($keep)) {
            $rates->push(round((float) $keep, 2));
        }

        return array_values($rates->unique()->sort()->all());
    }

    /**
     * Opciones para un select: valor => "19 %".
     *
     * @return array<string, string>
     */
    public static function options(float|int|string|null $keep = null): array
    {
        $options = [];
        foreach (self::values($keep) as $rate) {
            $options[self::key($rate)] = self::label($rate);
        }

        return $options;
    }

    /** La tarifa es una de las vigentes (o la ya guardada). */
    public static function isValid(float|int|string|null $rate, float|int|string|null $keep = null): bool
    {
        return is_numeric($rate) && in_array(round((float) $rate, 2), self::values($keep), true);
    }

    /** "19 %", "8,5 %". */
    public static function label(float|int|string $rate): string
    {
        return str_replace('.', ',', self::key($rate)).' %';
    }

    /** Valor sin ceros sobrantes ("19", "8.5"), usado como clave de los selects. */
    public static function key(float|int|string $rate): string
    {
        return rtrim(rtrim(number_format((float) $rate, 2, '.', ''), '0'), '.');
    }
}
