<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\Articles;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Modules\Administrative\App\Actions\SaveArticle;
use Modules\Administrative\App\Livewire\Forms\ArticleForm;
use Modules\Administrative\App\Models\Article;
use Throwable;

/**
 * Modal de creación y edición de artículos administrativos (papelería, aseo, cafetería), con su foto.
 *
 * Escucha `open-article-create` y `open-article-edit` (los emite el listado de Artículos) y, al
 * guardar, emite `article-saved` para que el listado se refresque. Toda la regla de negocio
 * (código consecutivo ART-0001, nombre en mayúscula, foto en el disco public) vive en SaveArticle.
 */
final class ArticleFormModal extends Component
{
    use ManagesModal, Notifies, WithFileUploads;

    public ArticleForm $form;

    // Foto nueva (temporal hasta guardar) y bandera para quitar la actual.
    // Por defecto: sin foto nueva y sin quitar la existente (editar no toca la foto).
    public ?TemporaryUploadedFile $image = null;

    public bool $removeImage = false;

    /**
     * Abre el modal vacío para crear un artículo.
     * Autoriza la habilidad `create` (permiso `supply-articles-create`).
     */
    #[On('open-article-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', Article::class);
        $this->openModal();
    }

    /**
     * Abre el modal con los datos del artículo a editar.
     * Autoriza `update` sobre el artículo (permiso `supply-articles-update`).
     *
     * @param  int  $articleId  Id del artículo, enviado por el listado en el evento.
     */
    #[On('open-article-edit')]
    public function openEdit(int $articleId): void
    {
        $article = Article::findOrFail($articleId);
        Gate::authorize('update', $article);

        // El modal se abre (y resetea) antes de poblar el formulario (lección #3).
        $this->openModal();
        $this->form->setArticle($article);
    }

    /**
     * Limpia formulario, foto temporal, bandera de quitar foto y errores al abrir o cerrar el modal.
     */
    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->reset('image', 'removeImage');
        $this->resetErrorBag();
    }

    /**
     * Categorías de la característica `supply_article_category` (activas), más la ya guardada en el
     * artículo aunque se haya inactivado, para no perder el valor al editar.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function categoryOptions(): array
    {
        return Article::categoryOptions($this->form->article?->category);
    }

    /**
     * Unidades de la característica `supply_article_unit` (activas), más la ya guardada.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function unitOptions(): array
    {
        return Article::unitOptions($this->form->article?->unit);
    }

    /**
     * Proveedores con vinculación administrativa activa (id => nombre), más el preferido ya guardado.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function providerOptions(): array
    {
        return Article::providerOptions($this->form->article?->preferred_provider_id);
    }

    /**
     * Valida y guarda el artículo (nuevo o en edición) con su foto.
     *
     * Vuelve a autorizar en el servidor (`update` o `create`) porque la acción puede invocarse sin
     * pasar por openCreate/openEdit. La foto es opcional: PNG, JPG o WEBP de máximo 1 MB (1024 KB).
     * Los errores de negocio de SaveArticle (ValidationException) se muestran bajo cada campo del
     * formulario; cualquier otro fallo se registra en el log y se informa con un toast.
     */
    public function save(SaveArticle $saveArticle): void
    {
        $article = $this->form->article;
        $article ? Gate::authorize('update', $article) : Gate::authorize('create', Article::class);

        $data = $this->form->payload();
        $this->validate(['image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024']], [], ['image' => 'foto']);

        try {
            $saveArticle->execute($data, $article, $this->image, $this->removeImage);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError("form.{$field}", $messages[0]);
            }

            return;
        } catch (Throwable $e) {
            Log::error('administrative_articles.save_failed', ['id' => $article?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el artículo. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('article-saved');
        $this->toastSuccess($article ? 'Artículo actualizado' : 'Artículo creado exitosamente');
        $this->closeModal();
    }

    /**
     * Vista del modal.
     */
    public function render(): View
    {
        return view('administrative::livewire.articles.article-form-modal');
    }
}
