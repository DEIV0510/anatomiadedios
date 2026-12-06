import { libro } from '@/data/libro'

/** Dominio público (en Hostinger). Otro dominio: NEXT_PUBLIC_SITE_URL al compilar. */
export const SITE_URL = (process.env.NEXT_PUBLIC_SITE_URL || 'https://anatomiadedios.com').replace(/\/$/, '')

/** En desarrollo se muestran los marcadores de datos pendientes */
export const IS_DEV = process.env.NODE_ENV === 'development'

export const site = {
  name: libro.titulo,
  title: `${libro.titulo} — ${libro.autorNombre}`,
  description: `${libro.subtitulo}. Descubre ${libro.titulo}, el libro de ${libro.autorNombre}: cuerpo, mente, conciencia, energía y universo.`,
  locale: 'es_CO',
}

/** Anclas de la página (navbar, footer y botones) */
export const anclas = {
  inicio: 'inicio',
  descubre: 'descubre',
  concepto: 'concepto',
  libro: 'el-libro',
  contenido: 'contenido',
  mentoria: 'mentoria',
  testimonios: 'testimonios',
  ediciones: 'ediciones',
  pago: 'pago',
  faq: 'faq',
  despierta: 'despierta',
} as const
