<?php

/**
 * Reemplazos de funciones de PHP que el hosting compartido desactiva (disable_functions), sin tocar vendor.
 *
 * PHP resuelve una llamada sin barra inicial (tmpfile()) primero en el espacio de nombres donde ocurre y
 * después en el global; declarar la función en ese espacio de nombres la reemplaza solo para ese paquete.
 * Se carga con "autoload.files" de composer.json (2026-12-11, servidor de pruebas en cPanel).
 */

namespace Livewire\Features\SupportFileUploads;

if (! \function_exists(__NAMESPACE__.'\tmpfile')) {
    /**
     * tmpfile() para TemporaryUploadedFile de Livewire, que solo lo usa para tener una ruta de archivo real.
     *
     * Con la función nativa disponible la usa tal cual. Si el hosting la desactivó (function_exists() da falso
     * en PHP 8), crea un archivo temporal con tempnam() y lo borra al terminar la petición, como hace tmpfile().
     *
     * @return resource|false
     */
    function tmpfile()
    {
        if (\function_exists('tmpfile')) {
            return \tmpfile();
        }

        $directory = \is_writable(\sys_get_temp_dir()) ? \sys_get_temp_dir() : \storage_path('framework/cache');
        $path = \tempnam($directory, 'lw');

        if ($path === false) {
            return false;
        }

        \register_shutdown_function(static function () use ($path): void {
            if (\is_file($path)) {
                @\unlink($path);
            }
        });

        return \fopen($path, 'w+b');
    }
}
