<?php
declare(strict_types=1);

/**
 * Wompi · Checkout Web de ANATOMÍA DE DIOS.
 *
 * POST {"edicion":"libro","cantidad":2}
 *   → {"url":"https://checkout.wompi.co/p/?…","referencia":"AD-LIBRO-2U-…","total":178000}
 *   El total sale del catálogo del servidor (catalogo.json ← src/data/libro.ts). Del navegador
 *   solo se aceptan edición y cantidad: cualquier precio o total que mande se ignora.
 *
 * GET ?diagnostico
 *   → estado de la configuración (llave, secreto, ediciones con precio). Nunca muestra el secreto.
 */

require __DIR__ . '/_wompi.php';

$catalogo = wompi_catalogo();
$llave = (string) ($catalogo['llavePublica'] ?? '');
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($metodo === 'GET' && isset($_GET['diagnostico'])) {
    $secreto = wompi_secreto();
    wompi_responder(200, [
        'llavePublica' => wompi_llave_valida($llave),
        'ambiente' => str_starts_with($llave, 'pub_test_') ? 'pruebas' : (str_starts_with($llave, 'pub_prod_') ? 'produccion' : 'sin-llave'),
        'secreto' => $secreto === null ? 'falta' : (wompi_secreto_valido($secreto, $llave) ? 'ok' : 'no-es-el-secreto-de-integridad'),
        'edicionesConPrecio' => array_map(static fn($e) => $e['id'] ?? '', $catalogo['ediciones'] ?? []),
        'pideDireccion' => !empty($catalogo['pedirDireccion']),
        'salidaAInternet' => function_exists('curl_init') || (bool) ini_get('allow_url_fopen'),
    ]);
}

if ($metodo !== 'POST') {
    header('Allow: POST');
    wompi_responder(405, ['error' => 'metodo']);
}

$entrada = json_decode((string) file_get_contents('php://input'), true);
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
if (!empty($catalogo['pedirDireccion'])) {
    $parametros['collect-shipping'] = 'true';
}

wompi_responder(200, [
    'url' => WOMPI_CHECKOUT . '?' . http_build_query($parametros, '', '&', PHP_QUERY_RFC3986),
    'referencia' => $referencia,
    'total' => $total,
]);
