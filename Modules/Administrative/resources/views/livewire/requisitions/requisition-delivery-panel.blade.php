@php $requisition = $this->requisition; @endphp
<div x-data id="requisition-delivery-panel">
    <x-document.lines title="Entrega" icon="bi-truck">
        <x-slot:actions>
            @if ($requisition->status->isManaged() && $this->items->contains(fn ($item) => $item->toProcureQuantity() > 0))
                @can('pettyCash', \Modules\Administrative\App\Models\PurchaseOrder::class)
                    <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="openPettyCash" id="requisition-petty-cash">
                        <i class="bi bi-cash-coin"></i> Compra por caja menor
                    </button>
                @endcan
            @endif
            @can('deliver', $requisition)
                <button type="button" class="btn btn-primary btn-sm" wire:click="openDelivery" id="requisition-deliver">
                    <i class="bi bi-truck"></i> Registrar entrega
                </button>
            @endcan
        </x-slot:actions>

        <x-slot:notice>
            <p class="small text-body-secondary mb-2">
                <strong>De inventario</strong> sale del kardex; <strong>a comprar</strong> se entrega cuando llegue (recepción de la orden de compra o compra por caja menor).
            </p>
        </x-slot:notice>

        <div class="table-responsive border rounded document-lines-table">
            <table class="table align-middle" id="requisition-delivery-lines">
                <thead>
                    <tr>
                        <th>Artículo</th>
                        <th class="col-fit text-end">Aprobada</th>
                        <th class="col-fit text-end">De inventario</th>
                        <th class="col-fit text-end">A comprar</th>
                        <th class="col-fit text-end">Comprado recibido</th>
                        <th class="col-fit text-end">Entregada</th>
                        <th class="col-fit text-end">No entregada</th>
                        <th class="col-fit">Estado</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->items as $item)
                        <tr wire:key="delivery-line-{{ $item->id }}">
                            <td>{{ $item->article?->name }} <span class="small text-body-secondary">· {{ $item->article?->unit }}</span></td>
                            <td class="text-end fw-semibold">{{ $item->approved_quantity }}</td>
                            <td class="text-end">{{ $item->stock_quantity }}</td>
                            <td class="text-end">{{ $item->purchase_quantity }}</td>
                            <td class="text-end">{{ $item->purchase_received_quantity }}</td>
                            <td class="text-end">{{ $item->delivered_quantity }}</td>
                            <td class="text-end">
                                {{ $item->not_delivered_quantity }}
                                @if ($item->not_delivered_reason)<div class="small text-body-secondary">{{ $item->not_delivered_reason }}</div>@endif
                            </td>
                            <td>@if ($item->delivery_status)<span class="badge {{ $item->delivery_status->badgeClass() }}">{{ $item->delivery_status->label() }}</span>@endif</td>
                        </tr>
                    @empty
                        <x-document.empty-row :colspan="8" text="Sin artículos aprobados" />
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-document.lines>

    <div class="card mt-4" id="requisition-deliveries">
        <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-box-seam me-1"></i> Entregas y recibido</h5></div>
        <div class="card-body">
            @forelse ($this->deliveries as $delivery)
                <div class="border rounded p-3 mb-3" wire:key="delivery-{{ $delivery->id }}">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                        <div>
                            <strong>Entrega del {{ $delivery->delivered_on->format('d/m/Y') }}</strong>
                            @if ($delivery->creator)<span class="small text-body-secondary"> · registró {{ $delivery->creator->fullName() }}</span>@endif
                            <ul class="small mb-1 mt-1">
                                @foreach ($delivery->items as $line)
                                    <li wire:key="delivery-{{ $delivery->id }}-line-{{ $line->id }}">{{ $line->quantity }} × {{ $line->requisitionItem?->article?->name }}</li>
                                @endforeach
                            </ul>
                            @if ($delivery->observations)<div class="small text-body-secondary">{{ $delivery->observations }}</div>@endif
                        </div>
                        <div class="text-end">
                            @if ($delivery->isReceived())
                                <span @class(['badge', 'bg-danger' => $delivery->receipt_issue, 'bg-success' => ! $delivery->receipt_issue])>
                                    {{ $delivery->receipt_issue ? 'Recibido con novedad' : 'Recibido' }}
                                </span>
                                <div class="small text-body-secondary mt-1">
                                    {{ $delivery->received_at?->format('d/m/Y H:i') }} · {{ $delivery->receiver?->fullName() }}
                                    @if ($delivery->received_on_behalf) (por el empleado) @endif
                                </div>
                                @if ($delivery->receipt_issue)<div class="small"><strong>{{ $delivery->receipt_issue }}</strong></div>@endif
                                @if ($delivery->receipt_observations)<div class="small text-body-secondary">{{ $delivery->receipt_observations }}</div>@endif
                            @else
                                <span class="badge bg-warning text-dark">Sin confirmar</span>
                                <div class="d-flex gap-2 mt-2 justify-content-end flex-wrap">
                                    @can('confirmReceipt', $requisition)
                                        <button type="button" class="btn btn-outline-danger btn-sm" wire:click="openReceipt({{ $delivery->id }})" id="delivery-issue-{{ $delivery->id }}">
                                            <i class="bi bi-exclamation-triangle"></i> Recibido con novedad
                                        </button>
                                        <button type="button" class="btn btn-success btn-sm" id="delivery-confirm-{{ $delivery->id }}"
                                                x-on:click="confirmAction({ title: 'Confirmar recibido', text: 'Confirmas que recibiste los artículos de esta entrega completos y en buen estado.', icon: 'question', confirmButtonText: 'Sí, lo recibí' }).then(() => $wire.confirmReceipt({{ $delivery->id }})).catch(() => {})">
                                            <i class="bi bi-check2-circle"></i> Confirmar recibido
                                        </button>
                                    @elsecan('manage', \Modules\Administrative\App\Models\Requisition::class)
                                        <button type="button" class="btn btn-outline-primary btn-sm" wire:click="openReceipt({{ $delivery->id }}, true)" id="delivery-on-behalf-{{ $delivery->id }}">
                                            <i class="bi bi-person-check"></i> Registrar recibido por el empleado
                                        </button>
                                    @endcan
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <p class="text-muted small mb-0">Aún no hay entregas.</p>
            @endforelse
        </div>
    </div>

    <x-modal wire-model="showDelivery" title="Registrar entrega" :subtitle="'Requisición '.$requisition->number()" icon="bi-truck" size="lg">
        <div class="modal-body">
            @error('lines')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
            <p class="small text-body-secondary">
                Cantidad que entregas de lo <strong>disponible</strong> (inventario y lo comprado que ya llegó; los artículos de kardex se descuentan del inventario). Con <strong>motivo</strong>, lo que falte de la línea queda "No entregado".
                @if ($this->singleDelivery()) <strong>Una sola entrega:</strong> lo que no entregues de inventario necesita motivo. @endif
            </p>
            <div class="table-responsive border rounded document-lines-table mb-3">
                <table class="table align-middle mb-0" id="delivery-lines">
                    <thead>
                        <tr><th>Artículo</th><th class="col-fit text-end">Disponible</th><th class="col-fit text-end">Por comprar</th><th class="col-fit">Entregar</th><th>Motivo de no entrega</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($this->items->filter(fn ($item) => isset($lines[$item->id])) as $item)
                            <tr wire:key="delivery-form-{{ $item->id }}">
                                <td>{{ $item->article?->name }} <span class="small text-body-secondary">· {{ $item->article?->unit }}</span></td>
                                <td class="text-end">{{ $item->deliverableQuantity() }}</td>
                                <td class="text-end">{{ $item->toProcureQuantity() }}</td>
                                <td style="width: 8rem">
                                    <input type="number" min="0" max="{{ $item->deliverableQuantity() }}" wire:model="lines.{{ $item->id }}.quantity"
                                           id="delivery-quantity-{{ $item->id }}" aria-label="Cantidad entregada de {{ $item->article?->name }}" @disabled($item->deliverableQuantity() === 0)
                                           @class(['form-control form-control-sm text-end', 'is-invalid' => $errors->has('lines.'.$item->id.'.quantity')])>
                                    @error('lines.'.$item->id.'.quantity')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </td>
                                <td style="min-width: 12rem">
                                    <select wire:model="lines.{{ $item->id }}.reason" id="delivery-reason-{{ $item->id }}" aria-label="Motivo de no entrega de {{ $item->article?->name }}"
                                            @class(['form-select form-select-sm', 'is-invalid' => $errors->has('lines.'.$item->id.'.reason')])>
                                        <option value="">—</option>
                                        @foreach ($reasonOptions as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('lines.'.$item->id.'.reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <x-forms.input name="deliveredOn" id="delivery-date" label="Fecha de entrega" type="date" required />
                </div>
                <div class="col-md-8">
                    <x-forms.input name="deliveryObservations" id="delivery-observations" label="Observación" maxlength="1000" hint="Ej. transportador o número de guía." />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="saveDelivery" submit-label="Registrar entrega" submit-icon="bi-truck" />
        </x-slot:footer>
    </x-modal>

    <x-modal wire-model="showPettyCash" title="Compra por caja menor" :subtitle="'Requisición '.$requisition->number().' · lo que falta por comprar'" icon="bi-cash-coin" size="lg">
        <div class="modal-body">
            @error('lines')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
            <p class="small text-body-secondary">Para lo que no llegó con la orden de compra (o no se pidió) y se compró sin orden. Los artículos de kardex entran al inventario y todo queda listo para entregar.</p>
            <div class="table-responsive border rounded document-lines-table mb-3">
                <table class="table align-middle mb-0" id="petty-cash-lines">
                    <thead><tr><th>Artículo</th><th class="col-fit text-end">Disponible para caja menor</th><th class="col-fit">Comprado</th></tr></thead>
                    <tbody>
                        @foreach ($this->items->filter(fn ($item) => isset($pettyCash[$item->id])) as $item)
                            <tr wire:key="petty-cash-{{ $item->id }}">
                                <td>{{ $item->article?->name }} <span class="small text-body-secondary">· {{ $item->article?->unit }}</span></td>
                                <td class="text-end">{{ $this->pettyCashAvailable[$item->id] ?? 0 }}</td>
                                <td style="width: 8rem">
                                    <input type="number" min="0" max="{{ $this->pettyCashAvailable[$item->id] ?? 0 }}" wire:model="pettyCash.{{ $item->id }}" id="petty-cash-{{ $item->id }}"
                                           aria-label="Cantidad comprada de {{ $item->article?->name }}" @class(['form-control form-control-sm text-end', 'is-invalid' => $errors->has('pettyCash.'.$item->id)])>
                                    @error('pettyCash.'.$item->id)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="row g-3">
                <div class="col-md-4"><x-forms.input name="pettyCashDate" id="petty-cash-date" label="Fecha de compra" type="date" required /></div>
                <div class="col-md-4"><x-forms.input name="pettyCashDocument" id="petty-cash-document" label="Factura o recibo" maxlength="50" required /></div>
                <div class="col-md-4"><x-forms.money name="pettyCashAmount" id="petty-cash-amount" label="Valor pagado" required /></div>
                <div class="col-12"><x-forms.input name="pettyCashObservations" id="petty-cash-observations" label="Observación" maxlength="1000" hint="Ej. dónde se compró." /></div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="savePettyCash" submit-label="Registrar compra" submit-icon="bi-cash-coin" />
        </x-slot:footer>
    </x-modal>

    <x-modal wire-model="showReceipt" :title="$receiptOnBehalf ? 'Registrar recibido por el empleado' : 'Recibido con novedad'"
             :subtitle="$receiptOnBehalf ? 'Queda en el historial con tu nombre y la observación' : 'Administrativa recibirá el aviso'" icon="bi-box-seam" size="md">
        <div class="modal-body">
            <x-forms.select name="receiptIssue" id="receipt-issue" label="Novedad" :options="$issueOptions"
                            :placeholder="$receiptOnBehalf ? 'Sin novedad' : 'Elige la novedad'" :required="! $receiptOnBehalf" />
            <div class="mt-3">
                <x-forms.textarea name="receiptObservations" id="receipt-observations" label="Observación" rows="3" required
                                  :hint="$receiptOnBehalf ? 'Por qué lo registras tú (ej. el empleado está de vacaciones y la sede confirmó por teléfono).' : 'Describe la novedad.'" />
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="saveReceipt" submit-label="Guardar recibido" submit-icon="bi-check2" />
        </x-slot:footer>
    </x-modal>
</div>
