<?php
declare(strict_types=1);

/**
 * Wompi · funciones comunes de wompi.php, wompi-estado.php y wompi-eventos.php
 * (ANATOMÍA DE DIOS, Hostinger). No se sirve: api/.htaccess bloquea los archivos que empiezan
 * por «_». Aunque se ejecutara, solo define funciones y no imprime nada.
 *
 * Los secretos viven en wompi-secreto.txt, FUERA de public_html
 * (domains/anatomiadedios.com/wompi-secreto.txt), uno por línea; las líneas que empiezan
 * por # se ignoran. Se reconocen por su prefijo:
 *   prod_integrity_…  firma de cada pago (obligatorio)
 *   prod_events_…     verifica los avisos de Wompi en wompi-eventos.php (opcional: igual se
 *                     le pregunta a Wompi el estado real de cada transacción)
 */

const WOMPI_CHECKOUT = 'https://checkout.wompi.co/p/';
const WOMPI_ESTADOS = ['APPROVED', 'PENDING', 'DECLINED', 'VOIDED', 'ERROR'];

/** Responde JSON sin caché y termina */
function wompi_responder(int $codigo, array $datos): never
{
    http_response_code($codigo);
    header_remove('X-Powered-By');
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

/** Carpeta del sitio, fuera de public_html (domains/anatomiadedios.com) */
function wompi_raiz_privada(): string
{
    // Las pruebas (scripts/prueba-wompi.php) definen AD_RAIZ_PRIVADA con una carpeta temporal
    return defined('AD_RAIZ_PRIVADA') ? (string) constant('AD_RAIZ_PRIVADA') : dirname(__DIR__, 2);
}

function wompi_ruta_secreto(): string
{
    return wompi_raiz_privada() . '/wompi-secreto.txt';
}

/** Líneas útiles de wompi-secreto.txt (sin comentarios, comillas, BOM ni espacios) */
function wompi_lineas_secreto(): array
{
    $ruta = wompi_ruta_secreto();
    if (!is_file($ruta) || !is_readable($ruta)) {
        return [];
    }
    $utiles = [];
    foreach (@file($ruta, FILE_IGNORE_NEW_LINES) ?: [] as $linea) {
        $linea = trim($linea, " \t\r\n\0\x0B\u{FEFF}\"'");
        if ($linea !== '' && !str_starts_with($linea, '#')) {
            $utiles[] = $linea;
        }
    }
    return $utiles;
}

/**
 * El secreto de integridad (línea prod_integrity_ o test_integrity_). Si no hay ninguna así,
 * la primera línea que no sea de eventos: el diagnóstico avisa que se pegó otra llave.
 */
function wompi_secreto(): ?string
{
    $lineas = wompi_lineas_secreto();
    foreach ($lineas as $l) {
        if (preg_match('/^(prod|test)_integrity_/', $l)) {
            return $l;
        }
    }
    foreach ($lineas as $l) {
        if (!preg_match('/^(prod|test)_events_/', $l)) {
            return $l;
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

/** Secreto de eventos del mismo ambiente que la llave, o null si no se pegó */
function wompi_secreto_eventos(string $llave): ?string
{
    $prefijo = str_starts_with($llave, 'pub_test_') ? 'test_events_' : 'prod_events_';
    foreach (wompi_lineas_secreto() as $l) {
        if (preg_match('/^' . $prefijo . '[A-Za-z0-9_-]{16,}$/', $l)) {
            return $l;
        }
    }
    return null;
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

/**
 * Firma de un evento de Wompi: SHA256 de los valores de signature.properties (leídos dentro de
 * «data», en ese orden) + timestamp + secreto de eventos. Se compara sin distinguir mayúsculas.
 */
function wompi_evento_valido(array $evento, string $secreto): bool
{
    $props = $evento['signature']['properties'] ?? null;
    $checksum = $evento['signature']['checksum'] ?? null;
    $marca = $evento['timestamp'] ?? null;
    if (!is_array($props) || $props === [] || !is_string($checksum) || !(is_int($marca) || is_string($marca))) {
        return false;
    }
    $cadena = '';
    foreach ($props as $ruta) {
        if (!is_string($ruta)) {
            return false;
        }
        $valor = $evento['data'] ?? null;
        foreach (explode('.', $ruta) as $parte) {
            if (!is_array($valor) || !array_key_exists($parte, $valor)) {
                return false;
            }
            $valor = $valor[$parte];
        }
        if (is_array($valor) || is_object($valor)) {
            return false;
        }
        $cadena .= is_bool($valor) ? ($valor ? 'true' : 'false') : (string) $valor;
    }
    $esperado = hash('sha256', $cadena . $marca . $secreto);
    return hash_equals($esperado, strtolower($checksum));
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

/** Transacción de Wompi por id: el array «data», false si no existe, null si Wompi no respondió */
function wompi_transaccion(string $id, string $llave): array|false|null
{
    if (!preg_match('/^[A-Za-z0-9-]{6,80}$/', $id)) {
        return false;
    }
    $r = wompi_consultar(wompi_api($llave) . '/transactions/' . rawurlencode($id), $llave);
    if ($r === null) {
        return null;
    }
    [$codigo, $json] = $r;
    if ($codigo === 404 || $codigo === 422) {
        return false;
    }
    $t = $json['data'] ?? null;
    return $codigo === 200 && is_array($t) ? $t : null;
}

// ---------------------------------------------------------------------------------------------
// Protección de las peticiones
// ---------------------------------------------------------------------------------------------

/** IP de quien llama (solo para los límites de intentos; no se guarda en los pedidos) */
function wompi_ip(): string
{
    // Hostinger entrega aquí la IP real del visitante (comprobado el 2026-12-09).
    // IPv6: cuenta el bloque /64 (cada conexión tiene el suyo y puede rotar dentro de él)
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $bin = @inet_pton($ip);
    return is_string($bin) && strlen($bin) === 16 ? bin2hex(substr($bin, 0, 8)) . '::/64' : $ip;
}

/** Cuerpo de la petición con tope de tamaño; null si lo supera */
function wompi_cuerpo(int $maximo): ?string
{
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $maximo) {
        return null;
    }
    $cuerpo = (string) file_get_contents('php://input', false, null, 0, $maximo + 1);
    return strlen($cuerpo) > $maximo ? null : $cuerpo;
}

/**
 * ¿La petición viene de esta misma web? Un navegador siempre manda Origin en un POST: si es de
 * otro sitio se rechaza. Sin Origin (no es un navegador) la frenan el JSON obligatorio y los límites.
 */
function wompi_mismo_origen(): bool
{
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
        return false;
    }
    $origen = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origen === '') {
        return true;
    }
    $host = parse_url($origen, PHP_URL_HOST);
    $puerto = parse_url($origen, PHP_URL_PORT);
    $esperado = (string) ($_SERVER['HTTP_HOST'] ?? '');
    return is_string($host) && strcasecmp($host . ($puerto ? ':' . $puerto : ''), $esperado) === 0;
}

/** Solo JSON: un formulario de otro sitio no puede mandar application/json sin permiso (CORS) */
function wompi_es_json(): bool
{
    return str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json');
}
