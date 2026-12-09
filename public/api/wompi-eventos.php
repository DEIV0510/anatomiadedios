<?php
declare(strict_types=1);

/**
 * Wompi · avisos de eventos (URL de eventos del comercio):
 *   https://anatomiadedios.com/api/wompi-eventos.php
 * Se configura en comercios.wompi.co → Desarrolladores → URL de eventos (producción).
 *
 * Wompi avisa aquí cada cambio de una transacción (transaction.updated), aunque el cliente
 * cierre la pestaña antes de volver a la tienda. Seguridad en dos capas:
 *   1. Si en wompi-secreto.txt está el secreto de eventos (prod_events_…), la firma del aviso
 *      debe coincidir; si no, 401.
 *   2. Siempre: el contenido del aviso NO se usa. Se toma solo el id y se le pregunta a la API
 *      de Wompi el estado real de la transacción. Un aviso falso no puede marcar nada como pagado.
 * Responde 200 cuando lo procesó (o lo ignora por no ser de esta tienda); 5xx hace que Wompi
 * lo reintente más tarde.
 */

require __DIR__ . '/_pedidos.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    wompi_responder(405, ['error' => 'metodo']);
}
pedidos_limite('eventos', 300, 600);

$cuerpo = wompi_cuerpo(65536);
if ($cuerpo === null) {
    wompi_responder(413, ['error' => 'tamano']);
}
$evento = json_decode($cuerpo, true);
if (!is_array($evento)) {
    wompi_responder(400, ['error' => 'entrada']);
}

$catalogo = wompi_catalogo();
$llave = (string) ($catalogo['llavePublica'] ?? '');
if (!wompi_llave_valida($llave)) {
    wompi_responder(503, ['error' => 'llave']);
}

$secretoEventos = wompi_secreto_eventos($llave);
if ($secretoEventos !== null && !wompi_evento_valido($evento, $secretoEventos)) {
    wompi_responder(401, ['error' => 'firma']);
}

if (($evento['event'] ?? '') !== 'transaction.updated') {
    wompi_responder(200, ['ok' => true, 'ignorado' => 'evento']);
}
$id = $evento['data']['transaction']['id'] ?? null;
if (!is_string($id) && !is_int($id)) {
    wompi_responder(200, ['ok' => true, 'ignorado' => 'sin-id']);
}

$t = wompi_transaccion((string) $id, $llave);
if ($t === null) {
    wompi_responder(502, ['error' => 'wompi']); // Wompi reintenta
}
if ($t === false) {
    wompi_responder(200, ['ok' => true, 'ignorado' => 'no-existe']);
}

$pedido = pedido_sincronizar($t, $catalogo);
wompi_responder(200, $pedido === null ? ['ok' => true, 'ignorado' => 'otra-tienda'] : ['ok' => true]);
