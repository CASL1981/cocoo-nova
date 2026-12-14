<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Reemplazo de tmpfile() para hostings que lo desactivan (servidor de pruebas en cPanel, 2026-12-11).
 */
it('Livewire usa una ruta temporal real para los archivos subidos', function (): void {
    Storage::fake('local');
    $stored = UploadedFile::fake()->create('rut.pdf', 10, 'application/pdf')->store('livewire-tmp', 'local');

    $file = new TemporaryUploadedFile(basename($stored), 'local');

    expect($file->getFilename())->not->toBe('');
});

it('crea el archivo temporal aunque el hosting desactive tmpfile()', function (): void {
    $script = 'require "vendor/autoload.php";'
        .' $h = Livewire\Features\SupportFileUploads\tmpfile();'
        .' $uri = stream_get_meta_data($h)["uri"];'
        .' echo (function_exists("tmpfile") ? "nativa" : "reemplazo")."|".(is_file($uri) ? "archivo" : "sin-archivo");';

    $result = Process::path(base_path())->run([PHP_BINARY, '-d', 'disable_functions=tmpfile', '-r', $script]);

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and($result->output())->toBe('reemplazo|archivo');
});
