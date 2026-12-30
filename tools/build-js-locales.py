#!/usr/bin/env python3
"""
Genera public/js/locales/<lang>.js desde locales/<lang>.po

Uso (desde la raiz del plugin):
    python3 tools/build-js-locales.py

Sin dependencias externas. Correr despues de compilar los .mo para que el
diccionario del front nunca quede desfasado de los .po.
"""
import glob
import json
import os

_HEADER_FILE = os.path.join(os.path.dirname(os.path.abspath(__file__)), "HEADER")
with open(_HEADER_FILE, encoding="utf-8") as _fh:
    _LICENCE = "/**\n" + "".join(
        (" * " + line) if line.strip() else " *\n"
        for line in _fh.read().splitlines(True)
    ) + " */\n"

# Licencia igual a tools/HEADER (la valida licence-headers-check) + aviso de generado.
HEADER = _LICENCE.replace("%", "%%") + (
    "\n// Generado por tools/build-js-locales.py desde locales/%s.po: no editar a mano.\n"
)


def unquote(s):
    s = s.strip()
    if s.startswith('"') and s.endswith('"'):
        s = s[1:-1]
    return (
        s.replace("\\n", "\n")
        .replace("\\t", "\t")
        .replace('\\"', '"')
        .replace("\\\\", "\\")
    )


def parse_po(path):
    """Parser PO minimo: msgid/msgstr simples, ignora plurales y fuzzy."""
    entries = {}
    msgid = msgstr = None
    target = None
    fuzzy = pending_fuzzy = False

    def flush():
        if msgid and msgstr and not fuzzy:
            entries[msgid] = msgstr

    with open(path, encoding="utf-8") as fh:
        for raw in fh:
            line = raw.strip()
            if line.startswith("#,") and "fuzzy" in line:
                pending_fuzzy = True
                continue
            if line.startswith("#") or not line:
                continue
            if line.startswith(("msgid_plural", "msgstr[")):
                target = None  # plurales solo se usan del lado PHP
                continue
            if line.startswith("msgid "):
                flush()
                msgid, msgstr, target = unquote(line[6:]), None, "id"
                fuzzy, pending_fuzzy = pending_fuzzy, False
                continue
            if line.startswith("msgstr "):
                msgstr, target = unquote(line[7:]), "str"
                continue
            if line.startswith('"') and target == "id":
                msgid += unquote(line)
            elif line.startswith('"') and target == "str":
                msgstr += unquote(line)

    flush()
    entries.pop("", None)
    return entries


def main():
    out_dir = os.path.join("public", "js", "locales")
    os.makedirs(out_dir, exist_ok=True)

    po_files = sorted(glob.glob(os.path.join("locales", "*.po")))
    if not po_files:
        raise SystemExit("No encontre locales/*.po - corres esto desde la raiz del plugin?")

    for po in po_files:
        lang = os.path.splitext(os.path.basename(po))[0]
        body = json.dumps(parse_po(po), ensure_ascii=False, indent=2, sort_keys=True)
        dest = os.path.join(out_dir, lang + ".js")
        # Idioma del selector completo: hay datos e i18n para es y en.
        picker = "es" if lang.startswith("es") else "en"
        with open(dest, "w", encoding="utf-8") as fh:
            fh.write(HEADER % lang + "window.OPENREACCIONES_I18N = " + body + ";\n")
            fh.write('window.OPENREACCIONES_PICKER_LANG = "%s";\n' % picker)
        print(dest)


if __name__ == "__main__":
    main()
