#!/usr/bin/env python3
"""Empaqueta el mod en mod/build: ets2economy.scs (el que lleva el programa) y workshop/ (la carpeta para subir a Steam)."""
import pathlib
import shutil
import zipfile

ROOT = pathlib.Path(__file__).resolve().parent
SRC, OUT = ROOT / "src", ROOT / "build"


def package(target):
    with zipfile.ZipFile(target, "w", zipfile.ZIP_DEFLATED) as z:
        for f in sorted(p for p in SRC.rglob("*") if p.is_file()):
            # Fecha fija: el mismo contenido da siempre el mismo fichero, y el programa solo lo copia si cambia
            info = zipfile.ZipInfo(f.relative_to(SRC).as_posix(), (2026, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            z.writestr(info, f.read_bytes())


shutil.rmtree(OUT, ignore_errors=True)
(OUT / "workshop").mkdir(parents=True)
package(OUT / "ets2economy.scs")
package(OUT / "workshop" / "universal.zip")
shutil.copy(ROOT / "versions.sii", OUT / "workshop")
print("mod/build listo")
