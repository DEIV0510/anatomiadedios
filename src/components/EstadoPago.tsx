'use client'

import Link from 'next/link'
import { useCallback, useEffect, useRef, useState } from 'react'
import { AlertTriangle, ArrowRight, CheckCircle2, Clock, Loader2, RotateCw, XCircle } from 'lucide-react'
import { contacto, envio, libro } from '@/data/libro'
import { precio } from '@/lib/format'

type Pago = {
  estado: 'APPROVED' | 'PENDING' | 'DECLINED' | 'VOIDED' | 'ERROR'
  referencia: string
  total: number
  edicion: string | null
  cantidad: number
  metodo: string | null
  coincide: boolean
  /** Solo ciudad y departamento (la dirección nunca sale del servidor) */
  envio: { ciudad: string; departamento: string } | null
}

type Vista =
  | { fase: 'verificando' }
  | { fase: 'sin-id' }
  | { fase: 'no-existe' }
  | { fase: 'sin-conexion' }
  | { fase: 'listo'; pago: Pago }

const METODOS: Record<string, string> = {
  CARD: 'Tarjeta',
  PSE: 'PSE',
  NEQUI: 'Nequi',
  DAVIPLATA: 'Daviplata',
  BANCOLOMBIA_TRANSFER: 'Botón Bancolombia',
  BANCOLOMBIA_QR: 'QR Bancolombia',
  BANCOLOMBIA_BNPL: 'Bancolombia',
  SU_PLUS: 'SU+ Pay',
}

/** Consultas mientras el pago está en proceso: cada 5 s durante 3 minutos */
const ESPERA_MS = 5000
const MAX_CONSULTAS = 36

/**
 * Resultado del pago al volver de Wompi (?id=<transacción>). No se cree lo que diga la URL:
 * /api/wompi-estado.php le pregunta a Wompi y compara el importe con el del catálogo.
 */
export function EstadoPago() {
  const [vista, setVista] = useState<Vista>({ fase: 'verificando' })
  // Cada cambio de «intento» vuelve a consultar (al cargar, en espera y con «Consultar de nuevo»)
  const [intento, setIntento] = useState(0)
  const consultas = useRef(0)

  useEffect(() => {
    let vigente = true
    let siguiente: ReturnType<typeof setTimeout> | undefined
    const id = new URLSearchParams(window.location.search).get('id')

    const consultar = async () => {
      if (!id) return setVista({ fase: 'sin-id' })
      try {
        const r = await fetch(`/api/wompi-estado.php?id=${encodeURIComponent(id)}`, { cache: 'no-store' })
        if (!vigente) return
        if (!r.ok) throw new Error(String(r.status))
        const j = (await r.json()) as Pago | { encontrado: false }
        if (!vigente) return
        if (!('estado' in j)) return setVista({ fase: 'no-existe' })
        const pago = j
        setVista({ fase: 'listo', pago })
        if (pago.estado === 'PENDING' && consultas.current < MAX_CONSULTAS) {
          consultas.current += 1
          siguiente = setTimeout(() => setIntento((n) => n + 1), ESPERA_MS)
        }
      } catch {
        if (vigente) setVista({ fase: 'sin-conexion' })
      }
    }

    const t = setTimeout(() => void consultar(), 0)
    return () => {
      vigente = false
      clearTimeout(t)
      clearTimeout(siguiente)
    }
  }, [intento])

  const reintentar = useCallback(() => {
    consultas.current = 0
    setVista({ fase: 'verificando' })
    setIntento((n) => n + 1)
  }, [])

  return (
    <main className="grid min-h-[100svh] place-items-center bg-void px-5 py-16">
      <div className="panel corners relative w-full max-w-xl overflow-hidden p-7 sm:p-10" aria-live="polite">
        <div aria-hidden className="grid-bg pointer-events-none absolute inset-0 opacity-50" />
        <div className="relative">
          <p className="hud">
            <span className="text-neon">&gt;</span> Pago · Wompi
          </p>
          <Contenido vista={vista} reintentar={reintentar} />
        </div>
      </div>
    </main>
  )
}

function Contenido({ vista, reintentar }: { vista: Vista; reintentar: () => void }) {
  if (vista.fase === 'verificando')
    return (
      <Encabezado icono={<Loader2 className="size-7 animate-spin text-neon" strokeWidth={1.5} />} titulo="Verificando tu pago">
        Estamos consultando el estado con Wompi.
      </Encabezado>
    )

  if (vista.fase === 'sin-conexion')
    return (
      <>
        <Encabezado icono={<AlertTriangle className="size-7 text-alert" strokeWidth={1.5} />} titulo="No pudimos consultar el pago">
          Revisa tu conexión e inténtalo de nuevo. Si ya pagaste, el pago sigue registrado en Wompi.
        </Encabezado>
        <Acciones>
          <button type="button" onClick={reintentar} className="btn-neon">
            <RotateCw aria-hidden className="size-4" strokeWidth={1.75} /> Consultar de nuevo
          </button>
          <Volver />
        </Acciones>
      </>
    )

  if (vista.fase === 'sin-id' || vista.fase === 'no-existe')
    return (
      <>
        <Encabezado icono={<AlertTriangle className="size-7 text-amber" strokeWidth={1.5} />} titulo="No encontramos el pago">
          Esta página muestra el resultado al volver de Wompi. Si ya pagaste, conserva el comprobante de tu banco o de Wompi.
        </Encabezado>
        <Acciones>
          <Volver principal />
        </Acciones>
      </>
    )

  const { pago } = vista
  const detalle = <Detalle pago={pago} />

  if (pago.estado === 'APPROVED' && pago.coincide)
    return (
      <>
        <Encabezado icono={<CheckCircle2 className="size-7 text-neon" strokeWidth={1.5} />} titulo="Pago aprobado">
          Gracias por tu compra de <span className="text-bone">{libro.tituloTexto}</span>.{' '}
          {pago.envio ? 'Con los datos que registraste preparamos el envío. ' : ''}Guarda tu referencia: identifica tu compra.
        </Encabezado>
        {detalle}
        {envio && <p className="mt-6 text-mist">{envio}</p>}
        <Contacto />
        <Acciones>
          <Volver principal />
        </Acciones>
      </>
    )

  if (pago.estado === 'APPROVED' || pago.estado === 'PENDING')
    return (
      <>
        <Encabezado icono={<Clock className="size-7 text-amber" strokeWidth={1.5} />} titulo={pago.estado === 'PENDING' ? 'Pago en proceso' : 'Pago en revisión'}>
          {pago.estado === 'PENDING'
            ? 'Algunos medios (PSE, Nequi, Bancolombia) tardan unos minutos en confirmar. Esta página se actualiza sola.'
            : 'Wompi registró el pago, pero el valor no coincide con el del pedido. Guarda tu referencia para cualquier aclaración.'}
        </Encabezado>
        {detalle}
        <Contacto />
        <Acciones>
          {pago.estado === 'PENDING' && (
            <button type="button" onClick={reintentar} className="btn-neon">
              <RotateCw aria-hidden className="size-4" strokeWidth={1.75} /> Consultar ahora
            </button>
          )}
          <Volver principal={pago.estado !== 'PENDING'} />
        </Acciones>
      </>
    )

  const textos = {
    DECLINED: 'Wompi no aprobó el pago. Puedes intentarlo de nuevo con otro medio.',
    VOIDED: 'El pago fue anulado.',
    ERROR: 'Hubo un error al procesar el pago. Puedes intentarlo de nuevo.',
  } as const
  return (
    <>
      <Encabezado icono={<XCircle className="size-7 text-alert" strokeWidth={1.5} />} titulo="El pago no se completó">
        {textos[pago.estado]}
      </Encabezado>
      {detalle}
      <Acciones>
        <Link href="/#ediciones" className="btn-neon">
          Intentar de nuevo <ArrowRight aria-hidden className="btn-arrow size-4" strokeWidth={1.75} />
        </Link>
        <Volver />
      </Acciones>
    </>
  )
}

function Encabezado({ icono, titulo, children }: { icono: React.ReactNode; titulo: string; children: React.ReactNode }) {
  return (
    <>
      <div className="mt-8 flex items-center gap-4">
        <span aria-hidden className="grid size-12 shrink-0 place-items-center border border-line-2 bg-void/80">
          {icono}
        </span>
        <h1 className="font-display text-3xl leading-tight font-bold text-bone uppercase sm:text-4xl">{titulo}</h1>
      </div>
      <p className="mt-5 text-mist">{children}</p>
    </>
  )
}

function Detalle({ pago }: { pago: Pago }) {
  const filas = [
    ['Referencia', pago.referencia],
    ...(pago.edicion ? [['Compra', `${pago.edicion} × ${pago.cantidad}`]] : []),
    ['Total', precio(pago.total) ?? '—'],
    ...(pago.metodo ? [['Medio', METODOS[pago.metodo] ?? pago.metodo]] : []),
    ...(pago.envio ? [['Envío a', [pago.envio.ciudad, pago.envio.departamento].filter(Boolean).join(', ')]] : []),
  ]
  return (
    <dl className="mt-7 grid gap-px border border-line bg-line">
      {filas.map(([k, v]) => (
        <div key={k} className="flex items-baseline justify-between gap-4 bg-void/90 px-4 py-3">
          <dt className="hud text-dim">{k}</dt>
          <dd className="text-right font-mono text-sm break-all text-bone tabular-nums">{v}</dd>
        </div>
      ))}
    </dl>
  )
}

function Contacto() {
  if (!contacto.email && !contacto.whatsapp) return null
  return (
    <p className="mt-6 text-sm text-mist">
      ¿Dudas con tu compra? Escríbenos
      {contacto.whatsapp && (
        <>
          {' '}
          por{' '}
          <a className="text-bone underline decoration-neon underline-offset-4" href={`https://wa.me/${contacto.whatsapp.replace(/\D/g, '')}`}>
            WhatsApp
          </a>
        </>
      )}
      {contacto.email && (
        <>
          {contacto.whatsapp ? ' o ' : ' a '}
          <a className="text-bone underline decoration-neon underline-offset-4" href={`mailto:${contacto.email}`}>
            {contacto.email}
          </a>
        </>
      )}
      {' '}con tu referencia.
    </p>
  )
}

function Acciones({ children }: { children: React.ReactNode }) {
  return <div className="mt-9 flex flex-col gap-3 sm:flex-row sm:flex-wrap">{children}</div>
}

function Volver({ principal = false }: { principal?: boolean }) {
  return (
    <Link href="/" className={principal ? 'btn-neon' : 'btn-ghost'}>
      Volver a {libro.titulo}
    </Link>
  )
}
