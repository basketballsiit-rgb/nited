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

$krut_path = __DIR__ . '/../assets/images/krut.png';
$logo_path = __DIR__ . '/../assets/images/logo.png';
$krut_img = file_exists($krut_path) ? '<img src="' . $krut_path . '" style="height: 15mm; width: auto;">' : '';
$logo_img = file_exists($logo_path) ? '<img src="' . $logo_path . '" style="height: 20mm; width: auto; margin-bottom: 4px;">' : '';

$check_mark = '<span style="font-family: dejavusans; font-size: 10pt;">&#10004;</span>';
$box_empty = '<span style="font-family: dejavusans; font-size: 10pt;">&#9744;</span>';
$dotted_sep = '........................................................................................................................';

$css = '
<style>
    body, div, span, p {
        font-family: "sarabun", sans-serif;
        font-size: 11pt;
        line-height: 1.45;
        color: #000000;
    }
    /* Calibrated mPDF sizes for THSarabunNew matching Thai Official Memo (Word 29pt / 20pt / 16pt) */
    .memo-top-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 2px;
    }
    .memo-top-table td {
        border: none;
        padding: 0;
        vertical-align: bottom;
    }
    .memo-heading {
        font-size: 20pt;
        font-weight: bold;
        text-align: center;
        line-height: 1.1;
    }
    .memo-field-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 2px;
        margin-bottom: 2px;
    }
    .memo-field-table td {
        border: none;
        padding: 1px 0;
        vertical-align: bottom;
        font-size: 11pt;
        line-height: 1.4;
    }
    .memo-label {
        font-size: 14pt;
        font-weight: bold;
        white-space: nowrap;
        padding-right: 4px;
    }
    .memo-dotted {
        border-bottom: 1px dotted #000000;
        font-size: 11pt;
        padding-bottom: 1px;
    }
    .memo-rule {
        border-bottom: 1.5pt solid #000000;
        height: 1px;
        margin: 4px 0 8px 0;
    }
    .memo-indent {
        text-indent: 2.0cm;
        text-align: left;
        margin: 4px 0;
        font-size: 11pt;
        line-height: 1.48;
    }
    .memo-list-item {
        margin: 2px 0;
        text-indent: 1.5cm;
        font-size: 11pt;
        line-height: 1.45;
    }
    .sig-table {
        width: 100%;
        border-collapse: collapse;
        page-break-inside: avoid;
    }
    .sig-table td {
        border: none;
        vertical-align: top;
        font-size: 11pt;
        line-height: 1.45;
    }
    /* Official Report Table Styling (ต้นฉบับหน้า 181, 182, 185, 186) */
    .report-header {
        text-align: center;
        margin-bottom: 4px;
    }
    .report-title {
        font-size: 11pt;
        font-weight: bold;
        text-align: center;
        line-height: 1.45;
        margin: 2px 0;
    }
    .report-dots {
        text-align: center;
        font-size: 10pt;
        letter-spacing: 0.5px;
        margin: 2px 0 8px 0;
    }
    table.qa-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 4px;
        margin-bottom: 10px;
        table-layout: fixed;
    }
    table.qa-table thead {
        display: table-header-group;
    }
    table.qa-table th, table.qa-table td {
        border: 1px solid #000000;
        padding: 4px 5px;
        font-size: 10pt;
        line-height: 1.42;
        vertical-align: middle;
    }
    table.qa-table th {
        background-color: #d9d9d9;
        font-weight: bold;
        text-align: center;
    }
    .text-center { text-align: center; }
    .text-left { text-align: left; }
    .text-right { text-align: right; }
    .note-section {
        font-size: 11pt;
        line-height: 1.48;
        margin-top: 8px;
    }
    .summary-heading {
        font-size: 11pt;
        font-weight: bold;
        margin-bottom: 6px;
    }
    .summary-line {
        font-size: 11pt;
        line-height: 1.5;
        text-indent: 1.5cm;
        margin: 3px 0;
    }
    table.formula-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 22px;
    }
    table.formula-table td {
        border: none;
        font-size: 10pt;
        line-height: 1.4;
        vertical-align: middle;
        text-align: center;
        padding: 2px 4px;
    }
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

    // ==================== PAGE 1: บันทึกข้อความระดับสาขา (ต้นฉบับหน้า 180) ====================
    $html .= '<table class="memo-top-table">
        <tr>
            <td style="width: 18%; text-align: left;">' . $krut_img . '</td>
            <td style="width: 64%;" class="memo-heading">บันทึกข้อความ</td>
            <td style="width: 18%;"></td>
        </tr>
    </table>';

    $html .= '<table class="memo-field-table">
        <tr>
            <td class="memo-label" style="width: 15%;">ส่วนราชการ</td>
            <td style="width: 85%; font-size: 11pt;">แผนกวิชา' . $dept_esc . ' ' . $college_name . '</td>
        </tr>
    </table>';
    $html .= '<table class="memo-field-table">
        <tr>
            <td class="memo-label" style="width: 5%;">ที่</td>
            <td style="width: 47%; font-size: 11pt;">..........................................................</td>
            <td class="memo-label" style="width: 8%;">วันที่</td>
            <td style="width: 40%; font-size: 11pt;">' . $thai_today . '</td>
        </tr>
    </table>';
    $html .= '<table class="memo-field-table">
        <tr>
            <td class="memo-label" style="width: 8%; vertical-align: top;">เรื่อง</td>
            <td style="width: 92%; font-size: 11pt; line-height: 1.42; padding-top: 2px;">'
                . thaiWrapForMpdf('รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year)
            . '</td>
        </tr>
    </table>';
    $html .= '<div class="memo-rule"></div>';

    $html .= '<div style="margin: 2px 0;"><strong>เรียน</strong>&nbsp;&nbsp;ผู้อำนวยการ' . $college_name . '</div>';
    $html .= '<table class="memo-field-table" style="margin-top: 3px; margin-bottom: 4px;">
        <tr>
            <td style="width: 17%; vertical-align: top; font-weight: bold;">สิ่งที่ส่งมาด้วย</td>
            <td style="width: 83%; vertical-align: top;">
                <div>' . thaiWrapForMpdf('1. รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' จำนวน 1 ชุด') . '</div>
                <div>' . thaiWrapForMpdf('2. รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพตามกระบวนการจัดทำแผนการจัดการเรียนรู้ของครูผู้สอน สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' จำนวน 1 ชุด') . '</div>
            </td>
        </tr>
    </table>';

    $p1_dept_221 = 'ตามที่ ' . $college_name . ' ได้กำหนดให้ครูผู้สอนจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพตามกระบวนการจัดทำแผนการจัดการเรียนรู้ ประจำภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' นั้น';
    $p2_dept_221 = 'ในการนี้ แผนกวิชา' . $dept_esc . ' ได้ดำเนินการตรวจสอบและสรุปผลการจัดทำแผนการจัดการเรียนรู้ของครูผู้สอนในสาขาวิชาเรียบร้อยแล้ว โดยมีครูผู้สอนทั้งหมดจำนวน ' . $dinfo['total_teachers'] . ' คน จัดทำแผนการจัดการเรียนรู้ที่มีคุณภาพครบทุกรายวิชาที่ทำการสอน จำนวน ' . $dinfo['qualified_teachers'] . ' คน คิดเป็นร้อยละ ' . number_format($dinfo['percent_teachers'], 2) . ' ดังรายละเอียดปรากฏตามสิ่งที่ส่งมาด้วย';
    $html .= '<div class="memo-indent" style="margin-top: 8px;">' . thaiWrapForMpdf($p1_dept_221) . '</div>';
    $html .= '<div class="memo-indent">' . thaiWrapForMpdf($p2_dept_221) . '</div>';
    $html .= '<div class="memo-indent">จึงเรียนมาเพื่อโปรดทราบและพิจารณา</div>';

    $html .= '<table class="sig-table" style="margin-top: 10px;">
        <tr>
            <td style="width: 48%;"></td>
            <td style="width: 52%; text-align: center;">
                ลงชื่อ......................................................<br>
                (' . $dept_head_disp . ')<br>
                หัวหน้าแผนกวิชา' . $dept_esc . '
            </td>
        </tr>
    </table>';

    $html .= '<table class="sig-table" style="margin-top: 14px;">
        <tr>
            <td style="width: 50%; padding-right: 10px; text-align: center;">
                ความเห็นหัวหน้างานพัฒนาหลักสูตรการเรียนการสอน<br>
                ...........................................................................<br>
                ลงชื่อ..........................................................<br>
                (' . $curriculum_head_disp . ')
            </td>
            <td style="width: 50%; padding-left: 10px; text-align: center;">
                ความเห็นรองผู้อำนวยการฝ่ายวิชาการ<br>
                ...........................................................................<br>
                ลงชื่อ..........................................................<br>
                (' . $vp_name . ')<br>
                ' . thaiWrapForMpdf($vp_pos) . '
            </td>
        </tr>
    </table>';

    $html .= '<div style="margin-top: 14px; margin-left: 1.5cm; page-break-inside: avoid;">
        <strong>ความเห็นผู้อำนวยการฯ</strong><br>
        ' . $box_empty . ' ทราบ<br>
        ' . $box_empty . ' มอบ รองฯวิชาการ/หน.งานพัฒนาหลักสูตรฯ/หน.แผนกวิชา ใช้เป็นข้อมูล<br>
        ในการพัฒนาการจัดการเรียนการสอนเพื่อเพิ่มผลสัมฤทธิ์ทางการเรียนของผู้เรียน
        <div style="text-align: center; margin-top: 12px; margin-left: -1.5cm;">
            ลงชื่อ............................................................<br>
            (' . $director_name . ')
        </div>
    </div>';

    // ==================== PAGE 2: ตาราง 5 กระบวนการ (ต้นฉบับหน้า 181) ====================
    $html .= '<pagebreak />';
    $html .= '<div class="report-header">' . $logo_img . '</div>';
    $html .= '<div class="report-title">รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน<br>สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<div class="report-dots">' . $dotted_sep . '</div>';

    $html .= '<table class="qa-table" autosize="1">
        <thead>
            <tr>
                <th rowspan="2" style="width: 8%; padding: 4px 2px; white-space: nowrap;">ลำดับ</th>
                <th rowspan="2" style="width: 32%;">ชื่อ – สกุล/รายวิชาที่ทำการสอน</th>
                <th colspan="5" style="width: 60%;">แผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพ<br>ตามกระบวนการจัดทำแผนการเรียนรู้</th>
            </tr>
            <tr>
                <th style="width: 12%; padding: 4px 1px; white-space: nowrap;">กระบวนการ<br>ที่ 1</th>
                <th style="width: 12%; padding: 4px 1px; white-space: nowrap;">กระบวนการ<br>ที่ 2</th>
                <th style="width: 12%; padding: 4px 1px; white-space: nowrap;">กระบวนการ<br>ที่ 3</th>
                <th style="width: 12%; padding: 4px 1px; white-space: nowrap;">กระบวนการ<br>ที่ 4</th>
                <th style="width: 12%; padding: 4px 1px; white-space: nowrap;">กระบวนการ<br>ที่ 5</th>
            </tr>
        </thead>
        <tbody>';

    $tno = 1;
    foreach ($dinfo['teachers'] as $t) {
        $html .= '<tr>
            <td class="text-center" style="border-bottom: none;">' . $tno++ . '.</td>
            <td colspan="6" style="font-weight: normal;">' . thaiWrapForMpdf(htmlspecialchars($t['name'])) . '</td>
        </tr>';
        if (empty($t['plans'])) {
            $html .= '<tr>
                <td style="border-top: none;"></td>
                <td style="padding-left: 14px; color: #555;">- ยังไม่มีข้อมูลแผนการจัดการเรียนรู้</td>
                <td></td><td></td><td></td><td></td><td></td>
            </tr>';
        } else {
            $p_total = count($t['plans']);
            foreach ($t['plans'] as $p_idx => $pl) {
                $subj_title = trim(($pl['subject_code'] ?? '') . ' ' . ($pl['subject_name'] ?? ''));
                $td_no_border = ($p_idx < $p_total - 1) ? 'border-top: none; border-bottom: none;' : 'border-top: none;';
                $html .= '<tr>
                    <td style="' . $td_no_border . '"></td>
                    <td style="padding-left: 14px;">- วิชา ' . thaiWrapForMpdf(htmlspecialchars($subj_title)) . '</td>';
                for ($p = 1; $p <= 5; $p++) {
                    $html .= '<td class="text-center">' . (!empty($pl['processes'][$p]) ? $check_mark : '') . '</td>';
                }
                $html .= '</tr>';
            }
        }
    }
    $html .= '</tbody></table>';

    $html .= '<div class="note-section">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="width: 13%; vertical-align: top; border: none; font-weight: bold; font-size: 11pt;">หมายเหตุ :</td>
                <td style="width: 87%; vertical-align: top; border: none; font-size: 11pt; line-height: 1.48;">
                    1. 5 กระบวนการ ให้ใส่เครื่องหมาย ' . $check_mark . ' ในช่องที่มีการดำเนินการ<br>
                    2. คุณภาพการจัดทำแผนการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญ ประกอบด้วย 5 กระบวนการ ดังนี้<br>';
    foreach ($qa_processes as $pno => $pinfo) {
        $html .= '&nbsp;&nbsp;&nbsp;&nbsp;' . $pno . ') ' . thaiWrapForMpdf(htmlspecialchars($pinfo['full'])) . '<br>';
    }
    $html .= '      </td>
            </tr>
        </table>
    </div>';

    // ==================== PAGE 3: ตารางสรุปร้อยละรายบุคคล (ต้นฉบับหน้า 182) ====================
    $html .= '<pagebreak />';
    $html .= '<div class="report-header">' . $logo_img . '</div>';
    $html .= '<div class="report-title">รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพ<br>ตามกระบวนการจัดทำแผนการจัดการเรียนรู้ของครูผู้สอน<br>สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<div class="report-dots">' . $dotted_sep . '</div>';

    $html .= '<table class="qa-table" autosize="1">
        <thead>
            <tr>
                <th style="width: 7%;">ที่</th>
                <th style="width: 34%;">ชื่อ - สกุล</th>
                <th style="width: 15%;">จำนวนรายวิชา<br>ที่ทำการสอน</th>
                <th style="width: 32%;">' . thaiWrapForMpdf('จำนวนรายวิชาที่จัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพ') . '<br>' . thaiWrapForMpdf('ตามกระบวนการจัดทำแผนการเรียนรู้') . '</th>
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
    $html .= '<tr>
            <td colspan="2" class="text-center" style="font-weight: bold;">รวม</td>
            <td class="text-center" style="font-weight: bold;">' . $dinfo['total_subjects_sum'] . '</td>
            <td class="text-center" style="font-weight: bold;">' . $dinfo['approved_subjects_sum'] . '</td>
            <td class="text-center" style="font-weight: bold;">' . number_format($dinfo['percent_subjects'], 2) . '</td>
        </tr>';
    $html .= '</tbody></table>';

    // ==================== PAGE 4: หน้าสรุประดับสาขาวิชา (ต้นฉบับหน้า 183) ====================
    $html .= '<pagebreak />';
    $html .= '<div style="margin-top: 10mm;">';
    $html .= '<div class="summary-heading">สรุป</div>';
    $html .= '<div class="summary-line">' . thaiWrapForMpdf('1. ในภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' สาขาวิชา' . $dept_esc . ' มีครูผู้สอน ทั้งหมด จำนวน ' . $dinfo['total_teachers'] . ' คน') . '</div>';
    $html .= '<div class="summary-line">' . thaiWrapForMpdf('2. มีครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพตามกระบวนการจัดทำแผนการจัดการเรียนรู้ทุกรายวิชาที่ทำการสอน จำนวน ' . $dinfo['qualified_teachers'] . ' คน คิดเป็นร้อยละ ' . number_format($dinfo['percent_teachers'], 2) . ' ของครูผู้สอนสาขาวิชา' . $dept_esc . 'ทั้งหมด') . '</div>';

    $html .= '<table class="sig-table" style="margin-top: 32px;">
        <tr>
            <td style="width: 48%;"></td>
            <td style="width: 52%; text-align: center;">
                ลงชื่อ......................................................<br>
                (' . $dept_head_disp . ')<br>
                หัวหน้าแผนกวิชา' . $dept_esc . '
            </td>
        </tr>
    </table>';
    $html .= '</div>';

} else {
    // ==================== COLLEGE-WIDE REPORT (ต้นฉบับหน้า 184-187) ====================
    $data = computeQa221Data($pdo, $year_id, '');
    $college = $data['college'];
    $pdf_filename = 'QA_221_College_' . date('Ymd_His') . '.pdf';

    // ==================== PAGE 1: บันทึกข้อความภาพรวมสถานศึกษา (ต้นฉบับหน้า 184) ====================
    $html .= '<table class="memo-top-table">
        <tr>
            <td style="width: 18%; text-align: left;">' . $krut_img . '</td>
            <td style="width: 64%;" class="memo-heading">บันทึกข้อความ</td>
            <td style="width: 18%;"></td>
        </tr>
    </table>';

    $html .= '<table class="memo-field-table">
        <tr>
            <td class="memo-label" style="width: 15%;">ส่วนราชการ</td>
            <td style="width: 85%; font-size: 11pt;">งานพัฒนาหลักสูตรการเรียนการสอน ' . $college_name . '</td>
        </tr>
    </table>';
    $html .= '<table class="memo-field-table">
        <tr>
            <td class="memo-label" style="width: 5%;">ที่</td>
            <td style="width: 47%; font-size: 11pt;">..........................................................</td>
            <td class="memo-label" style="width: 8%;">วันที่</td>
            <td style="width: 40%; font-size: 11pt;">' . $thai_today . '</td>
        </tr>
    </table>';
    $html .= '<table class="memo-field-table">
        <tr>
            <td class="memo-label" style="width: 8%; vertical-align: top;">เรื่อง</td>
            <td style="width: 92%; font-size: 11pt; line-height: 1.42; padding-top: 2px;">'
                . thaiWrapForMpdf('รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year)
            . '</td>
        </tr>
    </table>';
    $html .= '<div class="memo-rule"></div>';

    $html .= '<div style="margin: 2px 0;"><strong>เรียน</strong>&nbsp;&nbsp;ผู้อำนวยการ' . $college_name . '</div>';
    $html .= '<table class="memo-field-table" style="margin-top: 3px; margin-bottom: 4px;">
        <tr>
            <td style="width: 17%; vertical-align: top; font-weight: bold;">สิ่งที่ส่งมาด้วย</td>
            <td style="width: 83%; vertical-align: top;">'
                . thaiWrapForMpdf('1. รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' จำนวน 1 ชุด')
            . '</td>
        </tr>
    </table>';

    $p1_col_221 = 'ตามที่ ' . $college_name . ' ได้มอบหมายให้งานพัฒนาหลักสูตรการเรียนการสอนดำเนินการส่งเสริม สนับสนุน และตรวจสอบการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพของครูผู้สอน ประจำภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' นั้น';
    $p2_col_221 = 'ในการนี้ งานพัฒนาหลักสูตรการเรียนการสอนได้ดำเนินการรวบรวมและสรุปผลการจัดทำแผนการจัดการเรียนรู้ในภาพรวมของสถานศึกษาเรียบร้อยแล้ว โดยมีครูผู้สอนทั้งหมดจำนวน ' . $college['total_teachers'] . ' คน จัดทำแผนการจัดการเรียนรู้ที่มีคุณภาพครบทุกรายวิชาที่ทำการสอน จำนวน ' . $college['qualified_teachers'] . ' คน คิดเป็นร้อยละ ' . number_format($college['percent'], 2) . ' ดังรายละเอียดปรากฏตามสิ่งที่ส่งมาด้วย';
    $html .= '<div class="memo-indent" style="margin-top: 8px;">' . thaiWrapForMpdf($p1_col_221) . '</div>';
    $html .= '<div class="memo-indent">' . thaiWrapForMpdf($p2_col_221) . '</div>';
    $html .= '<div class="memo-indent">จึงเรียนมาเพื่อโปรดทราบและพิจารณา</div>';

    $html .= '<table class="sig-table" style="margin-top: 12px;">
        <tr>
            <td style="width: 48%;"></td>
            <td style="width: 52%; text-align: center;">
                ลงชื่อ......................................................<br>
                (' . $curriculum_head_disp . ')<br>
                หัวหน้างานพัฒนาหลักสูตรการเรียนการสอน
            </td>
        </tr>
    </table>';

    $html .= '<table class="sig-table" style="margin-top: 10px;">
        <tr>
            <td style="width: 58%; text-align: center;">
                ความเห็นรองผู้อำนวยการฝ่ายวิชาการ<br>
                ..................................................................................<br>
                ลงชื่อ..........................................................<br>
                (' . $vp_name . ')<br>
                ' . thaiWrapForMpdf($vp_pos) . '
            </td>
            <td style="width: 42%;"></td>
        </tr>
    </table>';

    $html .= '<div style="margin-top: 14px; margin-left: 1.5cm; page-break-inside: avoid;">
        <strong>ความเห็นผู้อำนวยการฯ</strong><br>
        ' . $box_empty . ' ทราบ<br>
        ' . $box_empty . ' มอบ รองฯวิชาการ/หน.งานพัฒนาหลักสูตรฯ/หน.แผนกวิชา ใช้เป็นข้อมูล<br>
        ในการพัฒนาการจัดการเรียนการสอนเพื่อเพิ่มผลสัมฤทธิ์ทางการเรียนของผู้เรียน
        <div style="text-align: center; margin-top: 12px; margin-left: -1.5cm;">
            ลงชื่อ............................................................<br>
            (' . $director_name . ')
        </div>
    </div>';

    // ==================== PAGE 2: ตารางสรุปรายสาขาวิชา (ต้นฉบับหน้า 185) ====================
    $html .= '<pagebreak />';
    $html .= '<div class="report-header">' . $logo_img . '</div>';
    $html .= '<div class="report-title">รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพ<br>ตามกระบวนการจัดทำแผนการจัดการเรียนรู้ของครูผู้สอน<br>ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<div class="report-dots">' . $dotted_sep . '</div>';

    $html .= '<table class="qa-table" autosize="1">
        <thead>
            <tr>
                <th style="width: 7%;">ที่</th>
                <th style="width: 34%;">สาขาวิชา</th>
                <th style="width: 13%;">จำนวน<br>ครูผู้สอน</th>
                <th style="width: 34%;">' . thaiWrapForMpdf('จำนวนครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพตามกระบวนการจัดทำแผนการเรียนรู้ทุกรายวิชาที่ทำการสอน') . '</th>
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
    $html .= '<tr>
            <td colspan="2" class="text-center" style="font-weight: bold;">รวม</td>
            <td class="text-center" style="font-weight: bold;">' . $college['total_teachers'] . '</td>
            <td class="text-center" style="font-weight: bold;">' . $college['qualified_teachers'] . '</td>
            <td class="text-center" style="font-weight: bold;">' . number_format($college['percent'], 2) . '</td>
        </tr>';
    $html .= '</tbody></table>';

    // ==================== PAGE 3: ตารางเทียบค่าเป้าหมายกลาง 80% + สูตรคำนวณ (ต้นฉบับหน้า 186) ====================
    $html .= '<pagebreak />';
    $html .= '<div class="report-header">' . $logo_img . '</div>';
    $html .= '<div class="report-title">รายงานผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพ<br>ตามกระบวนการจัดทำแผนการจัดการเรียนรู้ของครูผู้สอน<br>ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<div class="report-dots">' . $dotted_sep . '</div>';

    $html .= '<table class="qa-table" autosize="1">
        <thead>
            <tr>
                <th style="width: 18%;">จำนวนครูผู้สอนทั้งหมด</th>
                <th style="width: 22%;">' . thaiWrapForMpdf('จำนวนครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญ') . '</th>
                <th style="width: 24%;">' . thaiWrapForMpdf('ร้อยละของครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญ') . '</th>
                <th style="width: 18%;">ค่าเป้าหมายของ<br>สถานศึกษา<br>(ร้อยละ)</th>
                <th style="width: 18%;">ค่าเป้าหมายกลาง<br>(ร้อยละ)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="text-center" style="padding: 10px;">' . $college['total_teachers'] . '</td>
                <td class="text-center" style="padding: 10px;">' . $college['qualified_teachers'] . '</td>
                <td class="text-center" style="padding: 10px;">' . number_format($college['percent'], 2) . '</td>
                <td class="text-center" style="padding: 10px;">' . $school_target . '</td>
                <td class="text-center" style="padding: 10px;">80</td>
            </tr>
        </tbody>
    </table>';

    $html .= '<div class="note-section">
        <strong>หมายเหตุ :</strong> การคำนวณร้อยละของครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญ
    </div>';

    $html .= '<table class="formula-table">
        <tr>
            <td rowspan="2" style="width: 39%;">ร้อยละของครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้<br>ที่เน้นผู้เรียนเป็นสำคัญ</td>
            <td rowspan="2" style="width: 5%; font-size: 12pt;">=</td>
            <td style="width: 44%; border-bottom: 1px solid #000000; padding-bottom: 4px;">จำนวนครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้<br>ที่เน้นผู้เรียนเป็นสำคัญ</td>
            <td rowspan="2" style="width: 12%; text-align: left; padding-left: 8px;">X 100</td>
        </tr>
        <tr>
            <td style="padding-top: 4px;">จำนวนครูผู้สอนทั้งหมด</td>
        </tr>
    </table>';

    // ==================== PAGE 4: หน้าสรุปภาพรวมสถานศึกษา (ต้นฉบับหน้า 187) ====================
    $html .= '<pagebreak />';
    $html .= '<div style="margin-top: 10mm;">';
    $html .= '<div class="report-title" style="margin-bottom: 12px;">สรุปผลการจัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพ<br>ตามกระบวนการจัดทำแผนการจัดการเรียนรู้ของครูผู้สอน ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<div class="summary-line">' . thaiWrapForMpdf('1. ในภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' ' . $college_name . ' มีครูผู้สอน ทั้งหมด จำนวน ' . $college['total_teachers'] . ' คน') . '</div>';
    $html .= '<div class="summary-line">' . thaiWrapForMpdf('2. มีครูผู้สอนที่จัดทำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญตามกระบวนการจัดทำแผนการจัดการเรียนรู้ทุกรายวิชาที่ทำการสอน จำนวน ' . $college['qualified_teachers'] . ' คน คิดเป็นร้อยละ ' . number_format($college['percent'], 2) . ' ของครูผู้สอนทั้งหมด') . '</div>';
    $html .= '<div class="summary-line">3. ค่าเป้าหมายของสถานศึกษา ร้อยละ ' . $school_target . '</div>';
    $html .= '<div class="summary-line">4. ค่าเป้าหมายกลาง ร้อยละ 80 ของครูผู้สอนทั้งหมด</div>';

    $html .= '<table class="sig-table" style="margin-top: 34px;">
        <tr>
            <td style="width: 48%;"></td>
            <td style="width: 52%; text-align: center;">
                ลงชื่อ......................................................<br>
                (' . $curriculum_head_disp . ')<br>
                หัวหน้างานพัฒนาหลักสูตรการเรียนการสอน
            </td>
        </tr>
    </table>';
    $html .= '</div>';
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
        'default_font_size' => 11,
        'format' => 'A4',
        'margin_left' => 25,
        'margin_right' => 20,
        'margin_top' => 15,
        'margin_bottom' => 18,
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
