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
 * GET: reacciones de todos los seguimientos de un objeto ITIL.
 *
 * ?itemtype=Ticket&items_id=123
 *
 * Desde GLPI 11 no se incluye inc/includes.php (en 12 está deprecado): el bootstrap lo hace
 * LegacyFileLoadController.
 */

use GlpiPlugin\Openreacciones\Profile as ReactionProfile;
use GlpiPlugin\Openreacciones\Reaction;

Session::checkLoginUser();

header('Content-Type: application/json; charset=UTF-8');

// Sin "Ver reacciones" en el perfil no se devuelve nada y el JS no muestra la
// barra.
if (! ReactionProfile::canSee()) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    return;
}

$itemtype = (string) ($_GET['itemtype'] ?? '');
$items_id = (int) ($_GET['items_id'] ?? 0);

if ($items_id <= 0 || ! in_array($itemtype, Reaction::PARENT_TYPES, true)) {
    http_response_code(400);
    echo json_encode(['error' => 'bad_request']);
    return;
}

$parent = getItemForItemtype($itemtype);
if (! $parent instanceof CommonITILObject || ! $parent->can($items_id, READ)) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    return;
}

echo json_encode([
    'quick'        => Reaction::QUICK,
    'can_react'    => ReactionProfile::canReact(),
    'can_moderate' => ReactionProfile::canModerate(),
    'reactions'    => (object) Reaction::summaryForParent(
        $itemtype,
        $items_id,
        (int) Session::getLoginUserID(),
        ReactionProfile::canModerate(),
    ),
]);
