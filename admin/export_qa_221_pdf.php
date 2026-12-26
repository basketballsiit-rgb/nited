<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'executive') {
    die("Unauthorized");
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/executive_helper.php';
require_once __DIR__ . '/../includes/qa_report_helper.php';
require_once __DIR__ . '/../vendor/autoload.php';

ensureExecutiveTables($pdo);
ensureQa221Tables($pdo);

$type = $_GET['type'] ?? 'college'; // 'department' or 'college'
$year_id = isset($_GET['year_id']) ? intval($_GET['year_id']) : 0;
$department = isset($_GET['department']) ? trim($_GET['department']) : '';

// Fetch academic year
if ($year_id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM academic_years WHERE id = ?");
    $stmt->execute([$year_id]);
    $year_row = $stmt->fetch();
} else {
    $year_row = $pdo->query("SELECT * FROM academic_years WHERE is_active = 1 LIMIT 1")->fetch();
    if ($year_row) $year_id = (int)$year_row['id'];
}
if (!$year_row) {
    die("ไม่พบข้อมูลปีการศึกษา");
}

$term = htmlspecialchars($year_row['term']);
$year = htmlspecialchars($year_row['year']);
$settings = getQaReportSettings($pdo);
$dept_heads = getQaDepartmentHeads($pdo);
$qa_processes = getQa221Processes();

$college_name = htmlspecialchars($settings['college_name'] ?: 'วิทยาลัยสารพัดช่างน่าน');
$curriculum_head = trim((string)($settings['curriculum_head_name'] ?? ''));
$curriculum_head_disp = $curriculum_head !== '' ? htmlspecialchars($curriculum_head) : '.............................................';
$school_target = number_format(floatval($settings['school_target_percent'] ?? 80), 0);

$today_date = date('Y-m-d');
$thai_today = formatThaiDateFull($today_date);

$exec_director = getExecutiveForDate($pdo, 'ผู้อำนวยการ', $today_date);
$exec_vp = getExecutiveForDate($pdo, 'รองผู้อำนวยการฝ่ายวิชาการ', $today_date);

$director_name = !empty($exec_director['executive_name']) ? htmlspecialchars($exec_director['executive_name']) : '.............................................';
$director_pos = !empty($exec_director['display_position']) ? htmlspecialchars($exec_director['display_position']) : 'ผู้อำนวยการ' . $college_name;
$vp_name = !empty($exec_vp['executive_name']) ? htmlspecialchars($exec_vp['executive_name']) : '.............................................';
$vp_pos = !empty($exec_vp['display_position']) ? htmlspecialchars($exec_vp['display_position']) : 'รองผู้อำนวยการฝ่ายวิชาการ';

$check_mark = '<span style="font-family: dejavusans; font-size: 11pt;">&#10004;</span>';
$box_empty = '<span style="font-family: dejavusans; font-size: 11pt;">&#9744;</span>';

$css = '
<style>
    body { font-family: "sarabun"; font-size: 16pt; line-height: 1.35; color: #000; }
    .memo-title { font-size: 22pt; font-weight: bold; text-align: center; margin-bottom: 10px; }
    .report-title { font-size: 16pt; font-weight: bold; text-align: center; line-height: 1.35; margin-bottom: 10px; }
    .indent { text-indent: 2.2cm; text-align: justify; margin: 6px 0; }
    table.memo-head { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    table.memo-head td { padding: 2px 0; vertical-align: top; font-size: 16pt; }
    table.data-table { width: 100%; border-collapse: collapse; margin-top: 8px; margin-bottom: 10px; }
    table.data-table th, table.data-table td { border: 1px solid #000; padding: 5px 6px; font-size: 15pt; vertical-align: middle; }
    table.data-table th { background-color: #f2f2f2; font-weight: bold; text-align: center; }
    .text-center { text-align: center; }
    .text-left { text-align: left; }
    .text-right { text-align: right; }
    .sig-block { width: 100%; border-collapse: collapse; margin-top: 16px; }
    .sig-block td { vertical-align: top; padding: 4px; font-size: 15pt; }
    .note-box { font-size: 14.5pt; line-height: 1.35; margin-top: 8px; }
</style>
';

$html = $css;
$pdf_filename = 'QA_221_Report_' . date('Ymd_His') . '.pdf';

if ($type === 'department') {
    if ($department === '') {
        die("กรุณาระบุสาขาวิชาที่ต้องการพิมพ์รายงาน");
    }
    $data = computeQa221Data($pdo, $year_id, $department);
    $dinfo = $data['departments'][$department] ?? null;
    if (!$dinfo) {
        die("ไม่พบข้อมูลสาขาวิชา: " . htmlspecialchars($department));
    }

    $dept_esc = htmlspecialchars($department);
    $dept_head_raw = trim((string)($dept_heads[$department] ?? ''));
    $dept_head_disp = $dept_head_raw !== '' ? htmlspecialchars($dept_head_raw) : '.............................................';
    $pdf_filename = 'QA_221_Branch_' . date('Ymd_His') . '.pdf';

    // ==================== PAGE 1: บันทึกข้อความระดับสาขา (หน้า 180) ====================
    $html .= '<div class="memo-title">บันทึกข้อความ</div>';
    $html .= '<table class="memo-head">
        <tr><td style="width: 18%; font-weight: bold;">ส่วนราชการ</td><td>แผนกวิชา' . $dept_esc . ' ' . $college_name . '</td></tr>
        <tr><td style="font-weight: bold;">ที่</td><td>....................................................... &nbsp;&nbsp;&nbsp; <strong>วันที่</strong> ' . $thai_today . '</td></tr>
        <tr><td style="font-weight: bold;">เรื่อง</td><td>รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</td></tr>
    </table>';
    $html .= '<hr style="border: 0; border-top: 1px solid #000; margin: 4px 0 10px 0;">';
    $html .= '<p style="margin: 4px 0;"><strong>เรียน</strong> ผู้อำนวยการ' . $college_name . '</p>';
    $html .= '<p style="margin: 4px 0;"><strong>สิ่งที่ส่งมาด้วย</strong></p>';
    $html .= '<p style="margin: 2px 0 2px 1.2cm;">1. รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' จำนวน 1 ชุด</p>';
    $html .= '<p style="margin: 2px 0 8px 1.2cm;">2. รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพตามกระบวนการจัดทำแผนการจัดการเรียนรู้ของครูผู้สอน สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' จำนวน 1 ชุด</p>';

    $html .= '<div class="indent">ตามที่ ' . $college_name . ' ได้กำหนดให้ครูผู้สอนจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพตามกระบวนการจัดทำแผนการจัดการเรียนรู้ ประจำภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' นั้น แผนกวิชา' . $dept_esc . ' ได้ดำเนินการตรวจสอบและสรุปผลการจัดทำแผนการจัดการเรียนรู้ของครูผู้สอนในสาขาวิชาเรียบร้อยแล้ว โดยมีครูผู้สอนทั้งหมดจำนวน ' . $dinfo['total_teachers'] . ' คน จัดทำแผนการจัดการเรียนรู้ที่มีคุณภาพครบทุกรายวิชาที่ทำการสอนจำนวน ' . $dinfo['qualified_teachers'] . ' คน คิดเป็นร้อยละ ' . number_format($dinfo['percent_teachers'], 2) . ' รายละเอียดดังสิ่งที่ส่งมาด้วย</div>';
    $html .= '<div class="indent">จึงเรียนมาเพื่อโปรดทราบและพิจารณา</div>';

    $html .= '<table class="sig-block">
        <tr>
            <td style="width: 50%;"></td>
            <td style="width: 50%; text-align: center;">
                <br>ลงชื่อ........................................................<br>
                (' . $dept_head_disp . ')<br>
                หัวหน้าแผนกวิชา' . $dept_esc . '
            </td>
        </tr>
    </table>';

    $html .= '<table class="sig-block" style="margin-top: 14px;">
        <tr>
            <td style="width: 50%; padding-right: 12px;">
                <strong>ความเห็นหัวหน้างานพัฒนาหลักสูตรการเรียนการสอน</strong><br>
                ...........................................................................<br>
                ...........................................................................<br>
                <div style="text-align: center; margin-top: 10px;">
                    ลงชื่อ........................................................<br>
                    (' . $curriculum_head_disp . ')<br>
                    หัวหน้างานพัฒนาหลักสูตรการเรียนการสอน
                </div>
            </td>
            <td style="width: 50%; padding-left: 12px;">
                <strong>ความเห็นรองผู้อำนวยการฝ่ายวิชาการ</strong><br>
                ...........................................................................<br>
                ...........................................................................<br>
                <div style="text-align: center; margin-top: 10px;">
                    ลงชื่อ........................................................<br>
                    (' . $vp_name . ')<br>
                    ' . $vp_pos . '
                </div>
            </td>
        </tr>
    </table>';

    $html .= '<div style="margin-top: 14px; border: 1px solid #000; padding: 10px 14px;">
        <strong>ความเห็นผู้อำนวยการฯ</strong><br>
        ' . $box_empty . ' ทราบ<br>
        ' . $box_empty . ' มอบ รองฯ วิชาการ / หน.งานพัฒนาหลักสูตรฯ / หน.แผนกวิชา ใช้เป็นข้อมูลในการพัฒนาการจัดการเรียนการสอนเพื่อเพิ่มผลสัมฤทธิ์ทางการเรียนของผู้เรียน
        <div style="text-align: center; margin-top: 12px;">
            ลงชื่อ........................................................<br>
            (' . $director_name . ')<br>
            ' . $director_pos . '
        </div>
    </div>';

    // ==================== PAGE 2: ตาราง 5 กระบวนการ (หน้า 181) ====================
    $html .= '<pagebreak />';
    $html .= '<div class="report-title">รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน<br>สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<table class="data-table">
        <thead>
            <tr>
                <th rowspan="2" style="width: 7%;">ลำดับ</th>
                <th rowspan="2" style="width: 48%;">ชื่อ – สกุล / รายวิชาที่ทำการสอน</th>
                <th colspan="5" style="width: 45%;">แผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพ<br>ตามกระบวนการจัดทำแผนการเรียนรู้</th>
            </tr>
            <tr>
                <th style="width: 9%;">กระบวนการ<br>ที่ 1</th>
                <th style="width: 9%;">กระบวนการ<br>ที่ 2</th>
                <th style="width: 9%;">กระบวนการ<br>ที่ 3</th>
                <th style="width: 9%;">กระบวนการ<br>ที่ 4</th>
                <th style="width: 9%;">กระบวนการ<br>ที่ 5</th>
            </tr>
        </thead>
        <tbody>';

    $tno = 1;
    foreach ($dinfo['teachers'] as $t) {
        $html .= '<tr>
            <td class="text-center" style="font-weight: bold;">' . $tno++ . '.</td>
            <td style="font-weight: bold;">' . htmlspecialchars($t['name']) . '</td>
            <td></td><td></td><td></td><td></td><td></td>
        </tr>';
        if (empty($t['plans'])) {
            $html .= '<tr>
                <td></td>
                <td style="padding-left: 18px; color: #555;">- ยังไม่มีข้อมูลแผนการจัดการเรียนรู้</td>
                <td></td><td></td><td></td><td></td><td></td>
            </tr>';
        } else {
            foreach ($t['plans'] as $pl) {
                $subj_title = trim(($pl['subject_code'] ?? '') . ' ' . ($pl['subject_name'] ?? ''));
                $html .= '<tr>
                    <td></td>
                    <td style="padding-left: 18px;">- วิชา ' . htmlspecialchars($subj_title) . '</td>';
                for ($p = 1; $p <= 5; $p++) {
                    $html .= '<td class="text-center">' . (!empty($pl['processes'][$p]) ? $check_mark : '') . '</td>';
                }
                $html .= '</tr>';
            }
        }
    }
    $html .= '</tbody></table>';

    $html .= '<div class="note-box">
        <strong>หมายเหตุ :</strong> 1. 5 กระบวนการ ให้ใส่เครื่องหมาย ' . $check_mark . ' ในช่องที่มีการดำเนินการ<br>
        &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; 2. คุณภาพการจัดทำแผนการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญ ประกอบด้วย 5 กระบวนการ ดังนี้<br>';
    foreach ($qa_processes as $pno => $pinfo) {
        $html .= '&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; ' . $pno . ') ' . htmlspecialchars($pinfo['full']) . '<br>';
    }
    $html .= '</div>';

    // ==================== PAGE 3: ตารางสรุปร้อยละรายบุคคล + สรุป (หน้า 182-183) ====================
    $html .= '<pagebreak />';
    $html .= '<div class="report-title">รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพ<br>ตามกระบวนการจัดทำแผนการจัดการเรียนรู้ของครูผู้สอน<br>สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<table class="data-table">
        <thead>
            <tr>
                <th style="width: 7%;">ที่</th>
                <th style="width: 38%;">ชื่อ - สกุล</th>
                <th style="width: 15%;">จำนวนรายวิชา<br>ที่ทำการสอน</th>
                <th style="width: 28%;">จำนวนรายวิชาที่จัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพตามกระบวนการจัดทำแผนการเรียนรู้</th>
                <th style="width: 12%;">ร้อยละ</th>
            </tr>
        </thead>
        <tbody>';

    $idx = 1;
    foreach ($dinfo['teachers'] as $t) {
        $html .= '<tr>
            <td class="text-center">' . $idx++ . '.</td>
            <td>' . htmlspecialchars($t['name']) . '</td>
            <td class="text-center">' . $t['total_subjects'] . '</td>
            <td class="text-center">' . $t['approved_count'] . '</td>
            <td class="text-center">' . number_format($t['percent'], 2) . '</td>
        </tr>';
    }
    $html .= '<tr style="font-weight: bold; background-color: #f2f2f2;">
            <td colspan="2" class="text-center">รวม</td>
            <td class="text-center">' . $dinfo['total_subjects_sum'] . '</td>
            <td class="text-center">' . $dinfo['approved_subjects_sum'] . '</td>
            <td class="text-center">' . number_format($dinfo['percent_subjects'], 2) . '</td>
        </tr>';
    $html .= '</tbody></table>';

    $html .= '<div style="margin-top: 16px;">
        <strong>สรุป</strong><br>
        1. ในภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' สาขาวิชา' . $dept_esc . ' มีครูผู้สอนทั้งหมด จำนวน <strong>' . $dinfo['total_teachers'] . '</strong> คน<br>
        2. มีครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพตามกระบวนการจัดทำแผนการจัดการเรียนรู้<strong>ทุกรายวิชาที่ทำการสอน</strong> จำนวน <strong>' . $dinfo['qualified_teachers'] . '</strong> คน คิดเป็นร้อยละ <strong>' . number_format($dinfo['percent_teachers'], 2) . '</strong> ของครูผู้สอนสาขาวิชา' . $dept_esc . 'ทั้งหมด
    </div>';

    $html .= '<table class="sig-block" style="margin-top: 24px;">
        <tr>
            <td style="width: 50%;"></td>
            <td style="width: 50%; text-align: center;">
                ลงชื่อ........................................................<br>
                (' . $dept_head_disp . ')<br>
                หัวหน้าแผนกวิชา' . $dept_esc . '
            </td>
        </tr>
    </table>';

} else {
    // ==================== COLLEGE-WIDE REPORT (หน้า 184-187) ====================
    $data = computeQa221Data($pdo, $year_id, '');
    $college = $data['college'];
    $pdf_filename = 'QA_221_College_' . date('Ymd_His') . '.pdf';

    // PAGE 1: บันทึกข้อความภาพรวมสถานศึกษา (หน้า 184)
    $html .= '<div class="memo-title">บันทึกข้อความ</div>';
    $html .= '<table class="memo-head">
        <tr><td style="width: 18%; font-weight: bold;">ส่วนราชการ</td><td>งานพัฒนาหลักสูตรการเรียนการสอน ' . $college_name . '</td></tr>
        <tr><td style="font-weight: bold;">ที่</td><td>....................................................... &nbsp;&nbsp;&nbsp; <strong>วันที่</strong> ' . $thai_today . '</td></tr>
        <tr><td style="font-weight: bold;">เรื่อง</td><td>รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</td></tr>
    </table>';
    $html .= '<hr style="border: 0; border-top: 1px solid #000; margin: 4px 0 10px 0;">';
    $html .= '<p style="margin: 4px 0;"><strong>เรียน</strong> ผู้อำนวยการ' . $college_name . '</p>';
    $html .= '<p style="margin: 4px 0;"><strong>สิ่งที่ส่งมาด้วย</strong></p>';
    $html .= '<p style="margin: 2px 0 8px 1.2cm;">1. รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' จำนวน 1 ชุด</p>';

    $html .= '<div class="indent">ตามที่งานพัฒนาหลักสูตรการเรียนการสอน ' . $college_name . ' ได้ดำเนินการส่งเสริม สนับสนุน และตรวจสอบการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน ประจำภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' นั้น บัดนี้ได้ดำเนินการรวบรวมและสรุปผลในภาพรวมของสถานศึกษาเรียบร้อยแล้ว โดยมีครูผู้สอนทั้งหมดจำนวน ' . $college['total_teachers'] . ' คน มีครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้ที่มีคุณภาพครบทุกรายวิชาที่ทำการสอนจำนวน ' . $college['qualified_teachers'] . ' คน คิดเป็นร้อยละ ' . number_format($college['percent'], 2) . ' รายละเอียดดังสิ่งที่ส่งมาด้วย</div>';
    $html .= '<div class="indent">จึงเรียนมาเพื่อโปรดทราบและพิจารณา</div>';

    $html .= '<table class="sig-block">
        <tr>
            <td style="width: 50%;"></td>
            <td style="width: 50%; text-align: center;">
                <br>ลงชื่อ........................................................<br>
                (' . $curriculum_head_disp . ')<br>
                หัวหน้างานพัฒนาหลักสูตรการเรียนการสอน
            </td>
        </tr>
    </table>';

    $html .= '<table class="sig-block" style="margin-top: 16px;">
        <tr>
            <td style="width: 50%; padding-right: 12px;">
                <strong>ความเห็นรองผู้อำนวยการฝ่ายวิชาการ</strong><br>
                ...........................................................................<br>
                ...........................................................................<br>
                <div style="text-align: center; margin-top: 12px;">
                    ลงชื่อ........................................................<br>
                    (' . $vp_name . ')<br>
                    ' . $vp_pos . '
                </div>
            </td>
            <td style="width: 50%; padding-left: 12px; border: 1px solid #000; padding: 10px;">
                <strong>ความเห็นผู้อำนวยการฯ</strong><br>
                ' . $box_empty . ' ทราบ<br>
                ' . $box_empty . ' มอบ รองฯ วิชาการ / หน.งานพัฒนาหลักสูตรฯ / หน.แผนกวิชา ใช้เป็นข้อมูลในการพัฒนาการจัดการเรียนการสอนเพื่อเพิ่มผลสัมฤทธิ์ทางการเรียนของผู้เรียน
                <div style="text-align: center; margin-top: 12px;">
                    ลงชื่อ........................................................<br>
                    (' . $director_name . ')<br>
                    ' . $director_pos . '
                </div>
            </td>
        </tr>
    </table>';

    // PAGE 2: ตารางสรุปรายสาขาวิชา (หน้า 185)
    $html .= '<pagebreak />';
    $html .= '<div class="report-title">รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพ<br>ของครูผู้สอน ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<table class="data-table">
        <thead>
            <tr>
                <th style="width: 8%;">ที่</th>
                <th style="width: 36%;">สาขาวิชา</th>
                <th style="width: 14%;">จำนวน<br>ครูผู้สอน</th>
                <th style="width: 30%;">จำนวนครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพตามกระบวนการจัดทำแผนการเรียนรู้ทุกรายวิชาที่ทำการสอน</th>
                <th style="width: 12%;">ร้อยละ</th>
            </tr>
        </thead>
        <tbody>';

    $idx = 1;
    foreach ($data['departments'] as $dname => $dinfo) {
        $html .= '<tr>
            <td class="text-center">' . $idx++ . '.</td>
            <td>สาขาวิชา' . htmlspecialchars($dname) . '</td>
            <td class="text-center">' . $dinfo['total_teachers'] . '</td>
            <td class="text-center">' . $dinfo['qualified_teachers'] . '</td>
            <td class="text-center">' . number_format($dinfo['percent_teachers'], 2) . '</td>
        </tr>';
    }
    $html .= '<tr style="font-weight: bold; background-color: #f2f2f2;">
            <td colspan="2" class="text-center">รวม</td>
            <td class="text-center">' . $college['total_teachers'] . '</td>
            <td class="text-center">' . $college['qualified_teachers'] . '</td>
            <td class="text-center">' . number_format($college['percent'], 2) . '</td>
        </tr>';
    $html .= '</tbody></table>';

    // PAGE 3: ตารางเทียบค่าเป้าหมายกลาง 80% + หน้าสรุป (หน้า 186-187)
    $html .= '<pagebreak />';
    $html .= '<div class="report-title">รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพ<br>ของครูผู้สอน ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<table class="data-table">
        <thead>
            <tr>
                <th style="width: 18%;">จำนวนครูผู้สอน<br>ทั้งหมด</th>
                <th style="width: 24%;">จำนวนครูผู้สอนที่จัดทำแผน<br>การจัดการเรียนรู้ที่เน้นผู้เรียน<br>เป็นสำคัญที่มีคุณภาพ</th>
                <th style="width: 24%;">ร้อยละของครูผู้สอนที่จัดทำแผน<br>การจัดการเรียนรู้ที่เน้นผู้เรียน<br>เป็นสำคัญที่มีคุณภาพ</th>
                <th style="width: 17%;">ค่าเป้าหมายของ<br>สถานศึกษา<br>(ร้อยละ)</th>
                <th style="width: 17%;">ค่าเป้าหมายกลาง<br>(ร้อยละ)</th>
            </tr>
        </thead>
        <tbody>
            <tr style="font-weight: bold; font-size: 16pt;">
                <td class="text-center" style="padding: 12px;">' . $college['total_teachers'] . '</td>
                <td class="text-center" style="padding: 12px;">' . $college['qualified_teachers'] . '</td>
                <td class="text-center" style="padding: 12px;">' . number_format($college['percent'], 2) . '</td>
                <td class="text-center" style="padding: 12px;">' . $school_target . '</td>
                <td class="text-center" style="padding: 12px;">80</td>
            </tr>
        </tbody>
    </table>';

    $html .= '<div class="note-box" style="margin-bottom: 18px;">
        <strong>หมายเหตุ :</strong> การคำนวณร้อยละของครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพ = (จำนวนครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้ที่มีคุณภาพครบทุกรายวิชา ÷ จำนวนครูผู้สอนทั้งหมด) × 100
    </div>';

    $html .= '<div style="margin-top: 14px;">
        <div style="font-weight: bold; margin-bottom: 6px;">สรุปผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>
        1. ในภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' ' . $college_name . ' มีครูผู้สอนทั้งหมด จำนวน <strong>' . $college['total_teachers'] . '</strong> คน<br>
        2. มีครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพตามกระบวนการจัดทำแผนการจัดการเรียนรู้ทุกรายวิชาที่ทำการสอน จำนวน <strong>' . $college['qualified_teachers'] . '</strong> คน คิดเป็นร้อยละ <strong>' . number_format($college['percent'], 2) . '</strong> ของครูผู้สอนทั้งหมด<br>
        3. ค่าเป้าหมายของสถานศึกษา ร้อยละ <strong>' . $school_target . '</strong><br>
        4. ค่าเป้าหมายกลาง ร้อยละ <strong>80</strong> ของครูผู้สอนทั้งหมด
    </div>';

    $html .= '<table class="sig-block" style="margin-top: 26px;">
        <tr>
            <td style="width: 50%;"></td>
            <td style="width: 50%; text-align: center;">
                ลงชื่อ........................................................<br>
                (' . $curriculum_head_disp . ')<br>
                หัวหน้างานพัฒนาหลักสูตรการเรียนการสอน
            </td>
        </tr>
    </table>';
}

try {
    $defaultConfig = (new \Mpdf\Config\ConfigVariables())->getDefaults();
    $fontDirs = $defaultConfig['fontDir'];
    $defaultFontConfig = (new \Mpdf\Config\FontVariables())->getDefaults();
    $fontData = $defaultFontConfig['fontdata'];

    $mpdf = new \Mpdf\Mpdf([
        'fontDir' => array_merge($fontDirs, [
            __DIR__ . '/../fonts',
        ]),
        'fontdata' => $fontData + [
            'sarabun' => [
                'R' => 'THSarabunNew.ttf',
                'B' => 'THSarabunNew-Bold.ttf',
                'I' => 'THSarabunNew-Italic.ttf',
                'BI' => 'THSarabunNew-BoldItalic.ttf',
            ]
        ],
        'default_font' => 'sarabun',
        'default_font_size' => 16,
        'format' => 'A4',
        'margin_left' => 20,
        'margin_right' => 18,
        'margin_top' => 15,
        'margin_bottom' => 15,
        'tempDir' => __DIR__ . '/../uploads'
    ]);
    $mpdf->shrink_tables_to_fit = 1;
    $mpdf->SetTitle('รายงานการตรวจแผนการจัดการเรียนรู้ 2.2.1');
    $mpdf->WriteHTML($html);
    $mpdf->Output($pdf_filename, 'I');
} catch (Exception $e) {
    die("<h3>เกิดข้อผิดพลาดในการสร้าง PDF:</h3><pre>" . htmlspecialchars($e->getMessage()) . "</pre>");
}
?>
