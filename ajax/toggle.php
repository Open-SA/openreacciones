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
 * POST: pone o saca una reacción del usuario de la sesión.
 *
 * Body (x-www-form-urlencoded): itemtype, items_id, reaction
 *
 * El CSRF lo valida el core antes de llegar acá (GLPI 11.0.6+): el JS manda
 * X-Requested-With y el token en el header X-Glpi-Csrf-Token.
 *
 * A propósito NO toca el seguimiento ni el objeto ITIL: no cambia el estado ni
 * la fecha de modificación, y no dispara las notificaciones del core (Nuevo
 * seguimiento, etc.). Esa es la razón de ser del plugin. La única
 * notificación es la propia del plugin, al autor del seguimiento.
 */

use GlpiPlugin\Openreacciones\Profile as ReactionProfile;
use GlpiPlugin\Openreacciones\Reaction;
use GlpiPlugin\Openreacciones\ReactionNotification;

Session::checkLoginUser();

header('Content-Type: application/json; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'method_not_allowed']);
    return;
}

if (! ReactionProfile::canReact()) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    return;
}

$itemtype = (string) ($_POST['itemtype'] ?? '');
$items_id = (int) ($_POST['items_id'] ?? 0);
$reaction = (string) ($_POST['reaction'] ?? '');

if (! Reaction::isAllowedReaction($reaction)) {
    http_response_code(400);
    echo json_encode(['error' => 'bad_reaction']);
    return;
}

$target = Reaction::loadReactable($itemtype, $items_id);
if ($target === null) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    return;
}

$users_id = (int) Session::getLoginUserID();
$result   = Reaction::toggle($itemtype, $items_id, $users_id, $reaction);

// Solo se notifica una reacción nueva: cambiarla o quitarla no avisa, para no
// mandarle un mail al autor cada vez que alguien cambia de emoji.
if ($result === Reaction::TOGGLE_ADDED) {
    ReactionNotification::raiseForReaction($target['item'], $users_id, $reaction);
}

$summary = Reaction::summaryFor($itemtype, [$items_id], $users_id, ReactionProfile::canModerate());

echo json_encode([
    'active'    => $result !== Reaction::TOGGLE_REMOVED,
    'reactions' => (object) ($summary[$itemtype . '_' . $items_id] ?? []),
]);
