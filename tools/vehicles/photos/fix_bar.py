import sys, glob, numpy as np
from PIL import Image
sys.path.insert(0,'/tmp/bg'); from comp import comp
for f in sorted(glob.glob('/tmp/bg/*-*.png')):
    slug=f.split('/')[-1][:-4]
    if slug in ('fh4','fh4b'): continue
    im=Image.open(f).convert('RGBA'); a=np.array(im)
    cnt=(a[:,:,3]>128).sum(0)
    start=int(np.argmax(cnt>200))
    al=a[:,:,3]
    rows=np.where(al[:,max(0,start-90)]>100)[0]
    a[:,:max(0,start-70),3]=0
    for r in rows: a[max(0,r-12):r+13,:start+2,3]=0
    comp(Image.fromarray(a)).save('/home/claude/ets2economy/web/public/assets/vehicles/%s.webp'%slug,quality=82,method=6)
    print(slug,start)
