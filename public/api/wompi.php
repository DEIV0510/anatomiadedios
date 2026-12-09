<?php
declare(strict_types=1);

/**
 * Wompi · Checkout Web de ANATOMÍA DE DIOS.
 *
 * POST {"edicion":"libro","cantidad":2,"cliente":{nombre, tipoDocumento, documento, celular,
 *       correo, departamento, ciudad, direccion, detalle, acepta, web}}
 *   → {"url":"https://checkout.wompi.co/p/?…","referencia":"AD-LIBRO-2U-…","total":178000}
 *   El total sale del catálogo del servidor (catalogo.json ← src/data/libro.ts): cualquier precio
 *   o total que mande el navegador se ignora. Los datos de envío se validan aquí, el pedido se
 *   guarda fuera de public_html (ver _pedidos.php) y viajan a Wompi para ligar el pago al pedido.
 *   Errores: 400 {"error":"datos","campos":[…]} · 403 otro sitio · 413 muy grande · 415 no JSON ·
 *   429 demasiados intentos · 503 configuración.
 *
 * GET ?diagnostico
 *   → estado de la configuración (llave, secretos, ediciones con precio). Nunca muestra un secreto.
 */

require __DIR__ . '/_pedidos.php';

$catalogo = wompi_catalogo();
$llave = (string) ($catalogo['llavePublica'] ?? '');
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($metodo === 'GET' && isset($_GET['diagnostico'])) {
    $secreto = wompi_secreto();
    wompi_responder(200, [
        'llavePublica' => wompi_llave_valida($llave),
        'ambiente' => str_starts_with($llave, 'pub_test_') ? 'pruebas' : (str_starts_with($llave, 'pub_prod_') ? 'produccion' : 'sin-llave'),
        'secreto' => $secreto === null ? 'falta' : (wompi_secreto_valido($secreto, $llave) ? 'ok' : 'no-es-el-secreto-de-integridad'),
        'secretoEventos' => wompi_secreto_eventos($llave) === null ? 'falta (opcional)' : 'ok',
        'edicionesConPrecio' => array_map(static fn($e) => $e['id'] ?? '', $catalogo['ediciones'] ?? []),
        'pideDatosDeEnvio' => !empty($catalogo['pedirDireccion']),
        'pedidos' => is_writable(wompi_raiz_privada()) ? 'ok' : 'sin-permiso-de-escritura',
        'avisoPorCorreo' => !empty($catalogo['avisoCorreo']),
        'salidaAInternet' => function_exists('curl_init') || (bool) ini_get('allow_url_fopen'),
    ]);
}

if ($metodo !== 'POST') {
    header('Allow: POST');
    wompi_responder(405, ['error' => 'metodo']);
}
if (!wompi_mismo_origen()) {
    wompi_responder(403, ['error' => 'origen']);
}
if (!wompi_es_json()) {
    wompi_responder(415, ['error' => 'tipo']);
}
// Por IP: 20 intentos cada 10 minutos. En total: 400 por hora (tope de disco ante abusos)
pedidos_limite('crear', 20, 600);
pedidos_limite('crear-total', 400, 3600, false);

$cuerpo = wompi_cuerpo(8192);
if ($cuerpo === null) {
    wompi_responder(413, ['error' => 'tamano']);
}
$entrada = json_decode($cuerpo, true);
if (!is_array($entrada)) {
    wompi_responder(400, ['error' => 'entrada']);
}

$cantidad = $entrada['cantidad'] ?? null;
$maximo = (int) ($catalogo['cantidadMaxima'] ?? 10);
if (!is_int($cantidad) || $cantidad < 1 || $cantidad > $maximo) {
    wompi_responder(400, ['error' => 'cantidad']);
}

$edicion = wompi_edicion($catalogo, (string) ($entrada['edicion'] ?? ''));
if ($edicion === null) {
    wompi_responder(404, ['error' => 'edicion']);
}

if (!wompi_llave_valida($llave)) {
    wompi_responder(503, ['error' => 'llave']);
}
$secreto = wompi_secreto();
if (!wompi_secreto_valido($secreto, $llave)) {
    wompi_responder(503, ['error' => 'secreto']);
}

$cliente = null;
if (!empty($catalogo['pedirDireccion'])) {
    [$cliente, $errores] = pedido_validar_cliente($entrada['cliente'] ?? null, $catalogo);
    if (in_array('web', $errores, true)) {
        wompi_responder(400, ['error' => 'entrada']); // campo trampa lleno: bot
    }
    if ($errores !== []) {
        wompi_responder(400, ['error' => 'datos', 'campos' => $errores]);
    }
}

$moneda = (string) ($catalogo['moneda'] ?? 'COP');
$total = $edicion['precio'] * $cantidad;
$centavos = $total * 100;
$referencia = wompi_referencia((string) $edicion['id'], $cantidad);

$parametros = [
    'public-key' => $llave,
    'currency' => $moneda,
    'amount-in-cents' => $centavos,
    'reference' => $referencia,
    'signature:integrity' => wompi_firma($referencia, $centavos, $moneda, $secreto),
    'redirect-url' => rtrim((string) ($catalogo['sitio'] ?? ''), '/') . '/pago/',
];

if ($cliente !== null) {
    pedido_crear($referencia, $edicion, $cantidad, $cliente, $catalogo);
    // Wompi muestra al cliente sus datos ya llenos y deja la dirección de envío en la transacción
    $parametros += [
        'customer-data:email' => $cliente['correo'],
        'customer-data:full-name' => $cliente['nombre'],
        'customer-data:phone-number' => $cliente['celular'],
        'customer-data:phone-number-prefix' => '+57',
        'customer-data:legal-id' => $cliente['documento'],
        'customer-data:legal-id-type' => $cliente['tipoDocumentoWompi'],
        'shipping-address:address-line-1' => $cliente['direccion'],
        'shipping-address:country' => 'CO',
        'shipping-address:region' => $cliente['departamento'],
        'shipping-address:city' => $cliente['ciudad'],
        'shipping-address:name' => $cliente['nombre'],
        'shipping-address:phone-number' => $cliente['celular'],
    ];
    if ($cliente['detalle'] !== '') {
        $parametros['shipping-address:address-line-2'] = $cliente['detalle'];
    }
}

wompi_responder(200, [
    'url' => WOMPI_CHECKOUT . '?' . http_build_query($parametros, '', '&', PHP_QUERY_RFC3986),
    'referencia' => $referencia,
    'total' => $total,
]);
