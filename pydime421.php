<?php
/**
 * ==============================================================================
 * PROPIEDAD INTELECTUAL Y CONFIDENCIALIDAD
 * ==============================================================================
 * @project     CRM - Comun
 * @file        pydime421.php
 * @version     1.02.0
 * @author      Alfonso Orozco
 * @created     17 / Nov / 2026
 * @updated     03 / Dic / 2026
 * @copyright   Licencia MIT
 * 
 * @description Módulo frontend autónomo, limpio y autocontenido para la gestión 
 *              de diagnóstico de arquitectura aislada para evitar el acoplamiento
 *              con la deuda técnica legacy y garantizando compatibilidad con
 *              entornos corporativos (IE11/Win7).
 *
 *              Esto permite configurar una ruta para el backend y poder medir y buscar
 *              inclusive. El nombre indica py, busca python, dime (que es lo que hace) y
 *              en un entorno en que me moví 421 era señal de revisar código.
 *              Funciona con cualquier nombre.
 *
 *              Control de acceso por cookie: type === '1' (si no, redirige a
 *              index.php en 5 segundos). Soporta una ruta ADICIONAL configurable
 *              para los *.py (backend Python).
 * ==============================================================================
 */

// ============================================
// CONFIGURACIÓN
// ============================================
define('APP_VERSION', '1.2.0');

/*
 * CONFIGURACION POR SERVIDOR
 * Ruta ADICIONAL donde vive el backend Python (*.py) en este servidor.
 *   null  => N/A (no se integra al escaneo)
 *   Linux   : '/var/www/backend'
 *   Windows : 'C:/inetpub/backend'
 */
$RUTA_BACKEND_PY = null;

// Extensiones a escanear
const EXTENSIONES = ['php', 'js', 'py'];

// Carpetas a EXCLUIR (ruido típico en proyectos PHP + Python)
const EXCLUIR_DIRS = [
    // PHP
    'vendor',
    // JS / frontend build
    'node_modules', 'dist', 'build', 'bower_components',
    // Python
    'venv', '.venv', 'env', '__pycache__', '.pytest_cache', '.mypy_cache',
    '.tox', 'site-packages', 'egg-info',
    // General / IDE / VCS
    '.git', '.svn', '.hg', '.idea', '.vscode', '.cache', 'storage',
    'logs', 'tmp', 'temp', 'cache',
];

// ============================================
// CONTROL DE ACCESO (cookie type === '1')
// ============================================
$tipo_cookie = isset($_COOKIE['type']) ? trim((string) $_COOKIE['type']) : '';
$autenticado = ($tipo_cookie === '1');

// ============================================
// FUNCIONES
// ============================================
function h($texto) {
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

function tieneBOM($filepath) {
    $fh = @fopen($filepath, 'rb');
    if (!$fh) return false;
    $bytes = fread($fh, 3);
    fclose($fh);
    return ($bytes === "\xEF\xBB\xBF");
}

function esUTF8($filepath) {
    $content = @file_get_contents($filepath);
    if ($content === false) return null;
    if ($content === '') return true;
    return mb_check_encoding($content, 'UTF-8');
}

function contarLineas($filepath) {
    $fh = @fopen($filepath, 'rb');
    if (!$fh) return 0;
    $count = 0;
    while (!feof($fh)) {
        $chunk = fread($fh, 8192);
        if ($chunk === false) break;
        $count += substr_count($chunk, "\n");
    }
    fclose($fh);
    $size = @filesize($filepath);
    if ($size > 0) {
        $fh = @fopen($filepath, 'rb');
        if ($fh) {
            fseek($fh, -1, SEEK_END);
            $last = fread($fh, 1);
            fclose($fh);
            if ($last !== "\n") $count++;
        }
    }
    return $count;
}

function buscarCadena($filepath, $needle) {
    $content = @file_get_contents($filepath);
    if ($content === false) return false;
    return strpos($content, $needle) !== false;
}

/**
 * Busca la cadena y devuelve las líneas donde aparece (hasta $max).
 */
function lineasCoincidentes($filepath, $needle, $max = 50) {
    $fh = @fopen($filepath, 'rb');
    if (!$fh) return [];
    $hits = [];
    $n = 0;
    while (($linea = fgets($fh)) !== false) {
        $n++;
        if (strpos($linea, $needle) !== false) {
            $hits[] = ['num' => $n, 'texto' => rtrim($linea, "\r\n")];
            if (count($hits) >= $max) break;
        }
    }
    fclose($fh);
    return $hits;
}

/**
 * Escanea recursivamente $dir y acumula en $archivos las rutas con las
 * extensiones indicadas, omitiendo los directorios de EXCLUIR_DIRS.
 */
function escanearDirectorio($dir, &$archivos, $extensiones = null) {
    if ($extensiones === null) {
        $extensiones = EXTENSIONES;
    }
    $items = @scandir($dir);
    if ($items === false) return;
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        if (in_array($item, EXCLUIR_DIRS, true)) continue; // <-- exclusiones
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            escanearDirectorio($path, $archivos, $extensiones);
        } elseif (is_file($path)) {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (in_array($ext, $extensiones, true)) {
                $archivos[] = $path;
            }
        }
    }
}

/**
 * Valida la ruta adicional del backend Python.
 * Devuelve: configurada, ruta (real o 'N/A'), integrada y motivo.
 */
function resolverRutaBackendPy($ruta_config, $directorio_base) {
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
    $norm = function ($p) {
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
 * Clasifica el archivo por "lado" del proyecto (frontend PHP vs backend Python).
 */
function clasificar($ext) {
    if ($ext === 'py') return ['Python', 'badge-python', 'fab fa-python'];
    if ($ext === 'php') return ['PHP', 'badge-php', 'fab fa-php'];
    return ['JS', 'badge-js', 'fab fa-js'];
}

// ============================================
// PROCESAMIENTO
// ============================================
$resultados = null;
$busqueda = '';
$tiempo_ms = 0;
$backend_py = [
    'configurada' => false,
    'ruta'        => 'N/A',
    'integrada'   => false,
    'motivo'      => 'No configurada (N/A): no se integra al conteo.',
];

if ($autenticado) {
    $backend_py = resolverRutaBackendPy($RUTA_BACKEND_PY, __DIR__);
}

if ($autenticado && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cadena'])) {
    $inicio = microtime(true);
    $busqueda = trim($_POST['cadena']);
    $dir_actual = __DIR__;

    // Archivos del directorio base
    $archivos_local = [];
    escanearDirectorio($dir_actual, $archivos_local);
    sort($archivos_local);

    $entradas = [];
    foreach ($archivos_local as $path) {
        $entradas[] = [
            'path'    => $path,
            'rel'     => substr($path, strlen($dir_actual) + 1),
            'backend' => false,
        ];
    }

    // Archivos *.py de la ruta ADICIONAL (backend), si esta integrada
    if ($backend_py['integrada']) {
        $archivos_bk = [];
        escanearDirectorio($backend_py['ruta'], $archivos_bk, ['py']);
        sort($archivos_bk);
        foreach ($archivos_bk as $path) {
            $entradas[] = [
                'path'    => $path,
                'rel'     => '[BACKEND] ' . substr($path, strlen($backend_py['ruta']) + 1),
                'backend' => true,
            ];
        }
    }

    $encontrados = [];
    $todos = [];
    $stats_ext = ['php' => 0, 'js' => 0, 'py' => 0];
    $stats_side = ['frontend_php' => 0, 'frontend_js' => 0, 'backend_py' => 0];

    foreach ($entradas as $e) {
        $path = $e['path'];
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $stats_ext[$ext]++;
        if ($ext === 'php') $stats_side['frontend_php']++;
        if ($ext === 'js')  $stats_side['frontend_js']++;
        if ($ext === 'py')  $stats_side['backend_py']++;

        $info = [
            'ruta'    => $e['rel'],
            'ext'     => $ext,
            'backend' => $e['backend'],
            'bom'     => tieneBOM($path),
            'utf8'    => esUTF8($path),
            'lineas'  => contarLineas($path),
        ];

        if ($busqueda !== '' && buscarCadena($path, $busqueda)) {
            $info['hits'] = lineasCoincidentes($path, $busqueda, 20);
            $encontrados[] = $info;
        }
        $todos[] = $info;
    }

    $tiempo_ms = round((microtime(true) - $inicio) * 1000, 2);

    $resultados = [
        'encontrados' => $encontrados,
        'todos'       => $todos,
        'total'       => count($todos),
        'stats_ext'   => $stats_ext,
        'stats_side'  => $stats_side,
    ];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php if (!$autenticado): ?>
<meta http-equiv="refresh" content="5;url=index.php">
<?php endif; ?>
<title>Diagnóstico PHP + Python</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/4.6.2/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
<style>
    body {
        background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
        min-height: 100vh;
        font-family: 'Segoe UI', Roboto, sans-serif;
        padding: 20px;
    }
    .card-custom { border: none; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.3); }
    .login-card { max-width: 480px; margin: 100px auto; }
    .login-icon { font-size: 3.5rem; color: #c81e1e; }
    .section-title {
        font-weight: 600; color: #1e3c72;
        border-left: 5px solid #2a5298;
        padding-left: 12px; margin: 28px 0 15px 0;
    }
    .table-custom thead { background: #1e3c72; color: white; }
    .table-custom tbody tr:hover { background: #eef3fb; }
    .badge-yes  { background: #28a745; }
    .badge-no   { background: #dc3545; }
    .badge-warn { background: #ffc107; color: #212529; }
    .badge-php    { background: #777bb4; }
    .badge-python { background: #3776ab; }
    .badge-js     { background: #f7df1e; color: #212529; }
    code.path {
        background: #f4f6fb; padding: 2px 6px; border-radius: 4px;
        color: #2a5298; font-size: 0.88rem;
    }
    .stat-box {
        background: #f8f9fc; border-radius: 10px; padding: 15px;
        border-left: 4px solid #2a5298; margin-bottom: 10px;
    }
    .stat-box .label { font-size: 0.8rem; color: #6c757d; text-transform: uppercase; letter-spacing: .5px; }
    .stat-box .value { font-size: 1.05rem; font-weight: 600; color: #1e3c72; word-break: break-all; }
    .btn-primary-custom { background: #2a5298; border: none; padding: 10px 20px; font-weight: 600; }
    .btn-primary-custom:hover { background: #1e3c72; }
    .hit-block {
        background: #f8f9fc; border-left: 3px solid #2a5298;
        padding: 8px 12px; border-radius: 6px; margin-bottom: 6px;
        font-family: 'Consolas', 'Monaco', monospace; font-size: 0.82rem;
    }
    .hit-line { color: #dc3545; font-weight: 700; margin-right: 8px; }
    .side-stat { text-align: center; padding: 18px; border-radius: 12px; color: white; margin-bottom: 12px; }
    .side-stat .num { font-size: 1.8rem; font-weight: 700; line-height: 1; }
    .side-stat .lbl { font-size: 0.78rem; text-transform: uppercase; letter-spacing: 1px; opacity: .9; }
    .bg-side-php  { background: linear-gradient(135deg, #777bb4, #5a5d8a); }
    .bg-side-js   { background: linear-gradient(135deg, #f7df1e, #d4bf17); color: #212529 !important; }
    .bg-side-py   { background: linear-gradient(135deg, #3776ab, #2c5d87); }
    details > summary { cursor: pointer; color: #2a5298; font-weight: 600; }
</style>
</head>
<body>

<?php if (!$autenticado): ?>
    <!-- NO AUTORIZADO: redireccion a index.php en 5 segundos -->
    <div class="card card-custom login-card">
        <div class="card-body p-4 text-center">
            <i class="fas fa-ban login-icon mb-3"></i>
            <h4 class="mb-3 font-weight-bold">NO ESTÁ AUTORIZADO</h4>
            <p class="text-muted mb-2">
                Se requiere que la cookie de control <code>type</code> tenga el valor <code>1</code>.
            </p>
            <p class="mb-4">
                Será redirigido a <code>index.php</code> en
                <strong id="cuenta-regresiva">5</strong> segundos...
            </p>
            <a href="index.php" class="btn btn-primary btn-primary-custom">
                <i class="fas fa-arrow-right mr-1"></i>Ir a index.php ahora
            </a>
        </div>
    </div>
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

<?php else: ?>
    <!-- APP -->
    <div class="container-fluid" style="max-width: 1300px;">
        <div class="card card-custom">
            <div class="card-body p-4">

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h3 class="mb-0">
                        <i class="fas fa-search text-primary mr-2"></i>Diagnóstico
                        <small class="text-muted" style="font-size:.55em;">PHP frontend · Python backend</small>
                    </h3>
                </div>

                <form method="POST" class="mb-4">
                    <div class="input-group input-group-lg">
                        <div class="input-group-prepend">
                            <span class="input-group-text bg-primary text-white"><i class="fas fa-terminal"></i></span>
                        </div>
                        <input type="text" name="cadena" class="form-control"
                               placeholder="Cadena a buscar (ej: api_key, def main, function login)..."
                               value="<?php echo h($busqueda); ?>" required autofocus>
                        <div class="input-group-append">
                            <button class="btn btn-primary px-4"><i class="fas fa-rocket mr-1"></i>Escanear</button>
                        </div>
                    </div>
                    <small class="text-muted">
                        <i class="fas fa-filter mr-1"></i>Excluyendo:
                        <?php echo h(implode(', ', array_slice(EXCLUIR_DIRS, 0, 12))); ?>…
                    </small>
                </form>

                <!-- Directorio backend seleccionado -->
                <div class="alert <?php echo $backend_py['integrada'] ? 'alert-info' : 'alert-secondary'; ?> small mb-4" role="alert">
                    <i class="fas fa-code-branch mr-1"></i>
                    <strong>Directorio backend (*.py):</strong>
                    <code class="path"><?php echo h($backend_py['ruta']); ?></code>
                    &mdash; <?php echo h($backend_py['motivo']); ?>
                </div>

                <?php if ($resultados !== null): ?>

                    <!-- Resumen por lado del proyecto -->
                    <div class="row mb-2">
                        <div class="col-md-4">
                            <div class="side-stat bg-side-php">
                                <div class="num"><?php echo (int) $resultados['stats_side']['frontend_php']; ?></div>
                                <div class="lbl"><i class="fab fa-php mr-1"></i>PHP (frontend)</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="side-stat bg-side-js">
                                <div class="num"><?php echo (int) $resultados['stats_side']['frontend_js']; ?></div>
                                <div class="lbl"><i class="fab fa-js mr-1"></i>JS (frontend)</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="side-stat bg-side-py">
                                <div class="num"><?php echo (int) $resultados['stats_side']['backend_py']; ?></div>
                                <div class="lbl"><i class="fab fa-python mr-1"></i>Python (backend)</div>
                            </div>
                        </div>
                    </div>

                    <!-- SECCIÓN 1 -->
                    <h5 class="section-title"><i class="fas fa-check-circle text-success mr-2"></i>1. Archivos que contienen la cadena</h5>
                    <?php if (count($resultados['encontrados']) > 0): ?>
                        <div class="table-responsive mb-2">
                            <table class="table table-sm table-bordered table-custom mb-0">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Tipo</th>
                                        <th>Archivo</th>
                                        <th class="text-center">BOM</th>
                                        <th class="text-center">UTF-8</th>
                                        <th class="text-center">Líneas</th>
                                        <th class="text-center">Coincidencias</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($resultados['encontrados'] as $i => $f):
                                    list($lbl, $cls, $ico) = clasificar($f['ext']);
                                    $nHits = count(isset($f['hits']) ? $f['hits'] : []);
                                ?>
                                    <tr>
                                        <td><?php echo $i + 1; ?></td>
                                        <td class="text-center"><span class="badge <?php echo $cls; ?>"><i class="<?php echo $ico; ?> mr-1"></i><?php echo $lbl; ?></span></td>
                                        <td><code class="path"><?php echo h($f['ruta']); ?></code></td>
                                        <td class="text-center"><span class="badge <?php echo $f['bom'] ? 'badge-yes' : 'badge-no'; ?>"><?php echo $f['bom'] ? 'SÍ' : 'NO'; ?></span></td>
                                        <td class="text-center"><span class="badge <?php echo $f['utf8'] === true ? 'badge-yes' : ($f['utf8'] === false ? 'badge-no' : 'badge-warn'); ?>"><?php echo $f['utf8'] === true ? 'SÍ' : ($f['utf8'] === false ? 'NO' : '?'); ?></span></td>
                                        <td class="text-center"><span class="badge badge-secondary"><?php echo number_format($f['lineas']); ?></span></td>
                                        <td class="text-center"><span class="badge badge-info"><?php echo $nHits; ?></span></td>
                                    </tr>
                                    <?php if ($nHits > 0): ?>
                                    <tr>
                                        <td></td>
                                        <td colspan="6">
                                            <details>
                                                <summary>Ver primeras líneas coincidentes</summary>
                                                <div class="mt-2">
                                                <?php foreach ($f['hits'] as $hit): ?>
                                                    <div class="hit-block">
                                                        <span class="hit-line">L<?php echo (int) $hit['num']; ?></span>
                                                        <code><?php echo h(mb_strimwidth($hit['texto'], 0, 200, '…', 'UTF-8')); ?></code>
                                                    </div>
                                                <?php endforeach; ?>
                                                </div>
                                            </details>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="text-muted small"><i class="fas fa-info-circle"></i> <?php echo count($resultados['encontrados']); ?> archivo(s) coinciden con "<strong><?php echo h($busqueda); ?></strong>".</p>
                    <?php else: ?>
                        <div class="alert alert-warning"><i class="fas fa-exclamation-circle mr-2"></i>No se encontró "<strong><?php echo h($busqueda); ?></strong>".</div>
                    <?php endif; ?>

                    <!-- SECCIÓN 2 -->
                    <h5 class="section-title"><i class="fas fa-list text-primary mr-2"></i>2. Todos los archivos (*.php, *.js, *.py)</h5>
                    <?php if (count($resultados['todos']) > 0): ?>
                        <div class="table-responsive mb-2">
                            <table class="table table-sm table-bordered table-custom mb-0">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Tipo</th>
                                        <th>Archivo</th>
                                        <th class="text-center">BOM</th>
                                        <th class="text-center">UTF-8</th>
                                        <th class="text-center">Líneas</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($resultados['todos'] as $i => $f):
                                    list($lbl, $cls, $ico) = clasificar($f['ext']);
                                ?>
                                    <tr>
                                        <td><?php echo $i + 1; ?></td>
                                        <td class="text-center"><span class="badge <?php echo $cls; ?>"><i class="<?php echo $ico; ?> mr-1"></i><?php echo $lbl; ?></span></td>
                                        <td><code class="path"><?php echo h($f['ruta']); ?></code></td>
                                        <td class="text-center"><span class="badge <?php echo $f['bom'] ? 'badge-yes' : 'badge-no'; ?>"><?php echo $f['bom'] ? 'SÍ' : 'NO'; ?></span></td>
                                        <td class="text-center"><span class="badge <?php echo $f['utf8'] === true ? 'badge-yes' : ($f['utf8'] === false ? 'badge-no' : 'badge-warn'); ?>"><?php echo $f['utf8'] === true ? 'SÍ' : ($f['utf8'] === false ? 'NO' : '?'); ?></span></td>
                                        <td class="text-center"><span class="badge badge-secondary"><?php echo number_format($f['lineas']); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="text-muted small"><i class="fas fa-info-circle"></i> Total: <?php echo (int) $resultados['total']; ?> archivo(s) analizados.</p>
                    <?php else: ?>
                        <div class="alert alert-info"><i class="fas fa-info-circle mr-2"></i>No se encontraron archivos con las extensiones buscadas.</div>
                    <?php endif; ?>

                    <!-- SECCIÓN 3 -->
                    <h5 class="section-title"><i class="fas fa-clock text-warning mr-2"></i>3. Información del escaneo</h5>
                    <div class="row">
                        <div class="col-md-4">
                            <div class="stat-box">
                                <div class="label"><i class="fas fa-stopwatch mr-1"></i>Tiempo de escaneo</div>
                                <div class="value"><?php echo h($tiempo_ms); ?> ms</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stat-box">
                                <div class="label"><i class="fas fa-code-branch mr-1"></i>Versión del script</div>
                                <div class="value">v<?php echo h(APP_VERSION); ?></div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stat-box">
                                <div class="label"><i class="fas fa-folder-open mr-1"></i>Ruta del script</div>
                                <div class="value" style="font-size:0.9rem;"><?php echo h(__FILE__); ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-12">
                            <div class="stat-box">
                                <div class="label"><i class="fab fa-python mr-1"></i>Directorio backend seleccionado</div>
                                <div class="value" style="font-size:0.9rem;"><?php echo h($backend_py['ruta']); ?></div>
                            </div>
                        </div>
                    </div>

                <?php endif; ?>

            </div>
        </div>
        <p class="text-center text-white-50 small mt-3">
            <i class="fas fa-shield-alt mr-1"></i>Diagnóstico v<?php echo h(APP_VERSION); ?> — PHP <?php echo h(PHP_VERSION); ?>
        </p>
    </div>
<?php endif; ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/4.6.2/js/bootstrap.bundle.min.js"></script>
</body>
</html>
