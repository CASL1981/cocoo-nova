<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models\Concerns;

/**
 * Parámetros de la escala de un criterio de reevaluación (FO-400-38): tres puntos de referencia obligatorios
 * (bajo, medio y alto; 1, 4 y 5 en el formato) y descripciones opcionales para las escalas intermedias
 * (`intermediate_labels`, ej. 2 y 3), agregadas el 2026-12-09. Lo comparten el criterio y su copia en la reevaluación.
 *
 * @property string $low_label Descripción del parámetro bajo (cumplimiento deficiente).
 * @property int $low_value Escala del parámetro bajo (1 en el formato).
 * @property string $mid_label Descripción del parámetro medio.
 * @property int $mid_value Escala del parámetro medio (4 en el formato).
 * @property string $high_label Descripción del parámetro alto (cumplimiento total).
 * @property int $high_value Escala del parámetro alto (5 en el formato); es la escala máxima de la calificación.
 * @property array<int|string, string>|null $intermediate_labels Escala => descripción de las intermedias; null = ninguna.
 */
trait HasScaleParameters
{
    /**
     * Escalas intermedias que admiten descripción: entre la baja y la alta, sin la media.
     * Ej.: baja 1, media 4, alta 5 → [2, 3]. Si alta − baja < 2 no hay intermedias.
     *
     * @return list<int>
     */
    public static function intermediateScales(int $low, int $mid, int $high): array
    {
        if ($high - $low < 2) {
            return [];
        }

        return array_values(array_filter(range($low + 1, $high - 1), fn (int $value): bool => $value !== $mid));
    }

    /**
     * Deja solo las descripciones de escalas intermedias válidas y no vacías; null si no queda ninguna.
     * Acepta llaves enteras o en texto ("2"), recorta y une espacios repetidos, y descarta escalas que dejaron de
     * ser intermedias (ej. al cambiar la escala media o alta del criterio).
     *
     * @param  array<int|string, mixed>|null  $labels
     * @return array<int, string>|null
     */
    public static function normalizeIntermediateLabels(?array $labels, int $low, int $mid, int $high): ?array
    {
        $clean = [];

        foreach (self::intermediateScales($low, $mid, $high) as $value) {
            $text = trim((string) preg_replace('/\s+/u', ' ', (string) ($labels[$value] ?? $labels[(string) $value] ?? '')));

            if ($text !== '') {
                $clean[$value] = $text;
            }
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * Escalas con descripción (los tres parámetros más las intermedias descritas), de menor a mayor: escala => texto.
     * Si una intermedia coincide con un parámetro principal, gana el texto del parámetro (`??=`).
     *
     * @return array<int, string>
     */
    public function parameters(): array
    {
        $parameters = [$this->low_value => $this->low_label, $this->mid_value => $this->mid_label, $this->high_value => $this->high_label];

        foreach ($this->intermediate_labels ?? [] as $value => $label) {
            $parameters[(int) $value] ??= $label;
        }

        ksort($parameters);

        return $parameters;
    }

    /**
     * Escalas que se pueden asignar: todo entero de la escala baja a la alta (el formato admite valores intermedios,
     * ej. 3 en OASIS 2026) con su descripción, o null si la intermedia no tiene.
     * Ej.: 1–5 sin intermedias descritas → [1 => bajo, 2 => null, 3 => null, 4 => medio, 5 => alto].
     *
     * @return array<int, string|null>
     */
    public function scaleOptions(): array
    {
        $parameters = $this->parameters();
        $options = [];

        foreach (range($this->low_value, $this->high_value) as $value) {
            $options[$value] = $parameters[$value] ?? null;
        }

        return $options;
    }
}
