<?php
declare(strict_types=1);

/**
 * Wompi · estado real de un pago para la página /pago.
 *
 * GET ?id=<id de la transacción que Wompi agrega al volver>
 *   → {"encontrado":true,"estado":"APPROVED|PENDING|DECLINED|VOIDED|ERROR","referencia":…,
 *      "total":…,"edicion":…,"cantidad":…,"metodo":…,"coincide":true,"envio":{"ciudad","departamento"}}
 *   → {"encontrado":false} si el id no es válido o no es un pago de esta tienda (200: sin ruido en consola)
 *
 * No se cree lo que diga la URL: se le pregunta a Wompi, se comprueba que la referencia sea de
 * esta tienda y que el importe cobrado sea el del pedido. De paso, el pedido guardado queda con
 * el estado al día (por si el aviso de Wompi todavía no llegó). Solo se muestra ciudad y
 * departamento del envío: nunca la dirección ni los datos personales.
 */

require __DIR__ . '/_pedidos.php';

$id = (string) ($_GET['id'] ?? '');
if (!preg_match('/^[A-Za-z0-9-]{6,80}$/', $id)) {
    wompi_responder(200, ['encontrado' => false]);
}

// La página consulta cada 5 s mientras el pago está en proceso: 120 consultas cada 10 minutos
pedidos_limite('estado', 120, 600);

$catalogo = wompi_catalogo();
$llave = (string) ($catalogo['llavePublica'] ?? '');
if (!wompi_llave_valida($llave)) {
    wompi_responder(503, ['error' => 'llave']);
}

$t = wompi_transaccion($id, $llave);
if ($t === null) {
    wompi_responder(502, ['error' => 'wompi']);
}
if ($t === false) {
    wompi_responder(200, ['encontrado' => false]);
}

$referencia = (string) ($t['reference'] ?? '');
$propia = wompi_leer_referencia($referencia);
if ($propia === null) {
    wompi_responder(200, ['encontrado' => false]);
}

$pedido = pedido_sincronizar($t, $catalogo);
$cobrado = (int) ($t['amount_in_cents'] ?? 0);
$moneda = (string) ($t['currency'] ?? '');
$edicion = wompi_edicion($catalogo, $propia['edicion']);
// Con pedido guardado se compara con SU total; si no, con el catálogo actual
$esperado = is_int($pedido['total'] ?? null) ? $pedido['total'] : ($edicion ? $edicion['precio'] * $propia['cantidad'] : null);
$coincide = $esperado !== null && $moneda === (string) ($catalogo['moneda'] ?? 'COP') && $cobrado === $esperado * 100;

$estado = in_array($t['status'] ?? '', WOMPI_ESTADOS, true) ? $t['status'] : 'ERROR';
$cliente = is_array($pedido['cliente'] ?? null) ? $pedido['cliente'] : [];
$envio = ($cliente['ciudad'] ?? '') !== '' ? ['ciudad' => $cliente['ciudad'], 'departamento' => $cliente['departamento'] ?? ''] : null;

wompi_responder(200, [
    'encontrado' => true,
    'estado' => $estado,
    'referencia' => $referencia,
    'total' => intdiv($cobrado, 100),
    'moneda' => $moneda,
    'edicion' => $pedido['edicion']['nombre'] ?? $edicion['nombre'] ?? null,
    'cantidad' => $propia['cantidad'],
    'metodo' => $t['payment_method_type'] ?? null,
    'coincide' => $coincide,
    'envio' => $envio,
]);
