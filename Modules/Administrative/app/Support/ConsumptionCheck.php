<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Support;

/**
 * Resultado de comparar una línea de requisición con el consumo histórico del empleado (paso 11, RequisitionConsumption).
 *
 * - `over`: lo pedido supera lo esperado más la tolerancia (alerta; el empleado debe justificarlo en Observación).
 * - `new`: el empleado tiene historial en la categoría pero no pidió el artículo en los períodos del promedio
 *   (informativo, sin observación obligatoria: decisión A del 2026-11-24).
 */
final readonly class ConsumptionCheck
{
    /** Tipo de alerta: lo pedido supera el consumo esperado más la tolerancia. */
    public const OVER = 'over';

    /** Tipo informativo: artículo que el empleado no pidió en los períodos del promedio. */
    public const NEW = 'new';

    /**
     * @param  string  $kind  self::OVER o self::NEW.
     * @param  int  $requested  Cantidad pedida en la línea actual.
     * @param  float  $monthlyAverage  Promedio mensual aprobado = total aprobado en los períodos analizados ÷ meses de esos períodos.
     * @param  float  $expected  Consumo esperado en el período = promedio mensual × meses del período de la requisición.
     * @param  float  $limit  Tope antes de alertar = esperado × (1 + tolerancia % / 100).
     * @param  int  $periods  Cantidad de períodos anteriores usados para el promedio.
     */
    public function __construct(
        public string $kind,
        public int $requested,
        public float $monthlyAverage,
        public float $expected,
        public float $limit,
        public int $periods,
    ) {}

    /** Es una alerta de sobreconsumo (exige observación del empleado). */
    public function isOver(): bool
    {
        return $this->kind === self::OVER;
    }

    /** Texto de la etiqueta que se muestra en la columna Consumo. */
    public function label(): string
    {
        return $this->isOver() ? 'Sobre el consumo' : 'Nuevo para el empleado';
    }

    /** Clase Bootstrap de la etiqueta: amarilla para sobreconsumo, azul para artículo nuevo. */
    public function badgeClass(): string
    {
        return $this->isOver() ? 'bg-warning text-dark' : 'bg-info text-dark';
    }

    /**
     * Porcentaje de lo pedido por encima de lo esperado (solo en `over`):
     * (pedido ÷ esperado − 1) × 100, redondeado. Ej.: esperado 10, pedido 15 → +50 %.
     * Devuelve 0 si no hay consumo esperado (evita dividir entre cero).
     */
    public function excessPercent(): int
    {
        return $this->expected > 0 ? (int) round(($this->requested / $this->expected - 1) * 100) : 0;
    }

    /** Explicación para el tooltip del director y de Administrativa (el empleado no ve el promedio). */
    public function detail(): string
    {
        if (! $this->isOver()) {
            return "No lo pidió en los últimos {$this->periods} períodos.";
        }

        return 'Promedio: '.self::number($this->monthlyAverage).' por mes · Esperado en el período: '.self::number($this->expected)
            .' · Pedido: '.$this->requested.' (+'.$this->excessPercent().' %)';
    }

    /** Número en formato colombiano: sin decimales si es entero, con uno si no (ej. 4 → "4", 2.25 → "2,3"). */
    public static function number(float $value): string
    {
        return number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 1, ',', '.');
    }
}
