import type { Metadata } from 'next'
import { libro } from '@/data/libro'
import { EstadoPago } from '@/components/EstadoPago'

export const metadata: Metadata = {
  title: `Estado de tu pago · ${libro.tituloTexto}`,
  robots: { index: false, follow: false },
  alternates: { canonical: '/pago/' },
}

/** A dónde vuelve el cliente desde Wompi (redirect-url). El estado se le pregunta a Wompi. */
export default function Pago() {
  return <EstadoPago />
}
