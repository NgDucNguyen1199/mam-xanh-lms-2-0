<?php
defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/behat/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/theme/agritrain_child/lib.php');
if (file_exists($CFG->dirroot . '/local/mamxanhapp/lib.php')) {
    require_once($CFG->dirroot . '/local/mamxanhapp/lib.php');
}

// 1. Sticky Bilingual Switch (?lang=vi | ?lang=en)
global $CFG, $DB, $OUTPUT, $PAGE, $SESSION, $SITE, $USER;
$reqlang = optional_param('lang', '', PARAM_ALPHA);
if (($reqlang === 'vi' || $reqlang === 'en') && isset($SESSION) && is_object($SESSION)) {
    $SESSION->lang = $reqlang;
}
$isen = ($reqlang === 'en') ? true : (($reqlang === 'vi') ? false : (strpos(current_language(), 'en') === 0));

// 2. Strict 403 RBAC check on core admin endpoints for non-admins
$reqpath = $PAGE->has_set_url() ? ($PAGE->url->get_path() ?: '') : ($_SERVER['SCRIPT_NAME'] ?? '');
$adminrestricted = ['/admin/search.php', '/admin/user.php', '/admin/settings.php', '/admin/index.php', '/admin/roles/manage.php'];
if (isloggedin() && !isguestuser() && !is_siteadmin() && in_array($reqpath, $adminrestricted, true)) {
    if (function_exists('local_mamxanhapp_send_403_and_exit')) {
        local_mamxanhapp_send_403_and_exit();
    }
}

// 3. Public Frontpage & Portal Routing
// Both guests (!isloggedin() || isguestuser()) and logged-in users clicking "Mầm Xanh LMS 2.0"
// or "Trang chủ" (/?redirect=0 or /) remain on the Public News & Academic Portal (site-index).
$issiteindex = ($PAGE->pagetype === 'site-index');

// 4. Inject PWA Manifest & Theme Meta via $CFG->additionalhtmlhead
$pwatags = '<link rel="manifest" href="/manifest.json"><meta name="theme-color" content="#234E3E"><link rel="apple-touch-icon" href="/pwa-icons/icon-192.png">';
if (strpos($CFG->additionalhtmlhead ?? '', '/manifest.json') === false) {
    $CFG->additionalhtmlhead = ($CFG->additionalhtmlhead ?? '') . $pwatags;
}

$addblockbutton = $OUTPUT->addblockbutton();
$roletype = function_exists('local_mamxanhapp_user_role_type') ? local_mamxanhapp_user_role_type() : 'farmer';
$iscbktadmin = ($roletype === 'cbkt' || $roletype === 'admin' || is_siteadmin());

if ($PAGE->pagetype === 'my-index' || $issiteindex) {
    $blockdraweropen = false;
    $courseindexopen = false;
} else if (isloggedin() && $iscbktadmin) {
    $courseindexopen = (get_user_preferences('drawer-open-index', false) == true);
    $blockdraweropen = (get_user_preferences('drawer-open-block', false) == true);
} else {
    $courseindexopen = false;
    $blockdraweropen = false;
}

// 5. Build Course Lesson Tiles/Cards HTML (when viewing a course) & Public Frontpage Portal HTML (when on site-index)
$mxcoursetileshtml = '';
if (strpos($PAGE->pagetype, 'course-view-') === 0 && isset($COURSE->id) && (int)$COURSE->id !== SITEID && !$PAGE->user_is_editing()) {
    $mxcoursetileshtml = theme_agritrain_child_build_course_tiles_html($COURSE);
} else if ($PAGE->pagetype === 'my-index' && strpos($reqpath, '/my/courses.php') !== false && function_exists('theme_agritrain_child_build_my_courses_html')) {
    $mxcoursetileshtml = theme_agritrain_child_build_my_courses_html();
}
$mxfrontpagehtml = '';
if ($issiteindex && !$PAGE->user_is_editing() && function_exists('theme_agritrain_child_build_frontpage_portal_html')) {
    $mxfrontpagehtml = theme_agritrain_child_build_frontpage_portal_html();
}
$mxphiwidgethtml = '';
if (isloggedin() && !isguestuser() && $PAGE->pagetype === 'my-index' && strpos($reqpath, '/my/courses.php') === false && !$PAGE->user_is_editing()) {
    $agriopslib = $CFG->dirroot . '/local/agriops/lib.php';
    if (file_exists($agriopslib)) {
        require_once($agriopslib);
        if (function_exists('local_agriops_render_phi_widget_html')) {
            $mxphiwidgethtml = local_agriops_render_phi_widget_html((int)$USER->id, $isen);
        }
    }
}

$extraclasses = ['uses-drawers', 'mx-agritrain-body'];
if (!$iscbktadmin) {
    $extraclasses[] = 'mx-role-student';
}
if ($courseindexopen) {
    $extraclasses[] = 'drawer-open-index';
}
if ($mxcoursetileshtml !== '') {
    $extraclasses[] = 'mx-has-course-tiles';
}
if ($issiteindex) {
    $extraclasses[] = 'mx-site-index';
}

$blockshtml = $OUTPUT->blocks('side-pre');
$hasblocks = (strpos($blockshtml, 'data-block=') !== false || !empty($addblockbutton));
if (!$hasblocks) {
    $blockdraweropen = false;
}
$courseindex = core_course_drawer();
if (!$courseindex) {
    $courseindexopen = false;
}

$bodyattributes = $OUTPUT->body_attributes($extraclasses);
$forceblockdraweropen = $OUTPUT->firstview_fakeblocks();

$secondarynavigation = false;
$overflow = '';
if ($PAGE->has_secondary_navigation()) {
    if (!$iscbktadmin) {
        $pnode = $PAGE->secondarynav->find('participants', null);
        if ($pnode) {
            if (method_exists($pnode, 'set_show_in_secondary_navigation')) {
                $pnode->set_show_in_secondary_navigation(false);
            }
            $pnode->remove();
        }
    }
    // Replace unsubstituted {$a} placeholder in Vietnamese course secondary nav (e.g. unenrolself)
    $courselabel = (!empty($COURSE->id) && (int)$COURSE->id !== SITEID)
        ? format_string($COURSE->shortname ?: $COURSE->fullname)
        : '';
    $fixnavnodes = static function($node) use (&$fixnavnodes, $courselabel): void {
        if (!is_object($node)) {
            return;
        }
        if (!empty($node->text) && is_string($node->text) && strpos($node->text, '{$a}') !== false) {
            $node->text = trim(str_replace('{$a}', $courselabel, $node->text));
        }
        if (!empty($node->shorttext) && is_string($node->shorttext) && strpos($node->shorttext, '{$a}') !== false) {
            $node->shorttext = trim(str_replace('{$a}', $courselabel, $node->shorttext));
        }
        if (!empty($node->children)) {
            foreach ($node->children as $child) {
                $fixnavnodes($child);
            }
        }
    };
    $fixnavnodes($PAGE->secondarynav);

    $tablistnav = $PAGE->has_tablist_secondary_navigation();
    $moremenu = new \core\navigation\output\more_menu($PAGE->secondarynav, 'nav-tabs', true, $tablistnav);
    $secondarynavigation = $moremenu->export_for_template($OUTPUT);
    $overflowdata = $PAGE->secondarynav->get_overflow_menu_data();
    if (!is_null($overflowdata)) {
        $overflow = $overflowdata->export_for_template($OUTPUT);
    }
}

$primary = new core\navigation\output\primary($PAGE);
$renderer = $PAGE->get_renderer('core');
$primarymenu = $primary->export_for_template($renderer);
$buildregionmainsettings = !$PAGE->include_region_main_settings_in_header_actions() && !$PAGE->has_secondary_navigation();
$regionmainsettingsmenu = $buildregionmainsettings ? $OUTPUT->region_main_settings_menu() : false;

$header = $PAGE->activityheader;
$headercontent = $header->export_for_template($renderer);

// 6. Contextual Back Navigation & Wayfinding
$mxshowtts = false;
$mxbackurl = '';
$mxbacklabel = '';

if (!empty($PAGE->cm->id) && isset($COURSE->id) && (int)$COURSE->id !== SITEID) {
    $mxshowtts = true;
    $mxbackurl = (new moodle_url('/course/view.php', ['id' => $COURSE->id]))->out(false);
    $cname = format_string($COURSE->shortname ?: $COURSE->fullname);
    $mxbacklabel = $isen ? "← Back to: {$cname}" : "← Quay lại: {$cname}";
} else if (strpos($PAGE->pagetype, 'course-view-') === 0 && isset($COURSE->id) && (int)$COURSE->id !== SITEID) {
    $mxbackurl = (new moodle_url('/my/index.php'))->out(false);
    $mxbacklabel = $isen ? '← Back to Dashboard' : '← Quay lại Bảng điều khiển';
}

// 7. Language Switcher URLs preserving query parameters
if ($PAGE->has_set_url()) {
    $viurl = new moodle_url($PAGE->url, ['lang' => 'vi']);
    $enurl = new moodle_url($PAGE->url, ['lang' => 'en']);
} else {
    $viurl = new moodle_url('/local/mamxanhapp/index.php', ['lang' => 'vi']);
    $enurl = new moodle_url('/local/mamxanhapp/index.php', ['lang' => 'en']);
}

$curpath = $PAGE->has_set_url() ? ($PAGE->url->get_path() ?: '') : '';
$iscbktadmin = ($roletype === 'cbkt' || $roletype === 'admin' || is_siteadmin());
$issiteadmin = is_siteadmin();
$targetcourseid = (!empty($COURSE->id) && (int)$COURSE->id !== SITEID) ? (int)$COURSE->id : 2;

$ismycourses = ($curpath === '/my/courses.php' || $PAGE->pagelayout === 'mycourses');
$ismyindexpage = ($PAGE->pagetype === 'my-index' && !$ismycourses);
$navhomeactive = $issiteindex;
$navmyactive = $ismyindexpage || ($curpath === '/my/' || $curpath === '/my/index.php');
$navmycoursesactive = !$issiteindex && ($ismycourses || strpos($curpath, '/course/') !== false || !empty($PAGE->cm->id));
$navmamxanhactive = (strpos($curpath, '/local/mamxanhapp/index.php') !== false);
$navmanageactive = (strpos($curpath, '/local/mamxanhapp/manage.php') !== false);
$navcloneractive = (strpos($curpath, '/local/mamxanhapp/clone_course.php') !== false);
$navagriactive = (strpos($curpath, '/local/agriops/') !== false);
$navcalcactive = (strpos($curpath, '/local/mamxanhapp/calculator.php') !== false);
$navcertactive = (strpos($curpath, '/local/mamxanhcert/') !== false);
$navprofactive = (strpos($curpath, '/local/farmerprofile/') !== false);
$navadminactive = (strpos($curpath, '/admin/') !== false);
$navtranscriptactive = (strpos($curpath, '/local/mamxanhapp/transcript.php') !== false);
$navfeedbackactive = (strpos($curpath, '/local/mamxanhapp/feedback_sheet.php') !== false);
$navopsdropdownactive = ($navagriactive || $navcalcactive || $navcertactive || $navprofactive || $navcloneractive || $navmanageactive || $navadminactive || $navtranscriptactive || $navfeedbackactive);

$iscalendar = (strpos($curpath, '/calendar/view.php') !== false || strpos($PAGE->pagetype, 'calendar-') === 0);
$caltime = optional_param('time', time(), PARAM_INT);
$strcalendarheading = $isen
    ? 'Academic Schedule & Deadlines — ' . date('F Y', $caltime)
    : 'Lịch Học thuật & Hạn nộp Bài — Tháng ' . date('m/Y', $caltime);

$isassignview = (strpos($curpath, '/mod/assign/view.php') !== false);
$mxexportloghtmlurl = (new moodle_url('/local/agriops/export_log.php', ['format' => 'html', 'courseid' => $targetcourseid]))->out(false);
$mxexportlogcsvurl = (new moodle_url('/local/agriops/export_log.php', ['format' => 'csv', 'courseid' => $targetcourseid]))->out(false);

$templatecontext = [
    'sitename'                  => format_string($SITE->shortname, true, ['context' => context_course::instance(SITEID), 'escape' => false]),
    'output'                    => $OUTPUT,
    'sidepreblocks'             => $blockshtml,
    'hasblocks'                 => $hasblocks,
    'bodyattributes'            => $bodyattributes,
    'courseindexopen'           => $courseindexopen,
    'blockdraweropen'           => $blockdraweropen,
    'courseindex'               => $courseindex,
    'primarymoremenu'           => $primarymenu['moremenu'],
    'secondarymoremenu'         => $secondarynavigation ?: false,
    'mobileprimarynav'          => $primarymenu['mobileprimarynav'],
    'usermenu'                  => $primarymenu['user'],
    'langmenu'                  => $primarymenu['lang'],
    'forceblockdraweropen'      => $forceblockdraweropen,
    'regionmainsettingsmenu'    => $regionmainsettingsmenu,
    'hasregionmainsettingsmenu' => !empty($regionmainsettingsmenu),
    'overflow'                  => $overflow,
    'headercontent'             => $headercontent,
    'addblockbutton'            => $addblockbutton,

    // Customizable Dashboard Controls (only on /my/index.php, never on /my/courses.php)
    'ismyindex'                 => $ismyindexpage,
    'is_editing'                => $PAGE->user_is_editing(),
    'resetpageurl'              => (new moodle_url('/my/index.php', ['edit' => 1, 'reset' => 1, 'sesskey' => sesskey()]))->out(false),
    'stopediturl'               => (new moodle_url('/my/index.php', ['edit' => 0]))->out(false),
    'startediturl'              => (new moodle_url('/my/index.php', ['edit' => 1]))->out(false),
    'str_resetpage'             => $isen ? 'Reset page to default' : 'Đặt lại trang về mặc định',
    'str_stopedit'              => $isen ? 'Stop customising this page' : 'Ngừng chỉnh sửa trang này',
    'str_startedit'             => $isen ? 'Customise this page' : 'Chỉnh sửa trang này',

    // AgTech Smart UI Context
    'isdashboard'               => (strpos($curpath, '/local/mamxanhapp/index.php') !== false),
    'issiteindex'               => $issiteindex,
    'hidefullheader'            => ((strpos($curpath, '/local/mamxanhapp/index.php') !== false) || ($issiteindex && !$PAGE->user_is_editing())),
    'showsubnav'                => (isloggedin() && !isguestuser()),
    'lbl_subnav'                => $isen ? 'Learning tools' : 'Công cụ học tập',
    'isen'                      => $isen,
    'isvi'                      => !$isen,
    'langviurl'                 => $viurl->out(false),
    'langenurl'                 => $enurl->out(false),
    'mxcoursetileshtml'         => $mxcoursetileshtml,
    'mxfrontpagehtml'           => $mxfrontpagehtml,
    'mxphiwidgethtml'           => $mxphiwidgethtml,
    'mxbackurl'                 => $mxbackurl,
    'mxbacklabel'               => $mxbacklabel,
    'mxhasback'                 => ($mxbackurl !== ''),

    // Public Navbar & Frontpage Links
    'mxhomeurl'                 => (new moodle_url('/', ['redirect' => 0]))->out(false),
    'mxloginurl'                => (new moodle_url('/login/index.php'))->out(false),
    'mxnewsanchor'              => $issiteindex ? '#mx-public-news' : (new moodle_url('/', ['redirect' => 0], 'mx-public-news'))->out(false),
    'mxcoursesanchor'           => $issiteindex ? '#mx-public-courses' : (new moodle_url('/', ['redirect' => 0], 'mx-public-courses'))->out(false),
    'mxcertlookupanchor'        => $issiteindex ? '#mx-public-cert-lookup' : (new moodle_url('/local/mamxanhcert/verify.php'))->out(false),
    'lbl_pub_home'              => $isen ? 'Home' : 'Trang chủ',
    'lbl_pub_news'              => $isen ? 'News & Notices' : 'Tin tức & Thông báo',
    'lbl_pub_courses'           => $isen ? 'Training Programs' : 'Chương trình Tập huấn',
    'lbl_pub_cert'              => $isen ? 'QR Certificate Lookup' : 'Tra cứu Chứng nhận QR',
    'lbl_login_btn'             => $isen ? 'Log in' : 'Đăng nhập',

    // Unified Single Navbar Links & Active States
    'iscbktadmin'               => $iscbktadmin,
    'issiteadmin'               => $issiteadmin,
    'mxmyurl'                   => (new moodle_url('/my/index.php'))->out(false),
    'mxmycoursesurl'            => (new moodle_url('/my/courses.php'))->out(false),
    'mxmamxanhurl'              => (new moodle_url('/local/mamxanhapp/index.php'))->out(false),
    'mxmanageurl'               => (new moodle_url('/local/mamxanhapp/manage.php'))->out(false),
    'mxclonerurl'               => (new moodle_url('/local/mamxanhapp/clone_course.php'))->out(false),
    'mxcourseurl'               => (new moodle_url('/course/view.php', ['id' => $targetcourseid]))->out(false),
    'mxagriopsurl'              => (new moodle_url('/local/agriops/index.php'))->out(false),
    'mxcalcurl'                 => (new moodle_url('/local/mamxanhapp/calculator.php'))->out(false),
    'mxcerturl'                 => (new moodle_url('/local/mamxanhcert/index.php'))->out(false),
    'mxprofileurl'              => (new moodle_url('/local/farmerprofile/index.php'))->out(false),
    'mxadminurl'                => (new moodle_url('/admin/search.php'))->out(false),
    'mxtranscripturl'           => (new moodle_url('/local/mamxanhapp/transcript.php', ['courseid' => $targetcourseid]))->out(false),
    'mxfeedbackurl'             => (new moodle_url('/local/mamxanhapp/feedback_sheet.php', ['courseid' => $targetcourseid]))->out(false),

    'navhomeactive'             => $navhomeactive,
    'navmyactive'               => $navmyactive,
    'navmycoursesactive'        => $navmycoursesactive,
    'navmamxanhactive'          => $navmamxanhactive,
    'navmanageactive'           => $navmanageactive,
    'navcloneractive'           => $navcloneractive,
    'navcourseactive'           => $navmycoursesactive,
    'navagriactive'             => $navagriactive,
    'navcalcactive'             => $navcalcactive,
    'navcertactive'             => $navcertactive,
    'navprofactive'             => $navprofactive,
    'navadminactive'            => $navadminactive,
    'navtranscriptactive'       => $navtranscriptactive,
    'navfeedbackactive'         => $navfeedbackactive,
    'navopsdropdownactive'      => $navopsdropdownactive,

    'lbl_nav_home'              => $isen ? 'Home' : 'Trang chủ',
    'lbl_nav_my'                => $isen ? 'Dashboard' : 'Bảng Điều khiển',
    'lbl_nav_mycourses'         => $isen ? 'My courses' : 'Các khoá học của tôi',
    'lbl_nav_mamxanh'           => $isen ? 'Smart Agriculture' : 'Không gian Nông nghiệp',
    'lbl_nav_ops_dropdown'      => $isen ? 'Agri Operations' : 'Nghiệp vụ Nông nghiệp',
    'lbl_nav_manage'            => $isen ? 'Training Management' : 'Quản lý Đào tạo',
    'lbl_nav_cloner'            => $isen ? 'Course Cloner' : 'Nhân bản khóa học',
    'lbl_nav_course'            => $isen ? 'Course' : 'Khóa học',
    'lbl_nav_agri'              => $isen ? 'VietGAP Log' : 'Nhật ký VietGAP',
    'lbl_nav_calc'              => $isen ? 'Tools' : 'Công cụ',
    'lbl_nav_cert'              => $isen ? 'Certificates' : 'Chứng nhận',
    'lbl_nav_prof'              => $isen ? 'Farm' : 'Nông hộ',
    'lbl_nav_admin'             => $isen ? 'Site Administration' : 'Quản trị Hệ thống',
    'lbl_nav_transcript'        => $isen ? 'Academic Transcript' : 'Bảng điểm Học thuật',
    'lbl_nav_feedback'          => $isen ? 'Rubric & Feedback Sheet' : 'Phiếu Chấm Rubric',

    'iscalendar'                => $iscalendar,
    'str_calendar_heading'      => $strcalendarheading,
    'isassignview'              => $isassignview,
    'mxexportloghtmlurl'        => $mxexportloghtmlurl,
    'mxexportlogcsvurl'         => $mxexportlogcsvurl,
    'str_assign_vietgap_title'  => $isen ? 'VietGAP Cultivation Log Integration (Practical Submission)' : 'Liên thông Nhật ký Canh tác VietGAP (Nộp bài Thực hành)',
    'str_assign_vietgap_desc'   => $isen
        ? 'Export your verified VietGAP field diary from AgriOps as a standardized practical report (.html or .csv) to attach to your assignment submission.'
        : 'Trích xuất dữ liệu Nhật ký đồng ruộng điện tử VietGAP của nông hộ thành Báo cáo Thực hành chuẩn hóa (.html hoặc .csv có mã xác thực) để đính kèm khi nộp bài.',
    'str_assign_export_html'    => $isen ? 'Export VietGAP Report (.HTML)' : 'Xuất Báo cáo Nhật ký (.HTML)',
    'str_assign_export_csv'     => $isen ? 'Export Raw Data (.CSV)' : 'Tải Dữ liệu Nhật ký (.CSV)',
    'str_assign_open_agriops'   => $isen ? 'Open VietGAP Logbook' : 'Mở Sổ Nhật ký VietGAP',
];

echo $OUTPUT->render_from_template('theme_agritrain_child/drawers', $templatecontext);
