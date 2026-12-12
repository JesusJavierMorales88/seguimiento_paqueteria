<?php
date_default_timezone_set('America/Mexico_City');
// 1. Cargar Composer primero
require_once __DIR__ . '/../vendor/autoload.php';

// 2. Cargar archivos
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/response.php';
require_once __DIR__ . '/../app/controllers/PaqueteController.php';
require_once __DIR__ . '/../app/controllers/EntregaController.php';
require_once __DIR__ . '/../app/controllers/ImportController.php';

// 3. Obtener la ruta de la URL
$path   = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

// 4. EL TRUCO: Buscar dónde empieza "/api/" y cortar la ruta desde ahí
$api_pos = strpos($path, '/api/');
if ($api_pos !== false) {
    $path = substr($path, $api_pos); // Convertimos /seguimiento-paquetes/public/api/... en /api/...
}

// ===== Rutas API =====
if ($path === '/api/import' && $method === 'POST') {
    (new ImportController())->importar();
    exit;
}

if ($path === '/api/paquetes' && $method === 'GET') {
    (new PaqueteController())->listar();
    exit;
}

if ($path === '/api/buscar' && $method === 'GET') {
    (new PaqueteController())->buscar();
    exit;
}

if ($path === '/api/entregar' && $method === 'POST') {
    (new EntregaController())->entregar();
    exit;
}

if ($path === '/api/cerrar-dia' && $method === 'POST') {
    (new EntregaController())->cerrarDia();
    exit;
}

// ===== Frontend (Si no es API) =====
if ($path === '/' || $path === '' || $path === '/index.php' || strpos($path, '/api') === false) {
    readfile(__DIR__ . '/views.html');
    exit;
}

// ===== 404 =====
jsonError('Ruta no encontrada: ' . $path, 404);