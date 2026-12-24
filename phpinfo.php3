<?php
/* $Id$ */


/**
 * Gets core libraries
 */
require('./grab_globals.inc.php3');
require('./lib.inc.php3');


/**
 * Displays PHP information if the administrator allows it
 */
if (!empty($cfgShowPhpInfo)) {
    phpinfo();
} else {
    header('Location: ' . $cfgPmaAbsoluteUri . 'main.php3?lang=' . $lang . '&server=' . $server);
}
?>
