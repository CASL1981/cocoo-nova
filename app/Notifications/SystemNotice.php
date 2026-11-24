<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso genérico del sistema: va siempre a la campana del menú superior (canal database) y, si se pide,
 * también por correo. Lo usan los procesos que notifican (ej. requisiciones) en lugar de una clase por evento.
 *
 * No implementa ShouldQueue a propósito: producción no tiene worker de colas, así que el correo sale en la
 * misma petición. Se envía con App\Support\Notifier, que registra los fallos de correo sin interrumpir la acción.
 */
final class SystemNotice extends Notification
{
    /**
     * @param  string  $title  Título corto (ej. "Requisición por revisar").
     * @param  string  $message  Texto del aviso.
     * @param  string|null  $url  Pantalla que abre el aviso.
     * @param  string  $icon  Ícono de Bootstrap Icons.
     * @param  bool  $mail  También por correo.
     */
    public function __construct(
        public readonly string $title,
        public readonly string $message,
        public readonly ?string $url = null,
        public readonly string $icon = 'bi-bell',
        public readonly bool $mail = false,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->mail ? ['database', 'mail'] : ['database'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title.' · '.config('app.name'))
            ->greeting('Hola '.$notifiable->name.',')
            ->line($this->message);

        return $this->url !== null ? $mail->action('Abrir en '.config('app.name'), $this->url) : $mail;
    }

    /** @return array{title: string, message: string, url: string|null, icon: string} */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'message' => $this->message, 'url' => $this->url, 'icon' => $this->icon];
    }
}
