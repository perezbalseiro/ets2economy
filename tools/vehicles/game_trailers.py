# Genera web/src/Game/data/trailers/<modelo>.php: lo que el guardado necesita de cada remolque y el catálogo no tiene.
# Uso: ETS2_DEFS=<carpeta de dump_defs.py> python3 -I game_trailers.py ../../web/src/Game/data/trailers
#
# configs: configuraciones de concesionario, de la más barata a la más cara; cada una es una lista de remolques enganchados (un
#   tren de carretera lleva hasta tres) con sus piezas.
# axles: ejes de cada chasis. sets: definición (trailer_def) de cada combinación de chasis y cajas que admite el juego.
# defs: atributos de esas definiciones. names y suitable: unidad de cada pieza de serie y con cuáles encaja. free: piezas sin
#   precio, que el catálogo no incluye. defaults: lo que trae cada chasis o caja en los huecos obligatorios (require).
# paint: variantes de una pintura del catálogo. color: colores de fábrica de las pinturas.
import os, re, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from game_defs import VFS, brief, read, save, short, unit, values

UNIT = re.compile(r'^\s*(\w+)\s*:\s*([\w.]+)\s*\{(.*?)\}', re.M | re.S)

def one(text, key):
    m = re.search(r'^\s*%s\s*:\s*"?([^"\s]+)' % key, text, re.M)
    return m.group(1) if m else ''

def price(code_rel):
    return int(one(read(code_rel), 'price') or 0)

DEFS = {}
for rel in VFS:
    if rel.startswith('def/vehicle/trailer_defs/'):
        for _, name, body in UNIT.findall(read(rel)):
            DEFS[name] = body

def definition(name):
    b = DEFS[name]
    return {**{k: one(b, k) for k in ('gross_trailer_weight_limit', 'chassis_mass', 'body_mass', 'axles', 'volume', 'body_type', 'chain_type', 'length')},
            'country_validity': values(b, 'country_validity'), 'mass_ratio': values(b, 'mass_ratio')}

# Un DLC puede añadir combinaciones a un modelo del juego base, con ficheros <nombre>.dlc_<paquete>.sii
stem = lambda f: re.sub(r'(\.dlc_\w+)?\.sii$', '', f)

out = {}
for rel in sorted(VFS):
    m = re.fullmatch(r'def/vehicle/trailer_owned/([^/]+)/data\.sii', rel)
    if not m: continue
    model = m.group(1); base = 'def/vehicle/trailer_owned/%s/' % model
    code = lambda p: short(model, p, 'trailer_owned')
    data = read(rel)
    texts = {r[len(base):-4]: read(r) for r in sorted(VFS) if r.startswith(base) and r.endswith('.sii') and r != rel and '/configurations/' not in r}

    configs = {}
    for r in VFS:
        if not re.fullmatch(r'def/vehicle/trailer_dealer/[^/]+/\w+\.sii', r): continue
        units = {n: (c, b) for c, n, b in UNIT.findall(read(r))}
        t = next((n for n, (c, b) in units.items() if c == 'trailer' and one(b, 'trailer_definition')), None)
        chain, cost = [], 0
        while t and t != 'null':
            paths = [one(units[a][1], 'data_path') for a in values(units[t][1], 'accessories')]
            cost += sum(price(p[1:]) for p in paths)
            chain.append(sorted({code(p) for p in paths if not p.endswith('/data.sii')}))
            own = any(p == '/' + rel for p in paths)
            t = one(units[t][1], 'slave_trailer')
        if own: configs[os.path.basename(r)[:-4]] = (cost, chain)
    configs = {k: v[1] for k, v in sorted(configs.items(), key=lambda c: (c[1][0], c[0]))}

    sets, axles = {}, {}
    for r in sorted(VFS):
        c = re.fullmatch(re.escape(base) + r'configurations/([^/]+\.sii)', r)
        if not c: continue
        chassis = [code(p)[len('chassis/'):] for p in values(read(r), 'chassis')]
        folder = base + 'configurations/%s/' % stem(c.group(1))
        for b in sorted(VFS):
            if b.startswith(folder) and b.endswith('.sii'):
                bodies = [code(p)[len('body/'):] for p in values(read(b), 'body')]
                name = one(read(b), 'trailer_definition')
                if name in DEFS: sets['+'.join(chassis) + '|' + '+'.join(bodies)] = name
    for c, t in texts.items():
        if c.startswith('chassis/'):
            n = len(re.findall(r'^\s*residual_travel\[', t, re.M))
            if not n: # sin suspensión declarada: los ejes de una combinación de un solo remolque
                n = next((int(one(DEFS[d], 'axles')) for k, d in sets.items() if k.split('|')[0] == c[len('chassis/'):]), 0)
            axles[c] = n

    require = ['accessory/' + x for x in values(data, 'require') if x != 'chassis']
    defaults = {'': [code(p) for p in values(data, 'defaults')]}
    for c, t in texts.items():
        if c.split('/')[0] in ('chassis', 'body'): defaults[c] = [code(p) for p in values(t, 'defaults')]
    defaults = {k: v for k, v in ((k, [c for c in v if os.path.dirname(c) in require and c in texts]) for k, v in defaults.items()) if v}

    paint, color = {}, {}
    for c, t in sorted(texts.items()):
        if not c.startswith('paint_job/') or c.startswith('paint_job/accessory/'): continue
        cut = c.rsplit('_', 1)[0]
        if cut not in texts: paint.setdefault(cut, {})[c] = [brief(s) for s in values(t, 'suitable_for')]
        k = dict(re.findall(r'^\s*(base_color|flip_color|flake_color|mask_[rgb]_color)\s*:\s*(\([^)&]+\))', t, re.M))
        if k: color[c] = k

    used = {c for chain in configs.values() for parts in chain for c in parts} | {c for d in defaults.values() for c in d}
    used |= {c for c in texts if c.split('/')[0] in ('chassis', 'body')}
    names, suitable, free = {}, {}, []
    for c in sorted(used):
        t = texts[c] if c in texts else read('def/vehicle/%s.sii' % c[len('wheel/'):])
        names[c] = brief(unit(t))
        if not re.search(r'^\s*price\s*:\s*[1-9]', t, re.M): free.append(c)
        s = [brief(x) for x in values(t, 'suitable_for')]
        if s and c in texts: suitable[c] = s
    out[model] = {'configs': configs, 'axles': axles, 'sets': sets, 'defs': {n: definition(n) for n in sorted(set(sets.values()))}, 'require': require,
                  'defaults': defaults, 'names': names, 'suitable': suitable, 'free': free, 'paint': paint, 'color': color}

save(sys.argv[1], out, 'game_trailers.py')
