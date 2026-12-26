import sys
from PIL import Image, ImageDraw, ImageFilter
def comp(cut, W=960, H=540):
    a=cut.getchannel('A').point(lambda v:255 if v>128 else (0 if v<20 else v))
    cut.putalpha(a)
    bb=a.getbbox(); t=cut.crop(bb)
    sc=min(W*0.78/t.width, H*0.76/t.height); t=t.resize((int(t.width*sc),int(t.height*sc)),Image.LANCZOS)
    bg=Image.new('RGB',(W,H))
    d=ImageDraw.Draw(bg)
    for y in range(H):
        c=int(248-14*y/H); d.line([(0,y),(W,y)],fill=(c,c,c+2))
    x=(W-t.width)//2; y=int(H*0.90)-t.height
    # floor shadow: ellipse under truck
    sh=Image.new('L',(W,H),0); sd=ImageDraw.Draw(sh)
    sd.ellipse((x+t.width*0.02, y+t.height-28, x+t.width*0.98, y+t.height+22),fill=120)
    sh=sh.filter(ImageFilter.GaussianBlur(18))
    # contact shadow from mask bottom
    m=Image.new('L',(W,H),0); m.paste(t.getchannel('A'),(x,y))
    cs=m.resize((W,H//8)).resize((W,H)); 
    bg.paste((60,60,66),(0,0),sh)
    bg.paste(t,(x,y),t)
    return bg
if __name__=='__main__':
    comp(Image.open(sys.argv[1]).convert('RGBA')).save(sys.argv[2],quality=85)
