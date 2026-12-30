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

/**
 * POST: elimina la reacción de otro usuario (moderación).
 *
 * Body (x-www-form-urlencoded): id (de glpi_plugin_openreacciones_reactions)
 *
 * Exige el derecho "Eliminar reacciones de otros" del perfil y que quien
 * borra pueda ver el seguimiento. Cada borrado queda en los eventos de GLPI
 * (Administración > Registros), porque la tabla de reacciones no guarda
 * histórico. No notifica a nadie.
 */

use Glpi\Event;
use GlpiPlugin\Openreacciones\Profile as ReactionProfile;
use GlpiPlugin\Openreacciones\Reaction;

Session::checkLoginUser();

header('Content-Type: application/json; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'method_not_allowed']);
    return;
}

if (! ReactionProfile::canModerate()) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    return;
}

$deleted = Reaction::deleteForModeration((int) ($_POST['id'] ?? 0));
if ($deleted === null) {
    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
    return;
}

Event::log(
    $deleted['parent_id'],
    strtolower($deleted['parent_itemtype']),
    4,
    'tracking',
    sprintf(
        //TRANS: %1$s quien borra, %2$s el emoji, %3$s el autor de la reacción, %4$d el id del seguimiento
        __('%1$s deleted the reaction %2$s of %3$s on follow-up %4$d', 'openreacciones'),
        $_SESSION['glpiname'] ?? '',
        $deleted['reaction'],
        Reaction::userName($deleted['users_id']),
        $deleted['items_id'],
    ),
);

$users_id = (int) Session::getLoginUserID();
$summary  = Reaction::summaryFor($deleted['itemtype'], [$deleted['items_id']], $users_id, true);
$key      = $deleted['itemtype'] . '_' . $deleted['items_id'];

echo json_encode([
    'key'       => $key,
    'reactions' => (object) ($summary[$key] ?? []),
]);
