import struct, zlib, sys
from city103 import city64 as CityHash64

class HashFS:
    def __init__(self, path):
        self.f = open(path, 'rb')
        h = self.f.read(0x38)
        (magic, ver, salt, meth, ecount, esize, mcount, msize, estart, mstart, sec) = struct.unpack('<4sHH4sIIIIQQQ', h[:52])
        assert magic == b'SCS#' and ver == 2, (magic, ver)
        self.salt = salt
        self.f.seek(estart); et = zlib.decompress(self.f.read(esize))
        self.f.seek(mstart); mt = zlib.decompress(self.f.read(msize))
        self.meta = struct.unpack('<%dI' % (len(mt)//4), mt)
        self.entries = {}
        for i in range(ecount):
            hsh, midx, mcnt, flags = struct.unpack_from('<QIHH', et, i*16)
            self.entries[hsh] = (midx, mcnt, flags)
    def h(self, p):
        p = p.strip('/')
        if self.salt: p = str(self.salt) + p
        return CityHash64(p.encode())
    def _raw(self, e):
        midx, mcnt, flags = e
        for i in range(mcnt):
            v = self.meta[midx+i]; idx = v & 0xFFFFFF; t = v >> 24
            if t in (128, 129):
                d = self.meta[idx:idx+4]
                csize = d[0] & 0x0FFFFFFF; comp = d[0] >> 28; size = d[1] & 0x0FFFFFFF; off = d[3]*16
                self.f.seek(off); b = self.f.read(csize)
                if comp == 1 or (csize != size and comp == 0):
                    b = zlib.decompress(b)
                elif comp != 0:
                    raise Exception('comp %d' % comp)
                return t, b
        return None, None
    def exists(self, p): return self.h(p) in self.entries
    def read(self, p):
        e = self.entries.get(self.h(p))
        if not e: return None
        return self._raw(e)[1]
    def listdir(self, p):
        e = self.entries.get(self.h(p))
        if not e: return None
        t, b = self._raw(e)
        if t != 129: return None
        n = struct.unpack_from('<I', b)[0]
        lens = b[4:4+n]; pos = 4+n; out = []
        for L in lens:
            out.append(b[pos:pos+L].decode('utf-8', 'replace')); pos += L
        return out
    def walk(self, p=''):
        items = self.listdir(p) or []
        for it in items:
            if it.startswith('/'):
                sub = (p + it) if p else it[1:]
                yield from self.walk(sub)
            else:
                yield (p + '/' + it) if p else it

if __name__ == '__main__':
    fs = HashFS(sys.argv[1])
    print(fs.listdir(sys.argv[2] if len(sys.argv) > 2 else ''))
