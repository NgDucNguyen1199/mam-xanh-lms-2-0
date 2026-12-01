<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Upgrade steps for mod_fieldpractice (GPS accuracy, field photo SHA-256, and immutable Hash Chain).
 */
function xmldb_fieldpractice_upgrade($oldversion): bool {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026112801) {
        $table = new xmldb_table('fieldpractice_sub');

        $facc = new xmldb_field('gps_accuracy', XMLDB_TYPE_NUMBER, '10, 2', null, null, null, null, 'gps_lng');
        if (!$dbman->field_exists($table, $facc)) {
            $dbman->add_field($table, $facc);
        }

        $fphoto = new xmldb_field('photo_hash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, 'NONE', 'gps_accuracy');
        if (!$dbman->field_exists($table, $fphoto)) {
            $dbman->add_field($table, $fphoto);
        }

        $fprev = new xmldb_field('prev_hash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, 'GENESIS', 'photo_hash');
        if (!$dbman->field_exists($table, $fprev)) {
            $dbman->add_field($table, $fprev);
        }

        $fchain = new xmldb_field('chain_hash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, '', 'prev_hash');
        if (!$dbman->field_exists($table, $fchain)) {
            $dbman->add_field($table, $fchain);
        }

        // Backfill deterministic SHA-256 Hash Chain across all existing submissions ordered by id ASC.
        $subs = $DB->get_records('fieldpractice_sub', null, 'id ASC');
        $prevhash = 'GENESIS';
        foreach ($subs as $sub) {
            $photohash = !empty($sub->photo_hash) ? (string)$sub->photo_hash : 'NONE';
            $code = strtoupper(trim((string)$sub->checkin_code));
            $lat = (string)$sub->gps_lat;
            $lng = (string)$sub->gps_lng;
            $ts = (int)$sub->checkin_time;
            $chainhash = hash('sha256', $prevhash . '|' . (int)$sub->userid . '|' . $code . '|' . $lat . '|' . $lng . '|' . $photohash . '|' . $ts);

            $sub->photo_hash = $photohash;
            $sub->prev_hash  = $prevhash;
            $sub->chain_hash = $chainhash;
            $DB->update_record('fieldpractice_sub', $sub);
            $prevhash = $chainhash;
        }

        upgrade_mod_savepoint(true, 2026112801, 'fieldpractice');
    }

    return true;
}
