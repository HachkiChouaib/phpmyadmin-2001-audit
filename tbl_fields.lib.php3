<?php
/* $Id$ */


/**
 * Functions shared by the scripts that create or alter the fields of a table
 */


/**
 * Builds the definition of a field, without its name
 *
 * @param   string   the type of the field
 * @param   string   its length or list of values
 * @param   string   its attribute (UNSIGNED, BINARY...)
 * @param   string   its default value
 * @param   string   its null clause
 * @param   string   its extra clause (auto_increment)
 *
 * @return  string   the definition
 */
function pma_field_definition($type, $length, $attribute, $default, $null, $extra)
{
    $definition = ' ' . $type;
    // Some field types shouldn't have lengths
    if ($length != ''
        && !eregi('^(DATE|DATETIME|TIME|TINYBLOB|TINYTEXT|BLOB|TEXT|MEDIUMBLOB|MEDIUMTEXT|LONGBLOB|LONGTEXT)$', $type)) {
        $definition .= '(' . $length . ')';
    }
    if ($attribute != '') {
        $definition .= ' ' . $attribute;
    }
    if (strtoupper($default) == 'NULL') {
        $definition .= ' DEFAULT NULL';
    } elseif ($default != '') {
        $definition .= ' DEFAULT \'' . sql_addslashes($default) . '\'';
    }
    if ($null != '') {
        $definition .= ' ' . $null;
    }
    if ($extra != '') {
        $definition .= ' ' . $extra;
    }

    return $definition;
} // end of the 'pma_field_definition()' function


/**
 * Builds the definition of a field from the variables of the submitted form
 *
 * @param   integer  the position of the field in the form
 *
 * @return  string   the definition
 */
function pma_submitted_definition($i)
{
    global $field_type, $field_length, $field_attribute;
    global $field_default, $field_null, $field_extra;

    $length  = $field_length[$i];
    $default = $field_default[$i];
    if (get_magic_quotes_gpc()) {
        $length  = stripslashes($length);
        $default = stripslashes($default);
    }

    return pma_field_definition($field_type[$i], $length, $field_attribute[$i], $default, $field_null[$i], $field_extra[$i]);
} // end of the 'pma_submitted_definition()' function


/**
 * Builds the list of the fields checked to be part of a key
 *
 * @param   array    the positions of the checked fields
 * @param   array    the names of the fields
 *
 * @return  string   the quoted names, separated by commas
 */
function pma_key_fields($positions, $names)
{
    $fields = '';
    $count  = count($positions);
    for ($i = 0; $i < $count; $i++) {
        $name = $names[$positions[$i]];
        if (!empty($name)) {
            $fields .= ($fields == '' ? '' : ', ') . backquote($name);
        }
    }

    return $fields;
} // end of the 'pma_key_fields()' function
?>
