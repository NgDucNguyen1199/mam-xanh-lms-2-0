<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_once($CFG->dirroot . '/local/mamxanhapp/lib.php');
require_once($CFG->libdir . '/completionlib.php');

local_mamxanhapp_handle_lang_switch();

$id = required_param('id', PARAM_INT); // Course Module ID
$qtoken = optional_param('qtoken', '', PARAM_ALPHANUM);

$cm = get_coursemodule_from_id('fieldpractice', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$fp = $DB->get_record('fieldpractice', ['id' => $cm->instance], '*', MUST_EXIST);

require_course_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/fieldpractice:view', $context);

$completion = new completion_info($course);
$completion->set_module_viewed($cm);

$userid = (int)$USER->id;
$cangrade = is_siteadmin() || has_capability('mod/fieldpractice:grade', $context);
$currenttoken = fieldpractice_rotating_token($fp, 0);
$msg = '';
$msgtype = 'success';
$gpswarning = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && optional_param('action', '', PARAM_ALPHA) === 'checkin') {
    require_sesskey();
    $codeinput = trim(required_param('checkin_code', PARAM_ALPHANUM));
    $lat = trim(optional_param('gps_lat', '', PARAM_TEXT));
    $lng = trim(optional_param('gps_lng', '', PARAM_TEXT));
    $gpsverified = optional_param('gps_verified', 0, PARAM_INT);
    $rawacc = trim(optional_param('gps_accuracy', '', PARAM_TEXT));
    $note = trim(optional_param('checkin_note', '', PARAM_TEXT));
    if (class_exists('\Normalizer')) {
        $normnote = \Normalizer::normalize($note, \Normalizer::FORM_C);
        if ($normnote !== false) {
            $note = $normnote;
        }
    }

    $gpsaccuracy = ($rawacc !== '' && is_numeric($rawacc) && (float)$rawacc >= 0.0)
        ? round((float)$rawacc, 2)
        : null;

    if ($gpsaccuracy !== null && $gpsaccuracy > 200.0) {
        $gpswarning = local_mamxanhapp_t(
            'Cảnh báo độ chính xác GPS kém: Sai số tín hiệu hiện tại ±' . number_format($gpsaccuracy, 1) . 'm (vượt ngưỡng khuyến nghị 200m). Vui lòng đứng ở khu vực thoáng ngoài cửa nhà màng để tăng độ tin cậy định vị.',
            'Low GPS accuracy warning: Current positioning error is ±' . number_format($gpsaccuracy, 1) . 'm (exceeds the 200m recommended threshold).'
        );
    }

    $phototmp = '';
    $photohash = 'NONE';
    $photofilename = '';
    $photoinvalid = false;
    if (!empty($_FILES['field_photo']['error']) && (int)$_FILES['field_photo']['error'] !== UPLOAD_ERR_NO_FILE && (int)$_FILES['field_photo']['error'] !== UPLOAD_ERR_OK) {
        $photoinvalid = true;
    } else if (!empty($_FILES['field_photo']['tmp_name']) && is_uploaded_file($_FILES['field_photo']['tmp_name']) && (int)($_FILES['field_photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $imginfo = @getimagesize($_FILES['field_photo']['tmp_name']);
        $allowedmimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!$imginfo || !in_array($imginfo['mime'] ?? '', $allowedmimes, true) || (int)$_FILES['field_photo']['size'] > 10 * 1024 * 1024) {
            $photoinvalid = true;
        } else {
            $phototmp = $_FILES['field_photo']['tmp_name'];
            $photohash = hash_file('sha256', $phototmp) ?: 'NONE';
            $orig = clean_param($_FILES['field_photo']['name'] ?? 'field_photo.jpg', PARAM_FILE);
            $photofilename = $orig !== '' ? $orig : ('field_' . time() . '.jpg');
        }
    }

    $existing = $DB->get_record('fieldpractice_sub', ['fieldpracticeid' => $fp->id, 'userid' => $userid]);
    $latvalid = is_numeric($lat) && (float)$lat >= -90.0 && (float)$lat <= 90.0;
    $lngvalid = is_numeric($lng) && (float)$lng >= -180.0 && (float)$lng <= 180.0;
    $targetlat = (float)$fp->target_lat;
    $targetlng = (float)$fp->target_lng;
    $distmeters = ($latvalid && $lngvalid)
        ? fieldpractice_haversine_meters($targetlat, $targetlng, (float)$lat, (float)$lng)
        : 999999.0;

    if ($existing) {
        if ((int)$existing->graded_time > 0 || $existing->total_grade !== null) {
            $msg = local_mamxanhapp_t(
                'Hồ sơ thực hành của bạn đã được Cán bộ kỹ thuật chấm điểm Rubric và khóa bảo mật. Không thể ghi đè điểm danh.',
                'Your field practice submission has already been graded and locked. Overwriting check-in is not permitted.'
            );
        } else {
            $msg = local_mamxanhapp_t(
                'Bạn đã hoàn tất điểm danh ca thực hành này lúc ' . date('H:i d/m/Y', (int)$existing->checkin_time) . '. Hệ thống không cho phép ghi đè bản ghi đã nộp.',
                'You have already checked in for this field practice session. Duplicate check-in overwrite is blocked.'
            );
        }
        $msgtype = 'danger';
    } else if ($photoinvalid) {
        $msg = local_mamxanhapp_t(
            'Ảnh chụp hiện trường không hợp lệ (chỉ hỗ trợ định dạng JPEG, PNG, WebP, GIF tối đa 10MB).',
            'Invalid field photo file (only JPEG, PNG, WebP, or GIF up to 10MB are accepted).'
        );
        $msgtype = 'danger';
    } else if (!fieldpractice_validate_token($fp, $codeinput)) {
        $msg = local_mamxanhapp_t('Mã QR điểm danh đã hết hạn hoặc không khớp. Vui lòng quét mã mới trên màn hình Cán bộ kỹ thuật.', 'Rotating QR code expired or invalid. Please scan the active garden QR code from the Instructor.');
        $msgtype = 'danger';
    } else if (!$cangrade && ($gpsverified !== 1 || $lat === '' || $lng === '')) {
        $msg = local_mamxanhapp_t('Vui lòng bấm nút "Định vị GPS Vườn" để lấy tọa độ thực tế trước khi xác nhận điểm danh.', 'Please click "Locate Garden GPS" to verify your live location before checking in.');
        $msgtype = 'danger';
    } else if (!$latvalid || !$lngvalid) {
        $msg = local_mamxanhapp_t('Tọa độ GPS không hợp lệ. Vui lòng bật định vị GPS thực tế tại vườn.', 'Invalid GPS coordinates. Please enable real device location at the garden.');
        $msgtype = 'danger';
    } else if ($distmeters > 500.0) {
        $msg = local_mamxanhapp_t(
            'Từ chối điểm danh: Vị trí GPS của bạn cách tâm nhà màng thực hành ' . number_format($distmeters, 0) . 'm (vượt quá bán kính Geofence cho phép 500m quanh ' . $fp->location_name . ').',
            'Check-in rejected: Your GPS position is ' . number_format($distmeters, 0) . 'm away from the practice station (exceeds the 500m Geofence radius).'
        );
        $msgtype = 'danger';
    } else {
        $now = time();
        $cleancode = strtoupper($codeinput);
        $fmtlat = number_format((float)$lat, 6, '.', '');
        $fmtlng = number_format((float)$lng, 6, '.', '');
        $prevhash = fieldpractice_get_latest_chain_hash();
        $chainhash = fieldpractice_compute_chain_hash($prevhash, $userid, $cleancode, $fmtlat, $fmtlng, $photohash, $now);

        $subid = (int)$DB->insert_record('fieldpractice_sub', (object)[
            'fieldpracticeid' => $fp->id,
            'userid'          => $userid,
            'checkin_code'    => $cleancode,
            'gps_lat'         => $fmtlat,
            'gps_lng'         => $fmtlng,
            'gps_accuracy'    => $gpsaccuracy,
            'photo_hash'      => $photohash,
            'prev_hash'       => $prevhash,
            'chain_hash'      => $chainhash,
            'checkin_note'    => $note,
            'checkin_time'    => $now,
            'crit_prep'       => 0,
            'crit_tech'       => 0,
            'crit_biosafe'    => 0,
            'crit_quality'    => 0,
            'total_grade'     => null,
            'feedback'        => '',
            'graderid'        => 0,
            'graded_time'     => 0,
        ]);

        if ($phototmp !== '' && $subid > 0) {
            $fs = get_file_storage();
            $fs->delete_area_files($context->id, 'mod_fieldpractice', 'checkinphoto', $subid);
            $fs->create_file_from_pathname([
                'contextid' => $context->id,
                'component' => 'mod_fieldpractice',
                'filearea'  => 'checkinphoto',
                'itemid'    => $subid,
                'filepath'  => '/',
                'filename'  => $photofilename,
                'userid'    => $userid,
            ], $phototmp);
        }

        $msg = local_mamxanhapp_t(
            'Đã điểm danh Thực hành Tại vườn kèm chuỗi băm SHA-256 thành công (Khoảng cách tới tâm vườn: ' . number_format($distmeters, 1) . 'm)!',
            'Garden QR & GPS attendance recorded onto local SHA-256 Hash Chain (Distance to station center: ' . number_format($distmeters, 1) . 'm)!'
        );
    }
}

$mysub = $DB->get_record('fieldpractice_sub', ['fieldpracticeid' => $fp->id, 'userid' => $userid]);
if ($gpswarning === '' && $mysub && $mysub->gps_accuracy !== null && (float)$mysub->gps_accuracy > 200.0) {
    $gpswarning = local_mamxanhapp_t(
        'Cảnh báo độ chính xác GPS kém: Bản ghi điểm danh có sai số định vị ±' . number_format((float)$mysub->gps_accuracy, 1) . 'm (> 200m).',
        'Low GPS accuracy warning: Recorded check-in has a positioning error of ±' . number_format((float)$mysub->gps_accuracy, 1) . 'm (> 200m).'
    );
}
$myphotourl = $mysub ? fieldpractice_get_photo_url($context, (int)$mysub->id) : null;
$chainstatus = fieldpractice_verify_hash_chain();

$PAGE->set_url('/mod/fieldpractice/view.php', ['id' => $cm->id]);
$PAGE->set_context($context);
$PAGE->set_title(format_string($fp->name, true, ['escape' => false]));
$PAGE->set_heading(format_string($course->fullname, true, ['escape' => false]));

$courseurl = (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
$gradeurl = (new moodle_url('/mod/fieldpractice/grade.php', ['id' => $cm->id]))->out(false);
$checkinqrurl = (new moodle_url('/mod/fieldpractice/view.php', ['id' => $cm->id, 'qtoken' => $currenttoken]))->out(false);
$qrsvg = \local_mamxanhapp\qr_helper::render_svg($checkinqrurl, 150, '#234E3E');

echo $OUTPUT->header();
?>

<div class="mx-fieldpractice-view">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:10px;">
        <a href="<?php echo $courseurl; ?>" class="btn btn-secondary">
            <?php echo s(local_mamxanhapp_t('← Quay lại khóa học', '← Back to Course')); ?>
        </a>
        <?php if ($cangrade): ?>
        <a href="<?php echo $gradeurl; ?>" class="btn btn-primary" style="background:#234E3E;border-color:#234E3E;">
            <?php echo s(local_mamxanhapp_t('Mở Bảng Chấm điểm Rubric 4 Tiêu chí (CBKT)', 'Open 4-Criteria Rubric Grading (Instructor)')); ?>
        </a>
        <?php endif; ?>
    </div>

    <?php if ($msg !== ''): ?>
    <div class="alert alert-<?php echo $msgtype; ?>" style="border-radius:10px;font-weight:600;">
        <?php echo s($msg); ?>
    </div>
    <?php endif; ?>

    <?php if ($gpswarning !== ''): ?>
    <div class="alert alert-warning" style="border-radius:10px;font-weight:600;background:#FFF8E1;color:#B45309;border:1px solid #B45309;">
        <?php echo s($gpswarning); ?>
    </div>
    <?php endif; ?>

    <!-- Activity Intro & Station Info -->
    <div style="background:#FFF;border:1px solid #E6ECE9;border-radius:16px;padding:24px;margin-bottom:20px;">
        <span style="display:inline-block;background:#EAF2EE;color:#234E3E;padding:5px 14px;border-radius:999px;font-weight:700;font-size:0.84rem;margin-bottom:8px;">
            <?php echo s($fp->location_name . ' (' . $fp->target_lat . ', ' . $fp->target_lng . ')'); ?>
        </span>
        <h3 style="color:#234E3E;font-weight:700;margin-bottom:10px;"><?php echo format_string($fp->name); ?></h3>
        <?php if (!empty($fp->intro)): ?>
        <div class="mx-lesson-content" style="line-height:1.65;color:#263238;">
            <?php echo format_module_intro('fieldpractice', $fp, $cm->id); ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="row">
        <!-- Rotating QR Check-in Station -->
        <div class="col-lg-6 mb-4">
            <div style="background:#FFF;border:1px solid #E6ECE9;border-radius:16px;padding:24px;height:100%;">
                <h4 style="color:#234E3E;font-weight:700;margin-bottom:12px;">
                    <?php echo s(local_mamxanhapp_t('Điểm danh Thực hành Bằng QR Xoay vòng & GPS', 'Rotating QR & GPS Garden Check-In')); ?>
                </h4>

                <?php if ($cangrade): ?>
                <div class="d-flex align-items-center mb-3" style="gap:16px;background:#F9FAF9;border:1px solid #E6ECE9;padding:14px;border-radius:12px;">
                    <div><?php echo $qrsvg; ?></div>
                    <div>
                        <div style="font-size:0.84rem;color:#52615B;font-weight:600;"><?php echo s(local_mamxanhapp_t('Mã QR phiên 5 phút hiện tại (Chỉ hiển thị cho CBKT):', 'Active 5-Min Rotating Code (Instructor View Only):')); ?></div>
                        <div style="font-size:1.65rem;font-weight:800;letter-spacing:0.12em;color:#234E3E;"><?php echo s($currenttoken); ?></div>
                        <div class="mt-1">
                            <span id="mx-qr-timer-badge" style="display:inline-block;background:#EAF2EE;color:#234E3E;border:1px solid #CFD9D4;padding:3px 10px;border-radius:999px;font-size:0.8rem;font-weight:700;font-variant-numeric:tabular-nums;">
                                <?php
                                $rem = 300 - (time() % 300);
                                echo s(local_mamxanhapp_t('Còn hiệu lực: ', 'Valid for: ') . sprintf('%02d:%02d', intdiv($rem, 60), $rem % 60));
                                ?>
                            </span>
                        </div>
                    </div>
                </div>
                <?php else: ?>
                <div class="mb-3" style="background:#F9FAF9;border:1px solid #E6ECE9;padding:12px 14px;border-radius:10px;font-size:0.88rem;color:#334155;">
                    <?php echo s(local_mamxanhapp_t(
                        'Hướng dẫn: Quét mã QR xoay vòng 5 phút trên màn hình của Cán bộ kỹ thuật tại vườn và bật định vị GPS (bán kính hợp lệ <= 500m quanh trạm thực nghiệm).',
                        'Instructions: Scan the 5-minute rotating QR code displayed by the Instructor at the garden and verify your GPS location (within 500m radius).'
                    )); ?>
                </div>
                <?php endif; ?>

                <form method="post" enctype="multipart/form-data" action="<?php echo (new moodle_url('/mod/fieldpractice/view.php', ['id' => $cm->id]))->out(false); ?>">
                    <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                    <input type="hidden" name="action" value="checkin">
                    <input type="hidden" id="id_gps_verified" name="gps_verified" value="<?php echo $cangrade ? '1' : '0'; ?>">
                    <input type="hidden" id="id_gps_accuracy" name="gps_accuracy" value="<?php echo ($mysub && $mysub->gps_accuracy !== null) ? s((string)$mysub->gps_accuracy) : ''; ?>">

                    <div class="mb-3">
                        <label class="form-label fw-bold" for="id_checkin_code"><?php echo s(local_mamxanhapp_t('Mã phiên điểm danh (6 ký tự)', 'Rotating Attendance Code')); ?></label>
                        <input type="text" id="id_checkin_code" name="checkin_code" class="form-control" required
                               placeholder="<?php echo s(local_mamxanhapp_t('Nhập mã QR 6 ký tự từ CBKT', 'Enter 6-char QR code from Instructor')); ?>"
                               value="<?php echo s($qtoken ?: ($mysub ? $mysub->checkin_code : ($cangrade ? $currenttoken : ''))); ?>"
                               <?php echo $mysub ? 'readonly' : ''; ?>
                               style="min-height:44px;border-radius:8px;font-weight:700;letter-spacing:0.08em;">
                    </div>

                    <div class="row align-items-end">
                        <div class="col-6 col-md-4 mb-3">
                            <label class="form-label fw-bold" for="id_fp_lat">GPS Lat</label>
                            <input type="text" id="id_fp_lat" name="gps_lat" class="form-control" required
                                   placeholder="<?php echo s(local_mamxanhapp_t('Chưa định vị', 'Not located')); ?>"
                                   value="<?php echo s($mysub ? $mysub->gps_lat : ($cangrade ? $fp->target_lat : '')); ?>"
                                   <?php echo ($mysub || !$cangrade) ? 'readonly' : ''; ?>
                                   style="min-height:44px;border-radius:8px;<?php echo (!$mysub && !$cangrade) ? 'background:#F4F6F5;' : ''; ?>">
                        </div>
                        <div class="col-6 col-md-4 mb-3">
                            <label class="form-label fw-bold" for="id_fp_lng">GPS Lng</label>
                            <input type="text" id="id_fp_lng" name="gps_lng" class="form-control" required
                                   placeholder="<?php echo s(local_mamxanhapp_t('Chưa định vị', 'Not located')); ?>"
                                   value="<?php echo s($mysub ? $mysub->gps_lng : ($cangrade ? $fp->target_lng : '')); ?>"
                                   <?php echo ($mysub || !$cangrade) ? 'readonly' : ''; ?>
                                   style="min-height:44px;border-radius:8px;<?php echo (!$mysub && !$cangrade) ? 'background:#F4F6F5;' : ''; ?>">
                        </div>
                        <div class="col-12 col-md-4 mb-3">
                            <button type="button" id="mx-locate-gps-btn" class="btn btn-secondary w-100" style="min-height:44px;"
                                    <?php echo $mysub ? 'disabled' : ''; ?>
                                    onclick="mxCaptureGardenGps(<?php echo (float)$fp->target_lat; ?>, <?php echo (float)$fp->target_lng; ?>)">
                                <?php echo s(local_mamxanhapp_t('Định vị GPS Vườn', 'Locate Garden GPS')); ?>
                            </button>
                        </div>
                    </div>
                    <div id="mx-fp-gps-dist" class="small fw-bold mb-3" style="color:<?php echo (!$mysub && !$cangrade) ? '#B45309' : '#234E3E'; ?>;">
                        <?php if (!$mysub && !$cangrade): ?>
                            <?php echo s(local_mamxanhapp_t('Bắt buộc bấm "Định vị GPS Vườn" (trong bán kính <= 500m) để mở khóa nút xác nhận điểm danh.', 'Click "Locate Garden GPS" (within 500m radius) to unlock the check-in button.')); ?>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold" for="id_field_photo">
                            <?php echo s(local_mamxanhapp_t('Ảnh chụp hiện trường thực tế (Camera trực tiếp)', 'Live Field Evidence Photo (Direct Camera)')); ?>
                        </label>
                        <input type="file" id="id_field_photo" name="field_photo" class="form-control"
                               accept="image/*" capture="environment"
                               <?php echo $mysub ? 'disabled' : ''; ?>
                               style="min-height:44px;border-radius:8px;padding-top:9px;">
                        <div class="form-text" style="color:#52615B;font-size:0.82rem;">
                            <?php echo s(local_mamxanhapp_t(
                                'Chụp trực tiếp thao tác tại vườn; hệ thống tự động tính mã băm ảnh SHA-256 gắn vào chuỗi khối cục bộ (Hash Chain).',
                                'Capture live field activity; SHA-256 file digest is cryptographically linked into the local Hash Chain.'
                            )); ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold" for="id_checkin_note"><?php echo s(local_mamxanhapp_t('Ghi chú ca thực hành / Lô thực nghiệm', 'Field Session Note')); ?></label>
                        <input type="text" id="id_checkin_note" name="checkin_note" class="form-control"
                               value="<?php echo s($mysub->checkin_note ?? 'Đã có mặt đầy đủ bảo hộ và dụng cụ đo pH/EC'); ?>"
                               <?php echo $mysub ? 'readonly' : ''; ?>
                               style="min-height:44px;border-radius:8px;">
                    </div>

                    <?php if ($mysub): ?>
                    <div class="p-3 rounded text-center fw-bold" style="background:#EAF2EE;color:#234E3E;border:1px solid #CFD9D4;">
                        <?php echo s(local_mamxanhapp_t(
                            'Đã ghi nhận & khóa bản ghi điểm danh lúc ' . date('H:i d/m/Y', (int)$mysub->checkin_time) . ' (Mã: ' . $mysub->checkin_code . ')',
                            'Check-in locked at ' . date('H:i d/m/Y', (int)$mysub->checkin_time) . ' (Code: ' . $mysub->checkin_code . ')'
                        )); ?>
                    </div>
                    <?php if (!empty($mysub->chain_hash)): ?>
                    <div class="mt-3 p-3" style="background:#F9FAF9;border:1px solid #E6ECE9;border-radius:10px;font-size:0.82rem;color:#1C2522;">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2" style="gap:6px;">
                            <strong style="color:#234E3E;">
                                <?php echo s(local_mamxanhapp_t('Bằng chứng Chuỗi băm Bất biến SHA-256 (Hash Chain)', 'Immutable SHA-256 Hash Chain Evidence')); ?>
                            </strong>
                            <span style="background:<?php echo $chainstatus->valid ? '#EAF2EE' : '#FFF8E1'; ?>;color:<?php echo $chainstatus->valid ? '#234E3E' : '#B45309'; ?>;border:1px solid <?php echo $chainstatus->valid ? '#CFD9D4' : '#B45309'; ?>;padding:2px 8px;border-radius:999px;font-weight:700;font-size:0.75rem;">
                                <?php echo s($chainstatus->valid
                                    ? local_mamxanhapp_t('Toàn vẹn chuỗi (' . $chainstatus->total_blocks . ' khối)', 'Chain Verified (' . $chainstatus->total_blocks . ' blocks)')
                                    : local_mamxanhapp_t('Cảnh báo sai lệch chuỗi', 'Chain Mismatch Alert')); ?>
                            </span>
                        </div>
                        <div style="word-break:break-all;line-height:1.6;">
                            <div><span style="color:#52615B;font-weight:600;">Chain Hash:</span> <code><?php echo s($mysub->chain_hash); ?></code></div>
                            <div><span style="color:#52615B;font-weight:600;">Prev Hash:</span> <code><?php echo s($mysub->prev_hash ?: 'GENESIS'); ?></code></div>
                            <div><span style="color:#52615B;font-weight:600;">Photo SHA-256:</span> <code><?php echo s($mysub->photo_hash ?: 'NONE'); ?></code></div>
                            <?php if ($mysub->gps_accuracy !== null): ?>
                            <div><span style="color:#52615B;font-weight:600;"><?php echo s(local_mamxanhapp_t('Sai số GPS:', 'GPS Accuracy:')); ?></span> <strong>±<?php echo number_format((float)$mysub->gps_accuracy, 1); ?> m</strong></div>
                            <?php endif; ?>
                        </div>
                        <?php if ($myphotourl): ?>
                        <div class="mt-2 pt-2" style="border-top:1px dashed #CFD9D4;">
                            <a href="<?php echo $myphotourl; ?>" target="_blank" rel="noopener" style="color:#234E3E;font-weight:700;text-decoration:underline;">
                                <?php echo s(local_mamxanhapp_t('Xem ảnh chụp hiện trường đã băm SHA-256', 'View SHA-256 Verified Field Photo')); ?>
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php else: ?>
                    <button type="submit" id="mx-checkin-submit-btn" class="btn btn-primary w-100"
                            <?php echo !$cangrade ? 'disabled' : ''; ?>
                            style="min-height:46px;border-radius:8px;font-weight:600;background:#234E3E;border-color:#234E3E;<?php echo !$cangrade ? 'opacity:0.55;cursor:not-allowed;' : ''; ?>">
                        <?php echo s(local_mamxanhapp_t('Xác nhận Điểm danh Tại Vườn', 'Confirm Garden Check-In')); ?>
                    </button>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- 4-Criteria Rubric Scorecard -->
        <div class="col-lg-6 mb-4">
            <div style="background:#FFF;border:1px solid #E6ECE9;border-radius:16px;padding:24px;height:100%;">
                <h4 style="color:#234E3E;font-weight:700;margin-bottom:14px;">
                    <?php echo s(local_mamxanhapp_t('Phiếu Kết quả Chấm điểm Rubric 4 Tiêu chí', '4-Criteria Field Rubric Scorecard')); ?>
                </h4>

                <?php if (!$mysub || $mysub->total_grade === null): ?>
                <div style="background:#F9FAF9;border:1px dashed #E6ECE9;border-radius:12px;padding:24px;text-align:center;">
                    <div style="font-weight:600;color:#234E3E;margin-bottom:6px;">
                        <?php echo $mysub
                            ? s(local_mamxanhapp_t('Đã điểm danh lúc ' . date('H:i d/m/Y', (int)$mysub->checkin_time) . ' — Đang chờ Cán bộ kỹ thuật chấm Rubric.', 'Checked in — Waiting for Instructor Rubric evaluation.'))
                            : s(local_mamxanhapp_t('Hãy điểm danh tại vườn để Cán bộ kỹ thuật chấm điểm thực hành.', 'Check in at the garden to receive your 4-criteria Rubric grade.')); ?>
                    </div>
                </div>
                <?php else: ?>
                <div style="background:#EAF2EE;border-radius:12px;padding:16px;text-align:center;margin-bottom:16px;">
                    <div style="font-size:0.84rem;font-weight:700;color:#234E3E;"><?php echo s(local_mamxanhapp_t('TỔNG ĐIỂM THỰC HÀNH (ĐÃ ĐỒNG BỘ GRADEBOOK)', 'TOTAL RUBRIC SCORE (SYNCED TO GRADEBOOK)')); ?></div>
                    <div style="font-size:2.1rem;font-weight:800;color:#234E3E;"><?php echo number_format((float)$mysub->total_grade, 1); ?> / 100</div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-3">
                        <tbody>
                            <tr>
                                <td>1. <?php echo s(local_mamxanhapp_t('Chuẩn bị vật tư, bảo hộ & vệ sinh nông cụ', '1. Tools, PPE & Bio-sanitation Prep')); ?></td>
                                <td class="text-end fw-bold"><?php echo (int)$mysub->crit_prep; ?> / 25</td>
                            </tr>
                            <tr>
                                <td>2. <?php echo s(local_mamxanhapp_t('Thao tác kỹ thuật canh tác / pha dinh dưỡng', '2. Technical Execution & Fertigation')); ?></td>
                                <td class="text-end fw-bold"><?php echo (int)$mysub->crit_tech; ?> / 25</td>
                            </tr>
                            <tr>
                                <td>3. <?php echo s(local_mamxanhapp_t('Tuân thủ an toàn sinh học IPM & VietGAP', '3. Bio-safety IPM & VietGAP Compliance')); ?></td>
                                <td class="text-end fw-bold"><?php echo (int)$mysub->crit_biosafe; ?> / 25</td>
                            </tr>
                            <tr>
                                <td>4. <?php echo s(local_mamxanhapp_t('Kết quả hiện trường & ghi chép nhật ký số', '4. Field Outcome & Digital Recordkeeping')); ?></td>
                                <td class="text-end fw-bold"><?php echo (int)$mysub->crit_quality; ?> / 25</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($mysub->feedback)): ?>
                <div style="background:#F9FAF9;border-left:4px solid #234E3E;padding:12px 14px;border-radius:8px;font-size:0.92rem;">
                    <strong><?php echo s(local_mamxanhapp_t('Nhận xét của Cán bộ kỹ thuật:', 'Instructor Feedback:')); ?></strong><br>
                    <?php echo s($mysub->feedback); ?>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="mt-2">
        <a href="<?php echo $courseurl; ?>" class="btn btn-secondary">
            <?php echo s(local_mamxanhapp_t('← Quay lại khóa học', '← Back to Course')); ?>
        </a>
    </div>
</div>

<script>
(function() {
    var cleanAria = function() {
        document.querySelectorAll('[aria-label*="&amp;"]').forEach(function(el) {
            el.setAttribute('aria-label', el.getAttribute('aria-label').replace(/&amp;/g, '&'));
        });
    };
    cleanAria();
    document.addEventListener('DOMContentLoaded', cleanAria);
    var rem = <?php echo (int)(300 - (time() % 300)); ?>;
    var badge = document.getElementById('mx-qr-timer-badge');
    var isEn = document.documentElement.lang && document.documentElement.lang.indexOf('en') === 0;
    if (badge) {
        setInterval(function() {
            rem = rem > 1 ? rem - 1 : 300;
            var m = String(Math.floor(rem / 60)).padStart(2, '0');
            var s = String(rem % 60).padStart(2, '0');
            badge.textContent = (isEn ? 'Valid for: ' : 'Còn hiệu lực: ') + m + ':' + s;
        }, 1000);
    }
})();

function mxHaversineMeters(lat1, lon1, lat2, lon2) {
    var R = 6371000;
    var toRad = function(d) { return d * Math.PI / 180; };
    var dLat = toRad(lat2 - lat1);
    var dLon = toRad(lon2 - lon1);
    var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
            Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) *
            Math.sin(dLon / 2) * Math.sin(dLon / 2);
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function mxCaptureGardenGps(targetLat, targetLng) {
    var latEl = document.getElementById('id_fp_lat');
    var lngEl = document.getElementById('id_fp_lng');
    var accEl = document.getElementById('id_gps_accuracy');
    var verEl = document.getElementById('id_gps_verified');
    var submitBtn = document.getElementById('mx-checkin-submit-btn');
    var msgEl = document.getElementById('mx-fp-gps-dist');
    var isEn = document.documentElement.lang && document.documentElement.lang.indexOf('en') === 0;

    function setSubmitUnlocked(unlocked) {
        if (verEl) {
            verEl.value = unlocked ? '1' : '0';
        }
        if (submitBtn) {
            submitBtn.disabled = !unlocked;
            submitBtn.style.opacity = unlocked ? '1' : '0.55';
            submitBtn.style.cursor = unlocked ? 'pointer' : 'not-allowed';
        }
    }

    function updateStatus(lat, lng, accuracy) {
        latEl.value = lat.toFixed(6);
        lngEl.value = lng.toFixed(6);
        if (accEl) {
            accEl.value = (typeof accuracy === 'number' && !isNaN(accuracy)) ? accuracy.toFixed(2) : '';
        }
        var dist = mxHaversineMeters(targetLat, targetLng, lat, lng);
        var accNote = (typeof accuracy === 'number' && !isNaN(accuracy))
            ? (' • ±' + accuracy.toFixed(0) + 'm')
            : '';

        if (dist > 500) {
            setSubmitUnlocked(false);
            msgEl.style.color = '#C62828';
            msgEl.textContent = isEn
                ? ('Warning: Current GPS position is ' + dist.toFixed(0) + 'm away (exceeds 500m Geofence radius' + accNote + ').')
                : ('Cảnh báo: Tọa độ GPS hiện tại cách tâm nhà màng ' + dist.toFixed(0) + 'm (vượt quá bán kính Geofence 500m' + accNote + ').');
        } else if (typeof accuracy === 'number' && accuracy > 200) {
            setSubmitUnlocked(true);
            msgEl.style.color = '#B45309';
            msgEl.textContent = isEn
                ? ('Low GPS accuracy (±' + accuracy.toFixed(0) + 'm > 200m, distance ' + dist.toFixed(1) + 'm). Move to an open area for stronger signal.')
                : ('Cảnh báo độ chính xác GPS kém (sai số ±' + accuracy.toFixed(0) + 'm > 200m, cách tâm ' + dist.toFixed(1) + 'm). Hãy di chuyển ra khu vực thoáng.');
        } else {
            setSubmitUnlocked(true);
            msgEl.style.color = '#234E3E';
            msgEl.textContent = isEn
                ? ('Verified GPS lock (' + dist.toFixed(1) + 'm from greenhouse center — Within 500m Geofence' + accNote + ')')
                : ('Đã khóa tọa độ GPS thực địa (Cách tâm nhà màng ' + dist.toFixed(1) + 'm — Hợp lệ trong bán kính 500m' + accNote + ')');
        }
    }

    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(
            function(pos) {
                var acc = (pos.coords && typeof pos.coords.accuracy === 'number') ? pos.coords.accuracy : null;
                updateStatus(pos.coords.latitude, pos.coords.longitude, acc);
            },
            function() {
                setSubmitUnlocked(false);
                msgEl.style.color = '#B45309';
                msgEl.textContent = isEn
                    ? 'Browser geolocation permission denied or unavailable. Please enable device GPS and retry.'
                    : 'Không lấy được định vị GPS từ thiết bị. Vui lòng bật quyền vị trí (Location) và bấm "Định vị GPS Vườn" lại.';
            },
            { enableHighAccuracy: true, timeout: 5000, maximumAge: 0 }
        );
    } else {
        setSubmitUnlocked(false);
        msgEl.style.color = '#B45309';
        msgEl.textContent = isEn
            ? 'Geolocation API is not supported on this browser.'
            : 'Trình duyệt không hỗ trợ API định vị GPS.';
    }
}
</script>

<?php
echo $OUTPUT->footer();
