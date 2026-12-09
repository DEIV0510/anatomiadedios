import { checkout, contacto, ediciones, libro, wompi, type Edicion } from '@/data/libro'
import { precio } from '@/lib/format'

export type MotivoError = 'sin-configurar' | 'sin-whatsapp' | 'pasarela' | 'datos' | 'limite'

export type Checkout = { ok: true; href: string; canal: 'url' | 'whatsapp' | 'wompi' } | { ok: false; motivo: MotivoError }

/** Endpoint PHP (Hostinger) que firma el pago y devuelve la URL de Wompi */
export const API_WOMPI = '/api/wompi.php'

function plantilla(url: string, edicion: Edicion, cantidad: number) {
  return url.replaceAll('{cantidad}', String(cantidad)).replaceAll('{edicion}', encodeURIComponent(edicion.id))
}

const wa = (numero: string, texto: string) => `https://wa.me/${numero.replace(/\D/g, '')}?text=${encodeURIComponent(texto)}`

/** ¿Esta edición se paga en Wompi? (libro con precio y llave pública configurada) */
export const porWompi = (e: Edicion) => e.tipo === 'libro' && !e.whatsapp && e.precio != null && e.precio > 0 && Boolean(wompi.llavePublica)

/** ¿Antes de pagar se piden los datos de envío? (libro físico por Wompi) */
export const pideEnvio = (e: Edicion) => porWompi(e) && wompi.pedirDireccion === true

/** Mensaje ya escrito de una edición con WhatsApp propio (la mentoría) */
export function mensajeWhatsApp(edicion: Edicion): string {
  if (!edicion.whatsapp) return ''
  const valor = precio(edicion.precio)
  return edicion.whatsapp.mensaje.replace('{precio}', valor ? ` Valor: ${valor}.` : '')
}

/** Arma el destino del botón de compra según lo configurado en src/data/libro.ts */
export function destinoCheckout(edicion: Edicion, cantidad: number): Checkout {
  // Mentoría (o cualquier edición con WhatsApp propio): siempre al chat, con su mensaje
  if (edicion.whatsapp) {
    const numero = edicion.whatsapp.numero || checkout.whatsapp || contacto.whatsapp
    if (!numero) return { ok: false, motivo: 'sin-whatsapp' }
    return { ok: true, canal: 'whatsapp', href: wa(numero, mensajeWhatsApp(edicion)) }
  }
  // Wompi: el servidor calcula el total y firma; el navegador solo manda edición y cantidad
  if (porWompi(edicion)) return { ok: true, canal: 'wompi', href: API_WOMPI }
  if (edicion.checkoutUrl) return { ok: true, canal: 'url', href: plantilla(edicion.checkoutUrl, edicion, cantidad) }
  if (checkout.url) return { ok: true, canal: 'url', href: plantilla(checkout.url, edicion, cantidad) }
  if (checkout.whatsapp) {
    const total = edicion.precio != null ? precio(edicion.precio * cantidad) : null
    const lineas = [
      `Hola, quiero comprar ${libro.titulo}.`,
      `Edición: ${edicion.formato ? `${edicion.nombre} (${edicion.formato})` : edicion.nombre}`,
      `Cantidad: ${cantidad}`,
      ...(total ? [`Total: ${total}`] : []),
    ]
    return { ok: true, canal: 'whatsapp', href: wa(checkout.whatsapp, lineas.join('\n')) }
  }
  return { ok: false, motivo: 'sin-configurar' }
}

/** ¿Hay algún camino de compra configurado para el libro? */
export const checkoutListo = Boolean(
  checkout.url || checkout.whatsapp || ediciones.some((e) => e.tipo === 'libro' && (e.checkoutUrl || porWompi(e))),
)

/** ¿La edición va por WhatsApp? (para rótulos e iconos del botón) */
export const vaPorWhatsApp = (e: Edicion) =>
  Boolean(e.whatsapp) || (!porWompi(e) && !e.checkoutUrl && !checkout.url && Boolean(checkout.whatsapp))
