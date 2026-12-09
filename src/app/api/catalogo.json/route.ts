import { contacto, ediciones, tienda, wompi } from '@/data/libro'
import { porWompi } from '@/lib/checkout'
import { DEPARTAMENTOS, DOCUMENTOS, MAXIMO } from '@/lib/envio'
import { SITE_URL } from '@/lib/site'

export const dynamic = 'force-static'

/**
 * Catálogo para public/api/wompi.php (sale en out/api/catalogo.json). El PHP calcula el total
 * con ESTOS precios: del navegador solo acepta edición y cantidad. Una sola fuente: src/data/libro.ts.
 * No lleva nada secreto (la llave pública es pública por diseño) ni datos de clientes.
 */
export function GET() {
  return Response.json({
    sitio: SITE_URL,
    moneda: tienda.moneda,
    cantidadMaxima: tienda.cantidadMaxima,
    llavePublica: wompi.llavePublica,
    pedirDireccion: wompi.pedirDireccion === true,
    ediciones: ediciones.filter(porWompi).map((e) => ({ id: e.id, nombre: e.nombre, precio: e.precio })),
    // Reglas de los datos de envío (las mismas del formulario: src/lib/envio.ts)
    envio: {
      departamentos: DEPARTAMENTOS,
      documentos: DOCUMENTOS.map((d) => ({ id: d.id, wompi: d.wompi, numerico: d.numerico })),
      maximo: MAXIMO,
    },
    // A dónde avisar cada pedido pagado (el correo de contacto, que ya es público). null = sin aviso
    avisoCorreo: contacto.email,
  })
}
