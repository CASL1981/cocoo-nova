<?php

namespace Modules\HumanResources\Providers;

use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Modules\HumanResources\App\Models\AcademicRecord;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\Evaluation;
use Modules\HumanResources\App\Models\EvaluationLevel;
use Modules\HumanResources\App\Models\FamilyMember;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Modules\HumanResources\App\Models\WorkExperience;
use Modules\HumanResources\App\Policies\AcademicRecordPolicy;
use Modules\HumanResources\App\Policies\ContractNoveltyPolicy;
use Modules\HumanResources\App\Policies\ContractPolicy;
use Modules\HumanResources\App\Policies\EmployeePolicy;
use Modules\HumanResources\App\Policies\EvaluationLevelPolicy;
use Modules\HumanResources\App\Policies\EvaluationPolicy;
use Modules\HumanResources\App\Policies\FamilyMemberPolicy;
use Modules\HumanResources\App\Policies\HrCharacteristicOptionPolicy;
use Modules\HumanResources\App\Policies\HrCharacteristicPolicy;
use Modules\HumanResources\App\Policies\WorkExperiencePolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

/**
 * Módulo de Talento Humano: características propias del área (cargos, tipos de contrato…),
 * separadas de las características generales de la aplicación, y más adelante empleados.
 */
class HumanResourcesServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'HumanResources';

    protected string $nameLower = 'humanresources';

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Páginas (pages.*) y componentes de clase del módulo.
        Livewire::addNamespace(
            namespace: 'humanresources',
            classNamespace: 'Modules\\HumanResources\\App\\Livewire',
            classPath: module_path('HumanResources', 'app/Livewire'),
            classViewPath: module_path('HumanResources', 'resources/views/livewire'),
        );

        // Registro explícito: el descubrimiento automático de Policies no cubre el namespace del módulo.
        Gate::policy(HrCharacteristic::class, HrCharacteristicPolicy::class);
        Gate::policy(HrCharacteristicOption::class, HrCharacteristicOptionPolicy::class);
        Gate::policy(Employee::class, EmployeePolicy::class);
        Gate::policy(FamilyMember::class, FamilyMemberPolicy::class);
        Gate::policy(WorkExperience::class, WorkExperiencePolicy::class);
        Gate::policy(AcademicRecord::class, AcademicRecordPolicy::class);
        Gate::policy(Evaluation::class, EvaluationPolicy::class);
        Gate::policy(EvaluationLevel::class, EvaluationLevelPolicy::class);
        Gate::policy(Contract::class, ContractPolicy::class);
        Gate::policy(ContractNovelty::class, ContractNoveltyPolicy::class);
    }
}
