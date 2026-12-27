<?php
// Routeur pour "php -S" : exécute les fichiers .php3 dans la portée globale.
require __DIR__ . '/compat.php';
$__p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$__p = ($__p === '/') ? '/index.php3' : $__p;
$__f = realpath($_SERVER['DOCUMENT_ROOT'] . $__p);
if (!$__f || strpos($__f, realpath($_SERVER['DOCUMENT_ROOT'])) !== 0) { http_response_code(404); echo '404'; return true; }
if (substr($__f, -5) !== '.php3') { return false; }
$PHP_SELF = $__p;
chdir(dirname($__f));
require $__f;
