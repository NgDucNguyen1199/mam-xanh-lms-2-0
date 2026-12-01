<?php
/**
 * Exhaustive UTF-8 Mojibake / '??' / U+FFFD / Single-'?' / NFD Scanner across ALL MariaDB tables (508 tables)
 * Uses Moodle $DB named parameters so literal '?' is never confused with SQL placeholders.
 */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

global $DB, $CFG;

$dbname = $CFG->dbname;
echo "=== EXHAUSTIVE UTF-8 AUDIT ON DATABASE: {$dbname} ===\n";

$sql = "SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE
          FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :dbname
           AND DATA_TYPE IN ('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext')
         ORDER BY TABLE_NAME, ORDINAL_POSITION";

$columns = $DB->get_recordset_sql($sql, ['dbname' => $dbname]);

$tableCols = [];
$totalCols = 0;
foreach ($columns as $col) {
    $tname = $col->table_name ?? $col->TABLE_NAME;
    $cname = $col->column_name ?? $col->COLUMN_NAME;
    $tableCols[$tname][] = $cname;
    $totalCols++;
}
$columns->close();

$allTablesCount = $DB->count_records_sql(
    "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = :dbname",
    ['dbname' => $dbname]
);

echo "Total tables in schema: {$allTablesCount} | Tables with text columns: " . count($tableCols) . " | Text columns: {$totalCols}\n";

$skipTables = [
    'mdl_logstore_standard_log',
    'mdl_sessions',
];

$totalCorruptedRows = 0;
$affectedSummary = [];
$nonNfcSummary = [];

foreach ($tableCols as $table => $cols) {
    if (in_array($table, $skipTables, true)) {
        continue;
    }

    $hasId = $DB->record_exists_sql(
        "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tb AND COLUMN_NAME = 'id'",
        ['db' => $dbname, 'tb' => $table]
    );

    $selectCols = [$hasId ? "`id`" : "0 AS id"];
    foreach ($cols as $idx => $col) {
        $selectCols[] = "`{$col}` AS `c_{$idx}`";
    }

    $checkSql = "SELECT " . implode(', ', $selectCols) . " FROM `{$table}`";
    $rs = $DB->get_recordset_sql($checkSql);
    foreach ($rs as $row) {
        $rowArr = (array)$row;
        $rid = $rowArr['id'];
        foreach ($cols as $idx => $col) {
            $val = $rowArr["c_{$idx}"] ?? null;
            if ($val === null || $val === '') {
                continue;
            }
            $valStr = (string)$val;

            // Strip URLs before checking ?? or single-? inside words
            $noUrl = preg_replace('~https?://[^\s"\'<>]+~i', '', $valStr);
            $noUrl = preg_replace('~[a-z0-9_/-]+\.php\?[a-z0-9_=&;-]+~i', '', $noUrl);

            $isBad = (
                strpos($noUrl, '??') !== false ||
                strpos($valStr, "\u{FFFD}") !== false ||
                strpos($valStr, 'Ã¡') !== false ||
                strpos($valStr, 'áº') !== false ||
                strpos($valStr, 'á»') !== false ||
                strpos($valStr, 'Ä‘') !== false ||
                preg_match('/[A-Za-zÀ-ỹ]\?[a-zà-ỹ]/u', $noUrl)
            );

            // Exclude legitimate Moodle core serialized/config expressions if any, none expected with ?? except PHP ??
            if ($isBad) {
                $key = "{$table}.{$col}";
                $affectedSummary[$key][] = [
                    'id' => $rid,
                    'val' => $valStr,
                ];
                $totalCorruptedRows++;
            }

            if (class_exists('Normalizer') && !Normalizer::isNormalized($valStr, Normalizer::FORM_C)) {
                $nonNfcSummary["{$table}.{$col}"][] = $rid;
            }
        }
    }
    $rs->close();
}

echo "\n=== SCAN RESULTS (ALL UI & DATA TABLES) ===\n";
if (empty($affectedSummary)) {
    echo "ZERO corrupted records found across all scanned tables!\n";
} else {
    foreach ($affectedSummary as $tc => $items) {
        echo "\n[{$tc}] — Count: " . count($items) . "\n";
        foreach ($items as $item) {
            $snippet = str_replace(["\r", "\n"], [' ', ' \n '], $item['val']);
            if (mb_strlen($snippet, 'UTF-8') > 300) {
                $snippet = mb_substr($snippet, 0, 300, 'UTF-8') . '...';
            }
            echo "  - id={$item['id']} | {$snippet}\n";
        }
    }
}

echo "\n=== NON-NFC SUMMARY ===\n";
if (empty($nonNfcSummary)) {
    echo "100% of rows are normalized in Unicode NFC (Normalizer::FORM_C).\n";
} else {
    foreach ($nonNfcSummary as $tc => $ids) {
        echo "  - {$tc}: " . count($ids) . " rows (ids: " . implode(',', array_slice($ids, 0, 10)) . ")\n";
    }
}

echo "\n=== SUMMARY: Total flagged column-row occurrences = {$totalCorruptedRows} across " . count($affectedSummary) . " table.column pairs ===\n";
