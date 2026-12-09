'use client'

import { useCallback, useEffect, useState } from 'react'
import type { Edicion } from '@/data/libro'
import { destinoCheckout, type MotivoError } from '@/lib/checkout'
import type { CampoEnvio, DatosEnvio } from '@/lib/envio'

export type EstadoCheckout = 'listo' | 'cargando' | 'error' | 'whatsapp'

/** Datos de envío + autorización + campo trampa (lo llenan solo los bots) */
export type Cliente = DatosEnvio & { acepta: boolean; web: string }

class ErrorPago extends Error {
  constructor(
    readonly motivo: MotivoError,
    readonly campos: CampoEnvio[] = [],
  ) {
    super(motivo)
  }
}

/**
 * Pide al servidor la URL firmada de Wompi. Viajan edición, cantidad y datos de envío: el total
 * lo pone el servidor con su catálogo, y el servidor vuelve a validar los datos.
 */
async function urlWompi(endpoint: string, edicion: Edicion, cantidad: number, cliente?: Cliente): Promise<string> {
  const ctrl = new AbortController()
  const corte = setTimeout(() => ctrl.abort(), 15000)
  try {
    const r = await fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ edicion: edicion.id, cantidad, ...(cliente ? { cliente } : {}) }),
      signal: ctrl.signal,
      cache: 'no-store',
    })
    const j = (await r.json().catch(() => null)) as { url?: unknown; error?: unknown; campos?: unknown } | null
    if (r.status === 429) throw new ErrorPago('limite')
    if (r.status === 400 && j?.error === 'datos')
      throw new ErrorPago('datos', Array.isArray(j.campos) ? (j.campos.filter((c) => typeof c === 'string') as CampoEnvio[]) : [])
    const url = typeof j?.url === 'string' ? j.url : ''
    if (!r.ok || !url.startsWith('https://checkout.wompi.co/')) throw new ErrorPago('pasarela')
    return url
  } finally {
    clearTimeout(corte)
  }
}

/**
 * Lleva al checkout configurado. Wompi y link de pago: misma pestaña (con estado de carga
 * mientras navega). WhatsApp: pestaña nueva abierta dentro del clic (sin bloqueos de ventanas
 * emergentes). Si no hay nada configurado o la pasarela no responde: estado de error con el motivo.
 */
export function useCheckout() {
  const [estado, setEstado] = useState<EstadoCheckout>('listo')
  const [motivo, setMotivo] = useState<MotivoError>('sin-configurar')
  /** Campos que el servidor rechazó (normalmente vacío: el formulario ya valida lo mismo) */
  const [camposConError, setCamposConError] = useState<CampoEnvio[]>([])

  // Al volver con «atrás» desde el checkout (bfcache) el botón no se queda cargando
  useEffect(() => {
    const onShow = (e: PageTransitionEvent) => e.persisted && setEstado('listo')
    window.addEventListener('pageshow', onShow)
    return () => window.removeEventListener('pageshow', onShow)
  }, [])

  const ir = useCallback((edicion: Edicion, cantidad: number, cliente?: Cliente) => {
    setCamposConError([])
    const destino = destinoCheckout(edicion, cantidad)
    if (!destino.ok) {
      setMotivo(destino.motivo)
      setEstado('error')
      return
    }
    if (destino.canal === 'wompi') {
      setEstado('cargando')
      urlWompi(destino.href, edicion, cantidad, cliente)
        .then((url) => window.location.assign(url))
        .catch((e: unknown) => {
          const err = e instanceof ErrorPago ? e : new ErrorPago('pasarela')
          setMotivo(err.motivo)
          setCamposConError(err.campos)
          setEstado('error')
        })
      return
    }
    if (destino.canal === 'whatsapp') {
      const w = window.open(destino.href, '_blank')
      if (w) {
        w.opener = null
        setEstado('whatsapp')
      } else {
        setEstado('cargando')
        window.location.href = destino.href
      }
      return
    }
    setEstado('cargando')
    window.location.assign(destino.href)
  }, [])

  const reiniciar = useCallback(() => {
    setEstado('listo')
    setCamposConError([])
  }, [])
  return { estado, motivo, camposConError, ir, reiniciar }
}
