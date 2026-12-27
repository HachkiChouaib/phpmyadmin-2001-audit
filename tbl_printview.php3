<?php
/* $Id$ */


/**
 * Gets the variables sent or posted to this script, then displays headers
 */
require('./grab_globals.inc.php3');
require('./tbl_fields.lib.php3');
if (!isset($message)) {
    include('./header.inc.php3');
} else {
    show_message($message);
}
unset($sql_query);


/**
 * Selects the database
 */
mysql_select_db($db);


/**
 * Displays the comments of the table is MySQL >= 3.23
 */
if (MYSQL_INT_VERSION >= 32300) {
    $local_query = 'SHOW TABLE STATUS LIKE \'' . sql_addslashes($table, true) . '\'';
    $result      = mysql_query($local_query) or mysql_die('', $local_query);
    $row         = mysql_fetch_array($result);
    if (!empty($row['Comment'])) {
        echo $strTableComments . '&nbsp;:&nbsp;' . $row['Comment'];
    }
} // end display comments


/**
 * Displays the table structure
 */
// Gets fields properties
$local_query = 'SHOW FIELDS FROM ' . backquote($table);
$result      = mysql_query($local_query) or mysql_die('', $local_query);
?>

<!-- TABLE INFORMATIONS -->
<table border="<?php echo $cfgBorder; ?>">
<tr>
    <th><?php echo ucfirst($strField); ?></th>
    <th><?php echo ucfirst($strType); ?></th>
    <th><?php echo ucfirst($strAttr); ?></th>
    <th><?php echo ucfirst($strNull); ?></th>
    <th><?php echo ucfirst($strDefault); ?></th>
    <th><?php echo ucfirst($strExtra); ?></th>
</tr>

<?php
$i = 0;
while ($row = mysql_fetch_array($result)) {
    $bgcolor = ($i % 2) ?$cfgBgcolorOne : $cfgBgcolorTwo;
    $i++;

    $field            = pma_describe_field($row);
    $type             = $field['type'];
    $type_nowrap      = $field['nowrap'];
    $strAttribute     = $field['attribute'];
    if ($field['default'] != '') {
        $row['Default'] = $field['default'];
    }
    echo "\n";
    ?>
<tr bgcolor="<?php echo $bgcolor; ?>">
    <td nowrap="nowrap"><?php echo htmlspecialchars($row['Field']); ?>&nbsp;</td>
    <td<?php echo $type_nowrap; ?>><?php echo $type; ?></td>
    <td nowrap="nowrap"><?php echo $strAttribute; ?></td>
    <td><?php echo (($row['Null'] == '') ? $strNo : $strYes); ?>&nbsp;</td>
    <td nowrap="nowrap"><?php if (isset($row['Default'])) echo $row['Default']; ?>&nbsp;</td>
    <td nowrap="nowrap"><?php echo $row['Extra']; ?>&nbsp;</td>
</tr>
    <?php
} // end while
echo "\n";
?>
</table>


<?php
/**
 * Displays indexes
 */
$local_query = 'SHOW KEYS FROM ' . backquote($table);
$result      = mysql_query($local_query) or mysql_die('', $local_query);
if (mysql_num_rows($result) > 0) {
    ?>

<!-- Indexes -->
<br />
<?php echo $strIndexes . '&nbsp;:' . "\n"; ?>
<table border="<?php echo $cfgBorder; ?>">
<tr>
    <th><?php echo $strKeyname; ?></th>
    <th><?php echo $strUnique; ?></th>
    <th><?php echo $strField; ?></th>
 </tr>
    <?php
    for ($i = 0 ; $i < mysql_num_rows($result); $i++) {
        $row = mysql_fetch_array($result);
        echo "\n";
        ?>
<tr>
    <td><?php echo htmlspecialchars($row['Key_name']) . "\n"; ?></td>
    <td><?php echo (($row['Non_unique'] == '0') ? $strYes : $strNo) . "\n"; ?></td>
    <td><?php echo htmlspecialchars($row['Column_name']) . "\n"; ?></td>
</tr>
        <?php
    } // end for
    echo "\n";
    ?>
</table>
    <?php
} // end if


/**
 * Displays the footer
 */
echo "\n";
require('./footer.inc.php3');
?>
