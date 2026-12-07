import math, os, sys
sys.path.insert(0,os.path.dirname(os.path.abspath(__file__)))
from text2path import text_path
OUT=sys.argv[1]; os.makedirs(OUT,exist_ok=True)
BLUE='#1E5BF0'; DEEP='#0B2A8A'; CYAN='#22D3EE'; INK='#0A1633'; MIST='#EAF6FD'
def arc(cx,cy,r,a0,a1):
    def pt(a):
        t=math.radians(a); return cx+r*math.sin(t), cy-r*math.cos(t)
    x0,y0=pt(a0); x1,y1=pt(a1)
    return f"M{x0:.1f} {y0:.1f}A{r} {r} 0 0 1 {x1:.1f} {y1:.1f}"
def glyph(chev='#fff', wave=CYAN):
    """The A-and-airwaves glyph in a 256 box."""
    return (f'<path d="M62 206L128 118L194 206" fill="none" stroke="{chev}" stroke-width="26" stroke-linecap="round" stroke-linejoin="round"/>'
            f'<path d="{arc(128,118,36,-48,48)}" fill="none" stroke="{wave}" stroke-width="16" stroke-linecap="round"/>'
            f'<path d="{arc(128,118,64,-46,46)}" fill="none" stroke="{wave}" stroke-width="16" stroke-linecap="round"/>')
def tile(gid='atg'):
    return (f'<defs><linearGradient id="{gid}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="{BLUE}"/><stop offset="1" stop-color="{DEEP}"/></linearGradient></defs>'
            f'<rect width="256" height="256" rx="58" fill="url(#{gid})"/>'+glyph())
def svg(w,h,body,extra=''):
    return f'<svg xmlns="http://www.w3.org/2000/svg" width="{w}" height="{h}" viewBox="0 0 {w} {h}"{extra}>{body}</svg>\n'
def wordmark(x,y,size,c1,c2):
    d1,w1=text_path('Atheer','InterDisplay-Bold',size,x,y,tracking=-size*0.01)
    d2,w2=text_path('SMTP','InterDisplay-SemiBold',size,x+w1+size*0.22,y,tracking=size*0.02)
    return f'<path d="{d1}" fill="{c1}"/><path d="{d2}" fill="{c2}"/>', w1+size*0.22+w2
W=lambda n,s: open(os.path.join(OUT,n),'w').write(s)

# Mark
W('logo-mark.svg', svg(256,256,tile()))
W('logo-glyph-blue.svg', svg(256,256,glyph(BLUE,CYAN)))
W('logo-glyph-white.svg', svg(256,256,glyph('#fff',CYAN)))
# Horizontal lockups: mark 96 high, wordmark cap ~ 0.5
for name,c1,c2 in (('logo-horizontal.svg',INK,BLUE),('logo-horizontal-white.svg','#fff',CYAN)):
    wm,ww=wordmark(124,66,56,c1,c2)
    w=int(124+ww+8)
    W(name, svg(w,96,f'<g transform="scale(0.375)">{tile("atg"+name[:6])}</g>'+wm))
# Stacked 300x300
wm,ww=wordmark(0,0,40,INK,BLUE)
W('logo-stacked.svg', svg(300,300,'<rect width="300" height="300" fill="#fff"/>'
  f'<g transform="translate(86 48) scale(0.5)">{tile("ats")}</g>'
  f'<g transform="translate({(300-ww)/2:.1f} 236)">{wm}</g>'))
# Banner (772x250 design space)
def banner():
    bg=(f'<defs><linearGradient id="bg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="{DEEP}"/><stop offset="1" stop-color="#06164F"/></linearGradient>'
        f'<radialGradient id="glow" cx="0.82" cy="0.5" r="0.6"><stop offset="0" stop-color="{BLUE}" stop-opacity="0.55"/><stop offset="1" stop-color="{BLUE}" stop-opacity="0"/></radialGradient></defs>'
        '<rect width="772" height="250" fill="url(#bg)"/><rect width="772" height="250" fill="url(#glow)"/>')
    waves=''.join(f'<path d="{arc(640,250,r,-62,62)}" fill="none" stroke="{CYAN}" stroke-width="{3 if i%2 else 2}" stroke-linecap="round" opacity="{0.42-i*0.045:.2f}"/>' for i,r in enumerate(range(60,560,52)))
    mark=f'<g transform="translate(56 61) scale(0.5)">{tile("atb")}</g>'
    wm,ww=wordmark(212,122,58,'#fff',CYAN)
    tl,_=text_path('Reliable WordPress email through SMTP or','Inter-Medium',20,214,160)
    tl2,_=text_path('your provider’s API. Logged, retried, alerted.','Inter-Medium',20,214,188)
    return svg(772,250,bg+waves+mark+wm+f'<path d="{tl}" fill="{MIST}" opacity="0.92"/><path d="{tl2}" fill="{MIST}" opacity="0.92"/>')
b=banner(); W('banner.svg',b)
