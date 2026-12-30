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

document.addEventListener("DOMContentLoaded", function () {
  "use strict";

  const t = (msgid) => window.OPENREACCIONES_I18N?.[msgid] || msgid;

  // Debe coincidir con Reaction::REACTABLE_TYPES.
  const TIPOS = ["ITILFollowup"];
  const SELECTOR_ITEMS = TIPOS.map(
    (tipo) => `.timeline-item[data-itemtype="${tipo}"]`,
  ).join(", ");

  // Marca de "ya tiene barra". El MutationObserver solo procesa los items sin
  // esta marca: sin eso, cada render dispara el observer y queda en loop.
  const MARCA = "openreaccionesListo";

  /** @type {{quick: string[], canReact: boolean, canModerate: boolean, reactions: Object} | null} */
  let estado = null;
  let cargaEnCurso = false;
  const togglesEnVuelo = new Set();

  // ---------------------------------------------------------------------
  // Contexto
  // ---------------------------------------------------------------------

  // Mismo criterio que opencitaseg: desde GLPI 11.0.9 el formulario de
  // respuesta no esta en el DOM hasta abrir el panel, pero el formulario
  // principal del objeto ITIL si, con los mismos hidden.
  function contextoItil() {
    const forms = [
      document.querySelector("#new-ITILFollowup-block form"),
      document.getElementById("new-itilobject-form"),
    ];

    for (const form of forms) {
      if (!form) continue;
      const itemtype = form.querySelector('input[name="itemtype"]')?.value;
      const itemsId = form.querySelector('input[name="items_id"]')?.value;
      if (itemtype && itemsId) return { itemtype, itemsId };
    }

    // Respaldo por URL (p. ej. interfaz simplificada si el markup cambia).
    const tipos = { ticket: "Ticket", change: "Change", problem: "Problem" };
    const match = /\/(ticket|change|problem)\.form\.php$/.exec(
      window.location.pathname,
    );
    const id = new URLSearchParams(window.location.search).get("id");
    if (match && id && /^\d+$/.test(id)) {
      return { itemtype: tipos[match[1]], itemsId: id };
    }

    return null;
  }

  // La ruta base sale del src de este script: GLPI instala los plugins del
  // marketplace en marketplace/ y no en plugins/.
  function rutaBasePlugin() {
    const script = document.querySelector(
      'script[src*="openreacciones"][src*="reacciones.js"]',
    );
    if (!script) return null;

    return script.src.replace(/\/(public\/)?js\/reacciones\.js.*$/, "");
  }

  function tokenCsrf() {
    if (typeof getAjaxCsrfToken === "function") return getAjaxCsrfToken();
    return (
      document
        .querySelector('meta[property="glpi:csrf_token"]')
        ?.getAttribute("content") || ""
    );
  }

  // ---------------------------------------------------------------------
  // Datos
  // ---------------------------------------------------------------------

  function cargar() {
    if (estado !== null || cargaEnCurso) return;
    if (!document.querySelector(SELECTOR_ITEMS)) return;

    const contexto = contextoItil();
    const base = rutaBasePlugin();
    if (!contexto || !base) return;

    cargaEnCurso = true;

    fetch(
      base +
        "/ajax/reactions.php?itemtype=" +
        encodeURIComponent(contexto.itemtype) +
        "&items_id=" +
        encodeURIComponent(contexto.itemsId),
      {
        credentials: "same-origin",
        headers: { "X-Requested-With": "XMLHttpRequest" },
      },
    )
      .then((r) => (r.ok ? r.json() : null))
      .then((data) => {
        if (!data || !Array.isArray(data.quick)) return;
        // Sin "Ver reacciones" el servidor responde 403 y no se llega aca.
        // Sin "Reaccionar" se ven los contadores y el detalle, pero no el
        // boton ni el click en los chips.
        estado = {
          quick: data.quick,
          canReact: data.can_react === true,
          canModerate: data.can_moderate === true,
          reactions: data.reactions || {},
        };
        renderPendientes();
      })
      .catch(() => {
        // Sin datos no se muestra nada: el timeline sigue funcionando igual.
      })
      .finally(() => {
        cargaEnCurso = false;
      });
  }

  // clave: el emoji, tal cual lo guarda la base.
  function alternar(itemtype, itemsId, clave) {
    const base = rutaBasePlugin();
    const id = `${itemtype}_${itemsId}`;
    const llave = `${id}:${clave}`;
    if (!base || togglesEnVuelo.has(llave)) return;

    togglesEnVuelo.add(llave);

    fetch(base + "/ajax/toggle.php", {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        "X-Requested-With": "XMLHttpRequest",
        "X-Glpi-Csrf-Token": tokenCsrf(),
      },
      body: new URLSearchParams({
        itemtype,
        items_id: itemsId,
        reaction: clave,
      }),
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((data) => {
        if (!data) return;
        if (data.reactions && Object.keys(data.reactions).length > 0) {
          estado.reactions[id] = data.reactions;
        } else {
          delete estado.reactions[id];
        }
        const item = document.getElementById(id);
        if (item) renderItem(item);
      })
      .catch(() => {})
      .finally(() => {
        togglesEnVuelo.delete(llave);
      });
  }

  // ---------------------------------------------------------------------
  // Render
  // ---------------------------------------------------------------------

  function renderPendientes() {
    if (estado === null) return;
    document.querySelectorAll(SELECTOR_ITEMS).forEach((item) => {
      if (!item.dataset[MARCA]) renderItem(item);
    });
  }

  // Debajo del texto del seguimiento (validado en GLPI 11.0.11); si el markup
  // cambia y no esta, al final del contenido.
  function anclarBarra(item, barra) {
    const texto = item.querySelector(".read-only-content");
    if (texto) {
      texto.after(barra);
      return;
    }
    (item.querySelector(".timeline-content") || item).appendChild(barra);
  }

  function renderItem(item) {
    const { itemtype, itemsId } = item.dataset;
    if (!itemtype || !itemsId) return;

    item.dataset[MARCA] = "1";

    let barra = item.querySelector(".openreacciones-bar");
    if (!barra) {
      barra = document.createElement("div");
      barra.className = "openreacciones-bar";
      anclarBarra(item, barra);
    }

    const datos = estado.reactions[`${itemtype}_${itemsId}`] || {};
    barra.replaceChildren();

    // El servidor manda los emojis en el orden en que se usaron por primera
    // vez; las claves no numericas de un objeto JS conservan ese orden.
    let total = 0;
    Object.entries(datos).forEach(([emoji, r]) => {
      total += r.count;
      barra.appendChild(chip(itemtype, itemsId, emoji, r));
    });

    if (estado.canReact) {
      barra.appendChild(botonAgregar(itemtype, itemsId));
    }

    if (total > 0) {
      barra.appendChild(botonDetalle(itemtype, itemsId, total));
    }

    // Sin permiso para reaccionar y sin reacciones no hay nada que mostrar.
    barra.hidden = barra.childElementCount === 0;
  }

  function chip(itemtype, itemsId, emojiChip, r) {
    const boton = document.createElement("button");
    boton.type = "button";
    boton.className = "openreacciones-chip" + (r.mine ? " is-mine" : "");
    boton.setAttribute("aria-pressed", r.mine ? "true" : "false");
    boton.title = r.users.join(", ");

    const emoji = document.createElement("span");
    emoji.className = "openreacciones-emoji";
    emoji.textContent = emojiChip;

    const contador = document.createElement("span");
    contador.className = "openreacciones-count";
    contador.textContent = String(r.count);

    boton.append(emoji, contador);
    if (estado.canReact) {
      boton.addEventListener("click", () =>
        alternar(itemtype, itemsId, emojiChip),
      );
    } else {
      // aria-disabled y no disabled: un boton disabled no muestra el title
      // con los nombres en Chrome.
      boton.setAttribute("aria-disabled", "true");
    }

    return boton;
  }

  function botonAgregar(itemtype, itemsId) {
    const boton = document.createElement("button");
    boton.type = "button";
    boton.className = "openreacciones-add";
    boton.title = t("Add reaction");
    boton.setAttribute("aria-label", t("Add reaction"));
    boton.innerHTML = '<i class="ti ti-mood-smile"></i>';

    boton.addEventListener("click", (e) => {
      e.stopPropagation();
      abrirSelector(boton, itemtype, itemsId);
    });

    return boton;
  }

  function botonDetalle(itemtype, itemsId, total) {
    const boton = document.createElement("button");
    boton.type = "button";
    boton.className = "openreacciones-total";
    boton.title = t("Show who reacted");
    boton.textContent =
      total === 1 ? t("1 reaction") : t("%d reactions").replace("%d", total);

    boton.addEventListener("click", (e) => {
      e.stopPropagation();
      abrirDetalle(boton, itemtype, itemsId);
    });

    return boton;
  }

  // ---------------------------------------------------------------------
  // Popover (selector de emojis y detalle de quienes reaccionaron)
  // ---------------------------------------------------------------------

  let popover = null;

  function cerrarPopover() {
    if (popover) {
      popover.remove();
      popover = null;
    }
  }

  function abrirPopover(ancla, contenido, clase) {
    cerrarPopover();

    popover = document.createElement("div");
    popover.className = "openreacciones-popover " + clase;
    popover.setAttribute("role", "dialog");
    popover.appendChild(contenido);
    document.body.appendChild(popover);
    posicionarPopover(ancla);
  }

  // Debajo del ancla; si no entra en la ventana, arriba. Se vuelve a llamar
  // cuando el selector completo termina de cargar y cambia de tamano.
  function posicionarPopover(ancla) {
    if (!popover) return;

    const rect = ancla.getBoundingClientRect();
    const ancho = popover.offsetWidth;
    const alto = popover.offsetHeight;
    const vista = document.documentElement;

    const izquierda = Math.min(
      rect.left + window.scrollX,
      window.scrollX + vista.clientWidth - ancho - 8,
    );

    const entraAbajo = rect.bottom + 4 + alto <= vista.clientHeight;
    const arriba =
      entraAbajo || rect.top - 4 - alto < 0
        ? rect.bottom + window.scrollY + 4
        : rect.top + window.scrollY - alto - 4;

    popover.style.top = `${arriba}px`;
    popover.style.left = `${Math.max(8, izquierda)}px`;
  }

  function abrirSelector(ancla, itemtype, itemsId) {
    const datos = estado.reactions[`${itemtype}_${itemsId}`] || {};
    const lista = document.createElement("div");
    lista.className = "openreacciones-picker";

    estado.quick.forEach((emoji) => {
      const boton = document.createElement("button");
      boton.type = "button";
      boton.className = datos[emoji]?.mine ? "is-mine" : "";
      boton.textContent = emoji;
      boton.addEventListener("click", () => {
        cerrarPopover();
        alternar(itemtype, itemsId, emoji);
      });
      lista.appendChild(boton);
    });

    const mas = document.createElement("button");
    mas.type = "button";
    mas.className = "openreacciones-more";
    mas.title = t("More emojis");
    mas.setAttribute("aria-label", t("More emojis"));
    mas.innerHTML = '<i class="ti ti-plus"></i>';
    mas.addEventListener("click", (e) => {
      // Sin esto, el click llega al document y cierra el popover nuevo.
      e.stopPropagation();
      abrirSelectorCompleto(ancla, itemtype, itemsId);
    });
    lista.appendChild(mas);

    abrirPopover(ancla, lista, "is-picker");
  }

  // ---------------------------------------------------------------------
  // Selector completo (emoji-picker-element, en public/lib)
  // ---------------------------------------------------------------------

  // Idioma de los datos y de los textos del selector. Lo define el diccionario
  // generado (public/js/locales/<lang>.js); hay datos para es y en.
  const IDIOMA_PICKER =
    window.OPENREACCIONES_PICKER_LANG === "es" ? "es" : "en";

  let moduloPicker = null;

  // Se importa recien la primera vez que alguien abre la lista completa: son
  // ES modules y no tiene sentido cargarlos en cada pagina del timeline.
  function cargarPicker(base) {
    if (moduloPicker === null) {
      moduloPicker = Promise.all([
        import(`${base}/lib/emoji-picker-element/index.js`),
        import(`${base}/lib/emoji-picker-element/i18n/${IDIOMA_PICKER}.js`)
          .then((m) => m.default)
          .catch(() => null),
      ]).catch((error) => {
        moduloPicker = null;
        throw error;
      });
    }
    return moduloPicker;
  }

  // GLPI no usa prefers-color-scheme: el tema oscuro va por atributo en el
  // <html>. Si no esta, se decide por el color de fondo de la pagina.
  function temaOscuro() {
    const html = document.documentElement;
    if (html.dataset.glpiThemeDark !== undefined) {
      return html.dataset.glpiThemeDark === "1";
    }
    const rgb = getComputedStyle(document.body).backgroundColor.match(/\d+/g);
    if (!rgb) return false;
    const [r, g, b] = rgb.map(Number);
    return (r * 299 + g * 587 + b * 114) / 1000 < 128;
  }

  function abrirSelectorCompleto(ancla, itemtype, itemsId) {
    const base = rutaBasePlugin();
    if (!base) return;

    const contenedor = document.createElement("div");
    contenedor.className = "openreacciones-full";
    contenedor.textContent = t("Loading…");
    abrirPopover(ancla, contenedor, "is-full");

    cargarPicker(base)
      .then(([, i18n]) => {
        // El usuario pudo haber cerrado el popover mientras cargaba.
        if (!popover?.contains(contenedor)) return;

        const picker = document.createElement("emoji-picker");
        picker.locale = IDIOMA_PICKER;
        picker.dataSource = `${base}/ajax/emojidata.php?lang=${IDIOMA_PICKER}`;
        if (i18n) picker.i18n = i18n;
        picker.classList.add(temaOscuro() ? "dark" : "light");

        picker.addEventListener("emoji-click", (e) => {
          const emoji = e.detail?.unicode;
          cerrarPopover();
          if (emoji) alternar(itemtype, itemsId, emoji);
        });

        contenedor.replaceChildren(picker);
        posicionarPopover(ancla);
      })
      .catch(() => {
        contenedor.textContent = t("Could not load the emoji list");
      });
  }

  function abrirDetalle(ancla, itemtype, itemsId) {
    const datos = estado.reactions[`${itemtype}_${itemsId}`] || {};
    const lista = document.createElement("ul");
    lista.className = "openreacciones-detail";

    Object.entries(datos).forEach(([emojiFila, r]) => {
      r.users.forEach((nombre, i) => {
        const fila = document.createElement("li");
        const emoji = document.createElement("span");
        emoji.className = "openreacciones-emoji";
        emoji.textContent = emojiFila;
        const texto = document.createElement("span");
        texto.className = "openreacciones-name";
        texto.textContent = nombre; // textContent: el nombre viene de LDAP o alta manual
        fila.append(emoji, texto);

        // Los ids solo vienen para quien puede eliminar reacciones de otros.
        const idReaccion = r.ids?.[i];
        if (estado.canModerate && idReaccion) {
          fila.appendChild(botonEliminar(idReaccion, itemtype, itemsId));
        }

        lista.appendChild(fila);
      });
    });

    abrirPopover(ancla, lista, "is-detail");
  }

  // Borrado en dos clicks, sin confirm() del navegador: el primero pide
  // confirmacion en el mismo boton y el segundo borra.
  function botonEliminar(idReaccion, itemtype, itemsId) {
    const boton = document.createElement("button");
    boton.type = "button";
    boton.className = "openreacciones-delete";
    boton.title = t("Delete this reaction");
    boton.setAttribute("aria-label", t("Delete this reaction"));
    boton.innerHTML = '<i class="ti ti-trash"></i>';

    boton.addEventListener("click", (e) => {
      e.stopPropagation();
      if (!boton.classList.contains("is-armed")) {
        boton.classList.add("is-armed");
        boton.textContent = t("Click again to delete");
        return;
      }
      eliminar(idReaccion, itemtype, itemsId);
    });

    return boton;
  }

  function eliminar(idReaccion, itemtype, itemsId) {
    const base = rutaBasePlugin();
    if (!base) return;

    fetch(base + "/ajax/delete.php", {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        "X-Requested-With": "XMLHttpRequest",
        "X-Glpi-Csrf-Token": tokenCsrf(),
      },
      body: new URLSearchParams({ id: String(idReaccion) }),
    })
      .then((r) => (r.ok ? r.json() : null))
      .then((data) => {
        cerrarPopover();
        if (!data) return;
        const id = `${itemtype}_${itemsId}`;
        if (data.reactions && Object.keys(data.reactions).length > 0) {
          estado.reactions[id] = data.reactions;
        } else {
          delete estado.reactions[id];
        }
        const item = document.getElementById(id);
        if (item) renderItem(item);
      })
      .catch(() => cerrarPopover());
  }

  document.addEventListener("click", (e) => {
    if (popover && !popover.contains(e.target)) cerrarPopover();
  });
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") cerrarPopover();
  });

  // ---------------------------------------------------------------------
  // Arranque
  // ---------------------------------------------------------------------

  cargar();

  // El timeline puede renderizarse despues del DOMContentLoaded y GLPI
  // agrega items por AJAX. Solo se reacciona a items nuevos (sin MARCA).
  const observer = new MutationObserver(() => {
    if (!document.querySelector(SELECTOR_ITEMS)) return;
    if (estado === null) {
      cargar();
      return;
    }
    renderPendientes();
  });

  observer.observe(document.body, { childList: true, subtree: true });
});
