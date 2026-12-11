<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Imports;

use App\Contracts\RowImporter;
use App\Enums\ServicePointStatus;
use App\Models\ServicePoint;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Pharmacy\App\Actions\SavePendingItem;
use Modules\Pharmacy\App\Models\Pending;
use Modules\Pharmacy\App\Models\PendingItem;
use Modules\Shopping\App\Enums\ProductStatus;
use Modules\Shopping\App\Models\Product;

/**
 * Importación de ítems de pendientes desde Excel/CSV.
 *
 * Formato del archivo base (doc/detallepedido.xlsx): item, idpendiente,
 * nombreproducto, marca, centrocosto, cantidad.
 *
 * Transformación de cada columna al ítem guardado:
 * - item: código del producto en el catálogo (shopping_products.item) → product_id y snapshot
 *   (product_name, generic_code, generic_name) que copia SavePendingItem.
 * - idpendiente: número (id) del pendiente destino; no se guarda, elige el encabezado.
 * - nombreproducto: solo informativo (el nombre sale del catálogo).
 * - marca → brand (opcional).
 * - centrocosto → destination_code (código de sede activa).
 * - cantidad → quantity (entero 1..9.999.999).
 * Ej.: fila "12345 | 87 | ACETAMINOFEN 500MG | MK | 3 | 20" crea en el pendiente 87 un
 * ítem del producto 12345 para la sede 3 con 20 unidades.
 *
 * Dos modos:
 * - Pendiente fijo (pantalla de detalle): idpendiente debe ser el pendiente abierto.
 * - Varios pendientes (listado, solo Oficina Principal): cada fila va al pendiente de
 *   su idpendiente, que debe existir, estar activo y permitir agregar ítems al usuario.
 *
 * - Solo crea: cada fila es un ítem nuevo guardado con SavePendingItem
 *   (snapshot del producto y Agotado automático si su genérico tiene circular activa).
 * - item es el ítem del catálogo (shopping_products.item, producto activo);
 *   nombreproducto es informativo y no se guarda.
 * - Un genérico no se repite en un pendiente para el mismo C.C., ni contra los ítems
 *   ya registrados ni entre filas del archivo.
 *
 * Lo usan la página pharmacy::pages.pending-show (pendiente fijo) y el componente
 * PendingItemsImport del listado (varios pendientes). Lo ejecuta ImportRows "todo o
 * nada": si una fila falla no se guarda ninguna.
 */
final class PendingItemImporter implements RowImporter
{
    /** @var array<string, Product|null> Productos activos por ítem, consultados una vez por valor. */
    private array $products = [];

    /** @var array<string, Pending|null> Pendientes por número; null si no existe o no se le pueden agregar ítems. */
    private array $pendings = [];

    /** @var array<int, array<string, true>> Genérico + C.C. ya registrados, por pendiente. */
    private array $registered = [];

    /** @var array<string, true> Pendiente + genérico + C.C. de las filas del archivo ya validadas. */
    private array $seenInFile = [];

    // Las cuatro propiedades anteriores son cachés de la importación en curso: evitan
    // repetir la misma consulta en cada fila de un archivo grande.

    /**
     * @param  Pending|null  $pending  Pendiente abierto; null importa a varios pendientes (Oficina Principal).
     * @param  User  $actor  Usuario que importa: define el alcance de sedes y los permisos por pendiente.
     */
    public function __construct(
        private readonly ?Pending $pending,
        private readonly User $actor,
        private readonly SavePendingItem $savePendingItem = new SavePendingItem,
    ) {}

    public function modelClass(): string
    {
        return PendingItem::class;
    }

    public function columns(): array
    {
        return [
            'item' => 'Ítem',
            'idpendiente' => 'N° pendiente',
            'nombreproducto' => 'Nombre del producto',
            'marca' => 'Marca',
            'centrocosto' => 'C.C.',
            'cantidad' => 'Cantidad',
        ];
    }

    /** Sin clave de upsert: cada fila crea un ítem nuevo, nunca actualiza uno existente. */
    public function key(): ?string
    {
        return null;
    }

    /**
     * Reglas por fila. Las de centrocosto incluyen dos reglas de fila completa
     * (rowRule): alcance de sede y genérico no repetido, que necesitan ver item e
     * idpendiente de la misma fila.
     */
    public function rules(): array
    {
        // Las reglas se arman una vez por importación: se reinicia el control de repetidos del archivo.
        $this->seenInFile = [];

        return [
            'item' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->product((string) $value) === null) {
                    $fail('El ítem no existe en el catálogo o no está activo.');
                }
            }],
            // Pendiente fijo: debe coincidir con el abierto. Varios: debe existir y admitir ítems del usuario.
            'idpendiente' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->pending !== null && (string) $value !== (string) $this->pending->id) {
                    $fail("El N° pendiente debe ser {$this->pending->id} (el pendiente abierto).");
                } elseif ($this->pending === null && $this->targetPending((string) $value) === null) {
                    $fail("El pendiente {$value} no existe, no está activo o no tiene permiso para agregarle ítems.");
                }
            }],
            'nombreproducto' => ['nullable', 'string', 'max:255'],
            'marca' => ['nullable', 'string', 'max:255'],
            'centrocosto' => [
                'required', 'string', 'max:20',
                Rule::exists(ServicePoint::class, 'code')->whereNull('deleted_at')->where('status', ServicePointStatus::Active->value),
                $this->rowRule(fn (array $row, Closure $fail) => $this->checkDestinationScope($row, $fail)),
                $this->rowRule(fn (array $row, Closure $fail) => $this->checkUniqueGeneric($row, $fail)),
            ],
            'cantidad' => ['required', 'integer', 'min:1', 'max:9999999'],
        ];
    }

    /** Sin normalización propia: ImportRows ya recorta textos y pasa los números a texto. */
    public function prepare(array $row): array
    {
        return $row;
    }

    /**
     * Crea el ítem con SavePendingItem, que copia el snapshot del producto y lo deja
     * Agotado (con su circular) si el genérico tiene un agotado activo; si no, Sin revisión.
     */
    public function save(array $data, ?Model $existing): void
    {
        $product = $this->product((string) $data['item']);
        /** @var Pending $pending Validado en rules(). */
        $pending = $this->pending ?? $this->targetPending((string) $data['idpendiente']);

        $this->savePendingItem->execute([
            'product_id' => $product?->id,
            'brand' => $data['marca'] ?? null,
            'quantity' => (int) $data['cantidad'],
            'destination_code' => $data['centrocosto'],
        ], $pending);
    }

    /**
     * Producto activo (no eliminado) del catálogo con ese código de ítem, o null.
     * Se guarda en caché también el null para no repetir la consulta.
     */
    private function product(string $item): ?Product
    {
        if (! array_key_exists($item, $this->products)) {
            $this->products[$item] = Product::query()
                ->where('item', $item)
                ->where('status', ProductStatus::Active)
                ->first(['id', 'item', 'generic_name', 'generic_code']);
        }

        return $this->products[$item];
    }

    /**
     * Pendiente de la fila: el abierto o, en modo varios pendientes, el del número indicado
     * si el usuario puede agregarle ítems (activo, permiso y sede; PendingItemPolicy::create).
     */
    private function targetPending(string $id): ?Pending
    {
        if ($this->pending !== null) {
            return $this->pending;
        }

        if (! array_key_exists($id, $this->pendings)) {
            $pending = ctype_digit($id) ? Pending::query()->with('destination:id,code')->find((int) $id) : null;

            $this->pendings[$id] = $pending !== null && Gate::forUser($this->actor)->allows('create', [PendingItem::class, $pending])
                ? $pending
                : null;
        }

        return $this->pendings[$id];
    }

    /**
     * Regla con acceso a la fila completa (necesita el ítem y el pendiente de la fila).
     * Laravel entrega la fila con setData() antes de validar cada una.
     *
     * @param  Closure(array<string, mixed>, Closure): void  $check
     */
    private function rowRule(Closure $check): ValidationRule
    {
        return new class($check) implements DataAwareRule, ValidationRule
        {
            /** @var array<string, mixed> */
            private array $data = [];

            public function __construct(private readonly Closure $check) {}

            /** @param  array<string, mixed>  $data */
            public function setData(array $data): static
            {
                $this->data = $data;

                return $this;
            }

            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                ($this->check)($this->data, $fail);
            }
        };
    }

    /**
     * Oficina Principal registra cualquier sede; el resto, solo el destino del pendiente.
     *
     * @param  array<string, mixed>  $row
     */
    private function checkDestinationScope(array $row, Closure $fail): void
    {
        $pending = $this->targetPending((string) ($row['idpendiente'] ?? ''));

        if ($pending === null || $this->actor->worksAtHeadquarters()) {
            return;
        }

        if ((string) $row['centrocosto'] !== (string) $pending->loadMissing('destination')->destination?->code) {
            $fail('Solo Oficina Principal puede registrar un C.C. distinto al del pendiente.');
        }
    }

    /**
     * Rechaza la fila si su genérico (nombre + código) ya está en el pendiente para el
     * mismo C.C., o si otra fila anterior del archivo lo trae para el mismo pendiente y C.C.
     * La primera aparición en el archivo queda registrada y las siguientes fallan.
     *
     * @param  array<string, mixed>  $row
     */
    private function checkUniqueGeneric(array $row, Closure $fail): void
    {
        $product = $this->product((string) ($row['item'] ?? ''));
        $pending = $this->targetPending((string) ($row['idpendiente'] ?? ''));

        if ($product === null || $pending === null) {
            return;
        }

        $key = $this->genericKey($product->generic_name, $product->generic_code, (string) $row['centrocosto']);
        $fileKey = "{$pending->id}|{$key}";

        if (isset($this->registeredGenerics($pending)[$key])) {
            $fail("El producto ya está registrado en el pendiente {$pending->id} para el mismo C.C.");
        } elseif (isset($this->seenInFile[$fileKey])) {
            $fail("El producto está repetido en otra fila del archivo para el pendiente {$pending->id} y el mismo C.C.");
        } else {
            $this->seenInFile[$fileKey] = true;
        }
    }

    /**
     * Claves genérico + C.C. de los ítems ya guardados en el pendiente (consulta única por pendiente).
     *
     * @return array<string, true>
     */
    private function registeredGenerics(Pending $pending): array
    {
        return $this->registered[$pending->id] ??= $pending->items()
            ->get(['generic_name', 'generic_code', 'destination_code'])
            ->mapWithKeys(fn (PendingItem $item) => [$this->genericKey($item->generic_name, $item->generic_code, $item->destination_code) => true])
            ->all();
    }

    /**
     * Clave de comparación sin distinguir mayúsculas: "nombre|código|C.C.".
     * Ej.: ("Acetaminofen", "G001", "3") → "acetaminofen|g001|3".
     */
    private function genericKey(?string $name, ?string $code, string $destination): string
    {
        return mb_strtolower("{$name}|{$code}|{$destination}");
    }
}
