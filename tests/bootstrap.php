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
 * @copyright Copyright (C) 2013-2026 by openreacciones plugin team.
 * @license   GPLv2 https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/Open-SA/openreacciones
 * @link      https://github.com/pluginsGLPI/openreacciones
 * -------------------------------------------------------------------------
 */

use Glpi\Kernel\Kernel;

// En GLPI 11 GLPI_ROOT lo define el autoload del core, no se puede definir antes.
$glpi_root = dirname(__DIR__, 3);

define('GLPI_LOG_DIR', __DIR__ . '/files/_logs');
define('GLPI_LOG_LVL', 'DEBUG');

// No se define TU_USER: si está definido, GLPI 11 saltea config/local_define.php y los
// tests correrían con una config distinta a la del webserver.

$pluginLoader = require dirname(__DIR__) . '/vendor/autoload.php';
require $glpi_root . '/vendor/autoload.php';

// Composer registra el autoload del core adelante del del plugin. Si el GLPI tiene
// sus dependencias de desarrollo (CI de glpi-project) trae otro PHPUnit, y se
// mezclan clases de dos versiones. PHPUnit y sus dependencias salen siempre del
// vendor del plugin, que es el que está corriendo.
$phpunitPrefixes = [
    'PHPUnit\\',
    'SebastianBergmann\\',
    'TheSeer\\Tokenizer\\',
    'PharIo\\',
    'DeepCopy\\',
    'staabm\\SideEffectsDetector\\',
];
spl_autoload_register(
    static function (string $class) use ($pluginLoader, $phpunitPrefixes): void {
        foreach ($phpunitPrefixes as $prefix) {
            if (str_starts_with($class, $prefix)) {
                $pluginLoader->loadClass($class);

                return;
            }
        }
    },
    true,
    true,
);

// inc/includes.php ya no inicializa nada en GLPI 11 - hay que bootear el kernel, igual
// que bin/console. Sin env explícito para usar la misma base que el webserver ('testing'
// apunta a tests/config del core).
$kernel = new Kernel();
$kernel->boot();

if (!Plugin::isPluginActive("openreacciones")) {
    throw new RuntimeException(
        "Plugin openreacciones is not active: install and activate it in GLPI before running the tests",
    );
}
