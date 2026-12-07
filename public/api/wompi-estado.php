<?php
declare(strict_types=1);

/**
 * Wompi · estado real de un pago para la página /pago.
 *
 * GET ?id=<id de la transacción que Wompi agrega al volver>
 *   → {"estado":"APPROVED|PENDING|DECLINED|VOIDED|ERROR","referencia":…,"total":…,
 *      "edicion":…,"cantidad":…,"metodo":…,"coincide":true}
 *   → {"encontrado":false} si el id no es válido o no es un pago de esta tienda (200: sin ruido en consola)
 *
 * No se cree lo que diga la URL: se le pregunta a Wompi y además se comprueba que la referencia
 * sea de esta tienda y que el importe cobrado sea el del catálogo para esa edición y cantidad.
 */

require __DIR__ . '/_wompi.php';

$id = (string) ($_GET['id'] ?? '');
if (!preg_match('/^[A-Za-z0-9-]{6,80}$/', $id)) {
    wompi_responder(200, ['encontrado' => false]);
}

$catalogo = wompi_catalogo();
$llave = (string) ($catalogo['llavePublica'] ?? '');
if (!wompi_llave_valida($llave)) {
    wompi_responder(503, ['error' => 'llave']);
}

$respuesta = wompi_consultar(wompi_api($llave) . '/transactions/' . rawurlencode($id), $llave);
if ($respuesta === null) {
    wompi_responder(502, ['error' => 'wompi']);
}
[$codigo, $json] = $respuesta;
if ($codigo === 404 || $codigo === 422) {
    wompi_responder(200, ['encontrado' => false]);
}
$t = $json['data'] ?? null;
if ($codigo !== 200 || !is_array($t)) {
    wompi_responder(502, ['error' => 'wompi']);
}

$referencia = (string) ($t['reference'] ?? '');
$propia = wompi_leer_referencia($referencia);
if ($propia === null) {
    wompi_responder(200, ['encontrado' => false]);
}

$cobrado = (int) ($t['amount_in_cents'] ?? 0);
$moneda = (string) ($t['currency'] ?? '');
$edicion = wompi_edicion($catalogo, $propia['edicion']);
$coincide = $edicion !== null
    && $moneda === (string) ($catalogo['moneda'] ?? 'COP')
    && $cobrado === $edicion['precio'] * $propia['cantidad'] * 100;

$estados = ['APPROVED', 'PENDING', 'DECLINED', 'VOIDED', 'ERROR'];
$estado = in_array($t['status'] ?? '', $estados, true) ? $t['status'] : 'ERROR';

wompi_responder(200, [
    'encontrado' => true,
    'estado' => $estado,
    'referencia' => $referencia,
    'total' => intdiv($cobrado, 100),
    'moneda' => $moneda,
    'edicion' => $edicion['nombre'] ?? null,
    'cantidad' => $propia['cantidad'],
    'metodo' => $t['payment_method_type'] ?? null,
    'coincide' => $coincide,
]);
