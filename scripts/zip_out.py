# Empaqueta out/ en un zip con rutas "/" (Compress-Archive de Windows usa "\" y Hostinger las toma como nombre).
# Uso: python scripts/zip_out.py out anatomia-web.zip
import os, sys, zipfile

src, dst = sys.argv[1], sys.argv[2]
n = 0
with zipfile.ZipFile(dst, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
    for root, dirs, files in os.walk(src):
        for f in files:
            full = os.path.join(root, f)
            rel = os.path.relpath(full, src).replace(os.sep, '/')
            ct = zipfile.ZIP_STORED if f.endswith(('.mp4', '.avif', '.webp', '.jpg', '.png')) else zipfile.ZIP_DEFLATED
            z.write(full, rel, compress_type=ct)
            n += 1
print(n, os.path.getsize(dst))
with zipfile.ZipFile(dst) as z:
    names = z.namelist()
    print('con barra invertida:', [x for x in names if chr(92) in x])
    print('htaccess:', [x for x in names if x.endswith('.htaccess')])
