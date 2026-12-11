<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Campana del menú superior: avisos del sistema (canal database) del usuario autenticado.
 *
 * Muestra las no leídas y las últimas leídas, abre la pantalla del aviso marcándolo como leído y permite
 * marcarlas todas. Se actualiza al cargar cada página (sin sondeo: producción no tiene websockets ni cron).
 *
 * Se incluye en el navbar con <livewire:notification-bell />. Los avisos los crea
 * Notifier::send() con SystemNotice (data: title, message, url, icon). No escucha ni emite eventos.
 */
final class NotificationBell extends Component
{
    /** Avisos visibles en el desplegable. */
    public const LIMIT = 10;

    /** Número del globo rojo de la campana: avisos sin leer del usuario. */
    #[Computed]
    public function unreadCount(): int
    {
        return $this->user()->unreadNotifications()->count();
    }

    /**
     * Los 10 avisos más recientes (leídos o no), del más nuevo al más viejo.
     *
     * @return Collection<int, DatabaseNotification>
     */
    #[Computed]
    public function notifications(): Collection
    {
        return $this->user()->notifications()->latest()->limit(self::LIMIT)->get();
    }

    /**
     * Marca el aviso como leído y abre su pantalla (solo enlaces de la misma aplicación).
     * Solo busca entre los avisos del propio usuario (404 si el id es de otro). Si la URL no
     * empieza por la raíz de la aplicación, no navega: solo refresca la campana.
     */
    public function open(string $id): void
    {
        $notification = $this->user()->notifications()->find($id);
        abort_if($notification === null, 404);
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        if (is_string($url) && $this->isAppUrl($url)) {
            $this->redirect($url, navigate: true);

            return;
        }

        unset($this->unreadCount, $this->notifications);
    }

    /**
     * La URL es de esta aplicación: mismo esquema, host y puerto que la raíz (2026-12-10). Comparar el
     * prefijo del texto no basta: 'https://app.ejemplo.com.otro.net' empieza igual que 'https://app.ejemplo.com'.
     */
    private function isAppUrl(string $url): bool
    {
        $target = parse_url($url);
        $app = parse_url(url('/'));

        if ($target === false || $app === false || ! isset($target['host'])) {
            return false;
        }

        foreach (['scheme', 'host', 'port'] as $part) {
            if (($target[$part] ?? null) !== ($app[$part] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /** Marca como leídos todos los avisos pendientes del usuario en una sola consulta. */
    public function markAllAsRead(): void
    {
        $this->user()->unreadNotifications()->update(['read_at' => now()]);
        unset($this->unreadCount, $this->notifications);
    }

    /** Usuario autenticado; 403 si no hay sesión (la campana solo vive en el layout autenticado). */
    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.notification-bell');
    }
}
