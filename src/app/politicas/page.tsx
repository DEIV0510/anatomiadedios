import type { Metadata } from 'next'
import Link from 'next/link'
import { ArrowLeft } from 'lucide-react'
import { contacto, envio, libro, responsable } from '@/data/libro'
import { Pendiente } from '@/components/ui/Pendiente'

export const metadata: Metadata = {
  title: `Políticas · ${libro.tituloTexto}`,
  description: `Tratamiento de datos personales, pagos y derecho de retracto en la compra de ${libro.tituloTexto}.`,
  alternates: { canonical: '/politicas/' },
}

/** Fecha desde la que rige este texto (cámbiala si lo modificas) */
const VIGENCIA = '9 de diciembre de 2026'

/**
 * Políticas de la tienda: datos personales (Ley 1581 de 2012), pagos con Wompi y derechos del
 * comprador en ventas a distancia (Ley 1480 de 2011). Solo afirma lo que la web hace de verdad;
 * los datos del responsable que falten se completan en src/data/libro.ts.
 */
export default function Politicas() {
  const whatsapp = contacto.whatsapp?.replace(/\D/g, '')
  return (
    <main className="bg-void px-5 pt-10 pb-24 sm:pt-14">
      <div className="mx-auto max-w-3xl">
        <Link href="/" className="hud inline-flex min-h-11 items-center gap-2 text-mist transition-colors hover:text-neon">
          <ArrowLeft aria-hidden className="size-4" strokeWidth={1.5} /> {libro.titulo}
        </Link>

        <header className="mt-10 border-b border-line pb-10">
          <p className="hud">
            <span className="text-neon">&gt;</span> Políticas de la tienda
          </p>
          <h1 className="mt-5 font-display text-4xl leading-tight font-bold text-bone uppercase sm:text-5xl">Tus datos y tu compra</h1>
          <p className="mt-5 max-w-2xl text-mist">
            Cómo tratamos los datos que nos das al comprar {libro.tituloTexto}, cómo se paga y qué derechos tienes. Vigente desde el {VIGENCIA}.
          </p>
        </header>

        <Seccion n="01" titulo="Responsable">
          <p>
            {responsable.nombre}, autor de {libro.tituloTexto}, es el responsable de los datos personales que se recogen en esta web.
            {responsable.ciudad && <> Domicilio: {responsable.ciudad}.</>}
          </p>
          {contacto.email || whatsapp ? (
            <p>
              Canal de atención:{' '}
              {contacto.email && (
                <a className="text-bone underline decoration-neon underline-offset-4" href={`mailto:${contacto.email}`}>
                  {contacto.email}
                </a>
              )}
              {contacto.email && whatsapp && ' · '}
              {whatsapp && (
                <a className="text-bone underline decoration-neon underline-offset-4" href={`https://wa.me/${whatsapp}`} target="_blank" rel="noopener noreferrer">
                  WhatsApp +{whatsapp}
                </a>
              )}
            </p>
          ) : (
            <Pendiente dato="canal de atención (correo o WhatsApp) para la política" />
          )}
          {!responsable.ciudad && <Pendiente dato="ciudad del responsable (responsable.ciudad)" />}
        </Seccion>

        <Seccion n="02" titulo="Qué datos pedimos y para qué">
          <p>Al comprar el libro te pedimos nombre y apellido, tipo y número de documento, celular, correo y dirección de envío. Se usan solo para:</p>
          <Lista
            items={[
              'Registrar tu pedido y ligarlo a tu pago.',
              'Preparar y entregar el envío.',
              'Contactarte sobre tu pedido o su entrega.',
              'Atender tus peticiones, quejas y reclamos.',
              'Cumplir obligaciones legales, contables y tributarias.',
            ]}
          />
          <p>Al marcar la casilla de autorización en el formulario de compra aceptas este tratamiento. Guardamos la fecha de esa autorización con tu pedido.</p>
        </Seccion>

        <Seccion n="03" titulo="Pagos">
          <p>
            El pago se hace en la página de Wompi. Esta web no recibe ni guarda números de tarjeta, claves ni datos bancarios. A Wompi le enviamos tu
            nombre, documento, celular, correo y dirección para que el pago quede ligado a tu pedido; Wompi los trata según su propia política.
          </p>
          <p>El valor de cada pago lo calcula y lo firma nuestro servidor: no se puede cambiar desde el navegador.</p>
        </Seccion>

        <Seccion n="04" titulo="Con quién se comparten">
          <p>
            Con Wompi, para procesar el pago, y con quien haga la entrega del pedido (nombre, celular y dirección). Con nadie más, salvo que lo
            ordene una autoridad competente.
          </p>
        </Seccion>

        <Seccion n="05" titulo="Cuánto tiempo se guardan">
          <p>
            Los datos de los pedidos pagados se conservan mientras se necesiten para la entrega, la atención de garantías y reclamos, y las
            obligaciones contables y tributarias. Los pedidos que no se pagan se borran solos a los 30 días.
          </p>
        </Seccion>

        <Seccion n="06" titulo="Seguridad">
          <p>
            La web funciona solo con conexión cifrada (HTTPS). Los pedidos se guardan en el servidor fuera del área pública, sin acceso desde
            internet.
          </p>
        </Seccion>

        <Seccion n="07" titulo="Tus derechos">
          <p>Según la Ley 1581 de 2012 puedes:</p>
          <Lista
            items={[
              'Conocer, actualizar y corregir tus datos.',
              'Pedir prueba de la autorización que nos diste.',
              'Saber qué uso les hemos dado.',
              'Revocar la autorización o pedir que borremos tus datos, cuando no exista un deber legal de conservarlos.',
              'Consultarlos gratis.',
              'Presentar quejas ante la Superintendencia de Industria y Comercio.',
            ]}
          />
          <p>
            Para ejercerlos escribe al canal de atención. Las consultas se responden en máximo 10 días hábiles y los reclamos en máximo 15 días
            hábiles.
          </p>
        </Seccion>

        <Seccion n="08" titulo="Derecho de retracto">
          <p>
            En las compras a distancia puedes retractarte dentro de los 5 días hábiles siguientes a la entrega (Ley 1480 de 2011, artículo 47). El
            libro se devuelve en las mismas condiciones en que lo recibiste y los costos de transporte de la devolución corren por tu cuenta. El
            dinero se reintegra completo en máximo 30 días calendario.
          </p>
        </Seccion>

        <Seccion n="09" titulo="Reversión del pago">
          <p>
            Si pagaste con un medio electrónico y hubo fraude, la operación no fue solicitada, el producto no llegó, no corresponde a lo pedido o está
            defectuoso, puedes pedir la reversión del pago dentro de los 5 días hábiles siguientes a la fecha en que supiste de la operación, o en que
            recibiste el producto o debiste recibirlo (Ley 1480 de 2011, artículo 51, y Decreto 587 de 2016). Debes presentar la queja ante nosotros y
            avisar a la entidad emisora de tu medio de pago.
          </p>
        </Seccion>

        <Seccion n="10" titulo="Envío">
          {envio ? <p>{envio}</p> : <Pendiente dato="condiciones de envío (costo, cobertura y tiempos)" />}
          <p>El pedido se envía a la dirección que registras en el formulario de compra. Revisa que esté completa antes de pagar.</p>
        </Seccion>

        <p className="hud mt-16 border-t border-line pt-8 text-dim">Cualquier cambio en estas políticas se publica en esta página con su fecha.</p>
      </div>
    </main>
  )
}

function Seccion({ n, titulo, children }: { n: string; titulo: string; children: React.ReactNode }) {
  return (
    <section aria-labelledby={`pol-${n}`} className="mt-12 grid gap-4 sm:grid-cols-[4.5rem_minmax(0,1fr)]">
      <p aria-hidden className="hud pt-1.5 text-neon">
        {n}
      </p>
      <div className="grid gap-4 leading-relaxed text-mist">
        <h2 id={`pol-${n}`} className="font-display text-xl font-bold tracking-wide text-bone uppercase sm:text-2xl">
          {titulo}
        </h2>
        {children}
      </div>
    </section>
  )
}

function Lista({ items }: { items: string[] }) {
  return (
    <ul className="grid gap-2">
      {items.map((t) => (
        <li key={t} className="flex gap-3">
          <span aria-hidden className="font-mono text-neon">
            &gt;
          </span>
          <span>{t}</span>
        </li>
      ))}
    </ul>
  )
}
