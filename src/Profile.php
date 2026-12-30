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
use CommonGLPI;
use Html;
use Profile as GlpiProfile;
use ProfileRight;
use Session;

/**
 * Derecho propio del plugin en Administración > Perfiles > Reacciones.
 *
 *  - READ   (Ver reacciones): muestra la barra, los contadores y el detalle
 *    de quiénes reaccionaron.
 *  - CREATE (Reaccionar): permite poner, cambiar y quitar la reacción propia.
 *  - PURGE  (Eliminar reacciones de otros): moderación; muestra el botón de
 *    borrar en el detalle de quiénes reaccionaron. Cada borrado queda en los
 *    eventos de GLPI (ver ajax/delete.php).
 *
 * Mismo patrón que Profile de openformulario: la pestaña arma la matriz con
 * displayRightsChoiceMatrix() y el formulario lo guarda el core
 * (front/profile.form.php), que ya valida el derecho "profile" y el CSRF.
 */
final class Profile extends CommonDBTM
{
    public static string $rightname = 'profile';

    public const RIGHT = 'plugin_openreacciones_reaction';

    /** Valor por defecto para los perfiles existentes y los nuevos */
    public const DEFAULT_RIGHTS = READ | CREATE;

    /**
     * Valor para los perfiles que pueden modificar perfiles (administradores):
     * además pueden eliminar reacciones de otros. Mismo criterio que la
     * configuración de openformulario.
     */
    public const ADMIN_RIGHTS = READ | CREATE | PURGE;

    /**
     * @return array<int, string>
     */
    public static function getRightLabels(): array
    {
        return [
            READ   => __('See reactions', 'openreacciones'),
            CREATE => __('React', 'openreacciones'),
            PURGE  => __('Delete reactions of others', 'openreacciones'),
        ];
    }

    #[\Override]
    public static function getIcon()
    {
        return 'ti ti-mood-smile';
    }

    /**
     * @return string
     */
    #[\Override]
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof GlpiProfile && Session::haveRight(GlpiProfile::$rightname, READ)) {
            return self::createTabEntry(
                Reaction::getTypeName(Session::getPluralNumber()),
                0,
                self::class,
                self::getIcon(),
            );
        }

        return '';
    }

    #[\Override]
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof GlpiProfile) {
            self::showForProfile($item);
        }

        return true;
    }

    public static function showForProfile(GlpiProfile $profile): void
    {
        $canedit = Session::haveRight(GlpiProfile::$rightname, UPDATE);

        if ($canedit) {
            echo "<form method='post' action='" . GlpiProfile::getFormURL() . "'>";
            echo Html::hidden('id', ['value' => $profile->getID()]);
        }

        $profile->displayRightsChoiceMatrix(
            [[
                'itemtype' => Reaction::class,
                'label'    => __('Reactions on follow-ups', 'openreacciones'),
                'field'    => self::RIGHT,
                'rights'   => self::getRightLabels(),
            ]],
            [
                'canedit'       => $canedit,
                'default_class' => 'tab_bg_2',
                'title'         => Reaction::getTypeName(Session::getPluralNumber()),
            ],
        );

        echo "<p class='text-muted small mt-2'>"
            . htmlescape(__('React and Delete reactions of others require See reactions.', 'openreacciones'))
            . '</p>';

        if ($canedit) {
            echo "<div class='center'>";
            echo Html::submit(_sx('button', 'Save'), ['name' => 'update', 'class' => 'btn btn-primary']);
            echo '</div>';
            Html::closeForm();
            self::showDependencyScript();
        }
    }

    /**
     * Reaccionar y Eliminar dependen de Ver: sin Ver se destildan y se
     * deshabilitan, para que la matriz no muestre combinaciones que no hacen
     * nada. Es solo ayuda visual: el control real está en canReact() y
     * canModerate(), que exigen Ver además del nivel propio.
     *
     * El contenido de la pestaña se carga por AJAX y jQuery evalúa los
     * <script> fuera del DOM, así que los checkbox se buscan por nombre.
     */
    private static function showDependencyScript(): void
    {
        $field = '_' . self::RIGHT;
        $ver   = json_encode($field . '[' . READ . '_0]');
        $resto = json_encode([$field . '[' . CREATE . '_0]', $field . '[' . PURGE . '_0]']);

        echo <<<HTML
            <script>
            (function () {
                const porNombre = (nombre) =>
                    document.querySelector('input[type="checkbox"][name="' + nombre + '"]');
                const ver = porNombre({$ver});
                if (!ver) return;
                const dependientes = {$resto}.map(porNombre).filter(Boolean);
                const sincronizar = () => {
                    dependientes.forEach((cb) => {
                        if (!ver.checked) cb.checked = false;
                        cb.disabled = !ver.checked;
                    });
                };
                ver.addEventListener('change', sincronizar);
                // El "marcar toda la fila" de GLPI cambia los checkbox sin
                // disparar change en cada uno.
                ver.closest('table')?.addEventListener('change', () => setTimeout(sincronizar));
                sincronizar();
            })();
            </script>
            HTML;
    }

    public static function canSee(): bool
    {
        return Session::haveRight(self::RIGHT, READ);
    }

    /**
     * Reaccionar exige también Ver: un perfil guardado con Reaccionar pero sin
     * Ver (por ejemplo, editado antes de esta validación) no puede reaccionar.
     */
    public static function canReact(): bool
    {
        return self::canSee() && Session::haveRight(self::RIGHT, CREATE);
    }

    /** Eliminar reacciones de otros exige también Ver, igual que Reaccionar. */
    public static function canModerate(): bool
    {
        return self::canSee() && Session::haveRight(self::RIGHT, PURGE);
    }

    /**
     * Crea el derecho la primera vez que se instala (o al actualizar desde la
     * 11.0.0, que no lo tenía) con Ver + Reaccionar para todos los perfiles,
     * así nada cambia para quien ya usaba el plugin, y además Eliminar
     * reacciones de otros para los perfiles administradores. Si el derecho ya
     * existe no se toca: se respeta lo que haya configurado el administrador.
     */
    public static function install(): void
    {
        /** @var \DBmysql $DB */
        global $DB;

        $existe = $DB->request([
            'COUNT' => 'cnt',
            'FROM'  => ProfileRight::getTable(),
            'WHERE' => ['name' => self::RIGHT],
        ])->current();

        if ((int) ($existe['cnt'] ?? 0) > 0) {
            return;
        }

        ProfileRight::addProfileRights([self::RIGHT]);

        $admins = [];
        foreach (
            $DB->request([
                'SELECT' => ['profiles_id', 'rights'],
                'FROM'   => ProfileRight::getTable(),
                'WHERE'  => ['name' => 'profile'],
            ]) as $row
        ) {
            if (((int) $row['rights'] & UPDATE) === UPDATE) {
                $admins[(int) $row['profiles_id']] = true;
            }
        }

        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => GlpiProfile::getTable()]) as $row) {
            $id = (int) $row['id'];
            ProfileRight::updateProfileRights($id, [
                self::RIGHT => isset($admins[$id]) ? self::ADMIN_RIGHTS : self::DEFAULT_RIGHTS,
            ]);
        }

        // El perfil de la sesión que instala no relee los derechos hasta el
        // próximo login: sin esto, quien instala no ve las reacciones.
        $activo = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        if ($activo > 0) {
            $_SESSION['glpiactiveprofile'][self::RIGHT] = isset($admins[$activo])
                ? self::ADMIN_RIGHTS
                : self::DEFAULT_RIGHTS;
        }
    }

    public static function uninstall(): void
    {
        ProfileRight::deleteProfileRights([self::RIGHT]);

        if (isset($_SESSION['glpiactiveprofile'][self::RIGHT])) {
            unset($_SESSION['glpiactiveprofile'][self::RIGHT]);
        }
    }

    /**
     * Hook item_add de Profile: un perfil creado después de instalar el
     * plugin arranca con Ver + Reaccionar y no sin derechos (el core le crea
     * la fila en 0 en post_addItem). Eliminar reacciones de otros nunca se
     * da por defecto a un perfil nuevo: lo habilita el administrador.
     */
    public static function onProfileAdd(CommonDBTM $profile): void
    {
        if (! $profile instanceof GlpiProfile || $profile->getID() <= 0) {
            return;
        }

        ProfileRight::updateProfileRights($profile->getID(), [self::RIGHT => self::DEFAULT_RIGHTS]);
    }
}
