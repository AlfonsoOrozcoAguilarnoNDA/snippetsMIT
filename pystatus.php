<?php
/*
 * Author : Alfonso Orozco
 * Fecha  : 01 dic 2026
 * Licencia MIT
 * Objetivo: Contar lineas de código y tipo, en niveles variables y un posible
 * segundo directorio para backend python
 *
 * Diagnostico de entorno/sistema + escaneo recursivo *.php, *.py, *.js
 * (ignorando vendor) con BOM, UTF-8, conteo de lineas, total general,
 * porcentajes y control de acceso por cookie type === '1' (redirige a index.php en 5s).
 *
 * Soporta una ruta ADICIONAL configurable para los *.py (backend Python),
 * ya que en cada servidor puede estar en un directorio distinto.
 */

/*
 * CONFIGURACION POR SERVIDOR
 * Ruta ADICIONAL donde vive el backend Python (*.py) en este servidor.
 *   null  => N/A (no se integra al escaneo ni a los porcentajes)
 *   Linux   : '/var/www/backend'
 *   Windows : 'C:/inetpub/backend'
*/
/*
Si no lee el back end 
 El problema suele ser que www-data no puede atravesar /home/aorozco. En Debian 
 ese directorio normalmente es drwx------ (700), así que realpath() falla aunque
 miproyecto tenga buenos permisos. Para que lo lea necesita:

Permiso de ejecución (x) en cada directorio del camino: /home y /home/aorozco.
Permiso de lectura y ejecución (r-x) en miproyecto y sus subdirectorios.
Permiso de lectura (r) en los archivos.

Opción recomendada: ACL (solo lectura, solo para www-data)

No cambia los permisos para nadie más.

bash
# Instalar ACL si no lo tienes
sudo apt install acl

# Solo "paso" por el home (sin poder listarlo ni leerlo)
sudo setfacl -m u:www-data:x /home/aorozco

# Lectura recursiva en el proyecto
sudo setfacl -R -m u:www-data:rX /home/aorozco/miproyecto

# Que los archivos nuevos también hereden el permiso
sudo setfacl -R -d -m u:www-data:rX /home/aorozco/miproyecto

La X mayúscula da ejecución solo a directorios (y a archivos que ya sean ejecutables), así que los .py quedan en solo lectura.

*/
$RUTA_BACKEND_PY = null;
$RUTA_BACKEND_PY = '/home/aorozco/miproyecto/';

/*
 * Directorios que se excluyen al escanear el backend Python
 * (evita inflar el conteo con entornos virtuales y cache).
 */
$EXCLUIR_DIRS_BACKEND_PY = ['vendor', 'venv', '.venv', 'site-packages', '__pycache__'];

$nombre_usuario = isset($_COOKIE['SUN']) ? htmlspecialchars($_COOKIE['SUN'], ENT_QUOTES, 'UTF-8') : '';
$tipo_cookie    = isset($_COOKIE['type']) ? trim((string) $_COOKIE['type']) : '';
$autorizado     = ($tipo_cookie === '1');

/**
 * Verifica si una funcion externa esta habilitada y no bloqueada por disable_functions.
 */
function funcion_disponible(string $nombre_func): bool
{
    if (!function_exists($nombre_func)) {
        return false;
    }
    $disabled = ini_get('disable_functions');
    if (!empty($disabled)) {
        $bloqueadas = array_map('trim', explode(',', strtolower($disabled)));
        if (in_array(strtolower($nombre_func), $bloqueadas, true)) {
            return false;
        }
    }
    return true;
}

/**
 * Ejecuta un comando de forma segura si existe shell_exec/exec; devuelve null si no es posible.
 */
function ejecutar_comando_seguro(string $comando): ?string
{
    if (funcion_disponible('shell_exec')) {
        $salida = @shell_exec($comando);
        if (is_string($salida) && trim($salida) !== '') {
            return trim($salida);
        }
    }
    if (funcion_disponible('exec')) {
        $lineas = [];
        $code = 1;
        @exec($comando, $lineas, $code);
        if ($code === 0 && !empty($lineas)) {
            return trim(implode("\n", $lineas));
        }
    }
    return null;
}

/**
 * Obtiene informacion del sistema operativo, load average (si es Linux),
 * ruta real del archivo, PHP, MySQL y Python con degradacion controlada a N/A.
 */
function obtener_diagnostico_entorno(): array
{
    $nota_no_detectado = 'Puede existir en el servidor, pero el script no lo detecta desde su contexto actual (permisos, PATH, open_basedir o funciones deshabilitadas).';

    // Sistema operativo
    $os_family = defined('PHP_OS_FAMILY') ? PHP_OS_FAMILY : PHP_OS;
    $uname_s = @php_uname('s');
    $uname_r = @php_uname('r');
    $uname_m = @php_uname('m');
    $es_linux = (stripos($os_family, 'Linux') !== false) || (stripos((string) $uname_s, 'Linux') !== false);

    $so_valor = 'N/A';
    $so_detalle = $nota_no_detectado;
    if (!empty($uname_s)) {
        $so_valor = trim($uname_s . ($uname_r ? ' ' . $uname_r : '') . ($uname_m ? ' (' . $uname_m . ')' : ''));
        $so_detalle = $es_linux ? 'Sistema operativo Linux detectado.' : 'Sistema operativo detectado (no Linux).';
    }

    // Load average (1, 5, 15 min) solo si es Linux
    $load_valor = 'N/A';
    $load_detalle = $es_linux
        ? $nota_no_detectado
        : 'No aplica: el sistema operativo reportado no es Linux o no se pudo confirmar.';

    if ($es_linux) {
        $load_leido = false;
        if (@is_readable('/proc/loadavg')) {
            $contenido_load = @file_get_contents('/proc/loadavg');
            if (is_string($contenido_load) && trim($contenido_load) !== '') {
                $partes = preg_split('/\s+/', trim($contenido_load));
                if (count($partes) >= 3) {
                    $load_valor = sprintf('1m: %s | 5m: %s | 15m: %s', $partes[0], $partes[1], $partes[2]);
                    $load_detalle = 'Leído desde /proc/loadavg.';
                    $load_leido = true;
                }
            }
        }
        if (!$load_leido && funcion_disponible('sys_getloadavg')) {
            $avg = @sys_getloadavg();
            if (is_array($avg) && count($avg) >= 3) {
                $load_valor = sprintf(
                    '1m: %.2f | 5m: %.2f | 15m: %.2f',
                    (float) $avg[0],
                    (float) $avg[1],
                    (float) $avg[2]
                );
                $load_detalle = 'Leído mediante sys_getloadavg().';
                $load_leido = true;
            }
        }
    }

    // Ruta real del archivo que se esta ejecutando
    $ruta_real = @realpath(__FILE__);
    if (!is_string($ruta_real) || $ruta_real === '') {
        $ruta_real = __FILE__;
    }
    $ruta_valor = !empty($ruta_real) ? $ruta_real : 'N/A';
    $ruta_detalle = ($ruta_valor !== 'N/A')
        ? 'Ruta resuelta del script en ejecución (__FILE__ / realpath).'
        : $nota_no_detectado;

    // Version de PHP
    $php_valor = defined('PHP_VERSION') && PHP_VERSION !== '' ? PHP_VERSION : 'N/A';
    $php_detalle = ($php_valor !== 'N/A')
        ? 'SAPI: ' . (PHP_SAPI ?: 'N/A')
        : $nota_no_detectado;

    // Version / deteccion de MySQL
    $mysql_valor = 'N/A';
    $mysql_detalle = $nota_no_detectado;

    if (extension_loaded('mysqli') && function_exists('mysqli_get_client_info')) {
        $client_info = @mysqli_get_client_info();
        if (is_string($client_info) && trim($client_info) !== '') {
            $mysql_valor = 'Cliente/Extensión: ' . trim($client_info);
            $mysql_detalle = 'Detectado vía extensión mysqli (el servidor MySQL/MariaDB puede ser remoto o no estar accesible desde aquí).';
        }
    }
    if ($mysql_valor === 'N/A') {
        $cli_mysql = ejecutar_comando_seguro('mysql --version 2>/dev/null');
        if ($cli_mysql !== null) {
            $mysql_valor = $cli_mysql;
            $mysql_detalle = 'Detectado vía binario mysql en PATH.';
        }
    }
    if ($mysql_valor === 'N/A') {
        $cli_mariadb = ejecutar_comando_seguro('mariadb --version 2>/dev/null');
        if ($cli_mariadb !== null) {
            $mysql_valor = $cli_mariadb;
            $mysql_detalle = 'Detectado vía binario mariadb en PATH.';
        }
    }

    // Python instalado y su version
    $python_valor = 'N/A';
    $python_detalle = $nota_no_detectado;

    $candidatos_python = ['python3 --version 2>/dev/null', 'python --version 2>/dev/null'];
    if (!$es_linux) {
        $candidatos_python = ['python --version 2>&1', 'python3 --version 2>&1', 'py --version 2>&1'];
    }
    foreach ($candidatos_python as $cmd_py) {
        $salida_py = ejecutar_comando_seguro($cmd_py);
        if ($salida_py !== null && stripos($salida_py, 'python') !== false) {
            $primera_linea = strtok($salida_py, "\r\n");
            $python_valor = trim((string) $primera_linea);
            $python_detalle = 'Detectado en el entorno accesible para este proceso.';
            break;
        }
    }

    return [
        [
            'etiqueta' => 'Sistema Operativo',
            'icono'    => 'fas fa-desktop',
            'valor'    => $so_valor,
            'detalle'  => $so_detalle,
            'es_na'    => ($so_valor === 'N/A'),
        ],
        [
            'etiqueta' => 'Load Average (1 / 5 / 15 min)',
            'icono'    => 'fas fa-tachometer-alt',
            'valor'    => $load_valor,
            'detalle'  => $load_detalle,
            'es_na'    => ($load_valor === 'N/A'),
        ],
        [
            'etiqueta' => 'Ruta Real del Script',
            'icono'    => 'fas fa-map-marker-alt',
            'valor'    => $ruta_valor,
            'detalle'  => $ruta_detalle,
            'es_na'    => ($ruta_valor === 'N/A'),
        ],
        [
            'etiqueta' => 'Versión de PHP',
            'icono'    => 'fab fa-php',
            'valor'    => $php_valor,
            'detalle'  => $php_detalle,
            'es_na'    => ($php_valor === 'N/A'),
        ],
        [
            'etiqueta' => 'MySQL',
            'icono'    => 'fas fa-database',
            'valor'    => $mysql_valor,
            'detalle'  => $mysql_detalle,
            'es_na'    => ($mysql_valor === 'N/A'),
        ],
        [
            'etiqueta' => 'Python',
            'icono'    => 'fab fa-python',
            'valor'    => $python_valor,
            'detalle'  => $python_detalle,
            'es_na'    => ($python_valor === 'N/A'),
        ],
    ];
}

/**
 * Detecta si el inicio del archivo contiene BOM UTF-8 (\xEF\xBB\xBF).
 */
function tiene_bom_utf8(string $ruta_archivo): bool
{
    $fh = @fopen($ruta_archivo, 'rb');
    if ($fh === false) {
        return false;
    }
    $bytes = fread($fh, 3);
    fclose($fh);
    return $bytes === "\xEF\xBB\xBF";
}

/**
 * Verifica si el contenido completo del archivo es UTF-8 valido (sin BOM).
 */
function es_utf8_valido(string $ruta_archivo): bool
{
    $contenido = @file_get_contents($ruta_archivo);
    if (!is_string($contenido)) {
        return false;
    }
    // Si tiene BOM UTF-8, se omite el prefijo \xEF\xBB\xBF para validar el cuerpo
    if (strncmp($contenido, "\xEF\xBB\xBF", 3) === 0) {
        $contenido = substr($contenido, 3);
    }
    if ($contenido === '') {
        return true;
    }
    if (function_exists('mb_check_encoding')) {
        return (bool) @mb_check_encoding($contenido, 'UTF-8');
    }
    return preg_match('//u', $contenido) === 1;
}

/**
 * Cuenta las lineas de un archivo de forma eficiente.
 */
function contar_lineas_archivo(string $ruta_archivo): int
{
    $fh = @fopen($ruta_archivo, 'rb');
    if ($fh === false) {
        return 0;
    }

    $lineas = 0;
    while (fgets($fh) !== false) {
        $lineas++;
    }

    fclose($fh);
    return $lineas;
}

/**
 * Valida la ruta adicional del backend Python.
 * Devuelve estado: configurada, ruta (real o 'N/A'), integrada y motivo.
 */
function resolver_ruta_backend_py(?string $ruta_config, string $directorio_base): array
{
    $estado = [
        'configurada' => false,
        'ruta'        => 'N/A',
        'integrada'   => false,
        'motivo'      => 'No configurada (N/A): no se integra al conteo.',
    ];

    if ($ruta_config === null || trim($ruta_config) === '') {
        return $estado;
    }
    $estado['configurada'] = true;

    $real = @realpath(trim($ruta_config));
    if ($real === false || !is_dir($real) || !is_readable($real)) {
        $estado['motivo'] = 'La ruta configurada no existe o no es legible: ' . trim($ruta_config);
        return $estado;
    }

    $base = @realpath($directorio_base);
    $norm = function (string $p): string {
        return rtrim(str_replace('\\', '/', $p), '/') . '/';
    };
    $r = $norm($real);
    $b = $norm((string) $base);

    // Evita doble conteo si una ruta contiene a la otra
    if (strncasecmp($r, $b, strlen($b)) === 0 || strncasecmp($b, $r, strlen($r)) === 0) {
        $estado['ruta']   = $real;
        $estado['motivo'] = 'La ruta se traslapa con el directorio del script; ya está cubierta por el escaneo base (no se duplica).';
        return $estado;
    }

    $estado['ruta']      = $real;
    $estado['integrada'] = true;
    $estado['motivo']    = 'Directorio backend integrado al conteo de *.py.';
    return $estado;
}

/**
 * Escanea recursivamente el directorio base agrupando por extensiones solicitadas,
 * excluyendo directorios indicados (por defecto 'vendor').
 */
function escanear_archivos_recursivo(
    string $directorio_base,
    array $extensiones = ['php', 'py', 'js'],
    array $excluir_dirs = ['vendor']
): array {
    $extensiones_normalizadas = array_map('strtolower', $extensiones);
    $excluir_normalizados = array_map('strtolower', $excluir_dirs);

    $resultados = [];
    foreach ($extensiones_normalizadas as $ext) {
        $resultados[$ext] = [
            'archivos'       => [],
            'total_lineas'   => 0,
            'total_archivos' => 0,
            'total_bom'      => 0,
            'total_utf8'     => 0,
        ];
    }

    $base_real = realpath($directorio_base);
    if ($base_real === false) {
        return $resultados;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator(
                $base_real,
                FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS
            ),
            function ($current) use ($excluir_normalizados) {
                if ($current->isDir()) {
                    $nombre_dir = strtolower($current->getFilename());
                    if (in_array($nombre_dir, $excluir_normalizados, true)) {
                        return false;
                    }
                }
                return true;
            }
        ),
        RecursiveIteratorIterator::LEAVES_ONLY
    );

    $entradas = [];
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile()) {
            continue;
        }
        $ext = strtolower($fileInfo->getExtension());
        if (!isset($resultados[$ext])) {
            continue;
        }

        $ruta_completa = $fileInfo->getPathname();
        $ruta_relativa = ltrim(str_replace($base_real, '', $ruta_completa), '/\\');

        $entradas[] = [
            'ext'           => $ext,
            'ruta_relativa' => $ruta_relativa,
            'ruta_completa' => $ruta_completa,
        ];
    }

    usort($entradas, function ($a, $b) {
        return strcmp($a['ruta_relativa'], $b['ruta_relativa']);
    });

    foreach ($entradas as $item) {
        $ext = $item['ext'];
        $bom = tiene_bom_utf8($item['ruta_completa']);
        $utf8 = es_utf8_valido($item['ruta_completa']);
        $lineas = contar_lineas_archivo($item['ruta_completa']);

        $resultados[$ext]['archivos'][] = [
            'archivo' => $item['ruta_relativa'],
            'bom'     => $bom,
            'utf8'    => $utf8,
            'lineas'  => $lineas,
        ];
        $resultados[$ext]['total_lineas'] += $lineas;
        $resultados[$ext]['total_archivos']++;
        if ($bom) {
            $resultados[$ext]['total_bom']++;
        }
        if ($utf8) {
            $resultados[$ext]['total_utf8']++;
        }
    }

    return $resultados;
}

$entorno = [];
$diagnostico = [];
$total_lineas_global = 0;
$total_archivos_global = 0;
$total_bom_global = 0;
$total_utf8_global = 0;
$porcentajes = ['php' => 0.0, 'py' => 0.0, 'js' => 0.0];
$backend_py = ['configurada' => false, 'ruta' => 'N/A', 'integrada' => false, 'motivo' => 'No configurada (N/A): no se integra al conteo.'];

if ($autorizado) {
    $entorno = obtener_diagnostico_entorno();
    $diagnostico = escanear_archivos_recursivo(__DIR__, ['php', 'py', 'js'], ['vendor']);

    // --- Ruta ADICIONAL para *.py (backend) ---
    $backend_py = resolver_ruta_backend_py($RUTA_BACKEND_PY, __DIR__);
    if ($backend_py['integrada']) {
        $scan_bk = escanear_archivos_recursivo($backend_py['ruta'], ['py'], $EXCLUIR_DIRS_BACKEND_PY);
        $bk = $scan_bk['py'];
        foreach ($bk['archivos'] as $a) {
            $a['archivo'] = '[BACKEND] ' . $a['archivo'];
            $diagnostico['py']['archivos'][] = $a;
        }
        $diagnostico['py']['total_lineas']   += $bk['total_lineas'];
        $diagnostico['py']['total_archivos'] += $bk['total_archivos'];
        $diagnostico['py']['total_bom']      += $bk['total_bom'];
        $diagnostico['py']['total_utf8']     += $bk['total_utf8'];
    }

    $total_lineas_global =
        $diagnostico['php']['total_lineas'] +
        $diagnostico['py']['total_lineas'] +
        $diagnostico['js']['total_lineas'];

    $total_archivos_global =
        $diagnostico['php']['total_archivos'] +
        $diagnostico['py']['total_archivos'] +
        $diagnostico['js']['total_archivos'];

    $total_bom_global =
        $diagnostico['php']['total_bom'] +
        $diagnostico['py']['total_bom'] +
        $diagnostico['js']['total_bom'];

    $total_utf8_global =
        $diagnostico['php']['total_utf8'] +
        $diagnostico['py']['total_utf8'] +
        $diagnostico['js']['total_utf8'];

    foreach (['php', 'py', 'js'] as $ext) {
        $porcentajes[$ext] = ($total_lineas_global > 0)
            ? ($diagnostico[$ext]['total_lineas'] / $total_lineas_global) * 100
            : 0.0;
    }
}

$secciones = [
    [
        'ext'    => 'php',
        'titulo' => 'ARCHIVOS PHP (*.php)',
        'icono'  => 'fab fa-php',
    ],
    [
        'ext'    => 'py',
        'titulo' => 'ARCHIVOS PYTHON (*.py)',
        'icono'  => 'fab fa-python',
    ],
    [
        'ext'    => 'js',
        'titulo' => 'ARCHIVOS JAVASCRIPT (*.js)',
        'icono'  => 'fab fa-js-square',
    ],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <?php if (!$autorizado): ?>
        <meta http-equiv="refresh" content="5;url=index.php" />
    <?php endif; ?>
    <title>DIAGNOSTICO DE ENTORNO Y CODIGO</title>

    <!-- Bootstrap 4.6.2 & FontAwesome 5.15.4 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css" integrity="sha384-xOolHFLEh07PJGoPkLv1IbcEPTNtaed2xpHsD9ESMhqIYd0nLMwNLD69Npy4HI+N" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" integrity="sha512-1ycn6IcaQQ40/MKBW2W4Rhis/DbILU74C1vSrLJxCq57o941Ym01SwNsOMqvEBFlcgUa6xLiPY/NS5R+E6ztJQ==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link href="https://cdn.jsdelivr.net/npm/simple-datatables@latest/dist/style.css" rel="stylesheet" />
    <link href="css/styles.css" rel="stylesheet" />
    <link rel="shortcut icon" href="img/favicon.ico" />

    <!-- Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet" />

    <style>
        :root {
            --app-navy: #1e2168;
            --app-borde: #dfe3f5;
            --app-degradado: linear-gradient(90deg, #5a3fd0 0%, #3a63d1 55%, #1c7fa8 100%);
        }

        body.sb-nav-fixed {
            font-family: 'Poppins', sans-serif;
            font-weight: 400;
            color: var(--app-navy);
        }

        /* ---------- Cabecera ---------- */
        .cabecera {
            background: var(--app-navy);
            color: #fff;
            border-radius: 16px;
            padding: 1rem 1.5rem;
        }
        .cabecera__saludo { margin: 0; font-size: 1.15rem; font-weight: 600; }

        /* ---------- Paneles horizontales ---------- */
        .panel {
            background: #fff;
            border: 1px solid var(--app-borde);
            border-radius: 14px;
            box-shadow: 0 2px 8px rgba(30, 33, 104, .08);
            overflow: hidden;
        }
        .panel__encabezado {
            padding: .9rem 1.5rem;
            background: var(--app-degradado);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: .5rem;
        }
        .panel__encabezado-titulo {
            margin: 0;
            font-size: clamp(1.1rem, 2vw, 1.45rem);
            font-weight: 700;
            color: #fff;
        }
        .panel__cuerpo {
            padding: 1.25rem 1.5rem;
        }
        .panel__pie {
            background: #f4f6fc;
            border-top: 1px solid var(--app-borde);
            padding: .85rem 1.5rem;
            font-weight: 600;
        }

        .tabla-diagnostico th {
            background: #eef1fb;
            color: var(--app-navy);
            font-weight: 600;
            border-top: none;
        }
        .ruta-archivo {
            font-family: Consolas, Monaco, "Courier New", monospace;
            font-size: .9rem;
            word-break: break-all;
        }

        .entorno-item {
            border: 1px solid var(--app-borde);
            border-radius: 12px;
            padding: .9rem 1.1rem;
            background: #fafbff;
            height: 100%;
        }
        .entorno-etiqueta {
            font-size: .82rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .03em;
            color: #4a5085;
            margin-bottom: .35rem;
        }
        .entorno-valor {
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--app-navy);
            word-break: break-word;
        }
        .entorno-detalle {
            font-size: .8rem;
            color: #5c628a;
            margin-top: .35rem;
        }

        .resumen-caja {
            border: 1px solid var(--app-borde);
            border-radius: 12px;
            padding: 1rem 1.25rem;
            background: #fafbff;
            height: 100%;
        }
        .resumen-numero {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--app-navy);
        }

        /* ---------- Modal de aviso ---------- */
        #cabeza.bg-warning { color: #1e2168 !important; }
    </style>
</head>

<body class="sb-nav-fixed">

    <div id="layoutSidenav">
        <?php include 'sidebar.php'; ?>

        <div id="layoutSidenav_content">
            <main>
                <div class="container-fluid px-4 py-4">

                    <!-- ===== Cabecera ===== -->
                    <div class="cabecera mb-4 d-flex align-items-center justify-content-between flex-wrap">
                        <p class="cabecera__saludo"><i class="fas fa-user-circle"></i> Hola! <?php echo $nombre_usuario; ?></p>
                        <?php if ($autorizado): ?>
                            <div>
                                <span class="badge badge-light px-3 py-2 text-dark">
                                    <i class="fas fa-folder-open mr-1"></i> Excluido: <strong>vendor</strong>
                                </span>
                                <span class="badge badge-light px-3 py-2 text-dark ml-2" title="<?php echo htmlspecialchars($backend_py['motivo'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <i class="fab fa-python mr-1"></i> Backend:
                                    <strong><?php echo htmlspecialchars($backend_py['ruta'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                </span>
                            </div>
                        <?php else: ?>
                            <span class="badge badge-danger px-3 py-2">
                                <i class="fas fa-lock mr-1"></i> Acceso restringido
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if (!$autorizado): ?>
                        <!-- ===== Aviso de No Autorizado + Redireccion en 5s a index.php ===== -->
                        <section class="panel mb-4" id="aviso-no-autorizado">
                            <div class="panel__encabezado" style="background: linear-gradient(90deg, #9b1c1c 0%, #c81e1e 100%);">
                                <h2 class="panel__encabezado-titulo">
                                    <i class="fas fa-ban mr-2"></i>
                                    NO ESTÁ AUTORIZADO
                                </h2>
                                <span class="badge badge-light text-dark">Cookie de control requerida: <code>type = 1</code></span>
                            </div>
                            <div class="panel__cuerpo text-center py-5">
                                <div class="alert alert-danger d-inline-block text-left px-4 py-3 mb-4" role="alert">
                                    <h4 class="alert-heading font-weight-bold mb-2">
                                        <i class="fas fa-exclamation-triangle mr-1"></i> Acceso no autorizado
                                    </h4>
                                    <p class="mb-1">
                                        No cuenta con autorización para ver este diagnóstico. Se requiere que la cookie de control <code>type</code> tenga el valor <code>1</code>.
                                    </p>
                                    <p class="mb-0">
                                        Será redirigido a <code>index.php</code> en <strong id="cuenta-regresiva">5</strong> segundos...
                                    </p>
                                </div>
                                <div>
                                    <a href="index.php" class="btn btn-primary">
                                        <i class="fas fa-arrow-right mr-1"></i> Ir a index.php ahora
                                    </a>
                                </div>
                            </div>
                        </section>
                    <?php else: ?>

                        <!-- ===== Sección Superior: Entorno y Sistema ===== -->
                        <section class="panel mb-4" id="seccion-entorno">
                            <div class="panel__encabezado">
                                <h2 class="panel__encabezado-titulo">
                                    <i class="fas fa-server mr-2"></i>
                                    DIAGNÓSTICO DE ENTORNO Y SISTEMA
                                </h2>
                                <span class="badge badge-light text-dark">Contexto del proceso actual</span>
                            </div>

                            <div class="panel__cuerpo">
                                <div class="row">
                                    <?php foreach ($entorno as $item): ?>
                                        <div class="col-md-6 col-xl-4 mb-3">
                                            <div class="entorno-item">
                                                <div class="entorno-etiqueta">
                                                    <i class="<?php echo htmlspecialchars($item['icono'], ENT_QUOTES, 'UTF-8'); ?> mr-1"></i>
                                                    <?php echo htmlspecialchars($item['etiqueta'], ENT_QUOTES, 'UTF-8'); ?>
                                                </div>
                                                <div class="entorno-valor">
                                                    <?php if ($item['es_na']): ?>
                                                        <span class="badge badge-secondary px-2 py-1">N/A</span>
                                                    <?php else: ?>
                                                        <span class="ruta-archivo"><?php echo htmlspecialchars($item['valor'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="entorno-detalle">
                                                    <?php echo htmlspecialchars($item['detalle'], ENT_QUOTES, 'UTF-8'); ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="alert alert-light border mt-2 mb-0 small text-muted" role="alert">
                                    <i class="fas fa-info-circle mr-1 text-primary"></i>
                                    <strong>Nota sobre valores N/A:</strong> Si algún dato aparece como <code>N/A</code>, puede existir en el servidor pero no ser detectable desde este script por restricciones de permisos del usuario web, configuración de <code>PATH</code>, <code>open_basedir</code>, ejecución remota de base de datos o funciones del sistema deshabilitadas.
                                </div>
                            </div>
                        </section>

                        <!-- ===== 3 Secciones Horizontales: *.php, *.py, *.js ===== -->
                        <?php foreach ($secciones as $sec):
                            $ext = $sec['ext'];
                            $datos = $diagnostico[$ext];
                            $pct = $porcentajes[$ext];
                        ?>
                        <section class="panel mb-4" id="seccion-<?php echo htmlspecialchars($ext, ENT_QUOTES, 'UTF-8'); ?>">
                            <div class="panel__encabezado">
                                <h2 class="panel__encabezado-titulo">
                                    <i class="<?php echo htmlspecialchars($sec['icono'], ENT_QUOTES, 'UTF-8'); ?> mr-2"></i>
                                    <?php echo htmlspecialchars($sec['titulo'], ENT_QUOTES, 'UTF-8'); ?>
                                </h2>
                                <div>
                                    <span class="badge badge-light mr-1">Archivos: <?php echo number_format($datos['total_archivos']); ?></span>
                                    <span class="badge badge-light mr-1">BOM: <?php echo number_format($datos['total_bom']); ?></span>
                                    <span class="badge badge-light mr-1">UTF-8: <?php echo number_format($datos['total_utf8']); ?></span>
                                    <span class="badge badge-light">Líneas: <?php echo number_format($datos['total_lineas']); ?> (<?php echo number_format($pct, 2); ?>%)</span>
                                </div>
                            </div>

                            <div class="panel__cuerpo">
                                <?php if ($ext === 'py'): ?>
                                    <div class="alert <?php echo $backend_py['integrada'] ? 'alert-info' : 'alert-secondary'; ?> small mb-3" role="alert">
                                        <i class="fas fa-code-branch mr-1"></i>
                                        <strong>Directorio backend:</strong>
                                        <span class="ruta-archivo"><?php echo htmlspecialchars($backend_py['ruta'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        &mdash; <?php echo htmlspecialchars($backend_py['motivo'], ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (empty($datos['archivos'])): ?>
                                    <div class="alert alert-secondary mb-0" role="alert">
                                        <i class="fas fa-info-circle mr-1"></i> No se encontraron archivos <code>*.<?php echo htmlspecialchars($ext, ENT_QUOTES, 'UTF-8'); ?></code> fuera de <code>vendor</code>.
                                    </div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover table-bordered tabla-diagnostico mb-0">
                                            <thead>
                                                <tr>
                                                    <th style="width: 60px;" class="text-center">#</th>
                                                    <th>Archivo (ruta relativa)</th>
                                                    <th style="width: 110px;" class="text-center">BOM</th>
                                                    <th style="width: 110px;" class="text-center">UTF-8</th>
                                                    <th style="width: 140px;" class="text-right">Líneas</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($datos['archivos'] as $idx => $archivo): ?>
                                                    <tr>
                                                        <td class="text-center"><?php echo $idx + 1; ?></td>
                                                        <td class="ruta-archivo"><?php echo htmlspecialchars($archivo['archivo'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                        <td class="text-center">
                                                            <?php if ($archivo['bom']): ?>
                                                                <span class="badge badge-warning text-dark"><i class="fas fa-exclamation-triangle mr-1"></i>Sí</span>
                                                            <?php else: ?>
                                                                <span class="badge badge-success"><i class="fas fa-check mr-1"></i>No</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-center">
                                                            <?php if ($archivo['utf8']): ?>
                                                                <span class="badge badge-success"><i class="fas fa-check mr-1"></i>Sí</span>
                                                            <?php else: ?>
                                                                <span class="badge badge-danger"><i class="fas fa-times mr-1"></i>No</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-right font-weight-bold"><?php echo number_format($archivo['lineas']); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="panel__pie d-flex justify-content-between flex-wrap">
                                <span>Subtotal <?php echo strtoupper($ext); ?>: <?php echo number_format($datos['total_archivos']); ?> archivo(s) | Con BOM: <?php echo number_format($datos['total_bom']); ?> | UTF-8: <?php echo number_format($datos['total_utf8']); ?></span>
                                <span>Total líneas <?php echo strtoupper($ext); ?>: <strong><?php echo number_format($datos['total_lineas']); ?></strong> (<strong><?php echo number_format($pct, 2); ?>%</strong>)</span>
                            </div>
                        </section>
                        <?php endforeach; ?>

                        <!-- ===== Totales Generales y Porcentaje por Lenguaje ===== -->
                        <section class="panel mb-2" id="resumen-total">
                            <div class="panel__encabezado">
                                <h2 class="panel__encabezado-titulo">
                                    <i class="fas fa-chart-pie mr-2"></i>
                                    RESUMEN TOTAL Y PORCENTAJE POR LENGUAJE
                                </h2>
                            </div>

                            <div class="panel__cuerpo">
                                <div class="row mb-4">
                                    <div class="col-md-3 mb-3 mb-md-0">
                                        <div class="resumen-caja text-center">
                                            <div class="text-muted small font-weight-bold">TOTAL ARCHIVOS</div>
                                            <div class="resumen-numero" id="total-archivos"><?php echo number_format($total_archivos_global); ?></div>
                                        </div>
                                    </div>
                                    <div class="col-md-3 mb-3 mb-md-0">
                                        <div class="resumen-caja text-center">
                                            <div class="text-muted small font-weight-bold">ARCHIVOS CON BOM</div>
                                            <div class="resumen-numero" id="total-bom"><?php echo number_format($total_bom_global); ?></div>
                                        </div>
                                    </div>
                                    <div class="col-md-3 mb-3 mb-md-0">
                                        <div class="resumen-caja text-center">
                                            <div class="text-muted small font-weight-bold">ARCHIVOS UTF-8</div>
                                            <div class="resumen-numero" id="total-utf8"><?php echo number_format($total_utf8_global); ?></div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="resumen-caja text-center">
                                            <div class="text-muted small font-weight-bold">TOTAL LÍNEAS</div>
                                            <div class="resumen-numero" id="total-lineas-codigo"><?php echo number_format($total_lineas_global); ?></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="table-responsive">
                                    <table class="table table-bordered table-hover tabla-diagnostico mb-0">
                                        <thead>
                                            <tr>
                                                <th>Lenguaje</th>
                                                <th class="text-center">Archivos</th>
                                                <th class="text-center">Con BOM</th>
                                                <th class="text-center">UTF-8</th>
                                                <th class="text-right">Líneas de Código</th>
                                                <th class="text-right" style="width: 140px;">% del Total</th>
                                                <th style="width: 22%;">Distribución</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($secciones as $sec):
                                                $ext = $sec['ext'];
                                                $datos = $diagnostico[$ext];
                                                $pct = $porcentajes[$ext];
                                            ?>
                                                <tr>
                                                    <td>
                                                        <i class="<?php echo htmlspecialchars($sec['icono'], ENT_QUOTES, 'UTF-8'); ?> mr-1"></i>
                                                        <strong>*.<?php echo strtoupper($ext); ?></strong>
                                                    </td>
                                                    <td class="text-center"><?php echo number_format($datos['total_archivos']); ?></td>
                                                    <td class="text-center"><?php echo number_format($datos['total_bom']); ?></td>
                                                    <td class="text-center"><?php echo number_format($datos['total_utf8']); ?></td>
                                                    <td class="text-right font-weight-bold"><?php echo number_format($datos['total_lineas']); ?></td>
                                                    <td class="text-right font-weight-bold"><?php echo number_format($pct, 2); ?>%</td>
                                                    <td>
                                                        <div class="progress" style="height: 18px;">
                                                            <div class="progress-bar" role="progressbar" style="width: <?php echo number_format($pct, 2, '.', ''); ?>%; background: var(--app-navy);" aria-valuenow="<?php echo number_format($pct, 2, '.', ''); ?>" aria-valuemin="0" aria-valuemax="100">
                                                                <?php echo number_format($pct, 1); ?>%
                                                            </div>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                        <tfoot>
                                            <tr class="table-active font-weight-bold">
                                                <td>TOTAL GENERAL</td>
                                                <td class="text-center"><?php echo number_format($total_archivos_global); ?></td>
                                                <td class="text-center"><?php echo number_format($total_bom_global); ?></td>
                                                <td class="text-center"><?php echo number_format($total_utf8_global); ?></td>
                                                <td class="text-right"><?php echo number_format($total_lineas_global); ?></td>
                                                <td class="text-right"><?php echo ($total_lineas_global > 0) ? '100.00%' : '0.00%'; ?></td>
                                                <td>100% del código escaneado</td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        </section>

                    <?php endif; ?>

                </div>
            </main>

            <footer class="py-4 bg-light mt-auto">
                <div class="container-fluid px-4">
                    <div class="d-flex align-items-center justify-content-between small">
                        <div class="text-muted">Copyright &copy; prsoluciones.lat</div>
                        <div class="text-muted">Desarrollador Alfonso Orozco</div>
                        <div>
                            <a href="#">Privacy Policy</a>
                            &middot;
                            <a href="#">Terms &amp; Conditions</a>
                        </div>
                    </div>
                </div>
            </footer>
        </div>
    </div>

    <!-- ===== Modal: avisos (lo usa mensaje() en setting.js) ===== -->
    <div class="modal fade" id="mensajito" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true" data-backdrop="static" data-keyboard="false">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white" id="cabeza">
                    <h5 class="modal-title" id="exampleModalCenterTitle">Aviso</h5>
                </div>
                <div class="modal-body text-center">
                    <h3 id="messaje"></h3>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" data-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ===== Scripts ===== -->
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-Fy6S3B9q64WdZWQUiU+q4/2Lc9npb8tCaSX9FK7E8HnRr0Jz8D6OP9dO5Vg3Q9ct" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-cookie/1.4.1/jquery.cookie.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
    <script src="include/settings/cookies.js"></script>
    <script src="include/settings/setting.js"></script>
    <script src="js/scripts.js"></script>

    <?php if (!$autorizado): ?>
    <script>
        (function () {
            var segundos = 5;
            var el = document.getElementById('cuenta-regresiva');
            var timer = setInterval(function () {
                segundos--;
                if (el && segundos >= 0) {
                    el.textContent = segundos;
                }
                if (segundos <= 0) {
                    clearInterval(timer);
                    window.location.href = 'index.php';
                }
            }, 1000);
        })();
    </script>
    <?php endif; ?>
</body>
</html>
