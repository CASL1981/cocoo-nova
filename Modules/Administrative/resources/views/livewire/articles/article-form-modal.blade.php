<div>
    <x-modal wire-model="show" :title="$form->article ? 'Editar artículo' : 'Agregar artículo'"
             :subtitle="$form->article ? $form->article->code : 'Aseo, papelería y cafetería'" icon="bi-basket" size="lg">
        <div class="modal-body">
            <x-forms.section title="Artículo" icon="bi-basket">
                <div class="col-md-8">
                    <x-forms.input name="form.name" id="article-name" label="Nombre" required maxlength="150" autocomplete="off"
                                   class="text-uppercase" hint="Se guarda en mayúscula." />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.brand" id="article-brand" label="Marca" maxlength="100" autocomplete="off" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.category" id="article-category" label="Categoría" required
                                    :options="$this->categoryOptions" placeholder="Seleccione…" />
                </div>
                <div class="col-md-4">
                    <x-forms.searchable-select name="form.unit" id="article-unit" label="Unidad" required
                                               :options="$this->unitOptions" placeholder="Seleccione…" />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.max_request_quantity" id="article-max-quantity" label="Cantidad máxima por mes"
                                   type="number" min="1" hint="En una requisición bimestral se permite el doble. Vacío = sin tope." />
                </div>
                <div class="col-12">
                    <x-forms.textarea name="form.description" id="article-description" label="Descripción" rows="2"
                                      hint="Lo que el empleado debe saber al pedirlo (ej. colores disponibles)." />
                </div>
            </x-forms.section>

            <x-forms.section title="Abastecimiento" icon="bi-truck">
                <div class="col-md-8">
                    <x-forms.searchable-select name="form.preferred_provider_id" id="article-provider" label="Proveedor" required
                                               :options="$this->providerOptions" placeholder="Seleccione…" />
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <x-forms.checkbox name="form.is_stocked" id="article-is-stocked" label="Inventario propio (kardex)" model-modifier="live"
                                      hint="Se entrega desde existencias en lugar de comprarse." />
                </div>
                @if ($form->is_stocked)
                    <div class="col-md-4">
                        <x-forms.input name="form.min_stock" id="article-min-stock" label="Stock mínimo" type="number" min="0"
                                       hint="Con el saldo en este valor o menos, el kardex avisa que hay que reponer." />
                    </div>
                @endif
            </x-forms.section>

            <x-forms.section title="Foto" icon="bi-image">
                <div class="col-md-8">
                    <x-forms.field id="article-image" name="image" label="Foto" hint="PNG, JPG o WEBP, máximo 1 MB.">
                        <input id="article-image" type="file" wire:model="image" accept="image/png,image/jpeg,image/webp"
                               @class(['form-control', 'is-invalid' => $errors->has('image')])>
                    </x-forms.field>
                    @if ($form->article?->image_path && ! $image)
                        <div class="form-check mt-2">
                            <input id="article-remove-image" type="checkbox" wire:model="removeImage" class="form-check-input">
                            <label for="article-remove-image" class="form-check-label">Quitar la foto actual</label>
                        </div>
                    @endif
                </div>
                <div class="col-md-4 text-center">
                    @if ($image && $image->isPreviewable())
                        <img src="{{ $image->temporaryUrl() }}" alt="Vista previa de la foto" class="article-photo">
                    @elseif ($form->article?->imageUrl())
                        <img src="{{ $form->article->imageUrl() }}" alt="Foto de {{ $form->article->name }}" class="article-photo">
                    @else
                        <div class="article-photo article-photo-empty"><i class="bi bi-image" aria-hidden="true"></i></div>
                    @endif
                </div>
            </x-forms.section>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions target="save,image" />
        </x-slot:footer>
    </x-modal>
</div>
