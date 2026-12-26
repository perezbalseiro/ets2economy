# Genera web/src/Game/data/trucks/<modelo>.php: lo que el guardado necesita de cada camión y el catálogo no tiene.
# Uso: ETS2_DEFS=<carpeta de dump_defs.py> python3 -I game_trucks.py ../../web/src/Game/data/trucks
#
# axles: ejes delanteros y traseros de cada chasis (los que van antes del primer motriz llevan rueda delantera).
# defaults: piezas que el juego monta con cada una; fallback: las que pone si falta el hueco; require: huecos obligatorios.
# overrides: piezas que van siempre con otra, como la insignia del motor.
# free: piezas sin precio, que el catálogo no incluye. suitable: con qué es compatible cada pieza de las anteriores.
# paint: variantes por cabina de una pintura del catálogo. color: colores de fábrica de las pinturas.
import os, re, sys

ROOT = os.environ['ETS2_DEFS']
VFS = {}
for a in ['def'] + sorted(d for d in os.listdir(ROOT) if d.startswith('dlc_')):
    base = os.path.join(ROOT, a)
    for dp, _, fn in os.walk(base):
        for f in fn:
            ab = os.path.join(dp, f)
            VFS[os.path.relpath(ab, base)] = ab

def read(rel):
    if rel not in VFS: return ''
    t = open(VFS[rel], encoding='utf-8', errors='replace').read()
    def inc(m):
        p = m.group(1)
        return read(p[1:] if p.startswith('/') else os.path.normpath(os.path.join(os.path.dirname(rel), p)))
    t = re.sub(r'^\s*@include\s+"([^"]+)"', inc, t, flags=re.M)
    return re.sub(r'^\s*(#|//).*$', '', t, flags=re.M)

def short(model, path):
    path = re.sub(r'\.sii$', '', path)
    own = '/def/vehicle/truck/%s/' % model
    return path[len(own):] if path.startswith(own) else 'wheel/' + path[len('/def/vehicle/'):]

def values(text, key):
    return re.findall(r'^\s*%s\[\w*\]\s*:\s*"?([^"\s]+)' % key, text, re.M)

def unit(text):
    m = re.search(r'^\s*accessory_\w+\s*:\s*([\w.\-]+)', text, re.M)
    return m.group(1) if m else ''

def brief(name):  # 4x2.volvo.fh16_2012.chassis -> chassis:4x2
    p = name.split('.')
    return p[-1] + ':' + p[0]

FALLBACK = {'mirror': 'accessory/mirror'}
out = {}
for rel in sorted(VFS):
    m = re.fullmatch(r'def/vehicle/truck/([^/]+)/data\.sii', rel)
    if not m: continue
    model = m.group(1); base = 'def/vehicle/truck/%s/' % model
    data = read(rel)
    axles, defaults, overrides, paint, names, suits, color, free = {}, {}, {}, {}, {}, {}, {}, []
    fallback = []
    for f in values(data, 'fallback'):
        slot, file = f.split('|')
        file = re.sub(r'\.sii$', '', file)
        fallback.append(('wheel/' if re.match(r'[fr]_', slot) else '') + FALLBACK.get(slot, slot) + '/' + file)
    defaults[''] = [short(model, p) for p in values(data, 'defaults')]
    texts = {r[len(base):-4]: read(r) for r in VFS if r.startswith(base) and r.endswith('.sii') and r != rel}
    for code, t in sorted(texts.items()):
        slot = code.split('/')[0]
        if slot == 'chassis':
            powered = re.findall(r'^\s*powered_axle\[\w*\]\s*:\s*(\w+)', t, re.M)
            if 'true' in powered: axles[code] = [powered.index('true'), len(powered) - powered.index('true')]
        if slot == 'paint_job':
            stem = re.sub(r'_[abc]$', '', code)
            c = dict(re.findall(r'^\s*(base_color|flip_color|flake_color|mask_[rgb]_color)\s*:\s*(\([^)&]+\))', t, re.M))
            if c: color.setdefault(stem, c)
            if stem != code: paint.setdefault(stem, {})[code] = [brief(s) for s in values(t, 'suitable_for')]
            continue
        d = [short(model, p) for p in values(t, 'defaults')]
        if d: defaults[code] = list(dict.fromkeys(d))
        d = [short(model, p) for p in values(t, 'overrides')]
        if d: overrides[code] = list(dict.fromkeys(d))
    # Una pintura «x» que existe tal cual no necesita elegir variante
    paint = {k: v for k, v in paint.items() if k not in texts and not k.startswith('paint_job/accessory/')}
    color = {k: v for k, v in color.items() if not k.startswith('paint_job/accessory/')}
    # Los cables del remolque no siempre están entre las piezas por defecto, pero no cuestan nada y todos los camiones los llevan
    defaults[''] += [c for c in sorted(texts) if c.startswith('accessory/trlr_cables/') and c not in defaults['']]
    # Alguna definición nombra piezas que el juego no tiene
    known = lambda c: c in texts or c.startswith('wheel/') and 'def/vehicle/%s.sii' % c[6:] in VFS
    fallback = [c for c in fallback if known(c)]
    for d in (defaults, overrides):
        for k in d: d[k] = [c for c in d[k] if known(c)]
    used = {c for d in [*defaults.values(), *overrides.values()] for c in d} | set(fallback)
    for c in sorted(used):
        if c not in texts: continue
        names[c] = brief(unit(texts[c]))
        if not re.search(r'^\s*price\s*:\s*[1-9]', texts[c], re.M): free.append(c)
        s = [brief(x) for x in values(texts[c], 'suitable_for')]
        if s: suits[c] = s
    out[model] = {'axles': axles, 'require': ['accessory/' + x for x in values(data, 'require')], 'fallback': fallback, 'defaults': defaults, 'overrides': overrides,
                  'free': free, 'names': names, 'suitable': suits, 'paint': paint, 'color': color}

def php(v):
    if isinstance(v, dict): return '[' + ', '.join('%s => %s' % (php(k), php(x)) for k, x in v.items()) + ']'
    if isinstance(v, list): return '[' + ', '.join(map(php, v)) + ']'
    return str(v) if isinstance(v, int) else "'" + v.replace('\\', '\\\\').replace("'", "\\'") + "'"

os.makedirs(sys.argv[1], exist_ok=True)
for model, d in out.items():
    with open(os.path.join(sys.argv[1], model + '.php'), 'w', encoding='utf-8') as f:
        f.write('<?php\n// Generado por tools/vehicles/game_trucks.py desde los ficheros del juego. No editar a mano.\nreturn [\n')
        for k, v in d.items():
            f.write('    %s => %s,\n' % (php(k), php(v)))
        f.write('];\n')
print(len(out), 'modelos')
