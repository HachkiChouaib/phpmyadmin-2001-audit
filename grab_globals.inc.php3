<?php
/* $Id$ */


/**
 * This library grabs the names and values of the variables sent or posted to a
 * script in the '$HTTP_*_VARS' arrays and sets simple globals variables from
 * them
 */
if (!defined('__LIB_GRAB_GLOBALS__')) {
    define('__LIB_GRAB_GLOBALS__', 1);

    /**
     * Tells whether a request variable may become a global one.
     * The configuration, the PHP arrays and the message displayed at the top
     * of the pages must never be set by the user.
     *
     * @param   string   the name of the variable
     *
     * @return  boolean  whether the variable can be imported or not
     */
    function pma_is_importable($name)
    {
        return ereg('^[a-zA-Z_][a-zA-Z0-9_]*$', $name)
            && !ereg('^(GLOBALS|HTTP_.*|cfg.*|dblist|message)$', $name);
    } // end of the 'pma_is_importable()' function


    /**
     * Sets the global variables from the ones sent with the request
     *
     * @param   array    the variables sent with the request
     */
    function pma_import_request($vars)
    {
        reset($vars);
        while (list($name, $value) = each($vars)) {
            if (pma_is_importable($name)) {
                $GLOBALS[$name] = $value;
            }
        }
    } // end of the 'pma_import_request()' function


    if (!empty($HTTP_GET_VARS)) {
        pma_import_request($HTTP_GET_VARS);
    } // end if

    if (!empty($HTTP_POST_VARS)) {
        pma_import_request($HTTP_POST_VARS);
    } // end if

    if (!empty($HTTP_POST_FILES)) {
        while (list($name, $value) = each($HTTP_POST_FILES)) {
            if (pma_is_importable($name)) {
                $GLOBALS[$name] = $value['tmp_name'];
            }
        }
    } // end if

} // end __LIB_GRAB_GLOBALS__
?>