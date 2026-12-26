# Lectura de las definiciones del juego que comparten game_trucks.py y game_trailers.py.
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

def short(model, path, kind='truck'):
    path = re.sub(r'\.sii$', '', path)
    own = '/def/vehicle/%s/%s/' % (kind, model)
    return path[len(own):] if path.startswith(own) else 'wheel/' + path[len('/def/vehicle/'):]

def values(text, key):
    return re.findall(r'^\s*%s\[\w*\]\s*:\s*"?([^"\s]+)' % key, text, re.M)

def unit(text):
    m = re.search(r'^\s*accessory_\w+\s*:\s*([\w.\-]+)', text, re.M)
    return m.group(1) if m else ''

def brief(name):  # 4x2.volvo.fh16_2012.chassis -> chassis:4x2
    p = name.split('.')
    return p[-1] + ':' + p[0]

def php(v):
    if isinstance(v, dict): return '[' + ', '.join('%s => %s' % (php(k), php(x)) for k, x in v.items()) + ']'
    if isinstance(v, list): return '[' + ', '.join(map(php, v)) + ']'
    return str(v) if isinstance(v, int) else "'" + v.replace('\\', '\\\\').replace("'", "\\'") + "'"

def save(folder, models, tool):
    os.makedirs(folder, exist_ok=True)
    for model, d in models.items():
        with open(os.path.join(folder, model + '.php'), 'w', encoding='utf-8') as f:
            f.write('<?php\n// Generado por tools/vehicles/%s desde los ficheros del juego. No editar a mano.\nreturn [\n' % tool)
            for k, v in d.items():
                f.write('    %s => %s,\n' % (php(k), php(v)))
            f.write('];\n')
    print(len(models), 'modelos')
