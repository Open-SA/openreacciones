# openreacciones — GLPI plugin

Reacciones con emoji en los seguimientos de tickets, cambios y problemas de GLPI 12.

Ramas: `glpi12` (12.x, GLPI 12) y `glpi11` (11.x, GLPI 11). La versión del plugin sigue a la de GLPI.

## Por qué

Hoy, para decir "gracias" o "dale, perfecto", el solicitante agrega un seguimiento. Eso reabre el ticket si estaba resuelto o lo saca de "En espera", dispara notificaciones a todos los actores y ensucia la línea de tiempo.

Una reacción confirma que se leyó el seguimiento **sin tocar el ticket**: no cambia el estado ni la fecha de modificación, y no dispara notificaciones.

## Funcionalidades (11.0.0)

* Botón 🙂 en cada seguimiento del timeline: aparece al pasar el mouse y queda siempre visible en pantallas táctiles.
* Seis reacciones rápidas (👍 👌 😊 👏 👀 ✅) y un **+** que abre la lista completa, con buscador, categorías, tonos de piel y favoritos ([emoji-picker-element](https://github.com/nolanlawson/emoji-picker-element)). La lista se carga recién cuando alguien la abre y sus datos se sirven desde el propio GLPI, sin CDN, así que funciona en instalaciones sin internet.
* Una reacción por usuario y seguimiento, como en WhatsApp: elegir otro emoji reemplaza el anterior, y elegir el mismo lo quita.
* Chips con el emoji y el contador. Al pasar el mouse se ven los nombres.
* Notificación al autor del seguimiento (mail y navegador), evento **Reacción a un seguimiento**. Se instala **desactivada**: se activa en Configuración > Notificaciones, una por Tickets, Cambios y Problemas. Al actualizar el plugin no se toca el estado de las que ya existen. Solo avisa una reacción nueva: cambiarla o quitarla no notifica, y tampoco se notifica una reacción a un seguimiento propio.
* "N reacciones" al final abre la lista de quién reaccionó con qué.
* Funciona en la interfaz estándar y en la simplificada.

## Permisos

En Administración > Perfiles > **Reacciones** cada perfil tiene tres niveles. Reaccionar y Eliminar reacciones de otros dependen de Ver reacciones: sin Ver, la pestaña los deshabilita y el servidor tampoco los aplica.

* **Ver reacciones:** muestra la barra, los contadores y el detalle de quiénes reaccionaron. Sin este derecho la barra no aparece.
* **Reaccionar:** permite poner, cambiar y quitar la reacción propia (botón 🙂, selector completo y click en los chips).
* **Eliminar reacciones de otros:** moderación. Agrega un botón de borrar al lado de cada reacción en el detalle de quiénes reaccionaron (con doble click para confirmar). Cada borrado queda en Administración > Registros, con quién borró qué reacción de quién.

Al instalar el plugin, o al actualizar desde la 11.0.0, todos los perfiles existentes reciben Ver + Reaccionar, y los que pueden modificar perfiles (administradores) además Eliminar reacciones de otros. Los perfiles que se creen después arrancan con Ver + Reaccionar. Si el derecho ya existía, una actualización no lo toca.

## Seguridad

* Ver reacciones exige el derecho **Ver reacciones** del perfil y reaccionar exige **Reaccionar**, validados en el servidor. Además, para las dos cosas se exige `canViewItem()` sobre el seguimiento, que contempla los **seguimientos privados** y el acceso al objeto ITIL. Las reacciones de un seguimiento que el usuario no ve no se devuelven, y tampoco los nombres de quienes reaccionaron.
* Solo se acepta un emoji exacto de `resources/emojis.txt`, una lista blanca generada desde los mismos datos del selector. Nunca se guarda texto libre.
* Escritura por POST con CSRF validado por el core (en GLPI 12, por los headers `Origin` / `Sec-Fetch-Site` del navegador; sin token).
* Los nombres se insertan en el DOM con `textContent`.
* Al purgar un seguimiento o un usuario se borran sus reacciones.

## Requisitos

| Requisito | Versión |
| :--- | :--- |
| **GLPI** | `>= 12.0.0, < 12.1.0` (GLPI 11: rama `glpi11`, versiones 11.x) |
| **PHP** | `>= 8.3` |

## Estructura

```text
openreacciones/
├── setup.php                  # Versión, hooks, assets
├── hook.php                   # Install/uninstall, limpieza en item_purge
├── openreacciones.xml         # Metadata del marketplace
├── ajax/
│   ├── reactions.php          # GET: reacciones del timeline de un objeto ITIL
│   ├── toggle.php             # POST: pone/cambia/saca una reacción
│   ├── delete.php             # POST: elimina la reacción de otro (moderación)
│   └── emojidata.php          # GET/HEAD: datos del selector completo (con ETag)
├── src/
│   ├── Profile.php            # Derecho por perfil (pestaña Reacciones en Perfiles)
│   ├── Reaction.php           # Tabla, validación, visibilidad y resumen
│   └── ReactionNotification.php # Evento "Reacción a un seguimiento"
├── resources/
│   ├── emojis.txt             # Lista blanca (generada)
│   └── emoji-data/            # Datos CLDR es/en del selector (generados)
├── locales/                   # .po/.mo (en_GB, es_AR, es_ES)
├── tools/
│   ├── build-js-locales.py    # Genera public/js/locales/*.js desde los .po
│   └── update-emoji-picker.sh # Actualiza public/lib, resources/emoji-data y emojis.txt
└── public/
    ├── css/reacciones.css
    └── js/
        ├── reacciones.js      # Inyección en el timeline, selector y detalle
        └── locales/           # Diccionarios JS generados
    └── lib/emoji-picker-element/  # Selector completo (vendorizado)
```

## Desarrollo

Después de tocar el JS o el CSS, subir `PLUGIN_OPENREACCIONES_VERSION` en `setup.php`: el navegador cachea por `?v=`.

Después de tocar los `.po`:

```bash
for f in locales/*.po; do msgfmt "$f" -o "${f%.po}.mo"; done
python3 tools/build-js-locales.py
sudo -u www-data php ../../bin/console cache:clear
```

Para actualizar el selector completo o la lista de emojis (necesita node y npm):

```bash
tools/update-emoji-picker.sh
```

## Licencia

GPLv2+. Incluye `emoji-picker-element` y `emoji-picker-element-data` (Apache-2.0, ver sus `LICENSE`), que se distribuyen bajo la opción "o posterior" de la GPL (GPLv3).
