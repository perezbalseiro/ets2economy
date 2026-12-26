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
            # ETS2 descarta las entradas marcadas como hechas en Unix («incompatible zip entry») y se queda con el mod vacío
            info.create_system = 0
            z.writestr(info, f.read_bytes())
            info.external_attr = 0  # writestr pone permisos de Unix si está a 0; el índice se escribe al cerrar
    with zipfile.ZipFile(target) as z:
        entries = z.infolist()
        bad = [i.filename for i in entries if (i.create_system, i.external_attr, i.flag_bits, i.extract_version) != (0, 0, 0, 20)]
        if bad or not entries or z.testzip():
            raise SystemExit(f"{target.name}: ETS2 no leería {bad or 'el fichero'}")


shutil.rmtree(OUT, ignore_errors=True)
(OUT / "workshop").mkdir(parents=True)
package(OUT / "ets2economy.scs")
package(OUT / "workshop" / "universal.zip")
shutil.copy(ROOT / "versions.sii", OUT / "workshop")
print("mod/build listo")
