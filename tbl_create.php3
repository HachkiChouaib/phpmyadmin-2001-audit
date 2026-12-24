<?php
/* $Id$ */


/**
 * Get some core libraries
 */
require('./grab_globals.inc.php3');
require('./header.inc.php3');
include('./tbl_fields.lib.php3');


/**
 * Selects the database to work with
 */
mysql_select_db($db);


/**
 * The form used to define the structure of the table has been submitted
 */
if (isset($submit)) {
    if (!isset($query)) {
        $query = '';
    }

    // Builds the fields creation statements
    for ($i = 0; $i < count($field_name); $i++) {
        if (empty($field_name[$i])) {
            continue;
        }
        $query .= backquote($field_name[$i]) . pma_submitted_definition($i) . ', ';
    } // end for
    $query = ereg_replace(', $', '', $query);

    // Builds the keys statements
    $keys = array(
        'PRIMARY KEY' => isset($field_primary) ? $field_primary : array(),
        'INDEX'       => isset($field_index) ? $field_index : array(),
        'UNIQUE'      => isset($field_unique) ? $field_unique : array()
    );
    $query_keys = '';
    while (list($key_type, $positions) = each($keys)) {
        $key_fields = pma_key_fields($positions, $field_name);
        if ($key_fields != '') {
            $query_keys .= ', ' . $key_type . ' (' . $key_fields . ')';
        }
    } // end while

    // Builds the 'create table' statement
    $sql_query = 'CREATE TABLE ' . backquote($table) . ' ('
               . $query . ' '
               . $query_keys . ')';
    // Adds table type (2 May 2001 - Robbat2)
    if (!empty($tbl_type) && ($tbl_type != 'Default')) {
        $sql_query .= ' TYPE = ' . $tbl_type;
    }
    if (MYSQL_INT_VERSION >= 32300 && !empty($comment)) {
        $sql_query .= ' comment = \'' . sql_addslashes($comment) . '\'';
    }

    // Executes the query
    $result  = mysql_query($sql_query) or mysql_die();
    $message = $strTable . ' ' . htmlspecialchars($table) . ' ' . $strHasBeenCreated;
    include('./tbl_properties.php3');
    exit();
} // end do create table


/**
 * Displays the form used to define the structure of the table
 */
else {
    if (isset($num_fields)) {
        $num_fields = intval($num_fields);
    }
    // No table name
    if (!isset($table) || trim($table) == '') {
        mysql_die($strTableEmpty);
    }
    // No valid number of fields
    else if (empty($num_fields) || !is_int($num_fields)) {
        mysql_die($strFieldsEmpty);
    }
    // Table name and number of fields are valid -> show the form
    else {
        $action = 'tbl_create.php3';
        include('./tbl_properties.inc.php3');
       // Diplays the footer
       echo "\n";
       include('./footer.inc.php3');
   }
}

?>
