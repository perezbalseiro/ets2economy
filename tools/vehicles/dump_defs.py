# Extrae a disco los ficheros de texto de def/ y locale/ de un .scs (HashFS v2)
import sys, os
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from hashfs import HashFS
src, out = sys.argv[1], sys.argv[2]
fs = HashFS(src)
name = os.path.basename(src)[:-4]
n = 0
roots = [x for x in (fs.listdir('') or [])]
for r in roots:
    if r.startswith('/') and r[1:] in ('def', 'locale'):
        for p in fs.walk(r[1:]):
            if not p.endswith(('.sii', '.sui')): continue
            b = fs.read(p)
            if b is None: continue
            dst = os.path.join(out, name, p)
            os.makedirs(os.path.dirname(dst), exist_ok=True)
            open(dst, 'wb').write(b); n += 1
    elif r.endswith('manifest.sii'):
        os.makedirs(os.path.join(out, name), exist_ok=True)
        open(os.path.join(out, name, 'manifest.sii'), 'wb').write(fs.read(r))
print(name, n)
