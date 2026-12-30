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

namespace GlpiPlugin\Openreacciones\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Test de ejemplo: sirve de punto de partida y de referencia para escribir los demás.
 *
 * ¿Para qué phpunit en un plugin?
 * - Tests unitarios (tests/Unit): prueban una clase o función aislada, sin webserver.
 *   GLPI está booteado (ver tests/bootstrap.php), así que se pueden usar sus clases y
 *   la base, pero lo ideal es que la lógica propia del plugin no dependa de eso.
 * - Tests funcionales (tests/Functional): le pegan por HTTP al plugin levantado en un
 *   GLPI real (ej. un endpoint) y verifican la respuesta de punta a punta.
 *
 * TDD, el ciclo que queremos usar:
 * 1. Rojo: escribir primero un test que describa el comportamiento nuevo y verlo fallar.
 * 2. Verde: escribir el código mínimo para que pase.
 * 3. Refactor: limpiar el código con los tests en verde como red de seguridad.
 *
 * Los tests corren en el pre-commit (al final, porque son lo más lento) y con
 * `vendor/bin/phpunit`. Cada método `test*` es un test; los nombres describen el
 * comportamiento esperado, como una especificación.
 */
class PluginSetupTest extends TestCase
{
    public function testPluginVersionDeclaresNameAndVersion(): void
    {
        $info = plugin_version_openreacciones();

        $this->assertSame('openreacciones', $info['name']);
        $this->assertSame(PLUGIN_OPENREACCIONES_VERSION, $info['version']);
    }

    public function testPluginRequiresGlpi11(): void
    {
        $requirements = plugin_version_openreacciones()['requirements']['glpi'];

        $this->assertSame(PLUGIN_OPENREACCIONES_MIN_GLPI_VERSION, $requirements['min']);
        $this->assertSame(PLUGIN_OPENREACCIONES_MAX_GLPI_VERSION, $requirements['max']);
        $this->assertTrue(
            version_compare($requirements['min'], '11.0.0', '>='),
            'El plugin debería requerir GLPI 11 o superior',
        );
    }
}
