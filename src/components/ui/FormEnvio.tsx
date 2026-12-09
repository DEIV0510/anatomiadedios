'use client'

import { useCallback, useEffect, useId, useRef, useState } from 'react'
import { Check } from 'lucide-react'
import { politicasUrl } from '@/data/libro'
import {
  DEPARTAMENTOS,
  DOCUMENTOS,
  MAXIMO,
  MENSAJES,
  VACIO,
  guardar,
  leerGuardado,
  limpiarCelular,
  normalizar,
  validar,
  type CampoEnvio,
  type DatosEnvio,
  type TipoDocumento,
} from '@/lib/envio'
import type { Cliente } from '@/lib/useCheckout'

/**
 * Datos de envío del libro físico. Valida lo mismo que el servidor (src/lib/envio.ts) y marca
 * cada campo con su mensaje. Al enviar, recuerda los datos en este navegador.
 * El campo «web» es una trampa para bots: es invisible y las personas lo dejan vacío.
 */
export function FormEnvio({
  id,
  onEnviar,
  camposServidor,
}: {
  id: string
  onEnviar: (cliente: Cliente) => void
  /** Campos que rechazó el servidor */
  camposServidor: CampoEnvio[]
}) {
  const uid = useId()
  const form = useRef<HTMLFormElement>(null)
  const enfocar = useCallback((campo: CampoEnvio | undefined) => {
    if (!campo) return
    form.current?.querySelector<HTMLElement>(`[name="${campo}"]`)?.focus()
  }, [])
  const [datos, setDatos] = useState<DatosEnvio>(VACIO)
  const [acepta, setAcepta] = useState(false)
  const [errores, setErrores] = useState<CampoEnvio[]>([])
  // Hasta el primer intento no se marca nada; luego se revalida al escribir
  const [intentado, setIntentado] = useState(false)

  // Lo guardado se lee después de montar (localStorage no existe en el HTML estático)
  useEffect(() => {
    const t = setTimeout(() => setDatos(leerGuardado()), 0)
    return () => clearTimeout(t)
  }, [])

  useEffect(() => {
    if (camposServidor.length === 0) return
    const t = setTimeout(() => {
      setIntentado(true)
      setErrores(camposServidor)
      enfocar(camposServidor[0])
    }, 0)
    return () => clearTimeout(t)
  }, [camposServidor, enfocar])

  const cambiar = <K extends keyof DatosEnvio>(k: K, v: DatosEnvio[K]) => {
    const nuevos = { ...datos, [k]: v }
    setDatos(nuevos)
    if (intentado) setErrores(validar(normalizar(nuevos), acepta))
  }

  const enviar = (e: React.FormEvent) => {
    e.preventDefault()
    const limpios = normalizar(datos)
    const fallos = validar(limpios, acepta)
    setIntentado(true)
    setErrores(fallos)
    if (fallos.length) {
      enfocar(fallos[0])
      return
    }
    setDatos(limpios)
    guardar(limpios)
    const web = (form.current?.elements.namedItem('web') as HTMLInputElement | null)?.value ?? ''
    onEnviar({ ...limpios, acepta, web })
  }

  const err = (c: CampoEnvio) => (errores.includes(c) ? MENSAJES[c] : null)
  const doc = DOCUMENTOS.find((d) => d.id === datos.tipoDocumento)

  const campo = (c: keyof DatosEnvio) => {
    const msj = err(c)
    return {
      id: `${uid}-${c}`,
      name: c,
      value: datos[c],
      'aria-invalid': msj ? true : undefined,
      'aria-describedby': msj ? `${uid}-${c}-error` : undefined,
      className: 'campo',
    } as const
  }

  return (
    <form id={id} ref={form} noValidate onSubmit={enviar} className="grid gap-5" aria-label="Datos de envío">
      <Campo id={`${uid}-nombre`} etiqueta="Nombre y apellido" error={err('nombre')}>
        <input {...campo('nombre')} maxLength={MAXIMO.nombre} type="text" autoComplete="name" autoCapitalize="words" enterKeyHint="next" onChange={(e) => cambiar('nombre', e.target.value)} />
      </Campo>

      <div className="grid grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)] gap-3">
        <Campo id={`${uid}-tipoDocumento`} etiqueta="Documento" error={err('tipoDocumento')}>
          <select
            {...campo('tipoDocumento')}
            autoComplete="off"
            onChange={(e) => cambiar('tipoDocumento', e.target.value as TipoDocumento)}
          >
            {DOCUMENTOS.map((d) => (
              <option key={d.id} value={d.id}>
                {d.corto}
              </option>
            ))}
          </select>
        </Campo>
        <Campo id={`${uid}-documento`} etiqueta="Número" error={err('documento')}>
          <input
            {...campo('documento')} maxLength={MAXIMO.documento}
            type="text"
            inputMode={doc?.numerico ? 'numeric' : 'text'}
            autoComplete="off"
            autoCapitalize="characters"
            spellCheck={false}
            enterKeyHint="next"
            onChange={(e) => cambiar('documento', e.target.value)}
          />
        </Campo>
      </div>

      <Campo id={`${uid}-celular`} etiqueta="Celular" error={err('celular')}>
        <div className="flex">
          <span aria-hidden className="grid place-items-center border border-r-0 border-line-2 px-3 font-mono text-sm text-dim">
            +57
          </span>
          <input
            {...campo('celular')} maxLength={MAXIMO.celular}
            type="tel"
            inputMode="tel"
            autoComplete="tel-national"
            placeholder="300 000 0000"
            enterKeyHint="next"
            onChange={(e) => cambiar('celular', e.target.value)}
            onBlur={(e) => {
              const d = limpiarCelular(e.target.value)
              if (d !== e.target.value) cambiar('celular', d)
            }}
          />
        </div>
      </Campo>

      <Campo id={`${uid}-correo`} etiqueta="Correo" error={err('correo')}>
        <input
          {...campo('correo')} maxLength={MAXIMO.correo}
          type="email"
          inputMode="email"
          autoComplete="email"
          autoCapitalize="none"
          spellCheck={false}
          enterKeyHint="next"
          onChange={(e) => cambiar('correo', e.target.value)}
        />
      </Campo>

      <div className="grid gap-5 sm:grid-cols-2 sm:gap-3">
        <Campo id={`${uid}-departamento`} etiqueta="Departamento" error={err('departamento')}>
          <select {...campo('departamento')} autoComplete="address-level1" onChange={(e) => cambiar('departamento', e.target.value)}>
            <option value="" disabled>
              Elige…
            </option>
            {DEPARTAMENTOS.map((d) => (
              <option key={d} value={d}>
                {d}
              </option>
            ))}
          </select>
        </Campo>
        <Campo id={`${uid}-ciudad`} etiqueta="Ciudad o municipio" error={err('ciudad')}>
          <input {...campo('ciudad')} maxLength={MAXIMO.ciudad} type="text" autoComplete="address-level2" autoCapitalize="words" enterKeyHint="next" onChange={(e) => cambiar('ciudad', e.target.value)} />
        </Campo>
      </div>

      <Campo id={`${uid}-direccion`} etiqueta="Dirección" error={err('direccion')}>
        <input
          {...campo('direccion')} maxLength={MAXIMO.direccion}
          type="text"
          autoComplete="address-line1"
          placeholder="Calle 10 # 5-20"
          enterKeyHint="next"
          onChange={(e) => cambiar('direccion', e.target.value)}
        />
      </Campo>

      <Campo id={`${uid}-detalle`} etiqueta="Barrio, apartamento o indicaciones" opcional error={err('detalle')}>
        <input {...campo('detalle')} maxLength={MAXIMO.detalle} type="text" autoComplete="address-line2" enterKeyHint="done" onChange={(e) => cambiar('detalle', e.target.value)} />
      </Campo>

      {/* Trampa para bots: fuera de la vista, sin foco y sin autocompletar */}
      <div aria-hidden className="absolute -left-[9999px] h-px w-px overflow-hidden">
        <label>
          Sitio web
          <input type="text" name="web" tabIndex={-1} autoComplete="off" defaultValue="" />
        </label>
      </div>

      <div>
        <label className="flex cursor-pointer items-start gap-3 text-sm leading-relaxed text-mist">
          <input
            type="checkbox"
            name="acepta"
            className="peer sr-only"
            checked={acepta}
            aria-invalid={err('acepta') ? true : undefined}
            aria-describedby={err('acepta') ? `${uid}-acepta-error` : undefined}
            onChange={(e) => {
              setAcepta(e.target.checked)
              if (intentado) setErrores(validar(normalizar(datos), e.target.checked))
            }}
          />
          <span
            aria-hidden
            className={`mt-0.5 grid size-5 shrink-0 place-items-center border transition-colors peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-neon ${
              acepta ? 'border-neon bg-neon text-void' : err('acepta') ? 'border-alert' : 'border-line-2'
            }`}
          >
            {acepta && <Check className="size-3.5" strokeWidth={3} />}
          </span>
          <span>
            Autorizo el uso de estos datos para procesar y enviar mi pedido, según la{' '}
            {politicasUrl ? (
              <a href={politicasUrl} target="_blank" rel="noopener" className="text-bone underline decoration-neon underline-offset-4 hover:text-neon">
                política de datos
              </a>
            ) : (
              'política de datos'
            )}
            .
          </span>
        </label>
        {err('acepta') && (
          <p id={`${uid}-acepta-error`} className="mt-2 text-xs text-alert">
            {err('acepta')}
          </p>
        )}
      </div>
    </form>
  )
}

function Campo({
  id,
  etiqueta,
  opcional = false,
  error,
  children,
}: {
  id: string
  etiqueta: string
  opcional?: boolean
  error: string | null
  children: React.ReactNode
}) {
  return (
    <div className="min-w-0">
      <label htmlFor={id} className="campo-etiqueta">
        {etiqueta}
        {opcional && <span className="text-dim normal-case tracking-normal"> · opcional</span>}
      </label>
      {children}
      {error && (
        <p id={`${id}-error`} className="mt-1.5 text-xs text-alert">
          {error}
        </p>
      )}
    </div>
  )
}
