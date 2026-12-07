import { ediciones, tienda, wompi } from '@/data/libro'
import { porWompi } from '@/lib/checkout'
import { SITE_URL } from '@/lib/site'

export const dynamic = 'force-static'

/**
 * Catálogo para public/api/wompi.php (sale en out/api/catalogo.json). El PHP calcula el total
 * con ESTOS precios: del navegador solo acepta edición y cantidad. Una sola fuente: src/data/libro.ts.
 * No lleva nada secreto (la llave pública es pública por diseño).
 */
export function GET() {
  return Response.json({
    sitio: SITE_URL,
    moneda: tienda.moneda,
    cantidadMaxima: tienda.cantidadMaxima,
    llavePublica: wompi.llavePublica,
    pedirDireccion: wompi.pedirDireccion === true,
    ediciones: ediciones.filter(porWompi).map((e) => ({ id: e.id, nombre: e.nombre, precio: e.precio })),
  })
}
