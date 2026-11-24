<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use App\Notifications\SystemNotice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Envía avisos del sistema a varios usuarios sin interrumpir la acción que los origina: un correo que falla
 * (servidor caído, buzón inválido) queda en el log y el aviso de la campana se conserva, porque el canal
 * database va primero. Omite usuarios repetidos o vacíos.
 */
final class Notifier
{
    /** @param iterable<User|null> $users */
    public static function send(iterable $users, SystemNotice $notice): void
    {
        $sent = [];

        foreach ($users as $user) {
            if ($user === null || isset($sent[$user->id])) {
                continue;
            }

            $sent[$user->id] = true;

            try {
                Notification::sendNow($user, $notice);
            } catch (Throwable $e) {
                // Sin datos sensibles: solo el usuario, el título y el error.
                Log::warning('notifications.send_failed', ['user_id' => $user->id, 'title' => $notice->title, 'error' => $e->getMessage()]);
            }
        }
    }
}
