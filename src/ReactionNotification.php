<?php

/**
 * -------------------------------------------------------------------------
 * openreacciones plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of openreacciones.
 *
 * openreacciones is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * any later version.
 *
 * openreacciones is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with openreacciones. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2026 by openreacciones plugin team.
 * @license   GPLv2 https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/Open-SA/openreacciones
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Openreacciones;

use Change;
use CommonDBTM;
use Html;
use ITILFollowup;
use Notification;
use Notification_NotificationTemplate;
use NotificationEvent;
use NotificationTarget;
use NotificationTemplate;
use NotificationTemplateTranslation;
use Problem;
use Ticket;
use User;

/**
 * Notificación "reaccionaron a tu seguimiento".
 *
 * Mismo modelo que CiteNotification de opencitaseg: el evento se levanta sobre
 * el objeto ITIL padre (Ticket / Change / Problem), porque solo esos tienen
 * NotificationTarget propio con los tags ##ticket.*##. El evento, el
 * destinatario y los tags propios se inyectan con los cuatro hooks de
 * notificación, cuya clave es la clase del NotificationTarget:
 *
 *   item_get_events     -> addEvents()     declara el evento
 *   item_add_targets    -> addTargets()    declara el destinatario y los tags
 *   item_action_targets -> actionTargets() resuelve el destinatario real
 *   item_get_datas      -> addData()       completa los tags ##openreacciones.*##
 *
 * Solo se notifica una reacción nueva: cambiar de emoji o quitarla no avisa
 * (ver ajax/toggle.php).
 */
final class ReactionNotification
{
    /** Nombre del evento registrado en glpi_notifications.event */
    public const EVENT = 'openreacciones_reaction';

    /**
     * items_id propio dentro de Notification::USER_TYPE. Distinto del de
     * opencitaseg (9021) para que no se pisen si están los dos instalados.
     */
    public const REACTED_FOLLOWUP_AUTHOR = 9031;

    private const NOTIFICATION_NAME = 'Openreacciones - reacción a un seguimiento';

    /** Marcador de las plantillas que se reemplaza por ticket/change/problem */
    private const TYPE_PLACEHOLDER = '%TYPE%';

    /**
     * @return list<class-string>
     */
    public static function getSupportedItemtypes(): array
    {
        return [Ticket::class, Change::class, Problem::class];
    }

    /**
     * @return list<string>
     */
    public static function getTargetClasses(): array
    {
        $classes = [];
        foreach (self::getSupportedItemtypes() as $itemtype) {
            $classes[] = NotificationTarget::getInstanceClass($itemtype);
        }

        return $classes;
    }

    // ---------------------------------------------------------------------
    // Hooks de notificación
    // ---------------------------------------------------------------------

    public static function addEvents(NotificationTarget $target): void
    {
        $target->events[self::EVENT] = __('Reaction to a follow-up', 'openreacciones');
    }

    /**
     * Los tags se registran siempre porque la ayuda de la plantilla instancia
     * el target sin evento. El destinatario solo se ofrece para el evento
     * propio, para no ensuciar el desplegable de las demás notificaciones.
     */
    public static function addTargets(NotificationTarget $target): void
    {
        self::registerTags($target);

        if ($target->raiseevent !== '' && $target->raiseevent !== self::EVENT) {
            return;
        }

        $target->addTarget(
            self::REACTED_FOLLOWUP_AUTHOR,
            __('Author of the reacted follow-up', 'openreacciones'),
            Notification::USER_TYPE,
        );
    }

    public static function actionTargets(NotificationTarget $target): void
    {
        $esNuestroDestinatario = $target->raiseevent === self::EVENT
            && (int) ($target->data['type'] ?? 0) === Notification::USER_TYPE
            && (int) ($target->data['items_id'] ?? 0) === self::REACTED_FOLLOWUP_AUTHOR;

        if (! $esNuestroDestinatario) {
            return;
        }

        // getFromDB() devuelve false para 0 o un id inexistente.
        $user = new User();
        if (! $user->getFromDB((int) (self::options($target)['users_id'] ?? 0))) {
            return;
        }

        // addToRecipientsList descarta por su cuenta usuarios borrados,
        // inactivos o sin perfil en la entidad del objeto.
        $target->addToRecipientsList([
            'language' => $user->fields['language'],
            'users_id' => $user->fields['id'],
        ]);
    }

    public static function addData(NotificationTarget $target): void
    {
        if ($target->raiseevent !== self::EVENT) {
            return;
        }

        $context = self::options($target)['_openreacciones'] ?? null;
        if (! is_array($context)) {
            return;
        }

        $target->data['##openreacciones.reactedby##']    = $context['reactedby'] ?? '';
        $target->data['##openreacciones.reaction##']     = $context['reaction'] ?? '';
        $target->data['##openreacciones.reactiondate##'] = $context['reactiondate'] ?? '';
    }

    /**
     * Opciones con las que se levantó el evento.
     *
     * El PHPDoc del core tipa NotificationTarget::$options solo con las claves
     * que usa el propio core (_old_user, sendprivate), así que PHPStan da por
     * inexistentes las que agrega raiseForReaction() y marca el resto del
     * método como inalcanzable. Acá se ensancha el tipo a lo que realmente es.
     *
     * @return array<string, mixed>
     */
    private static function options(NotificationTarget $target): array
    {
        return $target->options;
    }

    private static function registerTags(NotificationTarget $target): void
    {
        $tags = [
            'openreacciones.reactedby'    => __('User who reacted', 'openreacciones'),
            'openreacciones.reaction'     => __('Emoji of the reaction', 'openreacciones'),
            'openreacciones.reactiondate' => __('Date of the reaction', 'openreacciones'),
        ];

        foreach ($tags as $tag => $label) {
            $target->addTagToList([
                'tag'    => $tag,
                'label'  => $label,
                'value'  => true,
                'events' => NotificationTarget::TAG_FOR_ALL_EVENTS,
            ]);
        }
    }

    // ---------------------------------------------------------------------
    // Disparo del evento
    // ---------------------------------------------------------------------

    /**
     * Levanta el evento para el autor del seguimiento.
     *
     * A diferencia de opencitaseg no hace falta fallar cerrado con los
     * privados: la reacción no tiene contenido y el destinatario es el autor
     * del seguimiento, que lo ve por definición. Igual se pasa is_private
     * para que el core aplique su filtro de destinatarios de siempre.
     */
    public static function raiseForReaction(ITILFollowup $reacted, int $reactorId, string $reaction): void
    {
        $recipientId = (int) ($reacted->fields['users_id'] ?? 0);
        $itemtype    = (string) $reacted->fields['itemtype'];

        // Sin autor (colector de correo, reglas), reacción a uno mismo u
        // objeto ITIL no soportado: no hay a quién avisar.
        $mainItem = $recipientId > 0 && $recipientId !== $reactorId
            && in_array($itemtype, self::getSupportedItemtypes(), true)
            ? getItemForItemtype($itemtype)
            : null;

        if (! $mainItem instanceof CommonDBTM || ! $mainItem->getFromDB((int) $reacted->fields['items_id'])) {
            return;
        }

        $reactor     = new User();
        $reactorName = $reactor->getFromDB($reactorId)
            ? $reactor->getFriendlyName()
            : __('Deleted user', 'openreacciones');

        // El reemplazo de tags de NotificationTemplate no escapa: el nombre
        // viene de LDAP o de un alta manual, así que se escapa acá.
        $reactorName = htmlspecialchars((string) $reactorName, ENT_QUOTES, 'UTF-8');

        NotificationEvent::raiseEvent(
            self::EVENT,
            $mainItem,
            [
                'users_id'        => $recipientId,
                'followup_id'     => (int) $reacted->fields['id'],
                'is_private'      => (int) ($reacted->fields['is_private'] ?? 0),
                '_openreacciones' => [
                    'reactedby'    => $reactorName,
                    'reaction'     => $reaction, // ya validado contra la lista blanca
                    'reactiondate' => Html::convDateTime($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')),
                ],
            ],
            $reacted,
        );
    }

    // ---------------------------------------------------------------------
    // Install / uninstall
    // ---------------------------------------------------------------------

    public static function install(): bool
    {
        foreach (self::getSupportedItemtypes() as $itemtype) {
            if (! self::installForItemtype($itemtype)) {
                return false;
            }
        }

        return true;
    }

    public static function uninstall(): bool
    {
        // El purge de Notification encadena Notification_NotificationTemplate
        // y NotificationTarget.
        $notification = new Notification();
        foreach ($notification->find(['event' => self::EVENT]) as $row) {
            $notification->delete(['id' => $row['id']], true);
        }

        $template = new NotificationTemplate();
        foreach ($template->find(['name' => ['LIKE', self::NOTIFICATION_NAME . '%']]) as $row) {
            $template->delete(['id' => $row['id']], true);
        }

        return true;
    }

    private static function installForItemtype(string $itemtype): bool
    {
        $notification = new Notification();

        // Idempotente: en una actualización no se duplica ni se pisan los
        // cambios que haya hecho el administrador (tampoco el estado
        // activo/inactivo de una notificación ya instalada).
        if (count($notification->find(['itemtype' => $itemtype, 'event' => self::EVENT])) > 0) {
            return true;
        }

        $label  = self::NOTIFICATION_NAME . ' (' . $itemtype . ')';
        $prefix = strtolower($itemtype);

        $template   = new NotificationTemplate();
        $templateId = (int) $template->add([
            'name'     => $label,
            'itemtype' => $itemtype,
            'comment'  => '',
            'css'      => '',
        ]);

        if ($templateId <= 0) {
            return false;
        }

        $translation = new NotificationTemplateTranslation();
        foreach (self::getTemplateTranslations() as $language => $texts) {
            $translation->add([
                'notificationtemplates_id' => $templateId,
                'language'                 => $language,
                'subject'                  => str_replace(self::TYPE_PLACEHOLDER, $prefix, $texts['subject']),
                'content_text'             => str_replace(self::TYPE_PLACEHOLDER, $prefix, $texts['content_text']),
                'content_html'             => str_replace(self::TYPE_PLACEHOLDER, $prefix, $texts['content_html']),
            ]);
        }

        $notificationId = (int) $notification->add([
            'name'           => $label,
            'entities_id'    => 0,
            'is_recursive'   => 1,
            'itemtype'       => $itemtype,
            'event'          => self::EVENT,
            'comment'        => '',
            // Se instala desactivada: cada cliente decide si quiere el mail
            // y lo activa en Configuración > Notificaciones.
            'is_active'      => 0,
            'allow_response' => 0,
        ]);

        if ($notificationId <= 0) {
            return false;
        }

        $link = new Notification_NotificationTemplate();
        foreach (
            [
                Notification_NotificationTemplate::MODE_MAIL,
                Notification_NotificationTemplate::MODE_AJAX,
            ] as $mode
        ) {
            $link->add([
                'notifications_id'         => $notificationId,
                'notificationtemplates_id' => $templateId,
                'mode'                     => $mode,
            ]);
        }

        $target = new NotificationTarget();
        $target->add([
            'notifications_id' => $notificationId,
            'type'             => Notification::USER_TYPE,
            'items_id'         => self::REACTED_FOLLOWUP_AUTHOR,
        ]);

        return true;
    }

    /**
     * Las plantillas viven en la base y no en gettext: con __() quedarían
     * todas en el idioma de quien instaló. La clave '' es el fallback que usa
     * GLPI. `%TYPE%` se reemplaza por ticket/change/problem.
     *
     * @return array<string, array{subject: string, content_text: string, content_html: string}>
     */
    private static function getTemplateTranslations(): array
    {
        $sentences = [
            ''      => 'reacted with %s to one of your follow-ups',
            'es_AR' => 'reaccionó con %s a uno de tus seguimientos',
        ];

        $translations = [];
        foreach ($sentences as $language => $pattern) {
            $sentence = '##openreacciones.reactedby## '
                . sprintf($pattern, '##openreacciones.reaction##');

            $translations[$language] = [
                'subject'      => '##%TYPE%.action## : ##%TYPE%.title##',
                'content_text' => $sentence
                    . " (##openreacciones.reactiondate##).\n\n"
                    . "##lang.%TYPE%.title## : ##%TYPE%.title##\n"
                    . "##lang.%TYPE%.url## : ##%TYPE%.url##\n",
                'content_html' => '<p>' . $sentence
                    . " (##openreacciones.reactiondate##).</p>\n"
                    . "<p>##lang.%TYPE%.title## : ##%TYPE%.title##</p>\n"
                    . '<p><a href="##%TYPE%.url##">##%TYPE%.url##</a></p>',
            ];
        }

        $translations['es_ES'] = $translations['es_AR'];
        $translations['en_GB'] = $translations[''];

        return $translations;
    }
}
