from fontTools.ttLib import TTFont
from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
FONTS={}
def font(name):
    if name not in FONTS: FONTS[name]=TTFont(f'/usr/share/fonts/opentype/inter/{name}.otf')
    return FONTS[name]
def text_path(text,fontname,size,x,y,tracking=0):
    """Return (svg path d, advance width) for text with baseline at y."""
    f=font(fontname); gs=f.getGlyphSet(); cmap=f.getBestCmap(); upm=f['head'].unitsPerEm
    sc=size/upm; pen=SVGPathPen(gs); cx=0
    hmtx=f['hmtx']
    for ch in text:
        g=cmap[ord(ch)]
        tp=TransformPen(pen,(sc,0,0,-sc,x+cx,y))
        gs[g].draw(tp)
        cx+=hmtx[g][0]*sc+tracking
    return pen.getCommands(), cx-tracking
