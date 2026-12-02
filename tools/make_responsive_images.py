#!/usr/bin/env python3
# Generate <base>-800 / <base>-1600 AVIF+WebP variants used by pictureTag().
# Run from assets/img/:  python3 ../../tools/make_responsive_images.py  (needs Pillow >= 11 for AVIF)
# Add any new image base names to the list below.
import os, sys
from PIL import Image, ImageOps
bases = "best_broker_2024 black_ctc green_tea homepg1 homepg2 m20 orthodox_black plantation-4 plantation_landscape-2 speciality_image catalog-image market-access market-intelligence plantation_landscape sampl-room".split()
for b in bases:
    src=None
    for ext in ("jpg","png","jpeg","webp","avif"):
        if os.path.exists(f"{b}.{ext}"): src=f"{b}.{ext}"; break
    if not src: print("MISSING", b); continue
    im=ImageOps.exif_transpose(Image.open(src)).convert("RGB")
    out=[]
    for w in (800,1600):
        if im.width < w*1.05 and w==1600: continue
        r = im if im.width<=w else im.resize((w, round(im.height*w/im.width)), Image.LANCZOS)
        r.save(f"{b}-{w}.avif", quality=55, speed=6)
        r.save(f"{b}-{w}.webp", quality=78, method=5)
        out.append(f"{w}:{os.path.getsize(f'{b}-{w}.avif')//1024}K")
    print(b, src, im.size, out)
