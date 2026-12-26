"""Saca las carreteras de ETS2 de un .scs de mapa (base_map.scs o un DLC de mapa).

Uso: python3 dump_roads.py fichero.scs salida.json
Salida: {"roads": [[uid, tipo, flags, x1, z1, dx1, dz1, x2, z2, dx2, dz2], ...], "prefabs": [[uid, x, z, ...], ...]}

Cada sector (.base) lleva la lista de objetos y, detrás, la de nodos (56 bytes: uid, posición en coma fija /256, giro,
objeto anterior, objeto siguiente, flags). Los objetos no indican su tamaño, pero no hace falta interpretarlos: dos nodos
que apuntan al mismo objeto son sus extremos, y delante del uid del objeto está su tipo (3 carretera, 4 cruce).
Formato: github.com/sk-zk/map-docs (versión 907 en ETS2 1.62).
"""
import json
import os
import re
import struct
import sys

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'vehicles'))
ROAD, PREFAB = 3, 4
NODE = struct.Struct('<Q3i4f2QI')
HEADER, FLAGS_AT = 16, 52  # cabecera del sector; flags dentro del objeto: tipo, uid y caja de 10 floats


def nodes_at(b):
    """Busca la lista de nodos desde el final: tras ella solo va la lista de uids de las zonas de visibilidad."""
    for children in range((len(b) - HEADER) // 8):
        tail = len(b) - 4 - 8 * children
        if tail < HEADER + 8 or struct.unpack_from('<I', b, tail)[0] != children:
            continue
        for count in range((tail - HEADER - 8) // NODE.size, -1, -1):
            at = tail - NODE.size * count - 4
            if struct.unpack_from('<I', b, at)[0] == count and all(
                    0.98 < sum(q * q for q in NODE.unpack_from(b, at + 4 + i * NODE.size)[4:8]) < 1.02 for i in range(count)):
                return at + 4, count
    raise ValueError('no encuentro la lista de nodos')


def sector(b):
    """@return (nodos {uid: (x, z, dx, dz, anterior, siguiente)}, objetos {uid: (tipo, flags)})"""
    if struct.unpack_from('<I', b, HEADER)[0] == 0 and len(b) < 64:
        return {}, {}
    at, count = nodes_at(b)
    nodes, wanted = {}, set()
    for i in range(count):
        uid, x, _, z, w, qx, qy, qz, back, fwd, _ = NODE.unpack_from(b, at + i * NODE.size)
        # hacia delante es -Z en el espacio del juego
        nodes[uid] = (x / 256, z / 256, -2 * (qx * qz + w * qy), -(1 - 2 * (qx * qx + qy * qy)), back, fwd)
        wanted |= {back, fwd}
    items = {}
    for m in re.finditer(rb'(?=[\x03\x04]\0\0\0)', b[:at]):
        p = m.start()
        if p + FLAGS_AT + 4 <= at:
            uid = struct.unpack_from('<Q', b, p + 4)[0]
            if uid in wanted and uid:
                items[uid] = (b[p], struct.unpack_from('<I', b, p + FLAGS_AT)[0])
    return nodes, items


def join(sectors):
    """Une los sectores: los extremos de una carretera pueden caer en sectores distintos."""
    nodes, items = {}, {}
    for n, i in sectors:
        nodes.update(n)
        items.update(i)
    start, end, touch = {}, {}, {}
    for n in nodes.values():
        for uid, side in ((n[5], start), (n[4], end)):
            if uid in items:
                side[uid] = n
                touch.setdefault(uid, []).append(n)
    roads = [[str(u), *items[u], *(round(v, 2) for v in start[u][:4] + end[u][:4])]
             for u in start if items[u][0] == ROAD and u in end]
    prefabs = [[str(u), *(round(v, 1) for n in ns for v in n[:2])] for u, ns in touch.items() if items[u][0] == PREFAB]
    return {'roads': roads, 'prefabs': prefabs}


if __name__ == '__main__':
    from hashfs import HashFS
    fs = HashFS(sys.argv[1])
    out, bad = [], 0
    for path in fs.walk('map/europe'):
        if path.endswith('.base'):
            try:
                out.append(sector(fs.read(path)))
            except (ValueError, struct.error) as e:
                bad += 1
                print(path, e, file=sys.stderr)
    data = join(out)
    json.dump(data, open(sys.argv[2], 'w'), separators=(',', ':'))
    print(os.path.basename(sys.argv[1]), 'sectores', len(out), 'fallos', bad, 'carreteras', len(data['roads']), 'cruces', len(data['prefabs']))
