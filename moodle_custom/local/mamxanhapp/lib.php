<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Check whether current active language is English.
 */
function local_mamxanhapp_is_en(): bool {
    global $SESSION;
    $req = optional_param('lang', '', PARAM_ALPHA);
    if ($req === 'en') {
        return true;
    }
    if ($req === 'vi') {
        return false;
    }
    if (isset($SESSION) && !empty($SESSION->lang)) {
        return strpos((string)$SESSION->lang, 'en') === 0;
    }
    return strpos(current_language(), 'en') === 0;
}

/**
 * Bilingual instant translation helper (VI / EN).
 */
function local_mamxanhapp_t(string $vi, string $en): string {
    return local_mamxanhapp_is_en() ? $en : $vi;
}

/**
 * Handle ?lang=vi or ?lang=en sticky session switch cleanly on any custom page.
 */
function local_mamxanhapp_handle_lang_switch(): void {
    global $SESSION;
    $req = optional_param('lang', '', PARAM_ALPHA);
    if ($req === 'vi' || $req === 'en') {
        $SESSION->lang = $req;
    }
}

/**
 * Classify user into 'admin', 'cbkt', or 'farmer'.
 */
function local_mamxanhapp_user_role_type(int $userid = 0): string {
    global $USER;
    if ($userid <= 0) {
        $userid = (int)$USER->id;
    }
    if ($userid <= 0 || isguestuser($userid)) {
        return 'guest';
    }
    if (is_siteadmin($userid)) {
        return 'admin';
    }
    $syscontext = \context_system::instance();
    if (has_capability('local/mamxanhapp:manage', $syscontext, $userid)) {
        return 'cbkt';
    }
    return 'farmer';
}

/**
 * Render an HTTP 403 Forbidden response with bilingual UI and exit cleanly.
 */
function local_mamxanhapp_send_403_and_exit(string $msgvi = '', string $msgen = ''): void {
    global $OUTPUT, $PAGE;
    static $rendering403 = false;

    if (!headers_sent()) {
        header('HTTP/1.1 403 Forbidden');
        http_response_code(403);
    }

    $title = local_mamxanhapp_t('403 - Truy cập bị từ chối', '403 - Access Forbidden');
    $roletype = local_mamxanhapp_user_role_type();
    $homeurl = ($roletype === 'cbkt' || $roletype === 'admin')
        ? new \moodle_url('/local/mamxanhapp/manage.php')
        : new \moodle_url('/local/mamxanhapp/index.php');

    $defaultvi = 'Tài khoản của bạn không có quyền truy cập chức năng này theo quy định phân quyền 3 cấp Mầm Xanh LMS.';
    $defaulten = 'Your account role is not authorized to access this resource under Mam Xanh 3-tier RBAC policy.';
    $desc = local_mamxanhapp_t($msgvi ?: $defaultvi, $msgen ?: $defaulten);
    $btnlabel = local_mamxanhapp_t('← Quay lại Bảng điều khiển của bạn', '← Return to Your Dashboard');

    $cardhtml = '<div class="mx-forbidden-card" style="max-width:640px;margin:2rem auto;background:#FFF5F5;border:3px solid #C62828;border-radius:24px;padding:2rem;text-align:center;">'
        . '<div style="font-size:3.2rem;line-height:1;margin-bottom:0.75rem;">403</div>'
        . '<h2 style="color:#B71C1C;font-weight:800;margin-bottom:0.75rem;">' . s($title) . '</h2>'
        . '<p style="font-size:1.05rem;color:#3E2723;margin-bottom:1.5rem;">' . s($desc) . '</p>'
        . '<a href="' . $homeurl->out(false) . '" class="btn btn-success btn-lg" style="min-height:48px;border-radius:14px;font-weight:700;background:#234E3E;border-color:#234E3E;">' . s($btnlabel) . '</a>'
        . '</div>';

    // Guard against re-entrant calls or calls after page header has already started printing.
    if ($rendering403 || (isset($PAGE) && $PAGE->state >= \moodle_page::STATE_PRINTING_HEADER)) {
        echo $cardhtml;
        exit;
    }
    $rendering403 = true;

    if (!$PAGE->has_set_url()) {
        $PAGE->set_url(new \moodle_url('/local/mamxanhapp/index.php'));
    }
    $PAGE->set_context(\context_system::instance());
    $PAGE->set_pagelayout('base');
    $PAGE->set_title($title);
    $PAGE->set_heading($title);

    $lang = local_mamxanhapp_is_en() ? 'en' : 'vi';
    $brand = 'Mầm Xanh LMS 2.0';
    echo '<!DOCTYPE html><html lang="' . $lang . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . s($title . ' | ' . $brand) . '</title>'
        . '<style>'
        . 'body{margin:0;background:#F9FAF9;color:#1C2522;font-family:"Inter",-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;}'
        . '.mx-403-nav{background:#FFFFFF;border-bottom:1px solid #E6ECE9;height:58px;display:flex;align-items:center;justify-content:space-between;padding:0 24px;}'
        . '.mx-403-brand{font-weight:700;font-size:1.05rem;color:#1C2522;text-decoration:none;}'
        . '.mx-403-wrap{max-width:720px;margin:48px auto;padding:0 16px;}'
        . '.btn-403-back{display:inline-flex;align-items:center;justify-content:center;min-height:48px;padding:10px 24px;border-radius:14px;font-weight:700;background:#234E3E;color:#FFFFFF;text-decoration:none;border:1px solid #234E3E;}'
        . '.btn-403-back:hover{background:#1B3D30;color:#FFFFFF;}'
        . '</style></head><body>'
        . '<header class="mx-403-nav"><a class="mx-403-brand" href="' . $homeurl->out(false) . '">' . s($brand) . '</a></header>'
        . '<main id="region-main" class="mx-403-wrap">'
        . '<div class="mx-forbidden-card" style="max-width:640px;margin:2rem auto;background:#FFF5F5;border:3px solid #C62828;border-radius:24px;padding:2rem;text-align:center;">'
        . '<div style="font-size:3.2rem;line-height:1;margin-bottom:0.75rem;color:#B71C1C;font-weight:800;">403</div>'
        . '<h2 style="color:#B71C1C;font-weight:800;margin-bottom:0.75rem;">' . s($title) . '</h2>'
        . '<p style="font-size:1.05rem;color:#3E2723;margin-bottom:1.5rem;line-height:1.6;">' . s($desc) . '</p>'
        . '<a href="' . $homeurl->out(false) . '" class="btn btn-success btn-lg btn-403-back" style="min-height:48px;border-radius:14px;font-weight:700;background:#234E3E;border-color:#234E3E;">' . s($btnlabel) . '</a>'
        . '</div></main></body></html>';
    exit;
}

/**
 * Enforce capability or respond with HTTP 403 Forbidden.
 */
function local_mamxanhapp_require_capability_or_403(string $capability, \context $context, string $msgvi = '', string $msgen = ''): void {
    if (!is_siteadmin() && !has_capability($capability, $context)) {
        local_mamxanhapp_send_403_and_exit($msgvi, $msgen);
    }
}

/**
 * Enforce Site Admin or respond with HTTP 403 Forbidden.
 */
function local_mamxanhapp_require_admin_or_403(string $msgvi = '', string $msgen = ''): void {
    if (!is_siteadmin()) {
        local_mamxanhapp_send_403_and_exit(
            $msgvi ?: 'Trang Kiểm toán Hạ tầng Hệ thống chỉ dành riêng cho Quản trị viên cấp cao (Admin).',
            $msgen ?: 'System Infrastructure Audit is restricted exclusively to System Administrators.'
        );
    }
}

/**
 * Early Moodle hook invoked inside require_login() before core pages throw 404 nopermissions exceptions.
 */
function local_mamxanhapp_after_require_login(): void {
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    if (isloggedin() && !isguestuser()) {
        $roletype = local_mamxanhapp_user_role_type();
        $iscbktadmin = ($roletype === 'cbkt' || $roletype === 'admin' || is_siteadmin());
        if (!$iscbktadmin && ($script === '/user/index.php' || $script === '/grade/report/grader/index.php')) {
            local_mamxanhapp_send_403_and_exit(
                'Theo quy định bảo mật thông tin học viên, tài khoản Nông hộ không được phép truy cập danh sách thành viên hoặc sổ chấm điểm của khóa học.',
                'Under learner privacy & RBAC policy, Farmer accounts are not permitted to access the course participants list or instructor grader report.'
            );
        }
    }
}

/**
 * Micro-climate weather & agricultural spraying/irrigation advisory data by region.
 */
function local_mamxanhapp_weather_data(string $region = 'Lâm Đồng'): array {
    $en = local_mamxanhapp_is_en();
    $catalog = [
        'Lâm Đồng' => [
            'region'     => $en ? 'Lam Dong Highlands (Da Lat - Don Duong)' : 'Lâm Đồng (Đà Lạt - Đơn Dương)',
            'temp'       => '21°C',
            'humidity'   => '84%',
            'wind'       => '6 km/h',
            'vpd'        => '0.78 kPa',
            'uv'         => '5 (TB / Mod)',
            'rain_prob'  => '35%',
            'status'     => 'warning',
            'badge'      => $en ? 'Morning Mist Alert' : 'Cảnh báo Sương mù Sáng sớm',
            'advice'     => $en
                ? 'High humidity (84%). Open greenhouse roof vents at 07:30, drip irrigate EC 1.6 at 08:30–10:30, avoid late-afternoon foliar spray to prevent Downy Mildew & Rust.'
                : 'Ẩm độ cao (84%). Mở cửa thông gió nhà màng lúc 07:30, tưới nhỏ giọt EC 1.6 khung 08:30–10:30, tuyệt đối không phun ướt lá sau 15:30 để ngừa nấm Sương mai & Gỉ sắt.',
            'window'     => '08:00 – 10:30',
        ],
        'Đắk Lắk' => [
            'region'     => $en ? 'Dak Lak Central Highlands (Krong Pac - Buon Ma Thuot)' : 'Đắk Lắk (Krông Pắc - Buôn Ma Thuột)',
            'temp'       => '29°C',
            'humidity'   => '66%',
            'wind'       => '9 km/h',
            'vpd'        => '1.35 kPa',
            'uv'         => '8 (Cao / High)',
            'rain_prob'  => '15%',
            'status'     => 'optimal',
            'badge'      => $en ? 'Golden Bio-Spray Window' : 'Cửa sổ Vàng Phun Sinh học',
            'advice'     => $en
                ? 'Gentle wind (9 km/h), optimal VPD 1.35 kPa. Ideal window 06:30–09:00 for biological IPM (Trichoderma / Metarhizium) on Durian & Coffee.'
                : 'Gió nhẹ (9 km/h), VPD tối ưu 1.35 kPa. Rất thuận lợi phun chế phẩm sinh học IPM (Trichoderma / Nấm xanh) cho Sầu riêng khung 06:30–09:00 sáng.',
            'window'     => '06:30 – 09:00 & 16:00 – 17:30',
        ],
        'Đồng Nai' => [
            'region'     => $en ? 'Dong Nai Southeast (Long Khanh - Xuan Loc)' : 'Đồng Nai (Long Khánh - Xuân Lộc)',
            'temp'       => '33°C',
            'humidity'   => '58%',
            'wind'       => '12 km/h',
            'vpd'        => '1.85 kPa',
            'uv'         => '10 (Rất cao / Extreme)',
            'rain_prob'  => '10%',
            'status'     => 'hot',
            'badge'      => $en ? 'Midday Heat & High UV' : 'Cảnh báo Nắng gắt & Bốc hơi cao',
            'advice'     => $en
                ? 'High midday heat (33°C, UV 10). Split drip irrigation into 3 short pulses (+15% water volume, lower EC by 0.2 mS/cm) to prevent blossom-end rot & tipburn.'
                : 'Nắng gắt giữa trưa (33°C, UV 10). Chia tưới nhỏ giọt thành 3 chu kỳ ngắn (+15% lượng nước, giảm EC 0.2 mS/cm) để chống cháy chóp lá và thối đít trái thiếu Canxi.',
            'window'     => '06:00 – 08:30',
        ],
    ];

    if (isset($catalog[$region])) {
        return $catalog[$region];
    }
    return $catalog['Lâm Đồng'];
}

/**
 * Extend Moodle global navigation with Mam Xanh AgTech shortcuts.
 */
function local_mamxanhapp_extend_navigation(\global_navigation $nav): void {
    if (!isloggedin() || isguestuser()) {
        return;
    }
    $roletype = local_mamxanhapp_user_role_type();
    if ($roletype === 'cbkt' || $roletype === 'admin') {
        $node = $nav->add(
            local_mamxanhapp_t('Quản lý & Báo cáo CBKT', 'Instructor Analytics'),
            new \moodle_url('/local/mamxanhapp/manage.php'),
            \navigation_node::TYPE_CUSTOM,
            null,
            'mamxanh_manage'
        );
        $node->showinflatnavigation = true;
    }

    $farmernode = $nav->add(
        local_mamxanhapp_t('Bảng điều khiển Nông dân', 'Farmer Dashboard'),
        new \moodle_url('/local/mamxanhapp/index.php'),
        \navigation_node::TYPE_CUSTOM,
        null,
        'mamxanh_farmer'
    );
    $farmernode->showinflatnavigation = true;

    $calcnode = $nav->add(
        local_mamxanhapp_t('Công cụ Pha phân & Thời tiết', 'AgTech Calculator'),
        new \moodle_url('/local/mamxanhapp/calculator.php'),
        \navigation_node::TYPE_CUSTOM,
        null,
        'mamxanh_calc'
    );
    $calcnode->showinflatnavigation = true;
}

/**
 * Return absolute path to the persistent Cloud Retry Queue file in Moodledata.
 */
function local_mamxanh_sync_queue_path(): string {
    global $CFG;
    return rtrim((string)$CFG->dataroot, '/\\') . '/mamxanh_sync_queue.json';
}

/**
 * Normalize all string fields in a payload array to UTF-8 NFC (Normalizer::FORM_C).
 */
function local_mamxanh_normalize_payload_nfc(array $payload): array {
    $clean = [];
    foreach ($payload as $k => $v) {
        if (is_string($v) && class_exists('\Normalizer')) {
            $norm = \Normalizer::normalize($v, \Normalizer::FORM_C);
            $clean[$k] = ($norm !== false) ? $norm : $v;
        } else {
            $clean[$k] = $v;
        }
    }
    return $clean;
}

/**
 * Compute deterministic deduplication key for a Supabase sync queue item.
 */
function local_mamxanh_build_dedup_key(string $table, array $cleanpayload, string $onconflict = '', string $customkey = ''): string {
    if ($customkey !== '') {
        return $customkey;
    }
    if ($onconflict !== '' && isset($cleanpayload[$onconflict]) && (string)$cleanpayload[$onconflict] !== '') {
        return $table . ':' . (string)$cleanpayload[$onconflict];
    }
    $raw = json_encode($cleanpayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $table . ':' . sha1((string)$raw);
}

/**
 * Atomically append or update a failed/offline cloud sync record in $CFG->dataroot/mamxanh_sync_queue.json.
 */
function local_mamxanh_enqueue_cloud_sync(
    string $table,
    array $cleanpayload,
    string $onconflict = '',
    string $reason = '',
    string $dedupkey = ''
): bool {
    $qpath = local_mamxanh_sync_queue_path();
    $key = local_mamxanh_build_dedup_key($table, $cleanpayload, $onconflict, $dedupkey);

    $fp = @fopen($qpath, 'c+');
    if ($fp === false) {
        @error_log('local_mamxanh_enqueue_cloud_sync: cannot open queue file ' . $qpath);
        return false;
    }

    if (!@flock($fp, LOCK_EX)) {
        fclose($fp);
        return false;
    }

    $raw = stream_get_contents($fp);
    $queue = [];
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $queue = $decoded;
        }
    }

    $nowiso = gmdate('c');
    $prev = isset($queue[$key]) && is_array($queue[$key]) ? $queue[$key] : null;
    $queue[$key] = [
        'key'         => $key,
        'table'       => $table,
        'on_conflict' => $onconflict,
        'payload'     => $cleanpayload,
        'queued_at'   => $prev['queued_at'] ?? $nowiso,
        'updated_at'  => $nowiso,
        'attempts'    => (int)($prev['attempts'] ?? 0) + 1,
        'last_error'  => $reason,
    ];

    if (count($queue) > 2000) {
        $queue = array_slice($queue, -2000, null, true);
    }

    $encoded = json_encode($queue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    ftruncate($fp, 0);
    rewind($fp);
    if ($encoded !== false) {
        fwrite($fp, $encoded);
    }
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    @chmod($qpath, 0666);

    return true;
}

/**
 * Remove synced keys atomically from $CFG->dataroot/mamxanh_sync_queue.json (and optionally update failed attempt metadata).
 */
function local_mamxanh_update_sync_queue_after_run(array $succeededkeys, array $failedupdates = []): void {
    $qpath = local_mamxanh_sync_queue_path();
    if (!file_exists($qpath)) {
        return;
    }
    $fp = @fopen($qpath, 'c+');
    if ($fp === false) {
        return;
    }
    if (!@flock($fp, LOCK_EX)) {
        fclose($fp);
        return;
    }

    $raw = stream_get_contents($fp);
    $queue = [];
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $queue = $decoded;
        }
    }

    foreach ($succeededkeys as $skey) {
        unset($queue[$skey]);
    }
    foreach ($failedupdates as $fkey => $fmeta) {
        if (isset($queue[$fkey]) && is_array($queue[$fkey])) {
            $queue[$fkey]['attempts'] = (int)($queue[$fkey]['attempts'] ?? 1) + 1;
            $queue[$fkey]['last_retry_at'] = gmdate('c');
            $queue[$fkey]['last_error'] = (string)$fmeta;
        }
    }

    $encoded = json_encode($queue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    ftruncate($fp, 0);
    rewind($fp);
    if ($encoded !== false) {
        fwrite($fp, $encoded);
    }
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    @chmod($qpath, 0666);
}

/**
 * Execute a single PostgREST UPSERT request against Supabase with Prefer: resolution=merge-duplicates.
 */
function local_mamxanh_post_supabase_rest(
    string $sburl,
    string $sbkey,
    string $table,
    array $cleanpayload,
    string $onconflict = '',
    int $timeoutsec = 2
): array {
    $endpoint = rtrim($sburl, '/') . '/rest/v1/' . rawurlencode($table);
    if ($onconflict !== '') {
        $endpoint .= '?on_conflict=' . rawurlencode($onconflict);
    }

    $body = json_encode($cleanpayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($body === false || !function_exists('curl_init')) {
        return ['ok' => false, 'errno' => -1, 'httpcode' => 0];
    }

    $ch = curl_init($endpoint);
    if ($ch === false) {
        return ['ok' => false, 'errno' => -2, 'httpcode' => 0];
    }

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => min(2, max(1, $timeoutsec)),
        CURLOPT_TIMEOUT        => max(2, $timeoutsec),
        CURLOPT_HTTPHEADER     => [
            'apikey: ' . $sbkey,
            'Authorization: Bearer ' . $sbkey,
            'Content-Type: application/json; charset=utf-8',
            'Prefer: resolution=merge-duplicates,return=minimal',
        ],
    ]);
    @curl_exec($ch);
    $errno = curl_errno($ch);
    $httpcode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $ok = ($errno === 0 && $httpcode >= 200 && $httpcode < 300);
    return ['ok' => $ok, 'errno' => $errno, 'httpcode' => $httpcode];
}

/**
 * Hybrid Cloud Sync Bridge (Real-time 2s non-blocking push + Persistent Retry Queue fallback).
 * If network is unreachable, credentials are not yet configured, or HTTP != 2xx,
 * persists the normalized record into $CFG->dataroot/mamxanh_sync_queue.json for moodle_cron retry.
 */
function local_mamxanh_sync_to_cloud(string $table, array $payload, string $onconflict = '', string $dedupkey = ''): bool {
    global $CFG;

    try {
        $allowedtables = ['mamxanh_certificates', 'agriops_batches', 'agriops_logs'];
        if (!in_array($table, $allowedtables, true)) {
            return false;
        }

        $cleanpayload = local_mamxanh_normalize_payload_nfc($payload);
        $key = local_mamxanh_build_dedup_key($table, $cleanpayload, $onconflict, $dedupkey);

        $sburl = trim((string)(getenv('MAMXANH_SUPABASE_URL') ?: ($CFG->mamxanh_supabase_url ?? '')));
        $sbkey = trim((string)(getenv('MAMXANH_SUPABASE_KEY') ?: ($CFG->mamxanh_supabase_key ?? '')));
        if ($sburl === '' || $sbkey === '') {
            local_mamxanh_enqueue_cloud_sync($table, $cleanpayload, $onconflict, 'missing_supabase_env', $key);
            return false;
        }

        $res = local_mamxanh_post_supabase_rest($sburl, $sbkey, $table, $cleanpayload, $onconflict, 2);
        if (!$res['ok']) {
            $reason = "errno={$res['errno']},http={$res['httpcode']}";
            @error_log("local_mamxanh_sync_to_cloud({$table}) queued for retry ({$reason})");
            local_mamxanh_enqueue_cloud_sync($table, $cleanpayload, $onconflict, $reason, $key);
            return false;
        }

        // Clean up any prior queued copy of this record upon real-time success.
        local_mamxanh_update_sync_queue_after_run([$key]);
        return true;
    } catch (\Throwable $e) {
        @error_log('local_mamxanh_sync_to_cloud exception: ' . $e->getMessage());
        return false;
    }
}

/**
 * Drain pending records from $CFG->dataroot/mamxanh_sync_queue.json and push to Supabase via UPSERT
 * (Prefer: resolution=merge-duplicates). Invoked every 5 minutes by moodle_cron Scheduled Task.
 */
function local_mamxanh_process_sync_queue(int $batchlimit = 100): array {
    global $CFG;

    $qpath = local_mamxanh_sync_queue_path();
    if (!file_exists($qpath)) {
        return ['queued' => 0, 'synced' => 0, 'remaining' => 0, 'skipped_no_creds' => false];
    }

    $raw = @file_get_contents($qpath);
    if (!is_string($raw) || trim($raw) === '') {
        return ['queued' => 0, 'synced' => 0, 'remaining' => 0, 'skipped_no_creds' => false];
    }

    $queue = json_decode($raw, true);
    if (!is_array($queue) || empty($queue)) {
        return ['queued' => 0, 'synced' => 0, 'remaining' => 0, 'skipped_no_creds' => false];
    }

    $totalqueued = count($queue);
    $sburl = trim((string)(getenv('MAMXANH_SUPABASE_URL') ?: ($CFG->mamxanh_supabase_url ?? '')));
    $sbkey = trim((string)(getenv('MAMXANH_SUPABASE_KEY') ?: ($CFG->mamxanh_supabase_key ?? '')));
    if ($sburl === '' || $sbkey === '') {
        return ['queued' => $totalqueued, 'synced' => 0, 'remaining' => $totalqueued, 'skipped_no_creds' => true];
    }

    $allowedtables = ['mamxanh_certificates', 'agriops_batches', 'agriops_logs'];
    $succeeded = [];
    $failed = [];
    $processed = 0;

    foreach ($queue as $key => $item) {
        if ($processed >= $batchlimit) {
            break;
        }
        $processed++;

        $table = (string)($item['table'] ?? '');
        $payload = is_array($item['payload'] ?? null) ? $item['payload'] : [];
        $onconflict = (string)($item['on_conflict'] ?? '');

        if (!in_array($table, $allowedtables, true) || empty($payload)) {
            $succeeded[] = (string)$key;
            continue;
        }

        $cleanpayload = local_mamxanh_normalize_payload_nfc($payload);
        $res = local_mamxanh_post_supabase_rest($sburl, $sbkey, $table, $cleanpayload, $onconflict, 5);
        if ($res['ok']) {
            $succeeded[] = (string)$key;
        } else {
            $failed[(string)$key] = "errno={$res['errno']},http={$res['httpcode']}";
        }
    }

    if (!empty($succeeded) || !empty($failed)) {
        local_mamxanh_update_sync_queue_after_run($succeeded, $failed);
    }

    $remaining = max(0, $totalqueued - count($succeeded));
    return [
        'queued'           => $totalqueued,
        'synced'           => count($succeeded),
        'remaining'        => $remaining,
        'skipped_no_creds' => false,
    ];
}
