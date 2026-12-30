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

use Glpi\Plugin\Hooks;
use GlpiPlugin\Openreacciones\Profile as ReactionProfile;
use GlpiPlugin\Openreacciones\ReactionNotification;

define('PLUGIN_OPENREACCIONES_VERSION', '12.0.2');

// Minimal GLPI version, inclusive
define('PLUGIN_OPENREACCIONES_MIN_GLPI_VERSION', '12.0.0');

// Maximum GLPI version, exclusive
define('PLUGIN_OPENREACCIONES_MAX_GLPI_VERSION', '12.0.99');

/**
 * Init hooks of the plugin.
 * REQUIRED
 */
function plugin_init_openreacciones(): void
{
    /** @var array<string, array<string, mixed>> $PLUGIN_HOOKS */
    global $PLUGIN_HOOKS;

    // Sin Hooks::CSRF_COMPLIANT: GLPI 12 lo eliminó. El core valida el CSRF
    // de todos los POST por los headers del navegador (Origin /
    // Sec-Fetch-Site), sin token.

    $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['openreacciones'] = [
        'ITILFollowup' => 'plugin_openreacciones_item_purge',
        'User'         => 'plugin_openreacciones_item_purge',
    ];

    // Derechos por perfil: pestaña Reacciones en Administración > Perfiles, y
    // valor por defecto para los perfiles que se creen después de instalar.
    Plugin::registerClass(ReactionProfile::class, ['addtabon' => ['Profile']]);

    // Interfaz simplificada: al cargar un perfil self-service, GLPI saca de la
    // sesión todo derecho que no esté en Profile::$helpdesk_rights
    // (Profile::cleanProfile). Sin esto esos perfiles nunca tienen Ver ni
    // Reaccionar, aunque estén tildados en la pestaña.
    if (! in_array(ReactionProfile::RIGHT, Profile::$helpdesk_rights, true)) {
        Profile::$helpdesk_rights[] = ReactionProfile::RIGHT;
    }

    $PLUGIN_HOOKS[Hooks::ITEM_ADD]['openreacciones'] = [
        'Profile' => [ReactionProfile::class, 'onProfileAdd'],
    ];

    foreach (ReactionNotification::getTargetClasses() as $targetClass) {
        $PLUGIN_HOOKS['item_get_events']['openreacciones'][$targetClass]
            = [ReactionNotification::class, 'addEvents'];
        $PLUGIN_HOOKS['item_add_targets']['openreacciones'][$targetClass]
            = [ReactionNotification::class, 'addTargets'];
        $PLUGIN_HOOKS['item_action_targets']['openreacciones'][$targetClass]
            = [ReactionNotification::class, 'actionTargets'];
        $PLUGIN_HOOKS['item_get_datas']['openreacciones'][$targetClass]
            = [ReactionNotification::class, 'addData'];
    }

    // El JS se carga en todas las páginas (interfaz central y simplificada) y
    // se corta solo si la página no tiene timeline.
    //
    // GLPI no expone los dominios gettext de los plugins al front: el JS lee
    // un diccionario generado desde los .po (tools/build-js-locales.py).
    $lang    = $_SESSION['glpilanguage'] ?? 'en_GB';
    $basedir = Plugin::getPhpDir('openreacciones') . '/public/js/locales/';
    if (! preg_match('/^[a-z]{2}_[A-Z]{2}$/', $lang) || ! file_exists($basedir . $lang . '.js')) {
        $lang = 'en_GB';
    }

    $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['openreacciones'] = [
        'js/locales/' . $lang . '.js',
        'js/reacciones.js',
    ];
    $PLUGIN_HOOKS[Hooks::ADD_CSS]['openreacciones'] = ['css/reacciones.css'];
}

/**
 * Get the name and the version of the plugin
 * REQUIRED
 *
 * @return array{
 *      name: string,
 *      version: string,
 *      author: string,
 *      license: string,
 *      homepage: string,
 *      requirements: array{
 *          glpi: array{
 *              min: string,
 *              max: string,
 *          }
 *      }
 * }
 */
function plugin_version_openreacciones(): array
{
    return [
        'name'         => 'openreacciones',
        'version'      => PLUGIN_OPENREACCIONES_VERSION,
        'author'       => '<a href="https://www.opensa.com.ar/">OPENSA\'</a>',
        'license'      => 'GPLv2+',
        'homepage'     => 'https://github.com/Open-SA/openreacciones',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_OPENREACCIONES_MIN_GLPI_VERSION,
                'max' => PLUGIN_OPENREACCIONES_MAX_GLPI_VERSION,
            ],
        ],
    ];
}

/**
 * Check pre-requisites before install
 * OPTIONAL
 */
function plugin_openreacciones_check_prerequisites(): bool
{
    return true;
}
