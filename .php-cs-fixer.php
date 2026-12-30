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
* @copyright Copyright (C) 2013-2023 by openreacciones plugin team.
* @license   GPLv2 https://www.gnu.org/licenses/gpl-2.0.html
* @link      https://github.com/pluginsGLPI/openreacciones
*-------------------------------------------------------------------------
*/

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

$finder = Finder::create()
    ->in(__DIR__)
    ->ignoreVCSIgnored(true)
    // stubs/ son copias de GLPI core (phpcs también las ignora) y create-plugin.sh
    // las borra en el plugin generado.
    ->exclude('stubs')
    ->name('*.php');

$config = new Config();

$rules = [
    '@PER-CS' => true, // Latest PER rules.
    // PER-CS colapsa los cuerpos vacíos a "{}", pero el pre-commit valida con phpcs
    // PSR-12, que exige la llave de cierre en su propia línea: sin esto, cada
    // herramienta deshace lo que arregla la otra.
    'single_line_empty_body' => false,
    // Mismo conflicto con los catch multitipo: PER-CS pide "A|B" y phpcs PSR-12
    // "A | B". Solo en los catch: los tipos unión de las firmas siguen sin espacios
    // (array|false), que es lo habitual y phpcs no lo objeta.
    'types_spaces' => ['space' => 'none', 'space_multiple_catch' => 'single'],
];

return $config
    ->setRules($rules)
    ->setFinder($finder)
    ->setCacheFile(__DIR__ . '/var/php-cs-fixer/.php-cs-fixer.cache')
;
