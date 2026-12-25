"""Genera web/src/Domain/data/game_grid.php: cómo pasar las coordenadas de ETS2 (x, z) al mapa de la web.

Uso: python3 game_grid.py ciudades.json
Entrada: [[codigo_web, pais, dlc, lat, lon, x, z], ...] con la posición real y la del juego de cada ciudad.

El juego dibuja Europa con una cónica conforme de Lambert (def/map_data.sii: paralelos 37 y 65, origen 50 N 15 E). Reino
Unido e Islandia van a otra escala y desplazados: se ajustan aparte con una transformación afín. Lo que queda (el mapa
del juego no es exacto: Madrid está a 70 km de su sitio) se corrige con una malla de desplazamientos, para que un camión
aparcado en una ciudad salga encima de esa ciudad.
"""
import json
import math
import sys

import numpy as np

STEP, SMOOTH = 6000, 0.08
SCALE, TX, TY = 750.1024326581894, 601.8118211717167, 1373.8082923746638  # MapProjection.php
KX, KZ = math.radians(0.0001729241463), math.radians(0.000171570875)
P1, P2, P0 = map(math.radians, (37, 65, 50))
half = lambda p: math.tan(math.pi / 4 + p / 2)
N = math.log(math.cos(P1) / math.cos(P2)) / math.log(half(P2) / half(P1))
F = math.cos(P1) * half(P1) ** N / N
RHO0 = F / half(P0) ** N


def web(lat, lon):
    return TX + SCALE * math.radians(lon), TY - SCALE * math.log(half(math.radians(lat)))


def game_to_web(x, z):
    a, b = (x - 16660) * KX, RHO0 + (z - 4150) * KZ
    lat = 2 * math.atan((F / math.hypot(a, b)) ** (1 / N)) - math.pi / 2
    return web(math.degrees(lat), 15 + math.degrees(math.atan2(a, b) / N))


def real_to_game(lat, lon):
    rho, th = F / half(math.radians(lat)) ** N, N * math.radians(lon - 15)
    return rho * math.sin(th) / KX + 16660, (rho * math.cos(th) - RHO0) / KZ + 4150


def region(x, z):
    if x < -31100 and z < -5500:
        return 'iceland' if x < -45000 and z < -85000 else 'uk'
    return None


rows = json.load(open(sys.argv[1]))
affine = {}
for name in ('uk', 'iceland'):
    sel = [r for r in rows if region(r[5], r[6]) == name]
    src = np.array([[r[5], r[6], 1] for r in sel])
    affine[name] = np.linalg.lstsq(src, np.array([real_to_game(r[3], r[4]) for r in sel]), rcond=None)[0].T

pts = np.array([affine[g] @ [r[5], r[6], 1] if (g := region(r[5], r[6])) else (r[5], r[6]) for r in rows])
gap = np.array([web(r[3], r[4]) for r in rows]) - np.array([game_to_web(*p) for p in pts])
x0, z0 = (np.floor(pts.min(0) / STEP) * STEP).astype(int)
nx, nz = (np.ceil((pts.max(0) - (x0, z0)) / STEP)).astype(int) + 1

weights = np.zeros((len(pts), nx * nz))
for i, (x, z) in enumerate(pts):
    u, v = (x - x0) / STEP, (z - z0) / STEP
    a, b = min(nx - 2, int(u)), min(nz - 2, int(v))
    u, v = u - a, v - b
    for da, db, w in ((0, 0, (1 - u) * (1 - v)), (1, 0, u * (1 - v)), (0, 1, (1 - u) * v), (1, 1, u * v)):
        weights[i, (b + db) * nx + a + da] = w
smooth = []
for b in range(nz):
    for a in range(nx):
        for da, db in ((1, 0), (0, 1)):
            if a + da < nx and b + db < nz:
                row = np.zeros(nx * nz)
                row[b * nx + a], row[(b + db) * nx + a + da] = SMOOTH, -SMOOTH
                smooth.append(row)
smooth = np.array(smooth)
grid = np.linalg.lstsq(np.vstack([weights, smooth]), np.vstack([gap, np.zeros((len(smooth), 2))]), rcond=None)[0].round(1)
err = np.hypot(*(weights @ grid - gap).T)
print('error en unidades del mapa (mediana, p90, máximo):', np.percentile(err, [50, 90, 100]).round(1))

with open('../../web/src/Domain/data/game_grid.php', 'w') as f:
    f.write('<?php\n// Generado por tools/mapgen/game_grid.py. No editar a mano.\nreturn [\n')
    for name, m in affine.items():
        f.write("'%s' => [%s],\n" % (name, ', '.join('%.6g' % v for v in m.ravel())))
    f.write("'x0' => %d, 'z0' => %d, 'step' => %d, 'nx' => %d,\n" % (x0, z0, STEP, nx))
    for axis, k in enumerate(('dx', 'dy')):
        f.write("'%s' => [%s],\n" % (k, ','.join('%g' % (v + 0) for v in grid[:, axis])))
    f.write('];\n')
