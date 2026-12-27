<?php
/**
 * Couche de compatibilité PHP 3/4 -> PHP 8 pour EXÉCUTER phpMyAdmin 2.2.0 en local.
 * Outil de test uniquement : hors périmètre SonarQube, à ne jamais déployer.
 * Nécessite disable_functions=extension_loaded et l'extension mysqli.
 */
error_reporting(E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR);
ini_set('display_errors', '1');
mysqli_report(MYSQLI_REPORT_OFF);

$HTTP_GET_VARS = $_GET;
$HTTP_POST_VARS = $_POST;
$HTTP_COOKIE_VARS = $_COOKIE;
$HTTP_SERVER_VARS = $_SERVER;
$HTTP_ENV_VARS = $_ENV;
$HTTP_POST_FILES = $_FILES;
$HTTP_HOST = $_SERVER['HTTP_HOST'] ?? '';
$QUERY_STRING = $_SERVER['QUERY_STRING'] ?? '';

function extension_loaded($e) { return $e === 'mysql' || in_array($e, get_loaded_extensions(), true); }
function get_magic_quotes_gpc() { return 0; }
function get_magic_quotes_runtime() { return 0; }
function set_magic_quotes_runtime($v) { return true; }
function each(&$a) {
    if (!is_array($a) || key($a) === null) { return false; }
    $k = key($a); $v = current($a); next($a);
    return array(0 => $k, 1 => $v, 'key' => $k, 'value' => $v);
}
function _re($p, $f = '') { return '~' . str_replace('~', '\~', $p) . '~' . $f; }
function ereg($p, $s, &$r = null) { $n = preg_match(_re($p), (string)$s, $m); if ($n) { $r = $m; } return $n ? max(1, strlen($m[0])) : false; }
function eregi($p, $s, &$r = null) { $n = preg_match(_re($p, 'i'), (string)$s, $m); if ($n) { $r = $m; } return $n ? max(1, strlen($m[0])) : false; }
function ereg_replace($p, $r, $s) { return preg_replace(_re($p), $r, (string)$s); }
function eregi_replace($p, $r, $s) { return preg_replace(_re($p, 'i'), $r, (string)$s); }
function split($p, $s) { return preg_split(_re($p), (string)$s); }

function _lnk($l = null) { if ($l) { $GLOBALS['__l'] = $l; } return $GLOBALS['__l'] ?? null; }
function mysql_connect($h = '', $u = '', $p = '') {
    $x = explode(':', $h);
    $l = @mysqli_connect($x[0] === 'localhost' ? '127.0.0.1' : $x[0], $u, $p, '', (int)($x[1] ?? 3306));
    if ($l) { mysqli_query($l, "SET SESSION sql_mode=''"); $GLOBALS['__l'] = $l; }
    return $l;
}
function mysql_pconnect($h = '', $u = '', $p = '') { return mysql_connect($h, $u, $p); }
function mysql_query($q, $l = null) { $l = $l ?: _lnk(); return $l ? mysqli_query($l, $q) : false; }
function mysql_error($l = null) { $l = $l ?: _lnk(); return $l ? mysqli_error($l) : (string)mysqli_connect_error(); }
function mysql_select_db($d, $l = null) { return mysqli_select_db($l ?: _lnk(), (string)$d); }
function mysql_fetch_array($r) { return mysqli_fetch_array($r) ?: false; }
function mysql_fetch_row($r) { return mysqli_fetch_row($r) ?: false; }
function mysql_fetch_object($r) { return mysqli_fetch_object($r) ?: false; }
function mysql_num_rows($r) { return $r instanceof mysqli_result ? mysqli_num_rows($r) : 0; }
function mysql_numrows($r) { return mysql_num_rows($r); }
function mysql_num_fields($r) { return mysqli_num_fields($r); }
function mysql_free_result($r) { mysqli_free_result($r); return true; }
function mysql_affected_rows($l = null) { return mysqli_affected_rows($l ?: _lnk()); }
function mysql_result($r, $i, $f = 0) { mysqli_data_seek($r, $i); $a = mysqli_fetch_array($r); return $a[$f] ?? false; }
function mysql_list_dbs($l = null) { return mysqli_query($l ?: _lnk(), 'SHOW DATABASES'); }
function mysql_list_tables($d, $l = null) { return mysqli_query($l ?: _lnk(), "SHOW TABLES FROM `$d`"); }
function mysql_list_fields($d, $t, $l = null) { return mysqli_query($l ?: _lnk(), "SELECT * FROM `$d`.`$t` LIMIT 0"); }
function mysql_dbname($r, $i) { return mysql_result($r, $i); }
function mysql_tablename($r, $i) { return mysql_result($r, $i); }
function _type($t) {
    static $m = array(1 => 'int', 2 => 'int', 3 => 'int', 8 => 'int', 9 => 'int', 0 => 'real', 4 => 'real', 5 => 'real', 246 => 'real',
        7 => 'timestamp', 10 => 'date', 11 => 'time', 12 => 'datetime', 13 => 'year', 252 => 'blob');
    return $m[$t] ?? 'string';
}
function mysql_fetch_field($r, $i = null) {
    $f = $i === null ? mysqli_fetch_field($r) : mysqli_fetch_field_direct($r, $i);
    if (!$f) { return false; }
    $o = new stdClass();
    $o->name = $f->name; $o->table = $f->table; $o->type = _type($f->type);
    $o->numeric = in_array($o->type, array('int', 'real'), true) ? 1 : 0;
    $o->primary_key = ($f->flags & MYSQLI_PRI_KEY_FLAG) ? 1 : 0;
    return $o;
}
function mysql_field_seek($r, $i) { return mysqli_field_seek($r, $i); }
function mysql_field_name($r, $i) { return mysqli_fetch_field_direct($r, $i)->name; }
function mysql_field_type($r, $i) { return _type(mysqli_fetch_field_direct($r, $i)->type); }
function mysql_field_len($r, $i) { return mysqli_fetch_field_direct($r, $i)->length; }
