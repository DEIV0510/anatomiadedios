'use client'

import { useCallback, useEffect, useState } from 'react'
import type { Edicion } from '@/data/libro'
import { destinoCheckout, type MotivoError } from '@/lib/checkout'

export type EstadoCheckout = 'listo' | 'cargando' | 'error' | 'whatsapp'

/** Pide al servidor la URL firmada de Wompi. Solo viajan edición y cantidad: el total lo pone el servidor. */
async function urlWompi(endpoint: string, edicion: Edicion, cantidad: number): Promise<string> {
  const ctrl = new AbortController()
  const corte = setTimeout(() => ctrl.abort(), 15000)
  try {
    const r = await fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ edicion: edicion.id, cantidad }),
      signal: ctrl.signal,
      cache: 'no-store',
    })
    const j = (await r.json().catch(() => null)) as { url?: unknown } | null
    const url = typeof j?.url === 'string' ? j.url : ''
    if (!r.ok || !url.startsWith('https://checkout.wompi.co/')) throw new Error('wompi')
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

  // Al volver con «atrás» desde el checkout (bfcache) el botón no se queda cargando
  useEffect(() => {
    const onShow = (e: PageTransitionEvent) => e.persisted && setEstado('listo')
    window.addEventListener('pageshow', onShow)
    return () => window.removeEventListener('pageshow', onShow)
  }, [])

  const ir = useCallback((edicion: Edicion, cantidad: number) => {
    const destino = destinoCheckout(edicion, cantidad)
    if (!destino.ok) {
      setMotivo(destino.motivo)
      setEstado('error')
      return
    }
    if (destino.canal === 'wompi') {
      setEstado('cargando')
      urlWompi(destino.href, edicion, cantidad)
        .then((url) => window.location.assign(url))
        .catch(() => {
          setMotivo('pasarela')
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

  const reiniciar = useCallback(() => setEstado('listo'), [])
  return { estado, motivo, ir, reiniciar }
}
