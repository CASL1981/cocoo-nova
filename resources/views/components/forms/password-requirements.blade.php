{{--
    Lista de requisitos de la contraseña (App\Support\PasswordPolicy) que se marcan como cumplidos mientras el
    usuario escribe en el campo con id = for. JavaScript simple (sin Alpine) porque también se usa en pantallas
    de autenticación que no cargan Alpine ni Livewire; wire:ignore evita que Livewire restaure las marcas.
    La validación real es la del servidor: esta lista solo orienta.
--}}
@props(['for' => 'password'])

@php($listId = $for.'-requirements')

<ul id="{{ $listId }}" class="list-unstyled small mt-2 mb-0 password-requirements" wire:ignore aria-live="polite"
    data-password-requirements="{{ $for }}">
    @foreach (\App\Support\PasswordPolicy::requirements() as $key => $label)
        <li class="text-muted d-flex align-items-center gap-1" data-requirement="{{ $key }}">
            {{-- Símbolo de texto (no ícono): las pantallas de autenticación no cargan Bootstrap Icons. --}}
            <span class="fw-bold text-center" style="width: 1rem" aria-hidden="true" data-requirement-mark>•</span>
            <span>{{ $label }}</span>
            <span class="visually-hidden" data-requirement-state>: pendiente</span>
        </li>
    @endforeach
</ul>

<script>
    (() => {
        const list = document.getElementById(@js($listId));
        const input = document.getElementById(@js($for));
        if (!list || !input || list.dataset.bound === '1') return;
        list.dataset.bound = '1';

        // Mismas reglas que Illuminate\Validation\Rules\Password (letras, mayúsculas/minúsculas, números, símbolos).
        const checks = {
            length: (value) => [...value].length >= {{ \App\Support\PasswordPolicy::MIN_LENGTH }},
            uppercase: (value) => /\p{Lu}/u.test(value),
            lowercase: (value) => /\p{Ll}/u.test(value),
            number: (value) => /\p{N}/u.test(value),
            symbol: (value) => /[\p{Z}\p{S}\p{P}]/u.test(value),
        };

        const sync = () => {
            list.querySelectorAll('[data-requirement]').forEach((item) => {
                const met = checks[item.dataset.requirement]?.(input.value) ?? false;
                item.classList.toggle('text-success', met);
                item.classList.toggle('text-muted', !met);
                item.querySelector('[data-requirement-mark]').textContent = met ? '✓' : '•';
                item.querySelector('[data-requirement-state]').textContent = met ? ': cumplido' : ': pendiente';
            });
        };

        input.addEventListener('input', sync);
        sync();

        // Livewire puede limpiar el campo al guardar sin disparar "input": se vuelve a revisar tras cada respuesta.
        // En carga completa este script corre antes que Livewire: se espera a livewire:init.
        const watchCommits = () => window.Livewire.hook('commit', ({ succeed }) => succeed(() => setTimeout(sync, 0)));
        window.Livewire?.hook ? watchCommits() : document.addEventListener('livewire:init', watchCommits, { once: true });
    })();
</script>
