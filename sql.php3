<?php
/* $Id$ */


/**
 * Gets some core libraries
 */
require('./grab_globals.inc.php3');
require('./lib.inc.php3');


/**
 * Only accepts phpMyAdmin's own pages as pages to go back to
 */
if (!empty($goto)) {
    $goto = pma_safe_goto($goto, 'db_details.php3');
}
if (!empty($back)) {
    $back = pma_safe_goto($back, 'db_details.php3');
}
if (isset($pos)) {
    $pos            = intval($pos);
}
if (isset($sessionMaxRows)) {
    $sessionMaxRows = max(1, intval($sessionMaxRows));
}


/**
 * Check rights in case of DROP DATABASE
 */
if (!defined('PMA_CHK_DROP')
    && !$cfgAllowUserDropDatabase
    && eregi('DROP[[:space:]]+(IF EXISTS[[:space:]]+)?DATABASE ', $sql_query)) {
    // Checks if the user is a Superuser
    // TODO: set a global variable with this information
    // loic1: optimized query
    $result = @mysql_query('USE mysql');
    if (mysql_error()) {
        include('./header.inc.php3');
        mysql_die($strNoDropDatabases);
    } // end if
} // end if


/**
 * Bookmark add
 */
if (isset($store_bkm)) {
    if (get_magic_quotes_gpc()) {
        $fields['label'] = stripslashes($fields['label']);
    }
    add_bookmarks($fields, $cfgBookmark);
    header('Location: ' . $cfgPmaAbsoluteUri . $goto);
}


/**
 * Gets the true sql query
 */
// $sql_query has been urlencoded in the confirmation form for drop/delete
// queries or in the navigation bar for browsing among records
if (isset($btnDrop) || isset($navig)) {
    $sql_query = urldecode($sql_query);
}


/**
 * Sets or modifies the $goto variable if required
 */
if (empty($goto)) {
    $goto = (empty($table)) ? 'db_details.php3' : 'tbl_properties.php3';
} elseif ($goto == 'sql.php3') {
    $goto = 'sql.php3'
          . '?lang=' . $lang
          . '&server=' . $server
          . '&db=' . urlencode($db)
          . '&table=' . urlencode($table)
          . '&pos=' . $pos
          . '&sql_query=' . urlencode($sql_query);
}


/**
 * Go back to further page if table should not be dropped
 */
if (isset($btnDrop) && $btnDrop == $strNo) {
    if (!empty($back)) {
        $goto = $back;
    }
    if (file_exists('./' . $goto)) {
        if ($goto == 'db_details.php3' && !empty($table)) {
            unset($table);
        }
        include('./' . $goto);
    } else {
        header('Location: ' . $cfgPmaAbsoluteUri . $goto);
    }
    exit();
} // end if


/**
 * Displays the confirm page if required
 */
$do_confirm   = ($cfgConfirm
                 && !isset($btnDrop)
                 && eregi('DROP[[:space:]]+(IF EXISTS[[:space:]]+)?(TABLE|DATABASE)|ALTER TABLE +[[:alnum:]_`]* +DROP|DELETE FROM', $sql_query));
if ($do_confirm) {
    if (get_magic_quotes_gpc()) {
        $stripped_sql_query = stripslashes($sql_query);
    } else {
        $stripped_sql_query = $sql_query;
    }
    include('./header.inc.php3');
    echo $strDoYouReally . '&nbsp;:<br />' . "\n";
    echo '<tt>' . htmlspecialchars($stripped_sql_query) . '</tt>&nbsp;?<br/>';
    ?>
<form action="sql.php3" method="post" enctype="application/x-www-form-urlencoded">
    <?php
    echo pma_hidden_inputs(array(
        'sql_query'  => urlencode($sql_query),
        'server'     => $server,
        'lang'       => $lang,
        'db'         => $db,
        'zero_rows'  => isset($zero_rows) ? $zero_rows : '',
        'table'      => isset($table) ? $table : '',
        'goto'       => isset($goto) ? $goto : '',
        'back'       => isset($back) ? $back : '',
        'reload'     => isset($reload) ? $reload : '',
        'show_query' => isset($show_query) ? $show_query : ''
    ));
    ?>
    <input type="submit" name="btnDrop" value="<?php echo $strYes; ?>" />
    <input type="submit" name="btnDrop" value="<?php echo $strNo; ?>" />
</form>
    <?php
    echo "\n";
} // end if


/**
 * Executes the query and displays results
 */
else {
    if (!isset($sql_query)) {
        $sql_query = '';
    } elseif (get_magic_quotes_gpc()) {
        $sql_query = stripslashes($sql_query);
    }

    // Defines some variables
    // loic1: A table have to be created -> left frame should be reloaded
    if (!empty($reload) && eregi('^CREATE TABLE (.*)', $sql_query)) {
        $reload           = 'true';
    }
    if (isset($sessionMaxRows)) {
        $cfgMaxRows       = $sessionMaxRows;
    }

    $is_select = $is_count = $is_delete = $is_insert = $is_affected = false;
    if (eregi('^SELECT ', $sql_query)) {
        $is_select   = true;
        $is_count    = (eregi('^SELECT COUNT\((.*\.+)?\*\) FROM ', $sql_query));
    } elseif (eregi('^DELETE ', $sql_query)) {
        $is_delete   = true;
        $is_affected = true;
    } elseif (eregi('^(INSERT|LOAD DATA) ', $sql_query)) {
        $is_insert   = true;
        $is_affected = true;
    } elseif (eregi('^UPDATE ', $sql_query)) {
        $is_affected = true;
    }

    $sql_limit_to_append  = (isset($pos)
                             && ($is_select && !$is_count)
                             && !eregi(' LIMIT[ 0-9,]+$', $sql_query))
                          ? " LIMIT $pos, $cfgMaxRows"
                          : '';
    if (eregi('(.*)( PROCEDURE (.*)| FOR UPDATE| LOCK IN SHARE MODE)$', $sql_query, $regs)) {
        $full_sql_query   = $regs[1] . $sql_limit_to_append . $regs[2];
    } else {
        $full_sql_query   = $sql_query . $sql_limit_to_append;
    }

    mysql_select_db($db);

    // If the query is a DELETE query with no WHERE clause, get the number of
    // rows that will be deleted (mysql_affected_rows will always return 0 in
    // this case)
    if ($is_delete
        && eregi('^DELETE( .+)?( FROM (.+))$', $sql_query, $parts)
        && !eregi(' WHERE ', $parts[3])) {
        $OPresult     = @mysql_query('SELECT COUNT(*) as count' .  $parts[2]);
        if ($OPresult) {
            $num_rows = mysql_result($OPresult, 0, 'count');
        } else {
            $num_rows = 0;
        }
    }

    // Executes the query
    $result   = @mysql_query($full_sql_query);

    // Displays an error message if required and stop parsing the script
    if (mysql_error()) {
        $error = mysql_error();
        include('./header.inc.php3');
        mysql_die($error, $full_sql_query);
    }

    // Gets the number of rows affected/returned
    if (!$is_affected) {
        $num_rows = @mysql_num_rows($result);
    } elseif (!isset($num_rows)) {
        $num_rows = @mysql_affected_rows();
    }

    // Counts the total number of rows for the same 'SELECT' query without the
    // 'LIMIT' clause that may have been programatically added
    if (empty($sql_limit_to_append)) {
        $SelectNumRows = $num_rows;
    }
    elseif ($is_select) {
        // reads only the from-part of the query...
        $array = split(' from | FROM | order | ORDER | having | HAVING | limit | LIMIT | group by | GROUP BY', $sql_query);
        if (!empty($array[1])) {
            // ... and makes a count(*) to count the entries
            $count_query       = 'SELECT COUNT(*) AS count FROM ' . $array[1];
            $OPresult          = mysql_query($count_query);
            if ($OPresult) {
                $SelectNumRows = mysql_result($OPresult, 0, 'count');
            }
        } else {
            $SelectNumRows     = 0;
        }
    } // end rows total count

    // No rows returned -> move back to the calling page
    if ($num_rows < 1 || $is_affected) {
        if (isset($strYes)) {
            if (isset($table)
                && (eregi('DROP[[:space:]]+(IF EXISTS[[:space:]]+)?TABLE[[:space:]]+`?' . $table . '`?[[:space:]]*$', $sql_query))) {
                unset($table);
            }
            if (isset($db)
                && (eregi('DROP[[:space:]]+(IF EXISTS[[:space:]]+)?DATABASE[[:space:]]+`?' . $db . '`?[[:space:]]*$', $sql_query))) {
                unset($db);
            }
        }
        if (file_exists('./' . $goto)) {
            if ($is_delete) {
                $message = $strDeletedRows . '&nbsp;' . $num_rows;
            } elseif ($is_insert) {
                $message = $strInsertedRows . '&nbsp;' . $num_rows;
            } elseif ($is_affected) {
                $message = $strAffectedRows . '&nbsp;' . $num_rows;
            } elseif (!empty($zero_rows)) {
                $message = strip_tags($zero_rows);
            } else {
                $message = $strEmptyResultSet;
            }
            if ($goto != 'main.php3') {
                include('./header.inc.php3');
            }
            if ($goto == 'db_details.php3' && !empty($table)) {
                unset($table);
            }
            include('./' . $goto);
        } // end if file_exist
        else {
            $message = strip_tags($zero_rows);
            header('Location: ' . $cfgPmaAbsoluteUri . $goto);
        } // end else
        exit();
    } // end no rows returned

    // At least one row is returned -> displays a table with results
    else {
        // Displays the headers
        if (isset($show_query)) {
            unset($show_query);
        }
        include('./header.inc.php3');
        // Defines the display mode if it wasn't passed by url
        if ($is_count) {
            $display = 'simple';
        }
        if (!isset($display)) {
            $display = eregi('^((SHOW (VARIABLES|PROCESSLIST|STATUS|TABLE|GRANTS|CREATE|LOGS))|((CHECK|ANALYZE|REPAIR|OPTIMIZE) TABLE ))', $sql_query, $which);
            if (!empty($which[2]) && !empty($which[3])) {
                $display = 'simple';
            } elseif (!empty($which[4]) && !empty($which[5])) {
                $display = 'bkmOnly';
            }
        }

        // Displays the results in a table
        display_table($result, ($display == 'simple' || $display == 'bkmOnly'));

        if ($display != 'simple') {
            // Insert a new row
            if ($display != 'bkmOnly') {
                $url_query = 'lang=' . $lang
                           . '&server=' . $server
                           . '&db=' . urlencode($db)
                           . '&table=' . urlencode($table)
                           . '&pos=' . $pos
                           . '&sql_query=' . urlencode($sql_query)
                           . '&goto=' . urlencode($goto);
                echo "\n\n";
                echo '<!-- Insert a new row -->' . "\n";
                echo '<p>' . "\n";
                echo '    <a href="tbl_change.php3?' . $url_query . '">' . $strInsertNewRow . '</a>' . "\n";
                echo '</p>' . "\n";
            } // end insert row

            // Bookmark Support
            if ($cfgBookmark['db'] && $cfgBookmark['table'] && empty($id_bookmark)
                && !empty($sql_query)) {
                echo "\n";
                ?>
<!-- Bookmark the query -->
<script type="text/javascript" language="javascript">
<!--
var errorMsg0 = '<?php echo(str_replace('\'', '\\\'', $strFormEmpty)); ?>';
//-->
</script>
<form method="post" action="sql.php3" onsubmit="return emptyFormElements(this, 'fields[label]');">
                <?php
                echo "\n";
                if ($display != 'bkmOnly') {
                    echo '    <i>' . $strOr . '</i>' . "\n";
                }
                echo '    <br /><br />' . "\n";
                echo '    ' . $strBookmarkLabel . '&nbsp;:' . "\n";
                $goto = 'sql.php3'
                      . '?lang=' . $lang
                      . '&server=' . $server
                      . '&db=' . urlencode($db)
                      . '&table=' . urlencode($table)
                      . '&pos=' . $pos
                      . '&sql_query=' . urlencode($sql_query)
                      . '&id_bookmark=1';
                ?>
    <?php
    echo pma_hidden_inputs(array(
        'goto'          => $goto,
        'fields[dbase]' => $db,
        'fields[user]'  => $cfgBookmark['user'],
        'fields[query]' => urlencode($sql_query)
    ));
    ?>
    <input aria-label="<?php echo pma_text('strBookmarkLabel'); ?>" type="text" name="fields[label]" value="" />
    <input type="submit" name="store_bkm" value="<?php echo $strBookmarkThis; ?>" />
</form>
                <?php
            } // end bookmark support
        } // end display != simple
    } // end rows returned
} // end executes the query
echo "\n\n";


/**
 * Displays the footer
 */
require('./footer.inc.php3');
?>
