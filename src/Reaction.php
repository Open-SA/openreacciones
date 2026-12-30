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

use CommonDBTM;
use ITILFollowup;
use User;

/**
 * Reacción de un usuario a un seguimiento.
 *
 * Una fila por (itemtype, items_id, users_id): cada usuario tiene a lo sumo una
 * reacción por ítem, como en WhatsApp. La clase no se expone
 * por front/, búsqueda ni API: las filas solo se leen desde ajax/reactions.php
 * y se escriben desde ajax/toggle.php y ajax/delete.php, que exigen el derecho
 * del perfil (GlpiPlugin\Openreacciones\Profile) y verifican con
 * canViewItem() que el usuario puede ver el seguimiento. Por eso no define
 * canCreate()/canView(): no hay otra ruta de lectura o escritura.
 */
final class Reaction extends CommonDBTM
{
    /**
     * Reacciones rápidas: las que aparecen en el selector sin abrir la lista
     * completa. Cualquier emoji de resources/emojis.txt es válido.
     */
    public const QUICK = ['👍', '👌', '😊', '👏', '👀', '✅'];

    /** Largo máximo en bytes de una reacción (el emoji más largo tiene 35) */
    public const MAX_BYTES = 64;

    /**
     * Ítems del timeline a los que se puede reaccionar.
     *
     * Para sumar tareas alcanza con agregar TicketTask, ChangeTask y
     * ProblemTask acá y en TIPOS del JS: loadReactable() ya resuelve el padre
     * de las tareas.
     */
    public const REACTABLE_TYPES = ['ITILFollowup'];

    /** Objetos ITIL cuyo timeline se consulta desde ajax/reactions.php */
    public const PARENT_TYPES = ['Ticket', 'Change', 'Problem'];

    /** @var array<int, string> Cache de nombres por request */
    private static array $userNames = [];

    /** @var array<string, int>|null Lista blanca de emojis, cargada a demanda */
    private static ?array $emojis = null;

    #[\Override]
    public static function getTable($classname = null)
    {
        return 'glpi_plugin_openreacciones_reactions';
    }

    #[\Override]
    public static function getTypeName($nb = 0)
    {
        return _n('Reaction', 'Reactions', $nb, 'openreacciones');
    }

    /**
     * Valida contra la lista blanca generada desde los mismos datos del
     * selector (tools/update-emoji-picker.sh): solo entra un emoji exacto,
     * con o sin tono de piel, nunca texto libre.
     */
    public static function isAllowedReaction(string $reaction): bool
    {
        if ($reaction === '' || strlen($reaction) > self::MAX_BYTES) {
            return false;
        }

        if (self::$emojis === null) {
            $lines = @file(
                dirname(__DIR__) . '/resources/emojis.txt',
                FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES,
            );
            self::$emojis = array_flip(is_array($lines) ? $lines : self::QUICK);
        }

        return isset(self::$emojis[$reaction]);
    }

    /**
     * Carga el ítem reaccionable si el usuario de la sesión lo puede ver.
     *
     * canViewItem() del seguimiento ya contempla los seguimientos privados y
     * el acceso al objeto ITIL padre, así que es el único control necesario
     * tanto para leer como para reaccionar.
     *
     * Hoy solo hay seguimientos. Para sumar tareas hay que agregar el tipo en
     * REACTABLE_TYPES y resolver el padre con getItilObjectItemType() y
     * getForeignKeyFieldForItemType(), como Cite::loadQuotable() de opencitaseg.
     *
     * @return array{item: ITILFollowup, parent_itemtype: string, parent_id: int}|null
     */
    public static function loadReactable(string $itemtype, int $items_id): ?array
    {
        if ($items_id <= 0 || ! in_array($itemtype, self::REACTABLE_TYPES, true)) {
            return null;
        }

        $item = new ITILFollowup();
        if (! $item->getFromDB($items_id) || ! $item->canViewItem()) {
            return null;
        }

        return [
            'item'            => $item,
            'parent_itemtype' => (string) $item->fields['itemtype'],
            'parent_id'       => (int) $item->fields['items_id'],
        ];
    }

    public const TOGGLE_ADDED   = 'added';
    public const TOGGLE_CHANGED = 'changed';
    public const TOGGLE_REMOVED = 'removed';

    /**
     * Aplica la reacción del usuario, como en WhatsApp: una sola por usuario
     * e ítem.
     *
     * - Sin reacción previa: la agrega.
     * - Con la misma reacción: la quita.
     * - Con otra reacción: la reemplaza.
     *
     * @return self::TOGGLE_* lo que pasó, para decidir si se notifica
     */
    public static function toggle(string $itemtype, int $items_id, int $users_id, string $reaction): string
    {
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');

        $existing = new self();
        $found    = $existing->getFromDBByCrit([
            'itemtype' => $itemtype,
            'items_id' => $items_id,
            'users_id' => $users_id,
        ]);

        if ($found && $existing->fields['reaction'] === $reaction) {
            $existing->delete(['id' => $existing->getID()], true);

            return self::TOGGLE_REMOVED;
        }

        if ($found) {
            $existing->update([
                'id'            => $existing->getID(),
                'reaction'      => $reaction,
                'date_creation' => $now,
            ]);

            return self::TOGGLE_CHANGED;
        }

        $new = new self();
        $new->add([
            'itemtype'      => $itemtype,
            'items_id'      => $items_id,
            'users_id'      => $users_id,
            'reaction'      => $reaction,
            'date_creation' => $now,
        ]);

        return self::TOGGLE_ADDED;
    }

    /**
     * Resumen de reacciones de todos los seguimientos de un objeto ITIL.
     *
     * No valida el acceso al padre: lo hace el llamador. Sí filtra cada
     * seguimiento con loadReactable(), para no exponer reacciones (ni nombres
     * de usuarios) de seguimientos privados que el usuario no ve.
     *
     * @return array<string, array<string, array{count: int, mine: bool, users: list<string>, ids?: list<int>}>>
     */
    public static function summaryForParent(
        string $parentType,
        int $parentId,
        int $currentUserId,
        bool $withIds = false,
    ): array {
        global $DB;

        $ids = [];
        $iterator = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => ITILFollowup::getTable(),
            'WHERE'  => [
                'itemtype' => $parentType,
                'items_id' => $parentId,
            ],
        ]);

        foreach ($iterator as $row) {
            $ids[] = (int) $row['id'];
        }

        if ($ids === []) {
            return [];
        }

        return self::summaryFor('ITILFollowup', $ids, $currentUserId, $withIds);
    }

    /**
     * Resumen de reacciones de una lista de ítems del mismo tipo.
     *
     * La clave de primer nivel es "<itemtype>_<id>", igual al id que GLPI le
     * pone a cada .timeline-item, para que el JS no tenga que armarla. La de
     * segundo nivel es el emoji, en el orden en que se usó por primera vez.
     *
     * Con $withIds (solo para quien puede eliminar reacciones de otros) cada
     * emoji trae también el id de cada reacción, alineado con users, para el
     * botón de borrar del detalle.
     *
     * @param list<int> $ids
     *
     * @return array<string, array<string, array{count: int, mine: bool, users: list<string>, ids?: list<int>}>>
     */
    public static function summaryFor(string $itemtype, array $ids, int $currentUserId, bool $withIds = false): array
    {
        global $DB;

        if ($ids === []) {
            return [];
        }

        $iterator = $DB->request([
            'SELECT' => ['id', 'items_id', 'users_id', 'reaction'],
            'FROM'   => self::getTable(),
            'WHERE'  => [
                'itemtype' => $itemtype,
                'items_id' => $ids,
            ],
            'ORDER'  => ['date_creation ASC', 'id ASC'],
        ]);

        $visible = [];
        $summary = [];

        foreach ($iterator as $row) {
            $itemId   = (int) $row['items_id'];
            $reaction = (string) $row['reaction'];

            if (! self::isAllowedReaction($reaction)) {
                continue;
            }

            if (! array_key_exists($itemId, $visible)) {
                $visible[$itemId] = self::loadReactable($itemtype, $itemId) !== null;
            }

            if (! $visible[$itemId]) {
                continue;
            }

            $key = $itemtype . '_' . $itemId;

            $summary[$key][$reaction] ??= [
                'count' => 0,
                'mine'  => false,
                'users' => [],
            ];

            $summary[$key][$reaction]['count']++;
            $summary[$key][$reaction]['users'][] = self::userName((int) $row['users_id']);
            if ($withIds) {
                $summary[$key][$reaction]['ids'][] = (int) $row['id'];
            }

            if ((int) $row['users_id'] === $currentUserId) {
                $summary[$key][$reaction]['mine'] = true;
            }
        }

        return $summary;
    }

    /**
     * Elimina una reacción de cualquier usuario (moderación).
     *
     * No valida el derecho de moderar: lo hace ajax/delete.php. Sí exige que
     * quien borra pueda ver el seguimiento, igual que para leer o reaccionar.
     *
     * @return array{itemtype: string, items_id: int, users_id: int, reaction: string, parent_itemtype: string, parent_id: int}|null
     *         lo que se borró, para registrarlo; null si no existe o no la ve
     */
    public static function deleteForModeration(int $id): ?array
    {
        $reaction = new self();
        if ($id <= 0 || ! $reaction->getFromDB($id)) {
            return null;
        }

        $target = self::loadReactable((string) $reaction->fields['itemtype'], (int) $reaction->fields['items_id']);
        if ($target === null) {
            return null;
        }

        $deleted = [
            'itemtype'        => (string) $reaction->fields['itemtype'],
            'items_id'        => (int) $reaction->fields['items_id'],
            'users_id'        => (int) $reaction->fields['users_id'],
            'reaction'        => (string) $reaction->fields['reaction'],
            'parent_itemtype' => $target['parent_itemtype'],
            'parent_id'       => $target['parent_id'],
        ];

        $reaction->delete(['id' => $id], true);

        return $deleted;
    }

    public static function userName(int $users_id): string
    {
        if (! isset(self::$userNames[$users_id])) {
            $user = new User();
            self::$userNames[$users_id] = $user->getFromDB($users_id)
                ? (string) $user->getFriendlyName()
                : __('Deleted user', 'openreacciones');
        }

        return self::$userNames[$users_id];
    }
}
