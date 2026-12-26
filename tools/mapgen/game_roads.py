"""Red de carreteras de ETS2 para el mapa de la web y para trazar rutas.

Uso: python3 game_roads.py mapas.zip [otro.zip ...]   (los zip los hace extract_map.py; necesita php)
     python3 game_roads.py --resumen salida.json.gz mapas.zip   (lo mismo en unos pocos MB, para llevarlo de un equipo a otro)
Escribe web/src/Domain/data/roads.php (grafo para las rutas) y web/public/assets/roads.svg y roads-detail.svg (dibujo; el
segundo es el que usa el mapa al acercarse).

Cada sector (.base) lleva la lista de objetos y, detrás, la de nodos (56 bytes: uid, posición en coma fija /256, giro,
objeto anterior, objeto siguiente, flags). Los objetos no indican su tamaño, pero no hace falta interpretarlos: los nodos
que apuntan al mismo objeto son sus extremos, y delante del uid del objeto está su tipo (3 carretera, 4 cruce, 19 ferry).
Formato: github.com/sk-zk/map-docs (versión 907 en ETS2 1.62).
"""
import collections
import gzip
import json
import math
import os
import re
import struct
import subprocess
import sys
import zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
DATA = os.path.join(HERE, '..', '..', 'web', 'src', 'Domain', 'data')
ASSETS = os.path.join(HERE, '..', '..', 'web', 'public', 'assets')
# Sin el DLC de Islandia no hay archivos de los que sacarla: líneas entre ciudades hasta que se pueda leer
ICELAND = '''husavik-akureyri blonduos-akureyri hofn-akureyri borgarnes-blonduos thorshofn-egilsstadir hofn-egilsstadir selfoss-hofn
thorshofn-husavik selfoss-reykjavik keflavik-reykjavik blonduos-holmavik isafjordur-patreksfjordur holmavik-isafjordur
olafsvik-patreksfjordur borgarnes-reykjavik borgarnes-olafsvik'''.split()
WIDTH = {'roads.svg': 1, 'roads-detail.svg': 0.45}
HIDDEN = 1 << 25 | 1 << 16  # no sale en el mapa del juego, o es carretera secreta
MOTORWAY, EXPRESSWAY, LOCAL = 0, 1, 2
ROAD, PREFAB, FERRY = 3, 4, 0x13
NODE = struct.Struct('<Q3i4f2QI')
HEADER, FLAGS_AT = 16, 52  # cabecera del sector; flags dentro del objeto, tras tipo, uid y caja de 10 floats


def token(v):
    out = ''
    while v:
        out += '0123456789abcdefghijklmnopqrstuvwxyz_'[v % 38 - 1]
        v //= 38
    return out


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
    """@return (nodos {uid: (x, z, dx, dz, anterior, siguiente)}, objetos {uid: (tipo, flags, nombre)})"""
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
    for m in re.finditer(rb'(?=[\x03\x04\x13]\0\0\0)', b[:at]):
        p = m.start()
        if p + FLAGS_AT + 4 <= at:
            uid = struct.unpack_from('<Q', b, p + 4)[0]
            if uid in wanted and uid:
                kind = b[p]
                # el nombre que interesa va tras flags y distancia de visión: el aspecto de la vía o el puerto del ferry
                name = p + FLAGS_AT + (9 if kind == ROAD else 5)
                items[uid] = (kind, struct.unpack_from('<I', b, p + FLAGS_AT)[0], token(struct.unpack_from('<Q', b, name)[0]))
    return nodes, items


def load(paths):
    """Lee los zip. @return (nodos, objetos, clase de cada vía, enlaces de ferry [(puerto, puerto, km, [(x, z)...])])"""
    nodes, items, looks, ferries = {}, {}, {}, {}
    for path in paths:
        if path.endswith('.gz'):  # lo que escribe --resumen
            n, i, k, f = json.loads(gzip.open(path).read())
            nodes.update({int(u): tuple(v) for u, v in n.items()})
            items.update({int(u): tuple(v) for u, v in i.items()})
            looks.update(k)
            ferries.update({tuple(sorted(v[:2])): (*v[:3], [tuple(p) for p in v[3]]) for v in f})
            continue
        with zipfile.ZipFile(path) as z:
            for name in z.namelist():
                b = z.read(name)
                if name.endswith('.base'):
                    n, i = sector(b)
                    nodes.update(n)
                    items.update(i)
                elif '/road_look' in name:
                    for look, body in re.findall(r'road_look\s*:\s*road\.(\w+)\s*\{(.*?)\n\s*\}', b.decode('utf-8', 'replace'), re.S):
                        lanes = re.findall(r'lanes_(?:left|right)\[\]:\s*traffic_lane\.(\S+)', body)
                        road = [x for x in lanes if x.startswith('road')]
                        looks[look] = MOTORWAY if any('motorway' in x for x in road) else EXPRESSWAY if any('expressway' in x for x in road) \
                            else None if lanes and not road and any(x.startswith('rail') for x in lanes) else LOCAL
                elif '/ferry/connection/' in name:
                    t = b.decode('utf-8', 'replace')
                    m = re.search(r'conn\.(\w+)\.(\w+)', t)
                    if m:
                        via = [(int(x) / 256, int(y) / 256) for x, y in re.findall(r'connection_positions\[\d*\]:\s*\((-?\d+),\s*-?\d+,\s*(-?\d+)\)', t)]
                        km = re.search(r'\bdistance:\s*(\d+)', t)
                        ferries[tuple(sorted(m.groups()))] = (*m.groups(), int(km[1]) if km else 0, via)
    return nodes, items, looks, list(ferries.values())


def curve(a, b):
    """Puntos intermedios de una carretera (Hermite, como la dibuja el juego), uno cada 100 m."""
    size = math.hypot(b[0] - a[0], b[1] - a[1])
    for i in range(1, int(size // 100) + 1):
        t = i / (size // 100 + 1)
        h1, h2, h3, h4 = 2 * t**3 - 3 * t**2 + 1, t**3 - 2 * t**2 + t, 3 * t**2 - 2 * t**3, t**3 - t**2
        yield tuple(h1 * a[k] + h2 * size * a[k + 2] + h3 * b[k] + h4 * size * b[k + 2] for k in (0, 1))


def to_map(points):
    """Pasa puntos del juego a unidades del mapa con el mismo código que usa la web."""
    php = """require $argv[1]; $o = []; foreach (json_decode(stream_get_contents(STDIN)) as $p) {
        $o[] = Ets2Economy\\Domain\\MapProjection::fromGame((float) $p[0], (float) $p[1], 2); } echo json_encode($o);"""
    out = subprocess.run(['php', '-r', php, os.path.join(HERE, '..', '..', 'web', 'src', 'autoload.php')],
                         input=json.dumps(points).encode(), stdout=subprocess.PIPE, check=True).stdout
    return [tuple(p) for p in json.loads(out)]


def web(lat, lon):
    return (601.8118211717167 + 750.1024326581894 * math.radians(lon),
            1373.8082923746638 - 750.1024326581894 * math.log(math.tan(math.pi / 4 + math.radians(lat) / 2)))


def svg(name, lines, step):
    """Un trazo por clase de vía, en décimas y con desplazamientos relativos para que pese poco. Mismo lienzo que europe.svg."""
    paths = collections.defaultdict(list)
    for line, _, cls in lines:
        pts = [(round(x * step * 10), round(y * step * 10)) for x, y in line]
        d, (px, py) = 'M%d %d' % pts[0], pts[0]
        for i, (x, y) in enumerate(pts[1:]):
            d += ('l' if i == 0 else '' if x - px < 0 else ' ') + '%d%s%d' % (x - px, '' if y - py < 0 else ' ', y - py)
            px, py = x, y
        paths[cls].append(d)
    style = {LOCAL: ('#2b4c5b', 6), EXPRESSWAY: ('#36606f', 8), MOTORWAY: ('#4a7f92', 9)}
    with open(os.path.join(ASSETS, name), 'w') as f:
        f.write('<svg xmlns="http://www.w3.org/2000/svg" viewBox="-10000 0 34000 9000"><g fill="none" stroke-linecap="round" stroke-linejoin="round">')
        for cls in (LOCAL, EXPRESSWAY, MOTORWAY):
            f.write('<path stroke="%s" stroke-width="%d" d="%s"/>' % (*[style[cls][0], style[cls][1] * WIDTH[name]], ''.join(paths[cls])))
        f.write('</g></svg>')
    print(name, sum(len(x[0]) for x in lines), 'puntos', os.path.getsize(os.path.join(ASSETS, name)) // 1024, 'KB')


def segments(nodes, items, looks):
    """Tramos rectos [(punto, punto, clase)] en coordenadas del juego. Los cruces unen sus entradas con el centro."""
    start, end, touch = {}, {}, collections.defaultdict(list)
    for n in nodes.values():
        for uid, side in ((n[5], start), (n[4], end)):
            if uid in items:
                side[uid] = n
                touch[uid].append(n)
    out, ports = [], {}
    used = set()
    for uid, a in start.items():
        kind, flags, look = items[uid]
        cls = looks.get(look, LOCAL)
        if kind == ROAD and uid in end and not flags & HIDDEN and cls is not None:
            b = end[uid]
            pts = [a[:2], *curve(a, b), b[:2]]
            out += [(p, q, cls) for p, q in zip(pts, pts[1:])]
            used |= {a[:2], b[:2]}
    for uid, ns in touch.items():
        if items[uid][0] == PREFAB:
            # dos cruces pueden ir pegados, sin carretera entre medias
            pts = [n[:2] for n in ns if n[:2] in used or all(items.get(u, [None])[0] == PREFAB for u in n[4:6])]
            if len(pts) > 1:
                mid = (sum(p[0] for p in pts) / len(pts), sum(p[1] for p in pts) / len(pts))
                out += [(p, mid, None) for p in pts]
        elif items[uid][0] == FERRY:
            ports[items[uid][2]] = ns[0][:2]
    return out, ports


def snap(segs, step):
    """Junta los puntos en una rejilla: funde calzadas paralelas y enlaces. @return {punto: {vecino: (km, clase)}}"""
    graph = collections.defaultdict(dict)
    for a, b, km, cls in segs:
        p, q = ((round(v[0] / step), round(v[1] / step)) for v in (a, b))
        if p != q:
            old = graph[p].get(q)
            new = (km, min(cls, old[1]) if old else cls)
            graph[p][q] = graph[q][p] = new if not old or km < old[0] else (old[0], new[1])
    return graph


def prune(graph, longest, ports):
    """Quita trozos sueltos (salvo las islas con ferry, ports en pasos de rejilla) y ramales sin salida de menos de «longest» pasos de rejilla."""
    docks = set()
    for x, y in ports:
        near = [(x + i, y + j) for i in range(-9, 10) for j in range(-9, 10) if (x + i, y + j) in graph]
        docks |= {min(near, key=lambda p: math.dist(p, (x, y)))} if near else set()
    seen = set()
    for p in list(graph):
        if p in seen:
            continue
        group, todo = [], [p]
        seen.add(p)
        while todo:
            c = todo.pop()
            group.append(c)
            for q in graph[c]:
                if q not in seen:
                    seen.add(q)
                    todo.append(q)
        if max(max(c[k] for c in group) - min(c[k] for c in group) for k in (0, 1)) < longest * 4 and docks.isdisjoint(group):
            for c in group:
                del graph[c]
    changed = True
    while changed:
        changed = False
        for p in [p for p in graph if len(graph[p]) == 1]:
            if len(graph.get(p, ())) != 1:
                continue
            path, size = [p], 0
            while len(graph[path[-1]]) < 3 and size < longest:
                step = [q for q in graph[path[-1]] if q not in path[-2:]]
                if not step:
                    break
                size += math.hypot(step[0][0] - path[-1][0], step[0][1] - path[-1][1])
                path.append(step[0])
            if size < longest and len(graph[path[-1]]) >= 3:
                changed = True
                for q in path[:-1]:
                    for r in graph.pop(q):
                        graph[r].pop(q, None)


def chains(graph, stops=()):
    """Recorre el grafo en líneas de cruce a cruce; los puntos de stops cuentan como cruces. @return [(puntos, km, clase)]"""
    def joint(p):
        n = graph[p]
        return len(n) != 2 or p in stops or len({v[1] for v in n.values()}) > 1
    done, out = set(), []
    for p in [p for p in graph if joint(p)] + list(graph):
        for q in graph[p]:
            if (p, q) in done:
                continue
            line, km, cls = [p, q], graph[p][q][0], graph[p][q][1]
            done |= {(p, q), (q, p)}
            while not joint(line[-1]) and line[-1] != p:
                nxt = next((r for r in graph[line[-1]] if r != line[-2]), None)
                if nxt is None or (line[-1], nxt) in done:
                    break
                done |= {(line[-1], nxt), (nxt, line[-1])}
                km += graph[line[-1]][nxt][0]
                line.append(nxt)
            out.append((line, km, cls))
    return out


def simplify(line, tol):
    """Douglas-Peucker."""
    keep, todo = {0, len(line) - 1}, [(0, len(line) - 1)]
    while todo:
        a, b = todo.pop()
        (x1, y1), (x2, y2) = line[a], line[b]
        size, far, at = math.hypot(x2 - x1, y2 - y1), tol, None
        for i in range(a + 1, b):
            x, y = line[i]
            d = abs((x2 - x1) * (y1 - y) - (x1 - x) * (y2 - y1)) / size if size else math.hypot(x - x1, y - y1)
            if d > far:
                far, at = d, i
        if at is not None:
            keep.add(at)
            todo += [(a, at), (at, b)]
    return [line[i] for i in sorted(keep)]


def main():
    if sys.argv[1] == '--resumen':
        nodes, items, looks, links = load(sys.argv[3:])
        nodes = {u: (*(round(v, 2) for v in n[:4]), *n[4:]) for u, n in nodes.items() if n[4] in items or n[5] in items}
        with gzip.open(sys.argv[2], 'wt') as f:
            json.dump([nodes, items, looks, links], f, separators=(',', ':'))
        return
    nodes, items, looks, links = load(sys.argv[1:])
    raw, ports = segments(nodes, items, looks)
    links = [(a, b, km, via) for a, b, km, via in links if a in ports and b in ports]
    index = {}
    for s in raw:
        for p in s[:2]:
            index.setdefault(p, len(index))
    for p in [*ports.values(), *(p for link in links for p in link[3])]:
        index.setdefault(p, len(index))
    at = to_map(list(index))
    place = lambda p: at[index[p]]  # noqa: E731
    # Los km reales se miden en el mapa de la web, que es un Mercator: así valen igual a cualquier escala del juego
    def km(a, b):
        lat = 2 * math.atan(math.exp((1373.8082923746638 - (a[1] + b[1]) / 2) / 750.1024326581894)) - math.pi / 2
        return math.hypot(a[0] - b[0], a[1] - b[1]) / 750.1024326581894 * 6371 * math.cos(lat)
    segs = [(place(a), place(b), km(place(a), place(b)), LOCAL if c is None else c) for a, b, c in raw]
    print('tramos', len(raw), 'puertos', len(ports), 'ferris', len(links))

    where = {}
    for row in open(os.path.join(HERE, 'cities.tsv'), encoding='utf-8'):
        if not row.startswith('#'):
            c = row.split('|')
            where[c[0]] = web(float(c[5]), float(c[6]))
    for a, b in (x.split('-') for x in ICELAND):
        parts = [tuple(where[a][k] + (where[b][k] - where[a][k]) * i / 40 for k in (0, 1)) for i in range(41)]
        segs += [(p, q, km(p, q) * 1.25, LOCAL) for p, q in zip(parts, parts[1:])]

    docks = lambda step: [tuple(round(v / step) for v in place(p)) for p in ports.values()]  # noqa: E731
    for name, step, spur, tol in (('roads.svg', 0.8, 9, 0.7), ('roads-detail.svg', 0.15, 7, 0.8)):
        graph = snap(segs, step)
        prune(graph, spur, docks(step))
        svg(name, [(simplify(line, tol), dist, cls) for line, dist, cls in chains(graph)], step)

    step = 0.2
    graph = snap(segs, step)
    prune(graph, 10, docks(step))
    # Un cruce junto a cada ciudad, para que las rutas acaben en ella y no en el cruce siguiente
    stops = {min(graph, key=lambda p: math.dist(p, (x / step, y / step))) for x, y in where.values()}
    ids, edges = {}, []
    node = lambda p: ids.setdefault(p, len(ids))  # noqa: E731
    for line, dist, cls in chains(graph, stops):
        inner = simplify(line, 1)[1:-1]
        edges.append((node(line[0]), node(line[-1]), round(dist, 1), cls, inner))
    tenth = lambda p: (round(p[0] * step * 10), round(p[1] * step * 10))  # noqa: E731
    for a, b, dist, via in links:
        ends = []
        for port in (a, b):
            x, y = (v / step for v in place(ports[port]))
            ends.append(min(ids, key=lambda p: (p[0] - x) ** 2 + (p[1] - y) ** 2))
        pts = [tuple(v / step for v in place(p)) for p in via]
        if pts and math.dist(pts[0], ends[0]) > math.dist(pts[-1], ends[0]):
            pts.reverse()
        edges.append((ids[ends[0]], ids[ends[1]], dist or round(km(*(tuple(v * step for v in e) for e in ends))), 3,
                      [tuple(v / step for v in place(ports[a])), *pts, tuple(v / step for v in place(ports[b]))]))
    # Islandia no tiene ferry propio en estos archivos: se une a la red por donde se ha hecho siempre en la web
    a, b = (min(ids, key=lambda p: math.dist((p[0] * step, p[1] * step), where[c])) for c in ('egilsstadir', 'bergen'))
    edges.append((ids[a], ids[b], 1200, 3, []))
    # Solo lo que está unido entre sí: así siempre hay ruta
    near = collections.defaultdict(list)
    for e in edges:
        near[e[0]].append(e[1])
        near[e[1]].append(e[0])
    group = {}
    for i in range(len(ids)):
        todo = [i]
        while todo:
            c = todo.pop()
            if c not in group:
                group[c] = i
                todo += near[c]
    main_group = collections.Counter(group.values()).most_common(1)[0][0]
    kept = {i: n for n, i in enumerate(i for i in range(len(ids)) if group[i] == main_group)}
    edges = [(kept[e[0]], kept[e[1]], *e[2:]) for e in edges if e[0] in kept]
    lost = [c for c, (x, y) in where.items() if (d := min(math.dist((p[0] * step, p[1] * step), (x, y)) for p, i in ids.items() if i in kept)) > 6]
    print('fuera de la red', len(ids) - len(kept), 'cruces; ciudades lejos de ella:', ' '.join(lost) or 'ninguna')
    ids = {p: kept[i] for p, i in ids.items() if i in kept}
    with open(os.path.join(DATA, 'roads.php'), 'w') as f:
        f.write('<?php\n// Generado por tools/mapgen/game_roads.py. No editar a mano. Coordenadas del mapa por 10.\nreturn [\n')
        f.write("// cruces: x, y, x, y...\n'nodes' => [%s],\n" % ','.join('%d,%d' % tenth(p) for p in ids))
        f.write("// [cruce, cruce, km, clase (0 autopista, 1 autovía, 2 local, 3 ferry), puntos intermedios: x, y...]\n'edges' => [\n")
        for a, b, dist, cls, inner in edges:
            f.write('[%d,%d,%g,%d%s],\n' % (a, b, dist, cls, ''.join(',%d,%d' % tenth(p) for p in inner)))
        f.write(']];\n')
    print('grafo', len(ids), 'cruces', len(edges), 'tramos', round(sum(e[2] for e in edges)), 'km')


if __name__ == '__main__':
    main()
