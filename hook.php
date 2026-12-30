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

use GlpiPlugin\Openreacciones\Profile as ReactionProfile;
use GlpiPlugin\Openreacciones\Reaction;
use GlpiPlugin\Openreacciones\ReactionNotification;

/**
 * Plugin install process
 */
function plugin_openreacciones_install(): bool
{
    /** @var DBmysql $DB */
    global $DB;

    $table = Reaction::getTable();

    if (! $DB->tableExists($table)) {
        $charset   = DBConnection::getDefaultCharset();
        $collation = DBConnection::getDefaultCollation();
        $sign      = DBConnection::getDefaultPrimaryKeySignOption();

        $DB->doQuery(
            "CREATE TABLE `$table` (
                `id` int $sign NOT NULL AUTO_INCREMENT,
                `itemtype` varchar(100) NOT NULL COMMENT 'Clase del item reaccionado',
                `items_id` int $sign NOT NULL COMMENT 'ID del item reaccionado',
                `users_id` int $sign NOT NULL COMMENT 'Usuario que reacciona',
                `reaction` varchar(64) NOT NULL COMMENT 'Emoji (resources/emojis.txt)',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `user_item` (`itemtype`, `items_id`, `users_id`),
                KEY `item` (`itemtype`, `items_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC;",
        );
    }

    ReactionProfile::install();

    return ReactionNotification::install();
}

/**
 * Plugin uninstall process
 */
function plugin_openreacciones_uninstall(): bool
{
    /** @var DBmysql $DB */
    global $DB;

    $DB->dropTable(Reaction::getTable(), true);

    ReactionProfile::uninstall();

    return ReactionNotification::uninstall();
}

/**
 * Limpia las reacciones cuando se purga un seguimiento o un usuario.
 *
 * Al purgar un ticket, GLPI purga sus seguimientos uno por uno, así que este
 * hook también cubre ese caso.
 */
function plugin_openreacciones_item_purge(CommonDBTM $item): void
{
    /** @var DBmysql $DB */
    global $DB;

    if ($item instanceof User) {
        $DB->delete(Reaction::getTable(), ['users_id' => $item->getID()]);

        return;
    }

    $DB->delete(Reaction::getTable(), [
        'itemtype' => $item->getType(),
        'items_id' => $item->getID(),
    ]);
}
