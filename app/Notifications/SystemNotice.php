<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\MailNotification;
use App\Models\User;
use App\Support\MailPreferences;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso genérico del sistema: va siempre a la campana del menú superior (canal database) y, si se indica un aviso
 * del catálogo App\Enums\MailNotification, también por correo según las preferencias del usuario. Lo usan los
 * procesos que notifican (ej. requisiciones) en lugar de una clase por evento. La campana (NotificationBell) lee
 * el arreglo de toArray() desde la tabla notifications.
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
     * @param  string  $icon  Ícono de Bootstrap Icons. Por defecto 'bi-bell' (campana).
     * @param  MailNotification|null  $mail  Aviso del catálogo de correos: también por correo, salvo que el usuario lo
     *                                       haya apagado en Mi cuenta → Notificaciones. null = solo campana.
     */
    public function __construct(
        public readonly string $title,
        public readonly string $message,
        public readonly ?string $url = null,
        public readonly string $icon = 'bi-bell',
        public readonly ?MailNotification $mail = null,
    ) {}

    /**
     * Canales: 'database' siempre; 'mail' solo si el aviso es del catálogo, el destinatario es un User y
     * MailPreferences::wants() lo permite (obligatorio o no apagado por el usuario).
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $sendsMail = $this->mail !== null && $notifiable instanceof User && MailPreferences::wants($notifiable, $this->mail);

        return $sendsMail ? ['database', 'mail'] : ['database'];
    }

    /**
     * Correo: asunto "{título} · {nombre de la app}", saludo con el nombre del usuario, el mensaje y, si hay
     * URL, el botón "Abrir en {app}".
     */
    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title.' · '.config('app.name'))
            ->greeting('Hola '.$notifiable->name.',')
            ->line($this->message);

        return $this->url !== null ? $mail->action('Abrir en '.config('app.name'), $this->url) : $mail;
    }

    /**
     * Datos guardados en notifications.data para la campana (sin el caso de correo).
     *
     * @return array{title: string, message: string, url: string|null, icon: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'message' => $this->message, 'url' => $this->url, 'icon' => $this->icon];
    }
}
