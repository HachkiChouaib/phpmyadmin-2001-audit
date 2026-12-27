<?php
/* $Id$ */


/**
 * Get some core libraries
 */
require('./grab_globals.inc.php3');
require('./header.inc.php3');
include('./tbl_fields.lib.php3');


/**
 * The form used to define the field to add has been submitted
 */
if (isset($submit)) {
    $query = '';

    // Builds the field creation statement and alters the table
    for ($i = 0; $i < count($field_name); ++$i) {
        $query .= backquote($field_name[$i]) . pma_submitted_definition($i);

        if ($after_field != '--end--') {
            // Only the first field can be added somewhere else than at the end
            if ($i == 0) {
                if ($after_field == '--first--') {
                    $query .= ' FIRST';
                } else {
                    if (get_magic_quotes_gpc()) {
                        $query .= ' AFTER ' . backquote(stripslashes(urldecode($after_field)));
                    } else {
                        $query .= ' AFTER ' . backquote(urldecode($after_field));
                    }
                }
            } else {
                if (get_magic_quotes_gpc()) {
                    $query .= ' AFTER ' . backquote(stripslashes($field_name[$i-1]));
                } else {
                    $query .= ' AFTER ' . backquote($field_name[$i-1]);
                }
            }
        }
        $query .= ', ADD ';
    } // end for
    $query = ereg_replace(', ADD $', '', $query);

    $sql_query = 'ALTER TABLE ' . backquote($db) . '.' . backquote($table) . ' ADD ' . $query;
    $result    = mysql_query($sql_query) or mysql_die();

    // Builds the keys statements and updates the table
    $keys = array(
        'PRIMARY KEY' => isset($field_primary) ? $field_primary : array(),
        'INDEX'       => isset($field_index) ? $field_index : array(),
        'UNIQUE'      => isset($field_unique) ? $field_unique : array()
    );
    while (list($key_type, $positions) = each($keys)) {
        $key_fields = pma_key_fields($positions, $field_name);
        if ($key_fields != '') {
            $key_query  = 'ALTER TABLE ' . backquote($db) . '.' . backquote($table) . ' ADD ' . $key_type . ' (' . $key_fields . ')';
            $sql_query .= "\n" . $key_query;
            $result     = mysql_query($key_query) or mysql_die('', $key_query);
        }
    } // end while

    // Go back to table properties
    $message = $strTable . ' ' . htmlspecialchars($table) . ' ' . $strHasBeenAltered;
    include('./tbl_properties.php3');
    exit();
} // end do alter table

/**
 * Displays the form used to define the new field
 */
else{
    $action = 'tbl_addfield.php3';
    include('./tbl_properties.inc.php3');

    // Diplays the footer
    echo "\n";
    include('./footer.inc.php3');
}

?>
