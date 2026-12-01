<?php
namespace local_mamxanhapp\task;

defined('MOODLE_INTERNAL') || die();

/**
 * Scheduled task (every 5 minutes via moodle_cron) that drains $CFG->dataroot/mamxanh_sync_queue.json
 * and upserts pending VietGAP batches, diary logs, and HMAC certificates to Supabase PostgreSQL.
 */
class sync_supabase_queue_task extends \core\task\scheduled_task {

    /**
     * Get descriptive task name for Moodle Scheduled Tasks UI.
     */
    public function get_name(): string {
        return get_string('task_sync_supabase_queue', 'local_mamxanhapp');
    }

    /**
     * Process pending items in mamxanh_sync_queue.json using Prefer: resolution=merge-duplicates.
     */
    public function execute(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/mamxanhapp/lib.php');

        $stats = local_mamxanh_process_sync_queue(100);
        if ($stats['queued'] === 0) {
            mtrace('[local_mamxanhapp] Supabase retry queue is empty (0 pending records).');
            return;
        }
        if (!empty($stats['skipped_no_creds'])) {
            mtrace('[local_mamxanhapp] Supabase credentials not configured; keeping ' . $stats['remaining'] . ' queued record(s) for later retry.');
            return;
        }
        mtrace(sprintf(
            '[local_mamxanhapp] Processed Supabase retry queue: synced=%d, remaining=%d (total_before=%d).',
            $stats['synced'],
            $stats['remaining'],
            $stats['queued']
        ));
    }
}
