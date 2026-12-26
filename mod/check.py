#!/usr/bin/env python3
"""Compara el mod con los ficheros del juego (extraídos con tools/vehicles/dump_defs.py). Pasarlo con cada versión de ETS2.

Uso: check.py <carpeta con def/ del juego> <carpeta con locale/ del juego>
"""
import pathlib
import re
import sys

SRC = pathlib.Path(__file__).resolve().parent / "src"
game_def, game_locale = map(pathlib.Path, sys.argv[1:3])
errors = []


def read(p):
    text = p.read_text(encoding="utf-8-sig").replace("\r", "")
    return re.sub(r'("[^"\n]*")|(?:#|//)[^\n]*', lambda m: m[1] or "", text)


def attributes(text):
    return re.findall(r"(?m)^\s*([\w.]+(?:\[\d*\])?)\s*:(?!:)\s*([^\n]*?)\s*$", text)


for f in sorted((SRC / "def").rglob("*.s?i")):
    rel = f.relative_to(SRC)
    if not (game_def / rel).exists():
        errors.append(f"{rel}: ya no existe en el juego")
        continue
    ours, theirs = read(f), read(game_def / rel)
    if ours.count("{") != ours.count("}"):
        errors.append(f"{rel}: llaves descuadradas")
    a, b = attributes(ours), attributes(theirs)
    if f.name == "economy_data.sii":
        # Mismos campos y en el mismo orden: si SCS añade o quita uno, hay que rehacer el fichero
        if [k for k, _ in a] != [k for k, _ in b]:
            errors.append(f"{rel}: los campos no son los del juego: {sorted(set(a) ^ set(b))[:8]}")
        for (k, v), (_, w) in zip(a, b):
            if v != w:
                print(f"  {k}: {w or '(vacío)'} -> {v}")
    elif f.parent.name == "units":
        # Cámaras de fuera de la cabina: solo cambia el campo de visión
        if [x for x in b if x[0] != "camera_fov"] != [x for x in a if x[0] != "camera_fov"] or ("camera_fov", "1") not in a:
            errors.append(f"{rel}: solo debe cambiar camera_fov")
    else:
        # Los menús solo quitan cosas: nada que el juego no tenga ya
        extra = [x for x in a if x not in b]
        if extra:
            errors.append(f"{rel}: no está en el juego: {extra}")
        gone = [v.strip('"') for k, v in b if k.startswith(("screen_links", "sections")) and (k, v) not in a]
        print(f"  {rel.name}: quita {', '.join(dict.fromkeys(gone)) or 'solo categorías'}")
    for inc in re.findall(r'@include "([^"]+)"', ours):
        if not (game_def / rel).with_name(inc).exists():
            errors.append(f"{rel}: falta {inc}")

keys = {}
for d in sorted((SRC / "locale").iterdir()):
    ours = read(d / "local.override.sii")
    theirs = "".join(read(p) for p in (game_locale / "locale" / d.name).glob("*.s?i"))
    k, v = re.findall(r'key\[\]: "([^"]+)"', ours), re.findall(r'val\[\]: "([^"\n]*)"', ours)
    if len(k) != len(v) or len(set(k)) != len(k):
        errors.append(f"{d.name}: claves y textos descuadrados")
    keys[d.name] = k
    errors += [f"{d.name}: el juego no tiene el texto {x}" for x in k if f'key[]: "{x}"' not in theirs]
if len({tuple(k) for k in keys.values()}) != 1:
    errors.append("los idiomas no tienen los mismos textos")

print("\n".join("ERROR " + e for e in errors) or "Todo encaja con el juego")
sys.exit(bool(errors))
