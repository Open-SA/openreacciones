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
 * GET/HEAD: datos del selector completo de emojis (emoji-picker-element).
 *
 * ?lang=es|en
 *
 * El componente primero hace HEAD para comparar el ETag con lo que tiene en
 * IndexedDB y solo baja el JSON (~430 KB) si cambió, así que el ETag es lo
 * que evita que se descargue en cada apertura.
 */

use GlpiPlugin\Openreacciones\Profile as ReactionProfile;

Session::checkLoginUser();

if (! ReactionProfile::canReact()) {
    http_response_code(403);
    return;
}

$langs = ['es', 'en'];
$lang  = (string) ($_GET['lang'] ?? 'en');
if (! in_array($lang, $langs, true)) {
    $lang = 'en';
}

$file = Plugin::getPhpDir('openreacciones') . '/resources/emoji-data/' . $lang . '.json';
if (! is_readable($file)) {
    http_response_code(404);
    return;
}

$etag = '"' . md5_file($file) . '"';

header('Content-Type: application/json; charset=UTF-8');
header('ETag: ' . $etag);
header('Cache-Control: private, max-age=86400');

if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);
    return;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    return;
}

readfile($file);
