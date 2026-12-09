<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Models\Article;
use RuntimeException;

/**
 * Punto único de escritura de artículos (pantalla, importación y carga inicial).
 *
 * - El nombre se guarda en mayúscula y con espacios simples.
 * - Un artículo nuevo recibe el siguiente consecutivo ART-0001 (incluidos los eliminados); el código
 *   nunca se cambia.
 * - La foto se reemplaza o se quita aquí, y el archivo anterior se borra para no dejar huérfanos.
 * - Un artículo con movimientos de kardex no deja de ser de inventario propio (su saldo quedaría
 *   fuera de control).
 */
final class SaveArticle
{
    /**
     * Crea o actualiza un artículo.
     *
     * @param  array<string, mixed>  $data  atributos del formulario o de la fila importada (code e image_path se ignoran)
     * @param  ?Article  $article  artículo a editar; null = crear uno nuevo
     * @param  ?UploadedFile  $image  foto nueva; null = conservar la actual
     * @param  bool  $removeImage  true = quitar la foto actual (solo aplica si no llega una foto nueva)
     * @return Article el artículo guardado
     *
     * @throws ValidationException si se intenta quitar "inventario propio" a un artículo con movimientos de kardex
     * @throws RuntimeException si el disco no pudo guardar la foto
     */
    public function execute(array $data, ?Article $article = null, ?UploadedFile $image = null, bool $removeImage = false): Article
    {
        // El código y la ruta de la foto solo los asigna esta clase: nunca se toman de los datos recibidos.
        unset($data['code'], $data['image_path']);

        if (array_key_exists('name', $data)) {
            $data['name'] = Article::normalizeName((string) $data['name']);
        }

        $article ??= new Article;
        // Se recuerda la foto anterior para borrar su archivo después de guardar si cambió o se quitó.
        $previousImage = $article->image_path;

        if ($article->exists && $article->is_stocked && array_key_exists('is_stocked', $data) && ! $data['is_stocked']
            && $article->kardexMovements()->exists()) {
            throw ValidationException::withMessages(['is_stocked' => 'El artículo ya tiene movimientos de kardex: no puede dejar de ser de inventario propio.']);
        }

        DB::transaction(function () use ($article, $data, $image, $removeImage): void {
            $article->fill($data);

            if (! $article->exists) {
                // Siguiente consecutivo ART-0001, ART-0002… contando también los eliminados (un código no se reutiliza).
                $article->code = Article::nextCode();
            }

            if ($image) {
                // store() devuelve false si el disco no pudo escribir: no se guarda una ruta inválida.
                $article->image_path = $image->store(Article::IMAGE_DIRECTORY, 'public')
                    ?: throw new RuntimeException('No se pudo guardar la foto del artículo.');
            } elseif ($removeImage) {
                $article->image_path = null;
            }

            $article->save();
        });

        // El archivo anterior se borra fuera de la transacción, solo cuando el registro ya quedó guardado.
        if ($previousImage && $previousImage !== $article->image_path) {
            Storage::disk('public')->delete($previousImage);
        }

        return $article;
    }
}
