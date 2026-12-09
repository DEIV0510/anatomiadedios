/**
 * Datos de envío que se piden antes de pagar en Wompi. Las MISMAS reglas se aplican en el
 * servidor (public/api/_pedidos.php): departamentos y documentos le llegan por catalogo.json,
 * así que la lista vive solo aquí.
 */

/** Los 32 departamentos de Colombia y Bogotá D.C. (orden alfabético) */
export const DEPARTAMENTOS = [
  'Amazonas',
  'Antioquia',
  'Arauca',
  'Atlántico',
  'Bogotá D.C.',
  'Bolívar',
  'Boyacá',
  'Caldas',
  'Caquetá',
  'Casanare',
  'Cauca',
  'Cesar',
  'Chocó',
  'Córdoba',
  'Cundinamarca',
  'Guainía',
  'Guaviare',
  'Huila',
  'La Guajira',
  'Magdalena',
  'Meta',
  'Nariño',
  'Norte de Santander',
  'Putumayo',
  'Quindío',
  'Risaralda',
  'San Andrés y Providencia',
  'Santander',
  'Sucre',
  'Tolima',
  'Valle del Cauca',
  'Vaupés',
  'Vichada',
] as const

/**
 * Documentos aceptados. «wompi» es el tipo que entiende Wompi (customer-data:legal-id-type).
 * numerico: solo dígitos (se quitan puntos y espacios al escribir).
 */
export const DOCUMENTOS = [
  { id: 'CC', corto: 'C.C.', nombre: 'Cédula de ciudadanía', wompi: 'CC', numerico: true },
  { id: 'CE', corto: 'C.E.', nombre: 'Cédula de extranjería', wompi: 'CE', numerico: false },
  { id: 'PPT', corto: 'PPT', nombre: 'Permiso por protección temporal', wompi: 'OTHER', numerico: true },
  { id: 'PP', corto: 'Pasaporte', nombre: 'Pasaporte', wompi: 'PP', numerico: false },
  { id: 'NIT', corto: 'NIT', nombre: 'NIT', wompi: 'NIT', numerico: true },
] as const

export type TipoDocumento = (typeof DOCUMENTOS)[number]['id']

export type DatosEnvio = {
  nombre: string
  tipoDocumento: TipoDocumento
  documento: string
  celular: string
  correo: string
  departamento: string
  ciudad: string
  direccion: string
  detalle: string
}

export type CampoEnvio = keyof DatosEnvio | 'acepta'

export const VACIO: DatosEnvio = {
  nombre: '',
  tipoDocumento: 'CC',
  documento: '',
  celular: '',
  correo: '',
  departamento: '',
  ciudad: '',
  direccion: '',
  detalle: '',
}

/** Largo máximo de cada campo (también lo limita el servidor) */
export const MAXIMO: Record<keyof DatosEnvio, number> = {
  nombre: 80,
  tipoDocumento: 3,
  documento: 15,
  celular: 16,
  correo: 120,
  departamento: 40,
  ciudad: 60,
  direccion: 120,
  detalle: 120,
}

// Primero los espacios (tabuladores y saltos cuentan como espacio), luego otros controles
const espacios = (s: string) => s.replace(/\s+/g, ' ').replace(/[\u0000-\u001f\u007f]/g, '').trim()

/** Solo dígitos; quita el +57 de los celulares escritos con indicativo */
export function limpiarCelular(s: string) {
  const d = s.replace(/\D/g, '')
  return d.length === 12 && d.startsWith('57') ? d.slice(2) : d
}

export function limpiarDocumento(s: string, tipo: TipoDocumento) {
  const doc = DOCUMENTOS.find((d) => d.id === tipo)
  return doc?.numerico ? s.replace(/\D/g, '') : s.replace(/[^A-Za-z0-9]/g, '').toUpperCase()
}

/** Normaliza lo escrito (espacios, mayúsculas del documento, celular sin indicativo) */
export function normalizar(d: DatosEnvio): DatosEnvio {
  return {
    nombre: espacios(d.nombre),
    tipoDocumento: d.tipoDocumento,
    documento: limpiarDocumento(d.documento, d.tipoDocumento),
    celular: limpiarCelular(d.celular),
    correo: espacios(d.correo).toLowerCase(),
    departamento: d.departamento,
    ciudad: espacios(d.ciudad),
    direccion: espacios(d.direccion),
    detalle: espacios(d.detalle),
  }
}

const LETRAS = /^[\p{L}][\p{L}\p{M} .'-]*$/u

export const MENSAJES: Record<CampoEnvio, string> = {
  nombre: 'Escribe tu nombre y apellido.',
  tipoDocumento: 'Elige el tipo de documento.',
  documento: 'Revisa el número de documento.',
  celular: 'Escribe un celular de 10 dígitos que empiece por 3.',
  correo: 'Revisa el correo.',
  departamento: 'Elige el departamento.',
  ciudad: 'Escribe la ciudad o municipio.',
  direccion: 'Escribe la dirección completa.',
  detalle: 'Máximo 120 caracteres.',
  acepta: 'Para enviar tu pedido necesitamos tu autorización.',
}

/** Campos con error (vacío = todo bien). Recibe los datos ya normalizados. */
export function validar(d: DatosEnvio, acepta: boolean): CampoEnvio[] {
  const e: CampoEnvio[] = []
  const doc = DOCUMENTOS.find((x) => x.id === d.tipoDocumento)
  if (d.nombre.length < 5 || d.nombre.length > MAXIMO.nombre || !LETRAS.test(d.nombre) || d.nombre.split(' ').length < 2) e.push('nombre')
  if (!doc) e.push('tipoDocumento')
  else if (doc.numerico ? !/^\d{5,12}$/.test(d.documento) : !/^[A-Z0-9]{4,15}$/.test(d.documento)) e.push('documento')
  if (!/^3\d{9}$/.test(d.celular)) e.push('celular')
  if (d.correo.length > MAXIMO.correo || !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(d.correo)) e.push('correo')
  if (!(DEPARTAMENTOS as readonly string[]).includes(d.departamento)) e.push('departamento')
  if (d.ciudad.length < 2 || d.ciudad.length > MAXIMO.ciudad || !LETRAS.test(d.ciudad)) e.push('ciudad')
  if (d.direccion.length < 5 || d.direccion.length > MAXIMO.direccion) e.push('direccion')
  if (d.detalle.length > MAXIMO.detalle) e.push('detalle')
  if (!acepta) e.push('acepta')
  return e
}

/** Los datos se recuerdan en este navegador para no escribirlos dos veces */
const CLAVE = 'ad-envio'

export function leerGuardado(): DatosEnvio {
  try {
    const j = JSON.parse(localStorage.getItem(CLAVE) || 'null') as Partial<DatosEnvio> | null
    if (!j || typeof j !== 'object') return VACIO
    const d = { ...VACIO }
    for (const k of Object.keys(VACIO) as (keyof DatosEnvio)[]) {
      const v = j[k]
      if (typeof v === 'string') (d as Record<string, string>)[k] = v.slice(0, MAXIMO[k])
    }
    if (!DOCUMENTOS.some((x) => x.id === d.tipoDocumento)) d.tipoDocumento = 'CC'
    return d
  } catch {
    return VACIO
  }
}

export function guardar(d: DatosEnvio) {
  try {
    localStorage.setItem(CLAVE, JSON.stringify(d))
  } catch {
    /* modo privado o almacenamiento lleno: no pasa nada */
  }
}
