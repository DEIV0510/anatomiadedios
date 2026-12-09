<?php
declare(strict_types=1);

/**
 * Pedidos de ANATOMÍA DE DIOS (Hostinger). No se sirve: api/.htaccess bloquea los «_».
 *
 * Los datos de envío se validan aquí (las mismas reglas de src/lib/envio.ts) y se guardan
 * FUERA de public_html, en domains/anatomiadedios.com/pedidos/:
 *   AD-….json                 un archivo por pedido, con su estado de pago
 *   PEDIDOS-PAGADOS.csv       la lista para despachar: solo pagos aprobados (abre en Excel)
 *   todos-los-pedidos.csv     todos los intentos, con su estado
 * El estado se toma SIEMPRE de la API de Wompi (al volver el cliente y con cada aviso de Wompi).
 * Los pedidos que no se pagan se borran a los 30 días: solo se guarda lo necesario para vender.
 */

require_once __DIR__ . '/_wompi.php';

const PEDIDOS_DIAS_SIN_PAGO = 30;

const PEDIDOS_ESTADOS = [
    // Se fue a Wompi y aún no hay respuesta: si el cliente pagó y no volvió a la web, el pago
    // aparece en el panel de Wompi con esta misma referencia
    'CREADO' => 'Sin confirmar',
    'PENDING' => 'Pago en proceso',
    'APPROVED' => 'PAGADO',
    'DECLINED' => 'Rechazado',
    'VOIDED' => 'Anulado',
    'ERROR' => 'Error en el pago',
];

const PEDIDOS_METODOS = [
    'CARD' => 'Tarjeta',
    'PSE' => 'PSE',
    'NEQUI' => 'Nequi',
    'DAVIPLATA' => 'Daviplata',
    'BANCOLOMBIA_TRANSFER' => 'Botón Bancolombia',
    'BANCOLOMBIA_QR' => 'QR Bancolombia',
    'BANCOLOMBIA_BNPL' => 'Bancolombia',
    'SU_PLUS' => 'SU+ Pay',
];

/** Carpeta privada de pedidos (se crea la primera vez, con un .htaccess que niega todo) */
function pedidos_dir(): string
{
    $dir = wompi_raiz_privada() . '/pedidos';
    if (!is_dir($dir)) {
        if (!@mkdir($dir, 0750, true) && !is_dir($dir)) {
            wompi_responder(503, ['error' => 'almacenamiento']);
        }
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return $dir;
}

/** Ejecuta $fn con el candado de la carpeta de pedidos (un solo escritor a la vez) */
function pedidos_con_candado(callable $fn): mixed
{
    $h = @fopen(pedidos_dir() . '/.candado', 'c');
    if ($h === false) {
        wompi_responder(503, ['error' => 'almacenamiento']);
    }
    flock($h, LOCK_EX);
    try {
        return $fn();
    } finally {
        flock($h, LOCK_UN);
        fclose($h);
    }
}

/** Escribe un archivo de una vez (temporal + rename): nunca queda a medias */
function pedidos_escribir_archivo(string $ruta, string $contenido): bool
{
    $tmp = $ruta . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $contenido) === false) {
        return false;
    }
    @chmod($tmp, 0640);
    if (!@rename($tmp, $ruta)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function pedido_ruta(string $referencia): ?string
{
    return wompi_leer_referencia($referencia) === null ? null : pedidos_dir() . '/' . $referencia . '.json';
}

function pedido_leer(string $referencia): ?array
{
    $ruta = pedido_ruta($referencia);
    if ($ruta === null || !is_file($ruta)) {
        return null;
    }
    $p = json_decode((string) @file_get_contents($ruta), true);
    return is_array($p) ? $p : null;
}

function pedido_escribir(array $p): bool
{
    $ruta = pedido_ruta((string) ($p['referencia'] ?? ''));
    return $ruta !== null && pedidos_escribir_archivo($ruta, json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
}

// ---------------------------------------------------------------------------------------------
// Validación de los datos de envío (mismas reglas que src/lib/envio.ts)
// ---------------------------------------------------------------------------------------------

function pedido_texto(mixed $v): string
{
    if (!is_string($v)) {
        return '';
    }
    // Primero los espacios (tabuladores y saltos cuentan como espacio), luego otros controles
    $v = preg_replace('/\s+/u', ' ', $v) ?? '';
    return trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $v) ?? '');
}

/**
 * Valida y limpia el cliente. Devuelve [datos limpios, campos con error].
 * Si el campo trampa «web» trae algo, es un bot: se marca con el campo «web».
 */
function pedido_validar_cliente(mixed $entrada, array $catalogo): array
{
    $c = is_array($entrada) ? $entrada : [];
    $reglas = is_array($catalogo['envio'] ?? null) ? $catalogo['envio'] : [];
    $departamentos = is_array($reglas['departamentos'] ?? null) ? $reglas['departamentos'] : [];
    $documentos = [];
    foreach (($reglas['documentos'] ?? []) as $d) {
        if (is_array($d) && isset($d['id'])) {
            $documentos[(string) $d['id']] = $d;
        }
    }
    $max = is_array($reglas['maximo'] ?? null) ? $reglas['maximo'] : [];
    $tope = static fn(string $k, int $porDefecto) => (int) ($max[$k] ?? $porDefecto);
    $letras = '/^\p{L}[\p{L}\p{M} .\'-]*$/u';

    $tipo = is_string($c['tipoDocumento'] ?? null) ? $c['tipoDocumento'] : '';
    $doc = $documentos[$tipo] ?? null;
    $documento = pedido_texto($c['documento'] ?? '');
    $documento = !empty($doc['numerico'])
        ? (preg_replace('/\D/', '', $documento) ?? '')
        : strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $documento) ?? '');
    $celular = preg_replace('/\D/', '', pedido_texto($c['celular'] ?? '')) ?? '';
    if (strlen($celular) === 12 && str_starts_with($celular, '57')) {
        $celular = substr($celular, 2);
    }

    $d = [
        'nombre' => pedido_texto($c['nombre'] ?? ''),
        'tipoDocumento' => $tipo,
        'documento' => $documento,
        'celular' => $celular,
        'correo' => mb_strtolower(pedido_texto($c['correo'] ?? '')),
        'departamento' => is_string($c['departamento'] ?? null) ? $c['departamento'] : '',
        'ciudad' => pedido_texto($c['ciudad'] ?? ''),
        'direccion' => pedido_texto($c['direccion'] ?? ''),
        'detalle' => pedido_texto($c['detalle'] ?? ''),
    ];

    $e = [];
    $n = mb_strlen($d['nombre']);
    if ($n < 5 || $n > $tope('nombre', 80) || !preg_match($letras, $d['nombre']) || count(explode(' ', $d['nombre'])) < 2) {
        $e[] = 'nombre';
    }
    if ($doc === null) {
        $e[] = 'tipoDocumento';
    } elseif (!preg_match(!empty($doc['numerico']) ? '/^\d{5,12}$/' : '/^[A-Z0-9]{4,15}$/', $d['documento'])) {
        $e[] = 'documento';
    }
    if (!preg_match('/^3\d{9}$/', $d['celular'])) {
        $e[] = 'celular';
    }
    if (mb_strlen($d['correo']) > $tope('correo', 120) || !filter_var($d['correo'], FILTER_VALIDATE_EMAIL)) {
        $e[] = 'correo';
    }
    if (!in_array($d['departamento'], $departamentos, true)) {
        $e[] = 'departamento';
    }
    $n = mb_strlen($d['ciudad']);
    if ($n < 2 || $n > $tope('ciudad', 60) || !preg_match($letras, $d['ciudad'])) {
        $e[] = 'ciudad';
    }
    $n = mb_strlen($d['direccion']);
    if ($n < 5 || $n > $tope('direccion', 120)) {
        $e[] = 'direccion';
    }
    if (mb_strlen($d['detalle']) > $tope('detalle', 120)) {
        $e[] = 'detalle';
    }
    if (($c['acepta'] ?? null) !== true) {
        $e[] = 'acepta';
    }
    if (($c['web'] ?? '') !== '') {
        $e[] = 'web';
    }
    $d['tipoDocumentoWompi'] = (string) ($doc['wompi'] ?? 'OTHER');
    return [$d, $e];
}

// ---------------------------------------------------------------------------------------------
// Límite de intentos (por IP y global), en archivos dentro de la carpeta privada
// ---------------------------------------------------------------------------------------------

/** Corta con 429 si $clave pasó de $maximo usos en los últimos $ventana segundos */
function pedidos_limite(string $accion, int $maximo, int $ventana, bool $porIp = true): void
{
    $dir = pedidos_dir() . '/.limites';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750);
    }
    $clave = substr(hash('sha256', $accion . '|' . ($porIp ? wompi_ip() : 'todos')), 0, 32);
    $h = @fopen($dir . '/' . $clave, 'c+');
    if ($h === false) {
        return; // sin disco para contar: no se bloquea la venta
    }
    flock($h, LOCK_EX);
    $ahora = time();
    $marcas = json_decode((string) stream_get_contents($h), true);
    $marcas = array_values(array_filter(is_array($marcas) ? $marcas : [], static fn($t) => is_int($t) && $t > $ahora - $ventana));
    $excedido = count($marcas) >= $maximo;
    if (!$excedido) {
        $marcas[] = $ahora;
        ftruncate($h, 0);
        rewind($h);
        fwrite($h, json_encode($marcas));
        fflush($h);
    }
    flock($h, LOCK_UN);
    fclose($h);
    if ($excedido) {
        header('Retry-After: ' . max(1, $ventana - ($ahora - (int) min($marcas))));
        wompi_responder(429, ['error' => 'limite']);
    }
}

// ---------------------------------------------------------------------------------------------
// Pedidos
// ---------------------------------------------------------------------------------------------

/** Crea el pedido (estado CREADO) antes de mandar al cliente a Wompi */
function pedido_crear(string $referencia, array $edicion, int $cantidad, array $cliente, array $catalogo): void
{
    $sitio = rtrim((string) ($catalogo['sitio'] ?? ''), '/');
    unset($cliente['tipoDocumentoWompi']);
    $p = [
        'referencia' => $referencia,
        'creado' => gmdate('c'),
        'estado' => 'CREADO',
        'edicion' => ['id' => $edicion['id'], 'nombre' => $edicion['nombre'] ?? $edicion['id']],
        'cantidad' => $cantidad,
        'precioUnitario' => $edicion['precio'],
        'total' => $edicion['precio'] * $cantidad,
        'moneda' => (string) ($catalogo['moneda'] ?? 'COP'),
        'cliente' => $cliente,
        // Prueba de la autorización (Ley 1581 de 2012): qué aceptó y cuándo
        'autorizacion' => ['acepto' => true, 'fecha' => gmdate('c'), 'politica' => $sitio . '/politicas/'],
        'pago' => null,
        'historial' => [['fecha' => gmdate('c'), 'estado' => 'CREADO']],
    ];
    $ok = pedidos_con_candado(static function () use ($p) {
        if (!pedido_escribir($p)) {
            return false;
        }
        pedidos_csv();
        return true;
    });
    if (!$ok) {
        wompi_responder(503, ['error' => 'almacenamiento']);
    }
    if (random_int(1, 25) === 1) {
        pedidos_limpiar();
    }
}

/** Cliente con lo que sabe Wompi (pedido sin registro propio) */
function pedido_cliente_de_wompi(array $t): array
{
    $envio = is_array($t['shipping_address'] ?? null) ? $t['shipping_address'] : [];
    $datos = is_array($t['customer_data'] ?? null) ? $t['customer_data'] : [];
    $s = static fn($v) => is_scalar($v) ? pedido_texto((string) $v) : '';
    return [
        'nombre' => $s($datos['full_name'] ?? $envio['name'] ?? ''),
        'tipoDocumento' => $s($datos['legal_id_type'] ?? ''),
        'documento' => $s($datos['legal_id'] ?? ''),
        'celular' => $s($datos['phone_number'] ?? $envio['phone_number'] ?? ''),
        'correo' => $s($t['customer_email'] ?? ''),
        'departamento' => $s($envio['region'] ?? ''),
        'ciudad' => $s($envio['city'] ?? ''),
        'direccion' => $s($envio['address_line_1'] ?? ''),
        'detalle' => $s($envio['address_line_2'] ?? ''),
    ];
}

/**
 * Pone en el pedido el estado de una transacción LEÍDA DE LA API DE WOMPI (nunca de lo que diga
 * el navegador o el aviso). Devuelve el pedido actualizado, o null si la referencia no es nuestra.
 */
function pedido_sincronizar(array $t, array $catalogo): ?array
{
    $referencia = (string) ($t['reference'] ?? '');
    $propia = wompi_leer_referencia($referencia);
    if ($propia === null) {
        return null;
    }
    return pedidos_con_candado(static function () use ($t, $catalogo, $referencia, $propia) {
        $p = pedido_leer($referencia);
        $nuevo = $p === null;
        if ($nuevo) {
            $ed = wompi_edicion($catalogo, $propia['edicion']);
            $p = [
                'referencia' => $referencia,
                'creado' => is_string($t['created_at'] ?? null) ? $t['created_at'] : gmdate('c'),
                'estado' => 'CREADO',
                'edicion' => ['id' => $propia['edicion'], 'nombre' => $ed['nombre'] ?? $propia['edicion']],
                'cantidad' => $propia['cantidad'],
                'precioUnitario' => $ed['precio'] ?? null,
                'total' => $ed ? $ed['precio'] * $propia['cantidad'] : null,
                'moneda' => (string) ($catalogo['moneda'] ?? 'COP'),
                'cliente' => pedido_cliente_de_wompi($t),
                'origen' => 'wompi',
                'pago' => null,
                'historial' => [],
            ];
        }

        $estado = in_array($t['status'] ?? '', WOMPI_ESTADOS, true) ? $t['status'] : 'ERROR';
        $transaccion = (string) ($t['id'] ?? '');
        $antes = is_array($p['pago'] ?? null) ? $p['pago'] : [];
        // Un pago aprobado no lo pisa otro intento (otra transacción) con la misma referencia
        if (($p['estado'] ?? '') === 'APPROVED' && ($antes['transaccion'] ?? '') !== $transaccion && $estado !== 'APPROVED') {
            return $p;
        }
        $cobrado = (int) ($t['amount_in_cents'] ?? 0);
        $moneda = (string) ($t['currency'] ?? '');
        $coincide = is_int($p['total'] ?? null) && $cobrado === $p['total'] * 100 && $moneda === ($p['moneda'] ?? 'COP');
        $metodo = (string) ($t['payment_method_type'] ?? '');

        if (!$nuevo && ($p['estado'] ?? '') === $estado && ($antes['transaccion'] ?? '') === $transaccion) {
            return $p; // nada cambió
        }
        $p['estado'] = $estado;
        $p['pago'] = [
            'transaccion' => $transaccion,
            'estado' => $estado,
            'metodo' => $metodo !== '' ? $metodo : null,
            'cobrado' => intdiv($cobrado, 100),
            'moneda' => $moneda,
            'coincide' => $coincide,
            'finalizado' => is_string($t['finalized_at'] ?? null) ? $t['finalized_at'] : null,
        ];
        $p['actualizado'] = gmdate('c');
        $p['historial'][] = ['fecha' => gmdate('c'), 'estado' => $estado, 'transaccion' => $transaccion];
        if ($estado === 'APPROVED' && empty($p['avisado']) && pedido_avisar($p, $catalogo)) {
            $p['avisado'] = gmdate('c');
        }
        pedido_escribir($p);
        pedidos_csv();
        return $p;
    });
}

/** Correo al vendedor por cada pago aprobado (al correo de contacto, si está configurado) */
function pedido_avisar(array $p, array $catalogo): bool
{
    $para = (string) ($catalogo['avisoCorreo'] ?? '');
    if ($para === '' || !filter_var($para, FILTER_VALIDATE_EMAIL) || !function_exists('mail')) {
        return false;
    }
    $host = parse_url((string) ($catalogo['sitio'] ?? ''), PHP_URL_HOST) ?: 'anatomiadedios.com';
    $c = $p['cliente'] ?? [];
    $pago = $p['pago'] ?? [];
    $lineas = [
        'Pago aprobado en Wompi. Datos para el envío:',
        '',
        'Referencia: ' . $p['referencia'],
        'Pedido: ' . ($p['edicion']['nombre'] ?? '') . ' x ' . $p['cantidad'],
        'Total cobrado: $' . number_format((int) ($pago['cobrado'] ?? 0), 0, ',', '.') . ' ' . ($pago['moneda'] ?? ''),
        'Medio: ' . (PEDIDOS_METODOS[$pago['metodo'] ?? ''] ?? ($pago['metodo'] ?? '')),
        'Transacción Wompi: ' . ($pago['transaccion'] ?? ''),
        empty($pago['coincide']) ? 'OJO: el valor cobrado NO coincide con el del pedido. Revísalo en Wompi antes de despachar.' : '',
        '',
        'Nombre: ' . ($c['nombre'] ?? ''),
        'Documento: ' . ($c['tipoDocumento'] ?? '') . ' ' . ($c['documento'] ?? ''),
        'Celular: ' . ($c['celular'] ?? ''),
        'Correo: ' . ($c['correo'] ?? ''),
        'Dirección: ' . ($c['direccion'] ?? ''),
        'Barrio / indicaciones: ' . ($c['detalle'] ?? ''),
        'Ciudad: ' . ($c['ciudad'] ?? '') . ', ' . ($c['departamento'] ?? ''),
    ];
    $cabeceras = [
        'From: ' . 'Pedidos web <pedidos@' . $host . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    $correoCliente = (string) ($c['correo'] ?? '');
    if (filter_var($correoCliente, FILTER_VALIDATE_EMAIL)) {
        $cabeceras[] = 'Reply-To: ' . $correoCliente;
    }
    $asunto = '=?UTF-8?B?' . base64_encode('Pedido pagado ' . $p['referencia']) . '?=';
    return @mail($para, $asunto, implode("\r\n", $lineas), implode("\r\n", $cabeceras));
}

/** Celda segura para Excel: nada que empiece por = + - @ se interpreta como fórmula */
function pedidos_celda(mixed $v): string
{
    $v = is_scalar($v) ? (string) $v : '';
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

function pedidos_fecha(?string $iso): string
{
    if (!$iso) {
        return '';
    }
    try {
        return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('America/Bogota'))->format('Y-m-d H:i');
    } catch (Exception) {
        return $iso;
    }
}

/** Rehace los dos CSV (separados por «;» y con BOM: Excel en español los abre bien) */
function pedidos_csv(): void
{
    $dir = pedidos_dir();
    $todos = [];
    foreach (glob($dir . '/AD-*.json') ?: [] as $f) {
        $p = json_decode((string) @file_get_contents($f), true);
        if (is_array($p)) {
            $todos[] = $p;
        }
    }
    usort($todos, static fn($a, $b) => strcmp((string) ($b['creado'] ?? ''), (string) ($a['creado'] ?? '')));

    $cabecera = [
        'Fecha (hora Colombia)', 'Estado', 'Referencia', 'Producto', 'Cantidad', 'Total', 'Medio de pago',
        'Nombre', 'Tipo doc.', 'Documento', 'Celular', 'Correo', 'Departamento', 'Ciudad', 'Dirección',
        'Barrio / indicaciones', 'Transacción Wompi', 'Valor cobrado coincide',
    ];
    $fila = static function (array $p): array {
        $c = is_array($p['cliente'] ?? null) ? $p['cliente'] : [];
        $pago = is_array($p['pago'] ?? null) ? $p['pago'] : [];
        return array_map('pedidos_celda', [
            pedidos_fecha($p['creado'] ?? null),
            PEDIDOS_ESTADOS[$p['estado'] ?? ''] ?? ($p['estado'] ?? ''),
            $p['referencia'] ?? '',
            $p['edicion']['nombre'] ?? '',
            $p['cantidad'] ?? '',
            $p['total'] ?? '',
            PEDIDOS_METODOS[$pago['metodo'] ?? ''] ?? ($pago['metodo'] ?? ''),
            $c['nombre'] ?? '',
            $c['tipoDocumento'] ?? '',
            $c['documento'] ?? '',
            $c['celular'] ?? '',
            $c['correo'] ?? '',
            $c['departamento'] ?? '',
            $c['ciudad'] ?? '',
            $c['direccion'] ?? '',
            $c['detalle'] ?? '',
            $pago['transaccion'] ?? '',
            $pago === [] ? '' : (!empty($pago['coincide']) ? 'Sí' : 'NO — revisar'),
        ]);
    };
    $escribir = static function (string $nombre, array $pedidos) use ($dir, $cabecera, $fila): void {
        $h = fopen('php://temp', 'w+');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, $cabecera, ';', '"', '');
        foreach ($pedidos as $p) {
            fputcsv($h, $fila($p), ';', '"', '');
        }
        rewind($h);
        pedidos_escribir_archivo($dir . '/' . $nombre, (string) stream_get_contents($h));
        fclose($h);
    };
    $escribir('PEDIDOS-PAGADOS.csv', array_values(array_filter($todos, static fn($p) => ($p['estado'] ?? '') === 'APPROVED')));
    $escribir('todos-los-pedidos.csv', $todos);
}

/** Borra los pedidos sin pagar de más de 30 días y los contadores de intentos viejos */
function pedidos_limpiar(): void
{
    pedidos_con_candado(static function () {
        $dir = pedidos_dir();
        $limite = time() - PEDIDOS_DIAS_SIN_PAGO * 86400;
        $borrados = 0;
        foreach (glob($dir . '/AD-*.json') ?: [] as $f) {
            $p = json_decode((string) @file_get_contents($f), true);
            $creado = is_array($p) ? strtotime((string) ($p['creado'] ?? '')) : false;
            if (is_array($p) && ($p['estado'] ?? '') !== 'APPROVED' && $creado !== false && $creado < $limite) {
                $borrados += @unlink($f) ? 1 : 0;
            }
        }
        foreach (glob($dir . '/.limites/*') ?: [] as $f) {
            if (@filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
        foreach (glob($dir . '/*.tmp') ?: [] as $f) {
            if (@filemtime($f) < time() - 3600) {
                @unlink($f);
            }
        }
        if ($borrados > 0) {
            pedidos_csv();
        }
    });
}
