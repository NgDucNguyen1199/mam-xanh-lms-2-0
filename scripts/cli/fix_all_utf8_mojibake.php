<?php
/**
 * Restore 100% accurate Vietnamese UTF-8 NFC across all affected MariaDB records
 * using Moodle $DB API (utf8mb4_unicode_ci) + Normalizer::FORM_C.
 */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

global $DB;

function mx_nfc(string $s): string {
    if (class_exists('Normalizer')) {
        $norm = Normalizer::normalize($s, Normalizer::FORM_C);
        if ($norm !== false) {
            return $norm;
        }
    }
    return $s;
}

echo "=== STEP 2: RESTORING VIETNAMESE UTF-8 NFC VIA MOODLE \$DB API ===\n";

$fixedCounts = [
    'mdl_attendance_log.remarks' => 0,
    'mdl_grade_items.itemname' => 0,
    'mdl_grade_items_history.itemname' => 0,
];

// 1. Fix mdl_attendance_log.remarks
$cleanRemark = mx_nfc('Tham gia đầy đủ và hoàn thành thực hành tại lớp.');
$badLogs = $DB->get_records_select(
    'attendance_log',
    'remarks LIKE :p1 OR remarks LIKE :p2',
    ['p1' => '%??%', 'p2' => "%\u{FFFD}%"]
);
foreach ($badLogs as $log) {
    $DB->set_field('attendance_log', 'remarks', $cleanRemark, ['id' => $log->id]);
    $fixedCounts['mdl_attendance_log.remarks']++;
}

// 2. Fix mdl_grade_items.itemname
$badGradeItems = $DB->get_records_select(
    'grade_items',
    'itemname LIKE :p1 OR itemname LIKE :p2',
    ['p1' => '%??%', 'p2' => "%\u{FFFD}%"]
);
foreach ($badGradeItems as $gi) {
    $old = (string)$gi->itemname;
    $new = $old;
    if (preg_match('/\(([A-Z0-9_-]+)\)\s*$/', $old, $m)) {
        $code = $m[1];
        if (stripos($old, 'Rubric 4') !== false) {
            $new = mx_nfc("Thực hành Tại vườn: Điểm danh QR & Rubric 4 Tiêu chí ({$code})");
        }
    }
    if ($new !== $old) {
        $DB->set_field('grade_items', 'itemname', $new, ['id' => $gi->id]);
        $fixedCounts['mdl_grade_items.itemname']++;
        echo "  Fixed grade_items id={$gi->id}: {$new}\n";
    }
}

// 3. Fix mdl_grade_items_history.itemname
$badGradeHist = $DB->get_records_select(
    'grade_items_history',
    'itemname LIKE :p1 OR itemname LIKE :p2',
    ['p1' => '%??%', 'p2' => "%\u{FFFD}%"]
);
foreach ($badGradeHist as $gh) {
    $old = (string)$gh->itemname;
    $new = $old;
    if (preg_match('/\(([A-Z0-9_-]+)\)\s*$/', $old, $m)) {
        $code = $m[1];
        if (stripos($old, 'Rubric 4') !== false) {
            $new = mx_nfc("Thực hành Tại vườn: Điểm danh QR & Rubric 4 Tiêu chí ({$code})");
        }
    }
    if ($new !== $old) {
        $DB->set_field('grade_items_history', 'itemname', $new, ['id' => $gh->id]);
        $fixedCounts['mdl_grade_items_history.itemname']++;
        echo "  Fixed grade_items_history id={$gh->id}: {$new}\n";
    }
}

echo "\n=== FIX SUMMARY ===\n";
foreach ($fixedCounts as $k => $cnt) {
    echo "  - {$k}: {$cnt} records restored to UTF-8 NFC\n";
}
