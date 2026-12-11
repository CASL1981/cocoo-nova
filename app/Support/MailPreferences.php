<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\MailAudience;
use App\Enums\MailNotification;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Preferencias de correo de cada usuario (Mi cuenta → Notificaciones, decisiones del 2026-12-09).
 *
 * - Solo se guarda lo apagado (users.mail_opt_outs, lista de claves de MailNotification); null = todo activo, así un
 *   aviso nuevo nace activo para todos sin migrar datos.
 * - La preferencia solo apaga el correo: la campana recibe siempre el aviso.
 * - Los avisos obligatorios se envían aunque la clave esté en la lista (por si un aviso pasa a ser obligatorio).
 * - Volver a encender un aviso aplica desde ese momento: los correos del tiempo apagado no se reenvían.
 * - Solo el estado actual, sin historial (la auditoría estándar de users deja quién y cuándo).
 */
final class MailPreferences
{
    /**
     * El usuario recibe por correo este aviso: siempre si es obligatorio; si no, cuando su clave no está en
     * mail_opt_outs. Ej.: mail_opt_outs = null → true para todo; ['requisition_review_result'] → false solo
     * para ese aviso. Lo consulta SystemNotice::via() para decidir si agrega el canal mail.
     */
    public static function wants(User $user, MailNotification $notification): bool
    {
        return $notification->isMandatory() || ! in_array($notification->value, $user->mail_opt_outs ?? [], true);
    }

    /**
     * Avisos que el usuario puede recibir hoy, agrupados por perfil (opción A: solo los que le pueden llegar).
     * Cada perfil (MailAudience) es una habilidad del Gate; se evalúa una sola vez por perfil y, si la tiene,
     * se agregan todos sus avisos en el orden de MailNotification::cases(). Incluye los obligatorios (se
     * muestran bloqueados en pantalla).
     *
     * @return array<string, array{audience: MailAudience, notifications: list<MailNotification>}>
     */
    public static function visibleTo(User $user): array
    {
        $groups = [];
        $gate = Gate::forUser($user);

        foreach (MailNotification::cases() as $notification) {
            $audience = $notification->audience();

            if (! isset($groups[$audience->value]) && ! $gate->allows($audience->ability())) {
                continue;
            }

            $groups[$audience->value] ??= ['audience' => $audience, 'notifications' => []];
            $groups[$audience->value]['notifications'][] = $notification;
        }

        return $groups;
    }

    /**
     * Enciende o apaga un aviso. Solo los visibles y no obligatorios; los apagados de perfiles que el usuario ya no
     * tiene se conservan (si recupera el perfil, recupera su configuración).
     * Rechaza con ValidationException (campo "mail") una clave inexistente, no visible u obligatoria.
     * Guarda la lista sin repetidos y, si queda vacía, null (= todo activo).
     * Ej.: opt-outs ['a'] + apagar 'b' → ['a', 'b']; luego encender 'a' → ['b']; encender 'b' → null.
     */
    public static function set(User $user, string $key, bool $enabled): void
    {
        $notification = MailNotification::tryFrom($key);
        $visible = collect(self::visibleTo($user))->pluck('notifications')->flatten()->contains($notification);

        if ($notification === null || ! $visible) {
            throw ValidationException::withMessages(['mail' => 'Ese aviso no está disponible para ti.']);
        }

        if ($notification->isMandatory()) {
            throw ValidationException::withMessages(['mail' => 'Ese aviso es obligatorio: no se puede apagar.']);
        }

        $optOuts = array_values(array_diff($user->mail_opt_outs ?? [], [$notification->value]));

        if (! $enabled) {
            $optOuts[] = $notification->value;
        }

        $user->forceFill(['mail_opt_outs' => $optOuts === [] ? null : $optOuts])->save();
    }

    /**
     * Vuelve a encender todos los avisos (valor por defecto null). También borra los apagados de perfiles
     * que el usuario ya no tiene.
     */
    public static function reset(User $user): void
    {
        $user->forceFill(['mail_opt_outs' => null])->save();
    }
}
