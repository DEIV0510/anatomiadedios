# ANATOMÍA DE DIOS — landing de venta

Landing inmersiva para vender el libro **ANATOMÍA DE DIOS** de **Elkin Ferney Gomez Medina**.
Estética de «interfaz secreta»: negro, verde neón como luz de acento y el dorado de la portada en detalles.

- Next.js 16 (App Router, export estático) + React 19 + Tailwind CSS 4
- GSAP + ScrollTrigger + SplitText (cargados en un solo bloque diferido), Lucide
- Sin servidor: se publica en Vercel, Netlify, Hostinger o cualquier hosting estático

## Comandos

```bash
npm install
npm run dev        # http://localhost:5431 (muestra los datos pendientes)
npm run build      # genera out/ (sitio estático listo para subir)
npm start          # sirve out/ en http://localhost:5432
npm run assets     # regenera video, imágenes, favicon y Open Graph desde assets/source
```

## De dónde sale cada cosa

Material original (carpeta `libro` del cliente) copiado en `assets/source/`:

| Archivo | Uso |
| --- | --- |
| `hero.mp4` | Video del hero: AV1 + H.264, versión 1280×720 y recorte vertical 576×720 para móvil, sin audio (4,6 MB → 0,5–1,2 MB) |
| `libro-mockup.png` | Tarjeta del producto, imagen Open Graph y la portada **aplanada** (solo se deshizo la perspectiva del mockup, sin redibujar) para el libro 3D |

Todos los textos y datos de la página están en **`src/data/libro.ts`**, marcados según su origen:
`[portada]`, `[video]` o `[brief]`. Nada se inventó: lo que no aparece en los materiales quedó en `null`.

## Datos pendientes (completar en `src/data/libro.ts`)

Mientras falten, esas piezas **no se publican** (en `npm run dev` se ven como «PENDIENTE» y hay un panel con la lista):

| Dato | Campo | Qué se activa al completarlo |
| --- | --- | --- |
| Link de pago o WhatsApp de ventas | `checkout.url` / `checkout.whatsapp` | Los botones COMPRAR llevan al pago |
| Precio | `ediciones[0].precio` | Precio en tarjeta, compra rápida, barra móvil, FAQ y datos estructurados |
| Formato (físico, digital…) | `ediciones[0].formato` | Tarjeta y FAQ |
| Otras ediciones o combos | `ediciones` | Tarjetas seleccionables |
| Testimonios reales | `testimonios` | Sección «Quienes ya cruzaron el umbral» |
| Métodos de pago y seguridad | `metodosPago`, `seguridadPago` | Sección «Métodos de pago y seguridad» |
| Envío o entrega | `envio` | FAQ |
| Texto de confianza | `confianza.compra` | Bajo los botones de compra |
| Contacto, redes, políticas | `contacto`, `redes`, `politicasUrl` | Footer y FAQ |
| Sinopsis y ficha técnica (opcional) | `libro.sinopsis`, `libro.ficha` | Sección «Más que un libro» |

El checkout acepta cualquier pasarela con link (Wompi, Mercado Pago, Hotmart, Shopify, Stripe…); el link admite
`{cantidad}` y `{edicion}`. Con WhatsApp, el pedido llega armado (edición, cantidad y total).

## Dominio

El sitio vive en **https://anatomiadedios.com**, en Hostinger (sitio PHP/HTML del plan Premium), sin Vercel.
Para otro dominio, define `NEXT_PUBLIC_SITE_URL` al compilar (canonical, Open Graph, sitemap y datos estructurados).

### Publicar un cambio en Hostinger

1. `npm run build` → genera `out/` con `.htaccess` (dominio canónico, caché, 404) y `_next/static/.htaccess`.
2. `python scripts/zip_out.py out anatomia-web.zip` (rutas con `/`; no usar Compress-Archive).
3. Subir el CONTENIDO de `out/` a `public_html` (hPanel → Sitios web → anatomiadedios.com → Archivos),
   reemplazando lo anterior. Un push a GitHub no cambia el dominio.

## Pagos con Wompi (Checkout Web)

Comercio «anatomiadedios» (llave pública en `src/data/libro.ts` → `wompi`). Flujo:

1. Panel de compra en 2 pasos: pedido (cantidad) → **datos de envío** (nombre, documento, celular, correo,
   departamento, ciudad, dirección, autorización de datos). Reglas en `src/lib/envio.ts`; el servidor valida lo mismo.
2. «Ir a pagar» manda `{edicion, cantidad, cliente}` a `public/api/wompi.php` (PHP en Hostinger). El PHP toma el
   precio de `api/catalogo.json` (sale del build, desde `libro.ts`), guarda el pedido, arma la referencia
   `AD-LIBRO-2U-AAMMDD-XXXXXXXXXX`, firma `SHA256(referencia + centavos + COP + secreto)` y devuelve la URL de Wompi
   con los datos del cliente y la dirección de envío ya llenos.
3. Wompi cobra el valor exacto y vuelve a `/pago/?id=…`; `api/wompi-estado.php` le pregunta a Wompi el estado
   real, compara el importe con el del pedido y deja el pedido al día.
4. `api/wompi-eventos.php` recibe los avisos de Wompi (aunque el cliente cierre la pestaña). Nunca confía en el
   aviso: le pregunta a la API de Wompi el estado real de la transacción.

### Pedidos (para despachar)

En Hostinger, junto a `public_html` (fuera de la web): carpeta `pedidos/`.

- `PEDIDOS-PAGADOS.csv` — la lista para enviar: solo pagos aprobados, con nombre, documento, celular, correo y dirección.
  Se abre en Excel (descargar desde el Administrador de archivos).
- `todos-los-pedidos.csv` — todos los intentos con su estado (sin confirmar, en proceso, pagado, rechazado…).
  «Sin confirmar» = el cliente fue a Wompi y no volvió a la web. Si en el panel de Wompi hay un pago aprobado con
  esa referencia, los datos de envío están en esa fila (y también en el detalle de la transacción en Wompi).
- `AD-….json` — un archivo por pedido. Los que no se confirman como pagados se borran solos a los 30 días.
- Aviso por correo de cada pago aprobado: al poner `contacto.email` en `libro.ts` (usa `mail()` de Hostinger).

### Configuración en Wompi y Hostinger

- **Secreto de integridad:** SOLO en Hostinger, en `wompi-secreto.txt` junto a `public_html` (no dentro). Nunca en el repo.
- **URL de eventos (opcional, sin configurar a propósito):** funciona sin ella; el pedido se confirma cuando el
  cliente vuelve a `/pago/`. Si algún día se quiere que se confirme aunque cierre la pestaña: comercios.wompi.co →
  Desarrolladores → `https://anatomiadedios.com/api/wompi-eventos.php` (ya está publicada y probada). Opcional
  además: el **secreto de eventos** (`prod_events_…`) en otra línea de `wompi-secreto.txt`.
- **Diagnóstico:** `https://anatomiadedios.com/api/wompi.php?diagnostico` (no muestra secretos).
- **Sin precio no se cobra:** el botón de Wompi se activa solo en las ediciones tipo «libro» con `precio`.

### Seguridad

- El precio lo pone el servidor; los datos se validan en el navegador y otra vez en el servidor.
- `wompi.php` solo acepta JSON de esta misma web (Origin), cuerpos de hasta 8 KB y 20 intentos cada 10 minutos
  por IP (400 por hora en total). Campo trampa contra bots.
- Cabeceras (`public/.htaccess`): HSTS, CSP (sin marcos, formularios solo a esta web), `X-Frame-Options: DENY`.
  Cada página lleva además una CSP de scripts por huella sha256 (`scripts/fix-export.mjs`).
- Política de datos y compras: `/politicas/` (Ley 1581 de 2012 y Ley 1480 de 2011).
- Pruebas: `php scripts/prueba-wompi.php` (firma contra la documentación de Wompi, avisos, datos, pedidos, CSV).

