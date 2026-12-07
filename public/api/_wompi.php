<?php
declare(strict_types=1);

/**
 * Wompi · funciones comunes de wompi.php y wompi-estado.php (ANATOMÍA DE DIOS, Hostinger).
 * No se sirve: api/.htaccess bloquea los archivos que empiezan por «_». Aunque se ejecutara,
 * solo define funciones y no imprime nada.
 *
 * El secreto de integridad vive en wompi-secreto.txt, FUERA de public_html
 * (domains/anatomiadedios.com/wompi-secreto.txt): una línea con el secreto; las líneas
 * que empiezan por # se ignoran.
 */

const WOMPI_CHECKOUT = 'https://checkout.wompi.co/p/';

/** Responde JSON sin caché y termina */
function wompi_responder(int $codigo, array $datos): never
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Catálogo del build (out/api/catalogo.json), con los precios de src/data/libro.ts */
function wompi_catalogo(): array
{
    $json = @file_get_contents(__DIR__ . '/catalogo.json');
    $c = is_string($json) ? json_decode($json, true) : null;
    if (!is_array($c)) {
        wompi_responder(503, ['error' => 'catalogo']);
    }
    return $c;
}

function wompi_ruta_secreto(): string
{
    return dirname(__DIR__, 2) . '/wompi-secreto.txt';
}

/** El secreto de integridad, o null si el archivo no existe o no tiene ninguna línea útil */
function wompi_secreto(): ?string
{
    $ruta = wompi_ruta_secreto();
    if (!is_file($ruta) || !is_readable($ruta)) {
        return null;
    }
    $lineas = @file($ruta, FILE_IGNORE_NEW_LINES) ?: [];
    foreach ($lineas as $linea) {
        $linea = trim($linea, " \t\r\n\0\x0B\u{FEFF}\"'");
        if ($linea !== '' && !str_starts_with($linea, '#')) {
            return $linea;
        }
    }
    return null;
}

/** El secreto debe ser del mismo ambiente que la llave: pub_prod_ → prod_integrity_ */
function wompi_secreto_valido(?string $secreto, string $llave): bool
{
    if ($secreto === null) {
        return false;
    }
    $prefijo = str_starts_with($llave, 'pub_test_') ? 'test_integrity_' : 'prod_integrity_';
    return (bool) preg_match('/^' . $prefijo . '[A-Za-z0-9_-]{16,}$/', $secreto);
}

function wompi_llave_valida(string $llave): bool
{
    return (bool) preg_match('/^pub_(prod|test)_[A-Za-z0-9_-]{16,}$/', $llave);
}

/** Firma de integridad de Wompi: SHA256(referencia + centavos + moneda + secreto), en ese orden */
function wompi_firma(string $referencia, int $centavos, string $moneda, string $secreto): string
{
    return hash('sha256', $referencia . $centavos . $moneda . $secreto);
}

/** Referencia única y legible en el panel de Wompi: AD-LIBRO-2U-261207-7F3A9C01BE (10 hex al azar) */
function wompi_referencia(string $edicion, int $cantidad): string
{
    $id = strtoupper(preg_replace('/[^a-z0-9]/i', '', $edicion) ?? '');
    $azar = strtoupper(bin2hex(random_bytes(5)));
    return sprintf('AD-%s-%dU-%s-%s', $id, $cantidad, gmdate('ymd'), $azar);
}

/** Lee edición y cantidad de una referencia propia; null si no es de esta tienda */
function wompi_leer_referencia(string $ref): ?array
{
    if (!preg_match('/^AD-([A-Z0-9]+)-(\d{1,3})U-\d{6}-[A-F0-9]{10}$/', $ref, $m)) {
        return null;
    }
    return ['edicion' => strtolower($m[1]), 'cantidad' => (int) $m[2]];
}

/** Edición del catálogo con precio entero positivo, o null */
function wompi_edicion(array $catalogo, string $id): ?array
{
    foreach ($catalogo['ediciones'] ?? [] as $e) {
        if (is_array($e) && ($e['id'] ?? null) === $id && is_int($e['precio'] ?? null) && $e['precio'] > 0) {
            return $e;
        }
    }
    return null;
}

function wompi_api(string $llave): string
{
    return str_starts_with($llave, 'pub_test_') ? 'https://sandbox.wompi.co/v1' : 'https://production.wompi.co/v1';
}

/** GET a la API de Wompi. Devuelve [código HTTP, JSON] o null si no hubo respuesta */
function wompi_consultar(string $url, string $llave): ?array
{
    $cabeceras = ['Accept: application/json', 'Authorization: Bearer ' . $llave];
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $cabeceras,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $cuerpo = curl_exec($c);
        $codigo = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        curl_close($c);
    } else {
        $ctx = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $cabeceras),
            'timeout' => 12,
            'ignore_errors' => true,
        ]]);
        $cuerpo = @file_get_contents($url, false, $ctx);
        $codigo = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $codigo = (int) $m[1];
            }
        }
    }
    if (!is_string($cuerpo) || $codigo === 0) {
        return null;
    }
    $j = json_decode($cuerpo, true);
    return [$codigo, is_array($j) ? $j : []];
}
