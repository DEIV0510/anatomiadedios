<?php
declare(strict_types=1);

/**
 * Pruebas del PHP de Wompi y de los pedidos sin cobrarle a nadie:  php scripts/prueba-wompi.php
 *
 * 1. La firma contra el ejemplo publicado en la documentación de Wompi
 *    (https://docs.wompi.co/docs/colombia/widget-checkout-web/): el secreto es de mentira.
 *    Si el orden de concatenación cambiara, Wompi rechazaría cada pago con «firma inválida».
 * 2. Referencias: formato, lectura de vuelta y que no se repitan.
 * 3. Validación del secreto (ambiente y formato) y del catálogo.
 * 4. Firma de los avisos de Wompi (orden: propiedades + timestamp + secreto de eventos).
 * 5. Datos de envío: válidos, inválidos y campo trampa.
 * 6. Pedidos en una carpeta temporal: crear, sincronizar con Wompi, CSV y limpieza.
 *
 * Este archivo vive en scripts/ y no se publica.
 */

define('AD_RAIZ_PRIVADA', sys_get_temp_dir() . '/ad-prueba-' . bin2hex(random_bytes(4)));
mkdir(AD_RAIZ_PRIVADA);

require __DIR__ . '/../public/api/_pedidos.php';

$fallos = 0;
function comprobar(string $nombre, bool $bien): void
{
    global $fallos;
    printf("%s  %s\n", $bien ? 'OK   ' : 'FALLA', $nombre);
    if (!$bien) {
        $fallos++;
    }
}

comprobar(
    'Firma = ejemplo de la documentación de Wompi',
    wompi_firma('sk8-438k4-xmxm392-sn2m', 2490000, 'COP', 'prod_integrity_Z5mMke9x0k8gpErbDqwrJXMqsI6SFli6')
        === '37c8407747e595535433ef8f6a811d853cd943046624a0ec04662b17bbf33bf5'
);

$ref = wompi_referencia('libro', 3);
comprobar("Referencia con formato propio ($ref)", (bool) preg_match('/^AD-LIBRO-3U-\d{6}-[A-F0-9]{10}$/', $ref));
comprobar('La referencia se lee de vuelta', wompi_leer_referencia($ref) === ['edicion' => 'libro', 'cantidad' => 3]);
comprobar('Una referencia ajena no se acepta', wompi_leer_referencia('sk8-438k4-xmxm392-sn2m') === null);
comprobar('Referencia con ../ no se acepta', wompi_leer_referencia('AD-LIBRO-1U-261207-../../x') === null);
$refs = [];
for ($i = 0; $i < 20000; $i++) {
    $refs[wompi_referencia('libro', 1)] = true;
}
comprobar('20000 referencias seguidas sin repetirse', count($refs) === 20000);

$llave = 'pub_prod_1kIZIO98phJU89bIvUz4GQJRDeETrIWF';
comprobar('Secreto de producción válido', wompi_secreto_valido('prod_integrity_Z5mMke9x0k8gpErbDqwrJXMqsI6SFli6', $llave));
comprobar('Secreto de pruebas con llave de producción: no', !wompi_secreto_valido('test_integrity_Z5mMke9x0k8gpErbDqwrJXMqsI6SFli6', $llave));
comprobar('Llave privada en lugar del secreto: no', !wompi_secreto_valido('prv_prod_Z5mMke9x0k8gpErbDqwrJXMqsI6SFli6', $llave));
comprobar('Secreto de eventos en lugar del de integridad: no', !wompi_secreto_valido('prod_events_Z5mMke9x0k8gpErbDqwrJXMqsI6SFli6', $llave));
comprobar('Secreto vacío: no', !wompi_secreto_valido(null, $llave));
comprobar('Llave pública válida', wompi_llave_valida($llave));

$cat = ['ediciones' => [['id' => 'libro', 'nombre' => 'X', 'precio' => 89000], ['id' => 'raro', 'nombre' => 'Y', 'precio' => 1.5]]];
comprobar('Edición con precio entero', wompi_edicion($cat, 'libro')['precio'] === 89000);
comprobar('Edición con precio no entero: no', wompi_edicion($cat, 'raro') === null);
comprobar('Edición inexistente: no', wompi_edicion($cat, 'mentoria') === null);

// --- 2. Secretos en wompi-secreto.txt: integridad y eventos en el mismo archivo --------------
file_put_contents(wompi_ruta_secreto(), "\u{FEFF}# comentario\nprod_events_AbCdEfGhIjKlMnOpQrSt\r\n\"prod_integrity_Z5mMke9x0k8gpErbDqwrJXMqsI6SFli6\"\n");
comprobar('Lee el secreto de integridad aunque el de eventos vaya primero', wompi_secreto() === 'prod_integrity_Z5mMke9x0k8gpErbDqwrJXMqsI6SFli6');
comprobar('Lee el secreto de eventos', wompi_secreto_eventos($llave) === 'prod_events_AbCdEfGhIjKlMnOpQrSt');
file_put_contents(wompi_ruta_secreto(), "prod_integrity_Z5mMke9x0k8gpErbDqwrJXMqsI6SFli6\n");
comprobar('Sin secreto de eventos: null (es opcional)', wompi_secreto_eventos($llave) === null);

// --- 3. Firma de los avisos (cadena del ejemplo de docs.wompi.co/docs/colombia/eventos) ------
$secretoEv = 'prod_events_OcHnIzeBl5socpwByQ4hA52Em3USQ93Z';
$evento = [
    'event' => 'transaction.updated',
    'data' => ['transaction' => ['id' => '1234-1610641025-49201', 'amount_in_cents' => 4490000, 'status' => 'APPROVED', 'reference' => 'X']],
    'signature' => ['properties' => ['transaction.id', 'transaction.status', 'transaction.amount_in_cents']],
    'timestamp' => 1530291411,
];
// La documentación arma esta cadena; el checksum es su SHA256
$cadenaDocs = '1234-1610641025-49201APPROVED44900001530291411prod_events_OcHnIzeBl5socpwByQ4hA52Em3USQ93Z';
$evento['signature']['checksum'] = strtoupper(hash('sha256', $cadenaDocs));
comprobar('Aviso con firma correcta (mayúsculas, como Wompi)', wompi_evento_valido($evento, $secretoEv));
$malo = $evento;
$malo['data']['transaction']['status'] = 'DECLINED';
comprobar('Aviso alterado: firma inválida', !wompi_evento_valido($malo, $secretoEv));
comprobar('Aviso con otro secreto: inválido', !wompi_evento_valido($evento, 'prod_events_otro0000000000000000'));
$sinFirma = $evento;
unset($sinFirma['signature']);
comprobar('Aviso sin firma: inválido', !wompi_evento_valido($sinFirma, $secretoEv));
$rara = $evento;
$rara['signature']['properties'] = ['transaction.no_existe'];
comprobar('Aviso con propiedad inexistente: inválido', !wompi_evento_valido($rara, $secretoEv));

// --- 4. Datos de envío -----------------------------------------------------------------------
$catalogo = [
    'sitio' => 'https://anatomiadedios.com',
    'moneda' => 'COP',
    'ediciones' => [['id' => 'libro', 'nombre' => 'ANATOMÍA DE DIOS', 'precio' => 89000]],
    'envio' => [
        'departamentos' => ['Huila', 'Bogotá D.C.', 'Valle del Cauca'],
        'documentos' => [
            ['id' => 'CC', 'wompi' => 'CC', 'numerico' => true],
            ['id' => 'PPT', 'wompi' => 'OTHER', 'numerico' => true],
            ['id' => 'PP', 'wompi' => 'PP', 'numerico' => false],
        ],
        'maximo' => ['nombre' => 80, 'correo' => 120, 'ciudad' => 60, 'direccion' => 120, 'detalle' => 120],
    ],
    'avisoCorreo' => null,
];
$bueno = [
    'nombre' => "  María  José\tPeña ",
    'tipoDocumento' => 'CC',
    'documento' => '1.075.234.567',
    'celular' => '+57 310 555 1234',
    'correo' => 'Maria.Pena@Correo.com ',
    'departamento' => 'Huila',
    'ciudad' => 'Pitalito',
    'direccion' => 'Calle 10 # 5-20',
    'detalle' => 'Barrio Centro, apto 301',
    'acepta' => true,
    'web' => '',
];
[$d, $e] = pedido_validar_cliente($bueno, $catalogo);
comprobar('Datos buenos: sin errores', $e === []);
comprobar('Nombre con espacios normalizados', $d['nombre'] === 'María José Peña');
comprobar('Documento sin puntos', $d['documento'] === '1075234567');
comprobar('Celular sin +57 ni espacios', $d['celular'] === '3105551234');
comprobar('Correo en minúsculas y sin espacios', $d['correo'] === 'maria.pena@correo.com');
comprobar('Tipo de documento para Wompi', $d['tipoDocumentoWompi'] === 'CC');
[$d] = pedido_validar_cliente(['tipoDocumento' => 'PPT'] + $bueno, $catalogo);
comprobar('PPT viaja a Wompi como OTHER', $d['tipoDocumentoWompi'] === 'OTHER');
[$d, $e] = pedido_validar_cliente(['tipoDocumento' => 'PP', 'documento' => 'ab-12 34cd'] + $bueno, $catalogo);
comprobar('Pasaporte alfanumérico en mayúsculas', $e === [] && $d['documento'] === 'AB1234CD');

$casos = [
    'nombre' => ['Ana', 'Juan', 'Juan <script>', str_repeat('a', 60) . ' ' . str_repeat('b', 30), '123 456'],
    'tipoDocumento' => ['XX', '', null],
    'documento' => ['12', 'abc', str_repeat('1', 13)],
    'celular' => ['2105551234', '310555123', '31055512345', 'abc'],
    'correo' => ['no-es-correo', 'a@b', 'a b@c.co', str_repeat('a', 115) . '@b.com'],
    'departamento' => ['Narnia', '', 'huila'],
    'ciudad' => ['P', '<b>Neiva</b>', '123'],
    'direccion' => ['Cl 1', '', str_repeat('x', 121)],
    'detalle' => [str_repeat('x', 121)],
];
foreach ($casos as $campo => $valores) {
    foreach ($valores as $v) {
        [, $e] = pedido_validar_cliente([$campo => $v] + $bueno, $catalogo);
        comprobar(sprintf('%s inválido (%s)', $campo, is_string($v) ? mb_substr($v, 0, 24) : var_export($v, true)), in_array($campo, $e, true));
    }
}
[, $e] = pedido_validar_cliente(['acepta' => false] + $bueno, $catalogo);
comprobar('Sin autorización: error en «acepta»', $e === ['acepta']);
[, $e] = pedido_validar_cliente(['acepta' => 'true'] + $bueno, $catalogo);
comprobar('Autorización que no es booleana: error', in_array('acepta', $e, true));
[, $e] = pedido_validar_cliente(['web' => 'http://spam'] + $bueno, $catalogo);
comprobar('Campo trampa lleno: se marca como bot', in_array('web', $e, true));
[, $e] = pedido_validar_cliente('texto', $catalogo);
comprobar('Cliente que no es objeto: todo con error', count($e) >= 8);
[, $e] = pedido_validar_cliente(['nombre' => ['a', 'b'], 'correo' => 123] + $bueno, $catalogo);
comprobar('Campos con tipos raros: error, sin romper', in_array('nombre', $e, true) && in_array('correo', $e, true));

// --- 5. Pedidos: crear, sincronizar, CSV ----------------------------------------------------
[$cliente] = pedido_validar_cliente($bueno, $catalogo);
$ref = wompi_referencia('libro', 2);
pedido_crear($ref, $catalogo['ediciones'][0], 2, $cliente, $catalogo);
$p = pedido_leer($ref);
comprobar('Pedido guardado con estado CREADO', $p !== null && $p['estado'] === 'CREADO' && $p['total'] === 178000);
comprobar('Pedido guarda la autorización', ($p['autorizacion']['acepto'] ?? false) === true);
comprobar('El pedido no guarda la IP', !str_contains((string) json_encode($p), '127.0.0.1'));
comprobar('Carpeta de pedidos protegida (.htaccess)', is_file(AD_RAIZ_PRIVADA . '/pedidos/.htaccess'));
$csvTodos = (string) file_get_contents(AD_RAIZ_PRIVADA . '/pedidos/todos-los-pedidos.csv');
comprobar('CSV con BOM, «;» y el pedido', str_starts_with($csvTodos, "\xEF\xBB\xBF") && str_contains($csvTodos, $ref) && str_contains($csvTodos, ';"Sin confirmar";'));
$csvPagados = (string) file_get_contents(AD_RAIZ_PRIVADA . '/pedidos/PEDIDOS-PAGADOS.csv');
comprobar('Sin pagar no aparece en PEDIDOS-PAGADOS', !str_contains($csvPagados, $ref));

$tx = ['id' => '12345-1700000000-11111', 'reference' => $ref, 'status' => 'PENDING', 'amount_in_cents' => 17800000, 'currency' => 'COP', 'payment_method_type' => 'PSE'];
pedido_sincronizar($tx, $catalogo);
comprobar('Sincroniza PENDING', pedido_leer($ref)['estado'] === 'PENDING');
pedido_sincronizar(['status' => 'APPROVED'] + $tx, $catalogo);
$p = pedido_leer($ref);
comprobar('Sincroniza APPROVED con valor que coincide', $p['estado'] === 'APPROVED' && $p['pago']['coincide'] === true && $p['pago']['metodo'] === 'PSE');
comprobar('Historial con los 3 estados', array_column($p['historial'], 'estado') === ['CREADO', 'PENDING', 'APPROVED']);
pedido_sincronizar(['status' => 'APPROVED'] + $tx, $catalogo);
comprobar('Mismo aviso dos veces: no duplica historial', count(pedido_leer($ref)['historial']) === 3);
pedido_sincronizar(['id' => '12345-1700000000-22222', 'status' => 'DECLINED'] + $tx, $catalogo);
comprobar('Otro intento rechazado no pisa el pago aprobado', pedido_leer($ref)['estado'] === 'APPROVED');
pedido_sincronizar(['status' => 'VOIDED'] + $tx, $catalogo);
comprobar('Anulación de la MISMA transacción sí se registra', pedido_leer($ref)['estado'] === 'VOIDED');
pedido_sincronizar(['status' => 'APPROVED'] + $tx, $catalogo);
$csvPagados = (string) file_get_contents(AD_RAIZ_PRIVADA . '/pedidos/PEDIDOS-PAGADOS.csv');
comprobar('Aprobado aparece en PEDIDOS-PAGADOS con la dirección', str_contains($csvPagados, $ref) && str_contains($csvPagados, 'Calle 10 # 5-20') && str_contains($csvPagados, ';Sí'));

$ref2 = wompi_referencia('libro', 1);
pedido_crear($ref2, $catalogo['ediciones'][0], 1, $cliente, $catalogo);
pedido_sincronizar(['id' => 'x-1', 'reference' => $ref2, 'status' => 'APPROVED', 'amount_in_cents' => 100, 'currency' => 'COP'], $catalogo);
comprobar('Pago por un valor distinto: coincide = false', pedido_leer($ref2)['pago']['coincide'] === false);
$csvPagados = (string) file_get_contents(AD_RAIZ_PRIVADA . '/pedidos/PEDIDOS-PAGADOS.csv');
comprobar('CSV avisa «NO — revisar»', str_contains($csvPagados, 'NO — revisar'));

comprobar('Referencia ajena: no se toca nada', pedido_sincronizar(['reference' => 'otra-tienda', 'status' => 'APPROVED'] + $tx, $catalogo) === null);
$ref3 = wompi_referencia('libro', 1);
pedido_sincronizar(['id' => 'x-3', 'reference' => $ref3, 'status' => 'APPROVED', 'amount_in_cents' => 8900000, 'currency' => 'COP',
    'customer_email' => 'otro@correo.com', 'shipping_address' => ['address_line_1' => 'Cra 7 # 8-9', 'city' => 'Neiva', 'region' => 'Huila']], $catalogo);
$p3 = pedido_leer($ref3);
comprobar('Pago sin pedido previo: se arma con los datos de Wompi', $p3 !== null && $p3['cliente']['direccion'] === 'Cra 7 # 8-9' && $p3['pago']['coincide'] === true);

$inyeccion = ['nombre' => 'Ana María', 'direccion' => '=HYPERLINK("http://x")'] + $bueno;
[$c4] = pedido_validar_cliente($inyeccion, $catalogo);
$ref4 = wompi_referencia('libro', 1);
pedido_crear($ref4, $catalogo['ediciones'][0], 1, $c4, $catalogo);
$csvTodos = (string) file_get_contents(AD_RAIZ_PRIVADA . '/pedidos/todos-los-pedidos.csv');
comprobar('Fórmula de Excel neutralizada en el CSV', str_contains($csvTodos, "'=HYPERLINK") && !str_contains($csvTodos, ';"=HYPERLINK') && !str_contains($csvTodos, ';=HYPERLINK'));

// Limpieza: un pedido sin pagar de hace 31 días se borra; uno pagado viejo se queda
$viejo = pedido_leer($ref4);
$viejo['creado'] = gmdate('c', time() - 31 * 86400);
pedido_escribir($viejo);
$pagadoViejo = pedido_leer($ref);
$pagadoViejo['creado'] = gmdate('c', time() - 400 * 86400);
pedido_escribir($pagadoViejo);
pedidos_limpiar();
comprobar('Sin pagar de más de 30 días: borrado', pedido_leer($ref4) === null);
comprobar('Pagado viejo: se conserva', pedido_leer($ref) !== null);

// Carpeta temporal fuera
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(AD_RAIZ_PRIVADA, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $f) {
    $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
}
rmdir(AD_RAIZ_PRIVADA);

echo $fallos === 0 ? "\nTodo bien.\n" : "\n$fallos fallo(s).\n";
exit($fallos === 0 ? 0 : 1);
