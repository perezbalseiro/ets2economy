"""Junta en un zip lo que dump_roads.py necesita de un .scs: los sectores .base del mapa y las definiciones de vías y ferris.

Uso: python3 extract_map.py salida.zip dlc_greece.scs [otro.scs ...]
Un DLC de mapa pesa cientos de MB; esto, unos pocos. Dentro del zip: <nombre del .scs>/<ruta en el juego>.
"""
import os
import sys
import zipfile

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'vehicles'))
from hashfs import HashFS  # noqa: E402


def wanted(path):
    return path.startswith('map/europe/') and path.endswith('.base') or path.startswith('def/') and (
        'road_look' in path or path.startswith('def/ferry'))


with zipfile.ZipFile(sys.argv[1], 'w', zipfile.ZIP_DEFLATED) as z:
    for scs in sys.argv[2:]:
        fs = HashFS(scs)
        paths = [p for root in ('map/europe', 'def') for p in fs.walk(root) if wanted(p)]
        for p in paths:
            z.writestr(os.path.splitext(os.path.basename(scs))[0] + '/' + p, fs.read(p))
        print(os.path.basename(scs), sum(p.endswith('.base') for p in paths), 'sectores', len(paths), 'ficheros')
