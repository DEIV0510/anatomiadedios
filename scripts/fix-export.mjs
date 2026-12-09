// Corrige los archivos de prefetch del export estático cuando el build corre en Windows.
//
// Next 16 (export/index.js) arma el nombre `__next<segmento>.txt` reemplazando solo "/"
// por "."; en Windows las rutas de segmento vienen con "\" y terminan como carpetas
// (`__next.producto/$d$slug/__PAGE__.txt`). El navegador pide
// `__next.producto.$d$slug.__PAGE__.txt`, recibe 404 y la navegación pierde el prefetch.
// Este paso aplana esas carpetas al nombre con puntos. En Linux (Vercel) no hay nada que
// corregir y el script no hace cambios.
import crypto from 'node:crypto'
import fs from 'node:fs'
import path from 'node:path'

const OUT = path.resolve(import.meta.dirname, '../out')
let moved = 0

function filesIn(dir, base = dir) {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
    const full = path.join(dir, e.name)
    return e.isDirectory() ? filesIn(full, base) : [path.relative(base, full)]
  })
}

function walk(dir) {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name)
    if (!entry.isDirectory()) continue
    if (entry.name.startsWith('__next.')) {
      for (const rel of filesIn(full)) {
        const flat = `${entry.name}.${rel.split(path.sep).join('.')}`
        fs.renameSync(path.join(full, rel), path.join(dir, flat))
        moved++
      }
      fs.rmSync(full, { recursive: true, force: true })
    } else {
      walk(full)
    }
  }
}

if (fs.existsSync(OUT)) {
  walk(OUT)
  console.log(moved ? `fix-export: ${moved} archivos de prefetch normalizados` : 'fix-export: nada que corregir')

  // Hostinger: los archivos de _next/static llevan huella en el nombre -> caché de un año.
  const estaticos = path.join(OUT, '_next', 'static')
  if (fs.existsSync(estaticos)) {
    fs.writeFileSync(
      path.join(estaticos, '.htaccess'),
      [
        '# Archivos con huella en el nombre: se guardan un año.',
        '<IfModule mod_headers.c>',
        '  Header set Cache-Control "public, max-age=31536000, immutable"',
        '</IfModule>',
        '',
      ].join('\n'),
    )
  }

  // Seguridad: cada página solo ejecuta los scripts del sitio y SUS scripts en línea, por huella
  // (sha256). Un script inyectado (XSS) no corre. La política general (marcos, formularios,
  // orígenes) va en public/.htaccess; esta meta solo restringe los scripts de cada página.
  let paginas = 0
  for (const rel of filesIn(OUT).filter((f) => f.endsWith('.html'))) {
    const ruta = path.join(OUT, rel)
    let html = fs.readFileSync(ruta, 'utf8').replace(/<meta http-equiv="Content-Security-Policy"[^>]*>/, '')
    const huellas = new Set()
    for (const m of html.matchAll(/<script(\s[^>]*)?>([\s\S]*?)<\/script>/g)) {
      const attrs = m[1] ?? ''
      if (/\ssrc=/.test(attrs) || !m[2]) continue
      const tipo = /\stype="([^"]*)"/.exec(attrs)?.[1]
      if (tipo && tipo !== 'text/javascript' && tipo !== 'module') continue // JSON-LD y datos: no se ejecutan
      huellas.add(`'sha256-${crypto.createHash('sha256').update(m[2], 'utf8').digest('base64')}'`)
    }
    const meta = `<meta http-equiv="Content-Security-Policy" content="script-src 'self' ${[...huellas].join(' ')}; script-src-attr 'none'"/>`
    const ancla = '<meta charSet="utf-8"/>'
    html = html.includes(ancla) ? html.replace(ancla, ancla + meta) : html.replace('<head>', '<head>' + meta)
    fs.writeFileSync(ruta, html)
    paginas++
  }
  console.log(`fix-export: política de scripts por huella en ${paginas} páginas`)
}
