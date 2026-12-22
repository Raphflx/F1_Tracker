"""Contraste WCAG des jetons de couleur de style.css, thème clair et sombre.
   python3 tests/contrast.py   (sortie non nulle si un couple échoue)
   Texte : 4,5:1 minimum ; éléments graphiques (pneus, encoches, bords) : 3:1."""
import re,sys
css=open(__import__('os').path.join(__import__('os').path.dirname(__file__), '..', 'style.css')).read()
def block(sel):
    i=css.index(sel); j=css.index('}',i); return dict(re.findall(r'--([\w-]+):\s*([^;]+);',css[i:j]))
light=block(':root {\n  color-scheme: light;'); dark={**light,**block(':root[data-theme="dark"]')}
def rgb(v,bg=None):
    v=v.strip()
    if v.startswith('#'):
        h=v[1:]; return tuple(int(h[k:k+2],16)/255 for k in (0,2,4))
    m=re.match(r'rgba\(([\d.]+),\s*([\d.]+),\s*([\d.]+),\s*([\d.]+)\)',v); r,g,b,a=map(float,m.groups())
    return tuple(a*c/255+(1-a)*bc for c,bc in zip((r,g,b),bg))
def L(c):
    f=lambda x: x/12.92 if x<=0.03928 else ((x+0.055)/1.055)**2.4
    r,g,b=map(f,c); return .2126*r+.7152*g+.0722*b
def cr(a,b):
    la,lb=L(a),L(b); return (max(la,lb)+.05)/(min(la,lb)+.05)
pairs=[(t,b,4.5) for t in ('ink','ink-2','ink-3') for b in ('surface','page','sunken')]
PNEUS=('soft','medium','hard','inter','wet')
pairs+=[('on-action','action',4.5),('action','page',3),('action','surface',3),
 ('gain-text','surface',4.5),('gain-text','page',4.5),('loss-text','surface',4.5),('loss-text','page',4.5),('loss-text','sunken',4.5),
 ('on-flag','flag-green',4.5),('on-flag','flag-red',4.5),('on-flag-yellow','flag-yellow',4.5),
 ('control-border','surface',3),('control-border','page',3)]
pairs+=[('on-tyre-'+t,'tyre-'+t,4.5) for t in PNEUS]
# Fond du pneu sur la surface. En clair, le jaune et le blanc officiels sont sous 3:1 :
# c'est leur contour (--tyre-line) qui doit y parvenir (DESIGN.md, section 3)
paires_clair=[('tyre-soft','surface',3),('tyre-inter','surface',3),('tyre-wet','surface',3),('tyre-line','surface',3)]
paires_sombre=[('tyre-'+t,'surface',3) for t in PNEUS]
# Texte principal sur le fond de pulsation (pulsation au plus fort, posée sur la surface)
pairs_pulse=[('ink','pulse'),('ink','pulse-best'),('ink-2','pulse')]
bad=0
for name,t in (('clair',light),('sombre',dark)):
    print('==',name)
    for f,b,need in pairs+(paires_clair if name=='clair' else paires_sombre):
        if f not in t: print(f'  {f}: absent'); continue
        bg=rgb(t[b]); fg=rgb(t[f],bg); c=cr(fg,bg); ok=c>=need; bad+=not ok
        print(f"  {'OK ' if ok else 'KO '} {f:15} sur {b:12} {c:5.2f} (min {need})")
    for f,b in pairs_pulse:
        bg=rgb(t[b],rgb(t['surface'])); fg=rgb(t[f]); c=cr(fg,bg); ok=c>=4.5; bad+=not ok
        print(f"  {'OK ' if ok else 'KO '} {f:15} sur {b:12} {c:5.2f} (min 4.5, sur surface)")
print(f'\n{bad} couple(s) en échec')
sys.exit(1 if bad else 0)
