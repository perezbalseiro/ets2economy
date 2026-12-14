# Construye el catálogo de vehículos (camiones, remolques propios) y sus piezas/mejoras desde las defs extraídas.
import os, re, json, sys, glob
ROOT = os.environ.get('ETS2_DEFS', 'gamedefs')  # carpeta con lo extraído por dump_defs.py
# Orden de prioridad: base primero, DLC después (sobrescriben y añaden).
archives = ['def'] + sorted(d for d in os.listdir(ROOT) if d.startswith('dlc_'))
VFS = {}   # ruta relativa 'def/...' -> (archivo, ruta absoluta)
for a in archives:
    base = os.path.join(ROOT, a)
    for dp, dn, fn in os.walk(base):
        for f in fn:
            ab = os.path.join(dp, f); rel = os.path.relpath(ab, base)
            if rel.startswith('def/'): VFS[rel] = (a, ab)
DLC_NAMES = {}
for a in archives[1:]:
    m = open(os.path.join(ROOT, a, 'manifest.sii'), encoding='utf-8', errors='replace').read()
    DLC_NAMES[a] = re.search(r'display_name:\s*"DLC - ([^"]+)"', m).group(1).strip()

def loc(lang):
    d = {}
    for f in glob.glob(os.path.join(ROOT, 'locale', lang, '*')):
        t = open(f, encoding='utf-8', errors='replace').read()
        for k, v in re.findall(r'key\[\]:\s*"([^"]*)"\s*(?:#[^\n]*)?\n\s*val\[\]:\s*"((?:[^"\\]|\\.)*)"', t):
            d[k] = v
    return d
L = {'es': loc('es_es'), 'en': loc('en_gb')}
def tr(s, lang):
    if s is None: return None
    def rep(m):
        k = m.group(1)
        return L[lang].get(k, L['en'].get(k, k))
    out = re.sub(r'@@([^@]+)@@', rep, s)
    return out.replace('\\"', '"').strip()

def read_text(rel, _seen=None):
    v = VFS.get(rel)
    if not v: return ''
    t = open(v[1], encoding='utf-8', errors='replace').read()
    def inc(m):
        p = m.group(1)
        if p.startswith('/'): r = p[1:]
        else: r = os.path.normpath(os.path.join(os.path.dirname(rel), p))
        return read_text(r)
    return re.sub(r'^\s*@include\s+"([^"]+)"', inc, t, flags=re.M)

UNIT_RE = re.compile(r'^\s*([a-z_0-9]+)\s*:\s*([A-Za-z0-9_.]*)\s*\{', re.M)
def parse_units(text):
    text = re.sub(r'/\*.*?\*/', '', text, flags=re.S)
    units = []
    for m in UNIT_RE.finditer(text):
        start = m.end(); depth = 1; i = start
        while i < len(text) and depth:
            if text[i] == '{': depth += 1
            elif text[i] == '}': depth -= 1
            i += 1
        body = text[start:i-1]
        attrs = {}
        for line in body.split('\n'):
            line = line.strip()
            if not line or line.startswith('#') or line.startswith('//'): continue
            mm = re.match(r'([A-Za-z_0-9]+)(\[\d*\])?\s*:\s*(.*)$', line)
            if not mm: continue
            k, arr, v = mm.group(1), mm.group(2), mm.group(3)
            # quitar comentario final fuera de comillas
            if v.startswith('"'):
                e = re.match(r'"((?:[^"\\]|\\.)*)"', v); v = e.group(1) if e else v.strip('"')
            else:
                v = re.split(r'\s+#|\s+//', v)[0].strip()
            if arr is not None:
                cur = attrs.get(k)
                if not isinstance(cur, list): attrs[k] = []
                attrs[k].append(v)
            elif k not in attrs: attrs[k] = v
        units.append((m.group(1), m.group(2), attrs))
    return units

def num(v, f=float):
    try: return f(v)
    except: return None

def first_unit(rel):
    u = parse_units(read_text(rel))
    return u[0] if u else None

def part_from(rel, slot):
    u = first_unit(rel)
    if not u: return None
    typ, uname, a = u
    if 'price' not in a: return None
    info = a.get('info', [])
    p = {
        'file': '/' + rel, 'slot': slot, 'unit': uname, 'type': typ,
        'name_es': tr(a.get('name', ''), 'es'), 'name_en': tr(a.get('name', ''), 'en'),
        'price': num(a.get('price'), int), 'unlock': num(a.get('unlock', '0'), int) or 0,
        'part_type': a.get('part_type'), 'dlc': VFS[rel][0] if VFS[rel][0] != 'def' else None,
    }
    if info: p['info_es'] = [tr(x, 'es') for x in info]; p['info_en'] = [tr(x, 'en') for x in info]
    if typ == 'accessory_engine_data':
        p['torque_nm'] = num(a.get('torque'), int)
        hp = re.search(r'(\d+)\s*@@hp@@', ' '.join(info))
        p['hp'] = int(hp.group(1)) if hp else None
        p['volume_l'] = num(a.get('volume'))
    if typ == 'accessory_chassis_data':
        kw = a.get('kerb_weight', [])
        p['kerb_kg'] = sum(int(float(x)) for x in kw) if kw else num(a.get('trailer_mass'), int)
        if 'fuel_capacity' in a: p['fuel_l'] = num(a['fuel_capacity'])
        if 'trailer_mass' in a: p['trailer_mass_kg'] = num(a['trailer_mass'], int)
    if typ == 'accessory_transmission_data':
        p['gears'] = len(a.get('ratios_forward', [])); p['retarder'] = num(a.get('retarder', '0'), int) or 0
    if 'suitable_for' in a: p['suitable_for'] = a['suitable_for']
    if 'fuel_capacity' in a and 'fuel_l' not in p: p['fuel_l'] = num(a['fuel_capacity'])
    return p

def list_dir(prefix):
    pre = prefix.rstrip('/') + '/'
    return sorted(k for k in VFS if k.startswith(pre))

def models(kind_dir):
    out = {}
    for k in VFS:
        m = re.match(r'def/vehicle/%s/([^/]+)/data\.sii$' % kind_dir, k)
        if m: out[m.group(1)] = k
    return out

def vehicle(kind, code, data_rel):
    u = first_unit(data_rel)
    info = u[2].get('info', []) if u else []
    brand = tr(info[0], 'en') if info else ''
    series_es = tr(info[1], 'es') if len(info) > 1 else code
    series_en = tr(info[1], 'en') if len(info) > 1 else code
    base = 'def/vehicle/%s/%s' % ('truck' if kind == 'truck' else 'trailer_owned', code)
    parts = []
    for rel in list_dir(base):
        if not rel.endswith('.sii') or rel.endswith('/data.sii') or rel.endswith('lamp_setup.sii'): continue
        sub = rel[len(base)+1:].split('/')
        if sub[0] == 'configurations': continue
        if sub[0] == 'accessory': slot = 'accessory/' + sub[1]
        elif sub[0] == 'paint_job' and len(sub) > 2: slot = 'paint_job/accessory/' + sub[2] if sub[1] == 'accessory' else 'paint_job'
        else: slot = sub[0]
        p = part_from(rel, slot)
        if p: parts.append(p)
    return {'kind': kind, 'code': code, 'brand': brand, 'series_es': series_es, 'series_en': series_en,
            'dlc': VFS[data_rel][0] if VFS[data_rel][0] != 'def' else None, 'parts': parts}

def dealer_configs(dealer_dir):
    out = []
    for rel in list_dir('def/vehicle/' + dealer_dir):
        if not rel.endswith('.sii'): continue
        units = parse_units(read_text(rel))
        paths = [a['data_path'].lstrip('/') for t, n, a in units if 'data_path' in a]
        if not paths: continue
        data = [p for p in paths if p.endswith('/data.sii')]
        model = re.match(r'def/vehicle/(?:truck|trailer_owned)/([^/]+)/', data[0]).group(1) if data else None
        total = 0; missing = []; picked = {}
        for p in paths:
            if p.endswith('/data.sii'): continue
            pu = first_unit(p) if p in VFS else None
            if not pu: missing.append(p); continue
            pr = num(pu[2].get('price', '0'), int) or 0
            total += pr
            slot = p.split('/')[-2]
            picked[slot] = '/' + p
        out.append({'file': '/' + rel, 'name': os.path.basename(rel)[:-4], 'model': model,
                    'dlc': VFS[rel][0] if VFS[rel][0] != 'def' else None,
                    'price': total, 'parts': ['/' + p for p in paths], 'missing': missing})
    return out

def generic(dirs, kind):
    parts = []
    for d in dirs:
        for rel in list_dir('def/vehicle/' + d):
            if rel.endswith('.sii'):
                p = part_from(rel, d)
                if p: p['kind'] = kind; parts.append(p)
    return parts

cat = {'dlcs': DLC_NAMES, 'trucks': [], 'trailers': []}
for code, rel in sorted(models('truck').items()):
    cat['trucks'].append(vehicle('truck', code, rel))
for code, rel in sorted(models('trailer_owned').items()):
    cat['trailers'].append(vehicle('trailer', code, rel))
cat['truck_dealer'] = dealer_configs('truck_dealer')
cat['trailer_dealer'] = dealer_configs('trailer_dealer')
cat['truck_wheels'] = generic(['f_tire','r_tire','f_rim','r_rim','f_hub','r_hub','f_nuts','r_nuts','f_disc','r_disc','f_cover','r_cover','f_wheel','r_wheel'], 'truck')
tw = sorted({re.match(r'def/vehicle/trailer_wheel/([^/]+)/', k).group(1) for k in VFS if re.match(r'def/vehicle/trailer_wheel/[^/]+/', k)})
cat['trailer_wheels'] = generic(['trailer_wheel/' + x for x in tw] + ['t_wheel'], 'trailer')
json.dump(cat, open(sys.argv[1], 'w'), ensure_ascii=False, indent=0)
print('trucks', len(cat['trucks']), 'parts', sum(len(t['parts']) for t in cat['trucks']))
print('trailers', len(cat['trailers']), 'parts', sum(len(t['parts']) for t in cat['trailers']))
print('dealer', len(cat['truck_dealer']), len(cat['trailer_dealer']), 'wheels', len(cat['truck_wheels']), len(cat['trailer_wheels']))
