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
 * Modal de creación y edición de artículos, con su foto.
 */
final class ArticleFormModal extends Component
{
    use ManagesModal, Notifies, WithFileUploads;

    public ArticleForm $form;

    // Foto nueva (temporal hasta guardar) y bandera para quitar la actual.
    public ?TemporaryUploadedFile $image = null;

    public bool $removeImage = false;

    #[On('open-article-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', Article::class);
        $this->openModal();
    }

    #[On('open-article-edit')]
    public function openEdit(int $articleId): void
    {
        $article = Article::findOrFail($articleId);
        Gate::authorize('update', $article);

        // El modal se abre (y resetea) antes de poblar el formulario (lección #3).
        $this->openModal();
        $this->form->setArticle($article);
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->reset('image', 'removeImage');
        $this->resetErrorBag();
    }

    /** @return array<string, string> */
    #[Computed]
    public function categoryOptions(): array
    {
        return Article::categoryOptions($this->form->article?->category);
    }

    /** @return array<string, string> */
    #[Computed]
    public function unitOptions(): array
    {
        return Article::unitOptions($this->form->article?->unit);
    }

    /** @return array<int, string> */
    #[Computed]
    public function providerOptions(): array
    {
        return Article::providerOptions($this->form->article?->preferred_provider_id);
    }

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

    public function render(): View
    {
        return view('administrative::livewire.articles.article-form-modal');
    }
}
