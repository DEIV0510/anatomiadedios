'use client'

import { useSyncExternalStore } from 'react'
import { ediciones } from '@/data/libro'
import { clampCantidad } from '@/lib/format'

/**
 * Estado del pedido compartido entre las tarjetas de ediciones, la compra rápida (panel) y la
 * barra fija de móvil. Sin librerías: un store mínimo para useSyncExternalStore.
 */
/** pedido = elegir edición y cantidad · envio = datos de envío antes de pagar */
export type Paso = 'pedido' | 'envio'

type Pedido = {
  edicionId: string
  cantidad: number
  abierto: boolean
  paso: Paso
}

const inicial: Pedido = { edicionId: ediciones[0]?.id ?? '', cantidad: 1, abierto: false, paso: 'pedido' }
let estado: Pedido = inicial
const oyentes = new Set<() => void>()

function emitir(parche: Partial<Pedido>) {
  estado = { ...estado, ...parche }
  oyentes.forEach((fn) => fn())
}

export const pedido = {
  leer: () => estado,
  suscribir(fn: () => void) {
    oyentes.add(fn)
    return () => oyentes.delete(fn)
  },
  elegir(edicionId: string) {
    if (ediciones.some((e) => e.id === edicionId)) emitir({ edicionId })
  },
  cantidad(n: number) {
    emitir({ cantidad: clampCantidad(n) })
  },
  abrir(edicionId?: string, paso: Paso = 'pedido') {
    emitir({ abierto: true, paso, ...(edicionId && ediciones.some((e) => e.id === edicionId) ? { edicionId } : {}) })
  },
  paso(paso: Paso) {
    emitir({ paso })
  },
  cerrar() {
    emitir({ abierto: false })
  },
}

export function usePedido() {
  const s = useSyncExternalStore(pedido.suscribir, pedido.leer, () => inicial)
  const edicion = ediciones.find((e) => e.id === s.edicionId) ?? ediciones[0]
  return { ...s, edicion }
}
