<?php

use App\Exports\GenericExport;
use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Livewire\Concerns\SearchesActiveUsers;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Administrative\App\Actions\RegisterKardexMovement;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Livewire\Forms\KardexMovementForm;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\KardexMovement;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Kardex de un artículo de inventario propio: la hoja física (Fecha, Entradas, Salidas, Saldo,
 * Observación, Recibe) con el registro de entradas, salidas, ajustes, saldo inicial y anulaciones.
 */
new #[Layout('layouts.app')] #[Title('Kardex del artículo')] class extends Component
{
    use ManagesModal, Notifies, SearchesActiveUsers, WithPagination;

    #[Locked]
    public int $articleId;

    public KardexMovementForm $form;

    public function mount(Article $article): void
    {
        Gate::authorize('viewAny', KardexMovement::class);
        abort_unless($article->is_stocked, 404);

        $this->articleId = $article->id;
    }

    #[Computed]
    public function article(): Article
    {
        return Article::query()->findOrFail($this->articleId);
    }

    /** Movimientos del más reciente al más antiguo. */
    #[Computed]
    public function movements(): LengthAwarePaginator
    {
        return $this->article->kardexMovements()
            ->with(['receiver:id,name,lastname', 'creator:id,name,lastname', 'voidingMovement:id,voided_movement_id', 'voidedMovement:id,moved_on'])
            ->orderByDesc('moved_on')->orderByDesc('id')
            ->paginate(25);
    }

    /** Aún sin movimientos: se ofrece el saldo inicial en lugar de entrada/salida/ajuste. */
    #[Computed]
    public function hasMovements(): bool
    {
        return $this->article->kardexMovements()->exists();
    }

    public function openMovement(string $type): void
    {
        Gate::authorize('create', KardexMovement::class);
        $movementType = KardexMovementType::from($type);
        abort_if($movementType === KardexMovementType::Void, 404);

        $this->openModal();
        $this->form->start($movementType);
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->reset('userSearch');
        $this->resetErrorBag();
    }

    public function selectUser(string $id): void
    {
        $user = User::find((int) $id, ['id', 'name', 'lastname', 'identification']);
        $this->form->received_by = $user?->id;
        $this->userSearch = $user ? self::userLabel($user) : '';
    }

    public function saveMovement(RegisterKardexMovement $register): void
    {
        Gate::authorize('create', KardexMovement::class);
        $data = $this->form->payload();

        try {
            $register->execute($this->article, $data['type'], $data['quantity'], $data['moved_on'], $data['observations'], $data['received_by']);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(in_array($field, ['moved_on', 'quantity', 'received_by', 'observations'], true) ? "form.{$field}" : 'form.quantity', $messages[0]);
            }

            return;
        }

        $this->toastSuccess($data['type']->label().' registrada');
        $this->closeModal();
        $this->refreshKardex();
    }

    public function voidMovement(int $movementId, RegisterKardexMovement $register): void
    {
        $movement = KardexMovement::query()->where('article_id', $this->articleId)->findOrFail($movementId);
        Gate::authorize('void', $movement);

        try {
            $register->void($movement);
        } catch (ValidationException $e) {
            $this->toastError(collect($e->errors())->flatten()->first() ?? 'No se pudo anular el movimiento.');

            return;
        }

        $this->toastSuccess('Movimiento anulado');
        $this->refreshKardex();
    }

    public function export(): BinaryFileResponse
    {
        Gate::authorize('viewAny', KardexMovement::class);

        $export = new GenericExport(
            query: $this->article->kardexMovements()->getQuery()->with(['receiver:id,name,lastname', 'creator:id,name,lastname'])
                ->orderBy('moved_on')->orderBy('id'),
            headings: ['Fecha', 'Tipo', 'Entradas', 'Salidas', 'Saldo', 'Observación', 'Recibe', 'Registró'],
            mapRow: fn (Model $row) => $this->exportRow($row),
        );

        return Excel::download($export, 'kardex-'.$this->article->code.'-'.now()->format('Y-m-d_His').'.xlsx');
    }

    /**
     * @param  KardexMovement  $row
     * @return list<mixed>
     */
    private function exportRow(Model $row): array
    {
        return [
            $row->moved_on->format('d/m/Y'), $row->type->label(), $row->inQuantity(), $row->outQuantity(), $row->balance,
            $row->observations, $row->receiver?->fullName(), $row->creator?->fullName(),
        ];
    }

    private function refreshKardex(): void
    {
        unset($this->article, $this->movements, $this->hasMovements);
    }
};
?>

@php $article = $this->article; @endphp
<div x-data>
    <x-document.header :title="$article->name" icon="bi-journal-text" :subtitle="$article->code.' · '.$article->unit"
                       :status="$article->needsRestock() ? 'Por reponer' : null" status-class="bg-danger" :back="route('kardex.index')">
        <x-slot:actions>
            <button type="button" wire:click="export" class="btn btn-outline-success btn-sm" id="kardex-export">
                <i class="bi bi-file-earmark-excel"></i> Exportar
            </button>
        </x-slot:actions>

        <x-document.section title="Existencias" icon="bi-box-seam">
            <x-document.field label="Saldo actual" :value="number_format($article->stock_quantity, 0, ',', '.')" />
            <x-document.field label="Stock mínimo" :value="$article->min_stock !== null ? number_format($article->min_stock, 0, ',', '.') : 'Sin mínimo'" />
        </x-document.section>
        <x-document.section title="Artículo" icon="bi-basket">
            <x-document.field label="Categoría" :value="$article->category" />
            <x-document.field label="Marca" :value="$article->brand" />
        </x-document.section>
    </x-document.header>

    <x-document.lines title="Movimientos" icon="bi-arrow-left-right">
        <x-slot:actions>
            @can('create', KardexMovement::class)
                @if ($this->hasMovements)
                    <button type="button" wire:click="openMovement('entry')" class="btn btn-success btn-sm" id="kardex-entry">
                        <i class="bi bi-box-arrow-in-down"></i> Entrada
                    </button>
                    <button type="button" wire:click="openMovement('exit')" class="btn btn-primary btn-sm" id="kardex-exit">
                        <i class="bi bi-box-arrow-up"></i> Salida
                    </button>
                    <button type="button" wire:click="openMovement('adjustment')" class="btn btn-outline-warning btn-sm" id="kardex-adjustment">
                        <i class="bi bi-sliders"></i> Ajuste
                    </button>
                @else
                    <button type="button" wire:click="openMovement('opening')" class="btn btn-primary btn-sm" id="kardex-opening">
                        <i class="bi bi-flag"></i> Saldo inicial
                    </button>
                @endif
            @endcan
        </x-slot:actions>

        <div class="table-responsive border rounded document-lines-table" wire:loading.class="opacity-50" wire:target="saveMovement,voidMovement">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th class="col-fit">Fecha</th>
                    <th class="col-fit">Tipo</th>
                    <th class="col-fit text-end">Entradas</th>
                    <th class="col-fit text-end">Salidas</th>
                    <th class="col-fit text-end">Saldo</th>
                    <th>Observación</th>
                    <th>Recibe</th>
                    <th>Registró</th>
                    <th class="col-fit text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->movements as $movement)
                    <tr wire:key="kardex-movement-{{ $movement->id }}" @class(['text-body-secondary text-decoration-line-through' => $movement->voidingMovement])>
                        <td class="text-nowrap">{{ $movement->moved_on->format('d/m/Y') }}</td>
                        <td><span class="badge {{ $movement->type->badgeClass() }}">{{ $movement->type->label() }}</span></td>
                        <td class="text-end">{{ $movement->inQuantity() !== null ? number_format($movement->inQuantity(), 0, ',', '.') : '' }}</td>
                        <td class="text-end">{{ $movement->outQuantity() !== null ? number_format($movement->outQuantity(), 0, ',', '.') : '' }}</td>
                        <td class="text-end fw-semibold">{{ number_format($movement->balance, 0, ',', '.') }}</td>
                        <td>{{ $movement->observations }}</td>
                        <td>{{ $movement->receiver?->fullName() }}</td>
                        <td class="small">{{ $movement->creator?->fullName() }}</td>
                        <td class="text-end">
                            @can('void', $movement)
                                <x-tooltip text="Anular (registra el movimiento contrario)">
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-table-icon" aria-label="Anular movimiento"
                                            x-on:click="confirmAction({ title: 'Anular movimiento', text: 'Se registrará hoy el movimiento contrario. El original queda tachado.' }).then(() => $wire.voidMovement({{ $movement->id }})).catch(() => {})">
                                        <i class="bi bi-x-circle"></i>
                                    </button>
                                </x-tooltip>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <x-document.empty-row colspan="9" text="El artículo aún no tiene movimientos" hint="Empieza registrando su saldo inicial." />
                @endforelse
            </tbody>
        </table>
        </div>
        <div class="mt-2">{{ $this->movements->links() }}</div>
    </x-document.lines>

    @php
        $type = \Modules\Administrative\App\Enums\KardexMovementType::tryFrom($form->type);
    @endphp
    <x-modal wire-model="show" :title="($type?->label() ?? 'Movimiento').' de kardex'" :subtitle="$article->name" icon="bi-journal-plus" size="md">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <x-forms.input name="form.moved_on" id="kardex-moved-on" label="Fecha" type="date" required
                                   hint="No anterior al último movimiento." />
                </div>
                @if ($type === \Modules\Administrative\App\Enums\KardexMovementType::Adjustment)
                    <div class="col-md-6">
                        <x-forms.select name="form.direction" id="kardex-direction" label="El ajuste" required
                                        :options="['increase' => 'Suma al saldo', 'decrease' => 'Resta del saldo']" />
                    </div>
                @endif
                <div class="col-md-6">
                    <x-forms.input name="form.quantity" id="kardex-quantity" label="Cantidad" type="number" min="0" required
                                   :hint="'Saldo actual: '.number_format($article->stock_quantity, 0, ',', '.')" />
                </div>
                @if ($type === \Modules\Administrative\App\Enums\KardexMovementType::Exit)
                    <div class="col-12">
                        <x-forms.search-select name="form.received_by" id="kardex-received-by" label="Recibe" required search="userSearch"
                                               select="selectUser" :results="$this->userResults" placeholder="Buscar usuario por nombre o identificación" />
                    </div>
                @endif
                <div class="col-12">
                    <x-forms.input name="form.observations" id="kardex-observations" label="Observación" maxlength="255"
                                   :required="$type === \Modules\Administrative\App\Enums\KardexMovementType::Adjustment"
                                   hint="Ej. Pedido de papelería de septiembre." />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="saveMovement" submit-label="Registrar" />
        </x-slot:footer>
    </x-modal>
</div>
