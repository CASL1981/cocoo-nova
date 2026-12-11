<?php

namespace App\Notifications\Users;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifica al usuario recién creado su contraseña temporal de acceso.
 * No implementa ShouldQueue a propósito: por decisión de negocio, este correo
 * debe salir de forma síncrona, dentro del mismo request de creación del usuario.
 */
class TemporaryPasswordAssigned extends Notification
{
    use Queueable;

    /**
     * Recibe la contraseña temporal en texto plano solo para el correo: no se guarda en la notificación
     * (canal mail únicamente) ni en logs.
     */
    public function __construct(private readonly string $temporaryPassword)
    {
        //
    }

    /**
     * Solo correo: no aparece en la campana. No está en MailNotification, así que no se puede apagar.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Correo con la contraseña temporal y el enlace al inicio de sesión; al entrar, force.password.change
     * le pide definir una contraseña propia.
     */
    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Acceso creado en '.config('app.name'))
            ->greeting('Hola '.$notifiable->name.',')
            ->line('Se ha creado una cuenta para ti en '.config('app.name').'.')
            ->line('Tu contraseña temporal de acceso es:')
            ->line('**'.$this->temporaryPassword.'**')
            ->line('Por seguridad, se te pedirá definir una contraseña propia la primera vez que ingreses.')
            ->action('Iniciar sesión', route('login'));
    }

    /**
     * Sin representación en arreglo: no usa el canal database.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
