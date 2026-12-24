<?php
/* $Id$ */


/**
 * Gets some core libraries
 */
require('./grab_globals.inc.php3');
require('./lib.inc.php3');


/**
 * Formats a submitted value so it can be used in a sql query
 *
 * @param   string   the name of the field
 * @param   string   the submitted value; '$enum$' and '$set$' mean that the
 *                   choices are in a 'field_xxx' variable (see tbl_change.php3)
 *
 * @return  string   the quoted value, or null
 */
function pma_format_value($key, $val)
{
    $kind = strtolower($val);
    if ($kind == '$enum$' || $kind == '$set$') {
        // md5 is only used to get a valid html name from the field name
        $choices = 'field_' . md5($key);
        $val     = empty($GLOBALS[$choices]) ? '' : implode(',', $GLOBALS[$choices]);
        if ($kind == '$set$' || $val != 'null') {
            $val = "'" . sql_addslashes(urldecode($val)) . "'";
        }
    } elseif ($kind != 'null') {
        $val = get_magic_quotes_gpc() ? str_replace('\\"', '"', $val) : sql_addslashes($val);
        $val = "'" . $val . "'";
    }

    return $val;
} // end of the 'pma_format_value()' function


/**
 * Applies the MySQL function chosen by the user to a value
 *
 * @param   string   the name of the function, if any
 * @param   string   the formatted value
 *
 * @return  string   the sql expression
 */
function pma_apply_function($function, $val)
{
    if (!empty($function)) {
        $has_no_argument = ($val == "''"
            && ereg('^(NOW|CURDATE|CURTIME|UNIX_TIMESTAMP|RAND|USER|LAST_INSERT_ID)$', $function));
        $val = $has_no_argument ? $function . '()' : $function . '(' . $val . ')';
    }

    return $val;
} // end of the 'pma_apply_function()' function


/**
 * Initializes some variables
 */
// Defines the url to return in case of success of the query
if (isset($sql_query)) {
    $sql_query = urldecode($sql_query);
}
$goto = pma_safe_goto((isset($goto) ? $goto : ''), 'tbl_properties.php3');
if ($goto == 'sql.php3') {
    $goto  = 'sql.php3?'
           . 'lang=' . $lang
           . '&server=' . $server
           . '&db=' . urlencode($db)
           . '&table=' . urlencode($table)
           . '&pos=' . $pos
           . '&sql_query=' . urlencode($sql_query);
}
// Resets tables defined in the configuration file
reset($fields);
reset($funcs);
// Misc
if (get_magic_quotes_gpc()) {
    $submit_type = stripslashes($submit_type);
}


/**
 * Prepares the update of a row
 */
if (isset($primary_key) && ($submit_type != $strInsertAsNewRow)) {
    // Restore the "primary key" to a convenient format
    $primary_key = urldecode($primary_key);

    // Defines the SET part of the sql query
    $valuelist = '';
    while (list($key, $val) = each($fields)) {
        $encoded_key = $key;
        $key         = urldecode($key);

        $val         = pma_format_value($key, $val);

        // No change for this column and no MySQL function is used -> next column
        if (empty($funcs[$encoded_key])
            && isset($fields_prev) && isset($fields_prev[$encoded_key])
            && ("'" . sql_addslashes(urldecode($fields_prev[$encoded_key])) . "'" == $val)) {
            continue;
        }
        else if (!empty($val)) {
            $function   = isset($funcs[$encoded_key]) ? $funcs[$encoded_key] : '';
            $valuelist .= backquote($key) . ' = ' . pma_apply_function($function, $val) . ', ';
        }
    } // end while

    // Builds the sql upate query
    $valuelist = ereg_replace(', $', '', $valuelist);
    if (!empty($valuelist)) {
        $query = 'UPDATE ' . backquote($table) . ' SET ' . $valuelist . ' WHERE' . $primary_key . ' LIMIT 1';
        $message   = $strAffectedRows . '&nbsp;';
    }
    // No change -> move back to the calling script
    else {
        if (file_exists('./' . $goto)) {
            include('./header.inc.php3');
            $message = $strNoModification;
            include('./' . $goto);
        } else {
            header('Location: ' . $cfgPmaAbsoluteUri . $goto);
        }
        exit();
    }
} // end row update


/**
 *  Prepares the insert of a row
 */
else {
    $fieldlist = '';
    $valuelist = '';
    while (list($key, $val) = each($fields)) {
        $encoded_key = $key;
        $key         = urldecode($key);
        $fieldlist .= backquote($key) . ', ';

        $function    = isset($funcs[$encoded_key]) ? $funcs[$encoded_key] : '';
        $valuelist  .= pma_apply_function($function, pma_format_value($key, $val)) . ', ';
    } // end while

    // Builds the sql insert query
    $fieldlist = ereg_replace(', $', '', $fieldlist);
    $valuelist = ereg_replace(', $', '', $valuelist);
    $query     = 'INSERT INTO ' . backquote($table) . ' (' . $fieldlist . ') VALUES (' . $valuelist . ')';
    $message   = $strInsertedRows . '&nbsp;';
} // end row insertion


/**
 * Executes the sql query and get the result, then move back to the calling
 * page
 */
mysql_select_db($db);
$sql_query = $query;
$result    = mysql_query($query);

if (!$result) {
    $error = mysql_error();
    include('./header.inc.php3');
    mysql_die($error);
} else {
    if (file_exists('./' . $goto)) {
        if ($goto == 'db_details.php3' && !empty($table)) {
            unset($table);
        }
        include('./header.inc.php3');
        if (@mysql_affected_rows()) {
            $message .= @mysql_affected_rows();
        } else {
            $message = $strModifications;
        }
        include('./' . $goto);
    } else {
        header('Location: ' . $cfgPmaAbsoluteUri . $goto);
    }
    exit();
} // end if
?>
