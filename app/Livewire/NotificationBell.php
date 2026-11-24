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
 */
final class NotificationBell extends Component
{
    /** Avisos visibles en el desplegable. */
    public const LIMIT = 10;

    #[Computed]
    public function unreadCount(): int
    {
        return $this->user()->unreadNotifications()->count();
    }

    /** @return Collection<int, DatabaseNotification> */
    #[Computed]
    public function notifications(): Collection
    {
        return $this->user()->notifications()->latest()->limit(self::LIMIT)->get();
    }

    /** Marca el aviso como leído y abre su pantalla (solo enlaces de la misma aplicación). */
    public function open(string $id): void
    {
        $notification = $this->user()->notifications()->find($id);
        abort_if($notification === null, 404);
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        if (is_string($url) && str_starts_with($url, url('/'))) {
            $this->redirect($url, navigate: true);

            return;
        }

        unset($this->unreadCount, $this->notifications);
    }

    public function markAllAsRead(): void
    {
        $this->user()->unreadNotifications()->update(['read_at' => now()]);
        unset($this->unreadCount, $this->notifications);
    }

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
