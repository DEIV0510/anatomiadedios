<?php
declare(strict_types=1);

/**
 * Pruebas del PHP de Wompi sin cobrarle a nadie:  php scripts/prueba-wompi.php
 *
 * 1. La firma contra el ejemplo publicado en la documentación de Wompi
 *    (https://docs.wompi.co/docs/colombia/widget-checkout-web/): el secreto es de mentira.
 *    Si el orden de concatenación cambiara, Wompi rechazaría cada pago con «firma inválida».
 * 2. Referencias: formato, lectura de vuelta y que no se repitan.
 * 3. Validación del secreto (ambiente y formato) y del catálogo.
 *
 * Este archivo vive en scripts/ y no se publica.
 */

require __DIR__ . '/../public/api/_wompi.php';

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

echo $fallos === 0 ? "\nTodo bien.\n" : "\n$fallos fallo(s).\n";
exit($fallos === 0 ? 0 : 1);
