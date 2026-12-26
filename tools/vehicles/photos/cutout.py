import sys
from rembg import remove, new_session
from PIL import Image
sys.path.insert(0,'/tmp/bg'); from comp import comp
fs=open('/tmp/files.txt').read().split('\n')
slug,i=sys.argv[1],int(sys.argv[2])
cut=remove(Image.open(fs[i]).convert('RGB').crop((760,190,2538,1190)),session=new_session('birefnet-general'))
cut.save('/tmp/bg/%s.png'%slug)
comp(cut).save('/home/claude/ets2economy/web/public/assets/vehicles/%s.webp'%slug,quality=82,method=6)
