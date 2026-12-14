<?php

declare(strict_types=1);

namespace App\Livewire\Indicators;

use App\Livewire\Concerns\HasAuthScopedSession;
use App\Support\Indicators\IndicatorPeriod;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Session;
use Livewire\Component;

/**
 * Base de las pantallas de indicadores por proceso (menú Home: Administrativo, Compras y Farmacia; 2026-12-14).
 * El año y el mes (0 = todo el año) son comunes a las tres pantallas y quedan guardados por usuario. Cada pantalla
 * declara su habilidad (gate()) y muestra solo los bloques que el usuario puede consultar.
 */
abstract class IndicatorsPage extends Component
{
    use HasAuthScopedSession;

    #[Session(key: 'indicators.year-{authId}')]
    public int $year = 0;

    #[Session(key: 'indicators.month-{authId}')]
    public int $month = 0;

    /** Habilidad del Gate que abre la pantalla (ej. view-pharmacy-indicators). */
    abstract protected function gate(): string;

    public function mount(): void
    {
        Gate::authorize($this->gate());
        $this->normalizePeriod();
    }

    /** Corrige valores manipulados en el navegador. */
    public function updated(): void
    {
        $this->normalizePeriod();
    }

    /** Período elegido. */
    public function period(): IndicatorPeriod
    {
        return new IndicatorPeriod($this->year, $this->month);
    }

    /**
     * Años del selector: desde 2023 (historial del sistema anterior) hasta el siguiente.
     *
     * @return list<int>
     */
    public function years(): array
    {
        return range((int) now()->year + 1, 2023);
    }

    /**
     * Meses del selector (0 = todo el año).
     *
     * @return array<int, string>
     */
    public function months(): array
    {
        $months = [0 => 'Todo el año'];

        for ($month = 1; $month <= 12; $month++) {
            $months[$month] = ucfirst(now()->setDate($this->year, $month, 1)->translatedFormat('F'));
        }

        return $months;
    }

    /** Texto del comparativo: "frente a noviembre 2026" o "frente al año 2025". */
    public function comparisonLabel(): string
    {
        $previous = $this->period()->previous();

        return $previous->month === 0 ? "frente al año {$previous->year}" : 'frente a '.$previous->label();
    }

    private function normalizePeriod(): void
    {
        if (! in_array($this->year, $this->years(), true)) {
            $this->year = (int) now()->year;
        }

        $this->month = max(0, min(12, $this->month));
    }
}
