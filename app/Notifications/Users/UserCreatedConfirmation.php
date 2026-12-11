<?php

namespace App\Notifications\Users;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Confirma al administrador que creó el usuario que la cuenta y la notificación
 * de clave temporal se enviaron correctamente. No incluye la contraseña:
 * por buenas prácticas, la clave solo debe circular hacia su dueño final.
 */
class UserCreatedConfirmation extends Notification
{
    use Queueable;

    /**
     * Recibe el usuario recién creado (se muestran nombre, apellido y correo).
     */
    public function __construct(private readonly User $createdUser)
    {
        //
    }

    /**
     * Solo correo, al administrador que creó el usuario; no aparece en la campana.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Correo de confirmación con nombre y correo del usuario creado, sin su contraseña.
     */
    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Usuario creado en '.config('app.name'))
            ->greeting('Hola '.$notifiable->name.',')
            ->line("Creaste exitosamente el usuario {$this->createdUser->name} {$this->createdUser->lastname} ({$this->createdUser->email}) en ".config('app.name').'.')
            ->line('Se le envió su contraseña temporal de acceso a su correo registrado.');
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
