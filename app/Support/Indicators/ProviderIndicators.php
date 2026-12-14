<?php

declare(strict_types=1);

namespace App\Support\Indicators;

use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Enums\ProviderVersionStatus;
use App\Enums\RiskLevel;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Modules\Administrative\App\Enums\ProviderImpact;
use Modules\Administrative\App\Models\Reevaluation;

/**
 * Indicadores de proveedores de un proceso (pantallas de indicadores, 2026-12-14): proveedores con una vinculación
 * no eliminada en el proceso.
 *
 * Definiciones: renovados = FO-300-01 aprobados en el período (con su comparativo); por renovar = vigentes que vencen
 * en los próximos 60 días (detalle de 30); vencidos = formato aprobado con la fecha de actualización cumplida; la
 * distribución por situación usa las mismas reglas de Provider::formStatus().
 */
final class ProviderIndicators
{
    public const RENEWAL_DAYS = 60;

    public const RENEWAL_SHORT_DAYS = 30;

    /** Filas de cada lista de acción. */
    public const LIST_LIMIT = 10;

    private CarbonImmutable $today;

    public function __construct(private readonly ProviderScope $scope, private readonly IndicatorPeriod $period)
    {
        $this->today = CarbonImmutable::today();
    }

    /**
     * Cifras principales.
     *
     * @return array<string, int|null>
     */
    public function summary(): array
    {
        $renewed = $this->renewedIn($this->period);
        $renewedBefore = $this->renewedIn($this->period->previous());

        return [
            'total' => $this->providers()->count(),
            'active' => $this->providers()->whereHas('linkages', fn (Builder $query) => $query->where('scope', $this->scope)->where('status', ProviderLinkageStatus::Active))->count(),
            'current' => $this->current()->where('next_update_on', '>', $this->today)->count(),
            'renewed' => $renewed,
            'renewed_change' => IndicatorPeriod::change($renewed, $renewedBefore),
            'renewed_previous' => $renewedBefore,
            'to_renew' => $this->expiringWithin(self::RENEWAL_DAYS)->count(),
            'to_renew_short' => $this->expiringWithin(self::RENEWAL_SHORT_DAYS)->count(),
            'expired' => $this->current()->where('next_update_on', '<=', $this->today)->count(),
            'in_progress' => $this->providers()->whereHas('versions', fn (Builder $query) => $query->whereIn('status', ProviderVersionStatus::open()))->count(),
            'basic' => $this->providers()->whereNull('current_version_id')->whereDoesntHave('versions', fn (Builder $query) => $query->whereIn('status', ProviderVersionStatus::open()))->count(),
            'pep' => $this->providers()->where('is_pep', true)->count(),
            'high_risk' => $this->providers()->where('risk_level', RiskLevel::High)->count(),
            'reevaluations_pending' => $this->scope === ProviderScope::Administrative ? Reevaluation::pendingLinkages($this->period->year, true)->count() : null,
            'without_criterion' => $this->scope === ProviderScope::Administrative
                ? ProviderLinkage::query()->where('scope', $this->scope)->where('status', ProviderLinkageStatus::Active)->whereNull('evaluation_criterion_id')->count()
                : null,
        ];
    }

    /**
     * Distribución por situación del FO-300-01 (dona), excluyentes como Provider::formStatus().
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function byFormStatus(): array
    {
        $open = fn (Builder $query) => $query->whereIn('status', ProviderVersionStatus::open());

        return [
            'labels' => ['Vigente', 'Vencido', 'En trámite', 'Sin FO-300-01'],
            'values' => [
                $this->current()->where('next_update_on', '>', $this->today)->count(),
                $this->current()->where(fn (Builder $query) => $query->where('next_update_on', '<=', $this->today)->orWhereNull('next_update_on'))->count(),
                $this->providers()->whereNull('current_version_id')->whereHas('versions', $open)->count(),
                $this->providers()->whereNull('current_version_id')->whereDoesntHave('versions', $open)->count(),
            ],
        ];
    }

    /**
     * Distribución por nivel de riesgo (dona).
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function byRisk(): array
    {
        $counts = $this->providers()->selectRaw("coalesce(risk_level, '') as risk, count(*) as total")->groupBy('risk')->pluck('total', 'risk');
        $labels = [];
        $values = [];

        foreach (RiskLevel::cases() as $risk) {
            $labels[] = $risk->label();
            $values[] = (int) ($counts[$risk->value] ?? 0);
        }

        $labels[] = 'Sin calcular';
        $values[] = (int) ($counts[''] ?? 0);

        return ['labels' => $labels, 'values' => $values];
    }

    /**
     * Segmento comercial (Compras) o impacto del criterio FO-400-37 (Administrativo) de las vinculaciones activas.
     *
     * @return array{title: string, labels: list<string>, values: list<int>, colors: list<string>}
     */
    public function bySegment(): array
    {
        $linkages = ProviderLinkage::query()->where('provider_linkages.scope', $this->scope)->where('provider_linkages.status', ProviderLinkageStatus::Active);

        if ($this->scope === ProviderScope::Commercial) {
            $counts = $linkages->selectRaw("coalesce(commercial_segment, 'Sin segmento') as label, count(*) as total")->groupBy('label')->orderBy('label')->pluck('total', 'label');

            return ['title' => 'Segmento comercial', 'labels' => array_values(array_map('strval', $counts->keys()->all())), 'values' => array_values(array_map('intval', $counts->values()->all())), 'colors' => []];
        }

        $counts = $linkages->leftJoin('administrative_evaluation_criteria as criteria', 'criteria.id', '=', 'provider_linkages.evaluation_criterion_id')
            ->selectRaw("coalesce(criteria.impact, '') as impact, count(*) as total")->groupBy('impact')->pluck('total', 'impact');
        $labels = [];
        $values = [];

        foreach (ProviderImpact::cases() as $impact) {
            $labels[] = 'Impacto '.mb_strtolower($impact->label());
            $values[] = (int) ($counts[$impact->value] ?? 0);
        }

        $labels[] = 'Sin criterio';
        $values[] = (int) ($counts[''] ?? 0);

        return ['title' => 'Impacto del criterio FO-400-37', 'labels' => $labels, 'values' => $values, 'colors' => ['danger', 'warning', 'success', 'secondary']];
    }

    /**
     * Vencimientos de formatos vigentes por mes en los próximos 12 meses (barras).
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function expirationsByMonth(): array
    {
        $start = $this->today->startOfMonth();
        $dates = $this->current()->where('next_update_on', '>', $this->today)->where('next_update_on', '<', $start->addMonths(12))
            ->pluck('next_update_on')->map(fn ($date): string => CarbonImmutable::parse($date)->format('Y-m'))->countBy();
        $labels = [];
        $values = [];

        for ($i = 0; $i < 12; $i++) {
            $month = $start->addMonths($i);
            $labels[] = ucfirst(rtrim($month->translatedFormat('M'), '.')).' '.$month->format('y');
            $values[] = (int) ($dates[$month->format('Y-m')] ?? 0);
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /**
     * Lista de acción: formatos vigentes que vencen en los próximos 60 días, del más próximo al más lejano.
     *
     * @return list<array{name: string, linkage_id: int|null, date: string, days: int}>
     */
    public function expiringList(): array
    {
        return $this->providerList($this->expiringWithin(self::RENEWAL_DAYS)->orderBy('next_update_on'));
    }

    /**
     * Lista de acción: formatos vencidos, del más antiguo al más reciente.
     *
     * @return list<array{name: string, linkage_id: int|null, date: string, days: int}>
     */
    public function expiredList(): array
    {
        return $this->providerList($this->current()->where('next_update_on', '<=', $this->today)->orderBy('next_update_on'));
    }

    /**
     * Lista de acción: formatos enviados que esperan verificación, cumplimiento o aprobación, del más antiguo.
     *
     * @return list<array{name: string, linkage_id: int|null, status: string, days: int}>
     */
    public function inReviewList(): array
    {
        return $this->versionList(ProviderVersion::query()
            ->whereIn('status', [ProviderVersionStatus::Verification, ProviderVersionStatus::Compliance, ProviderVersionStatus::Approval])
            ->orderBy('submitted_at'));
    }

    /**
     * Lista de acción (solo con datos sensibles): versiones PEP en trámite o vigentes sin el visto bueno del oficial
     * de cumplimiento.
     *
     * @return list<array{name: string, linkage_id: int|null, status: string, days: int}>
     */
    public function pepWithoutComplianceList(): array
    {
        return $this->versionList(ProviderVersion::query()
            ->where('is_pep', true)->whereNull('compliance_at')
            ->where(fn (Builder $query) => $query->whereIn('status', ProviderVersionStatus::open())
                ->orWhereIn('id', Provider::query()->whereNotNull('current_version_id')->select('current_version_id')))
            ->orderBy('created_at'));
    }

    /** @return Builder<Provider> */
    private function providers(): Builder
    {
        return Provider::query()->whereHas('linkages', fn (Builder $query) => $query->where('scope', $this->scope));
    }

    /** @return Builder<Provider> */
    private function current(): Builder
    {
        return $this->providers()->whereNotNull('current_version_id');
    }

    /** @return Builder<Provider> */
    private function expiringWithin(int $days): Builder
    {
        return $this->current()->where('next_update_on', '>', $this->today)->where('next_update_on', '<=', $this->today->addDays($days));
    }

    private function renewedIn(IndicatorPeriod $period): int
    {
        return ProviderVersion::query()
            ->where('status', ProviderVersionStatus::Approved)
            ->whereBetween('approved_at', [$period->from, $period->to])
            ->whereHas('provider.linkages', fn (Builder $query) => $query->where('scope', $this->scope))
            ->distinct()->count('provider_id');
    }

    /**
     * @param  Builder<Provider>  $query
     * @return list<array{name: string, linkage_id: int|null, date: string, days: int}>
     */
    private function providerList(Builder $query): array
    {
        return array_values($query->with(['linkages' => fn ($linkages) => $linkages->where('scope', $this->scope)])->limit(self::LIST_LIMIT)->get()
            ->map(fn (Provider $provider): array => [
                'name' => $provider->name,
                'linkage_id' => $provider->linkages->first()?->id,
                'date' => (string) $provider->next_update_on?->format('Y-m-d'),
                'days' => (int) $this->today->diffInDays($provider->next_update_on ?? $this->today, false),
            ])->all());
    }

    /**
     * @param  Builder<ProviderVersion>  $query
     * @return list<array{name: string, linkage_id: int|null, status: string, days: int}>
     */
    private function versionList(Builder $query): array
    {
        return array_values($query->whereHas('provider.linkages', fn (Builder $linkages) => $linkages->where('scope', $this->scope))
            ->with(['provider.linkages' => fn ($linkages) => $linkages->where('scope', $this->scope)])
            ->limit(self::LIST_LIMIT)->get()
            ->map(fn (ProviderVersion $version): array => [
                'name' => $version->provider->name,
                'linkage_id' => $version->provider->linkages->first()?->id,
                'status' => $version->status->label(),
                'days' => (int) ($version->submitted_at ?? $version->created_at)->diffInDays($this->today),
            ])->all());
    }
}
