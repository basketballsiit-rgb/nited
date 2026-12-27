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

$ind = $_GET['ind'] ?? '222';
if (!in_array($ind, ['222', '224', '225'], true)) {
    $ind = '222';
}
$type = $_GET['type'] ?? 'college'; // 'department' or 'college'
$year_id = isset($_GET['year_id']) ? intval($_GET['year_id']) : 0;
$department = isset($_GET['department']) ? trim($_GET['department']) : '';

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
$methods_224 = getQa224Methods();
$aspects_225 = getQa225Aspects();

$college_name = htmlspecialchars($settings['college_name'] ?: 'วิทยาลัยสารพัดช่างน่าน');
$curriculum_head = trim((string)($settings['curriculum_head_name'] ?? ''));
$curriculum_head_disp = $curriculum_head !== '' ? htmlspecialchars($curriculum_head) : '.............................................';
$school_target = number_format(floatval($settings['school_target_percent'] ?? 80), 0);

$today_date = date('Y-m-d');
$thai_today = formatThaiDateFull($today_date);

$exec_director = getExecutiveForDate($pdo, 'ผู้อำนวยการ', $today_date);
$exec_vp = getExecutiveForDate($pdo, 'รองผู้อำนวยการฝ่ายวิชาการ', $today_date);

$director_name = !empty($exec_director['executive_name']) ? htmlspecialchars($exec_director['executive_name']) : '.............................................';
$vp_name = !empty($exec_vp['executive_name']) ? htmlspecialchars($exec_vp['executive_name']) : '.............................................';
$vp_pos = !empty($exec_vp['display_position']) ? htmlspecialchars($exec_vp['display_position']) : 'รองผู้อำนวยการฝ่ายวิชาการ';

$krut_path = __DIR__ . '/../assets/images/krut.png';
$logo_path = __DIR__ . '/../assets/images/logo.png';
$krut_img = file_exists($krut_path) ? '<img src="' . $krut_path . '" style="height: 15mm; width: auto;">' : '';
$logo_img = file_exists($logo_path) ? '<img src="' . $logo_path . '" style="height: 20mm; width: auto; margin-bottom: 4px;">' : '';

$check_mark = '<span style="font-family: dejavusans; font-size: 10pt;">&#10004;</span>';
$box_empty = '<span style="font-family: dejavusans; font-size: 10pt;">&#9744;</span>';
$dotted_sep = '........................................................................................................................';

// Official wording per indicator (2569 Manual pages 191-197, 211-217, 221-227)
$cfg = [
    '222' => [
        'title_short' => 'รายงานผลการนำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญไปใช้ในการจัดการเรียนการสอนของครูผู้สอน',
        'title_line1' => 'รายงานผลการนำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญไปใช้ในการจัดการเรียนการสอน',
        'title_line2_prefix' => 'ของครูผู้สอน ',
        'qualified_phrase' => 'ที่ได้นำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญไปใช้ในการจัดการเรียนการสอนทุกรายวิชาที่ทำการสอน',
        'col_college_qualified' => 'จำนวนครูผู้สอนที่ได้นำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญไปใช้ในการจัดการเรียนการสอนทุกรายวิชาที่ทำการสอน',
        'formula_label' => 'ร้อยละของครูผู้สอนที่นำแผนการจัดการเรียนรู้<br>ที่เน้นผู้เรียนเป็นสำคัญไปใช้ในการจัดการเรียนการสอน',
        'formula_num' => 'จำนวนครูผู้สอนที่นำแผนการจัดการเรียนรู้<br>ที่เน้นผู้เรียนเป็นสำคัญไปใช้ในการจัดการเรียนการสอน',
        'director_action' => 'ใช้เป็นข้อมูลในการส่งเสริม สนับสนุนให้ครูผู้สอนนำแผนการจัดการเรียนรู้ไปใช้ในการจัดการเรียนการสอนเพื่อเพิ่มผลสัมฤทธิ์ทางการเรียนของผู้เรียน',
    ],
    '224' => [
        'title_short' => 'รายงานผลการจัดการเรียนการสอนด้วยเทคนิควิธีการสอนที่หลากหลาย',
        'title_line1' => 'รายงานผลการจัดการเรียนการสอนด้วยเทคนิควิธีการสอนที่หลากหลาย',
        'title_line2_prefix' => '',
        'qualified_phrase' => 'ที่จัดการเรียนการสอนด้วยเทคนิควิธีการสอนที่หลากหลายทุกรายวิชาที่ทำการสอน',
        'col_college_qualified' => 'จำนวนครูผู้สอนที่จัดการเรียนการสอนด้วยเทคนิควิธีการสอนที่หลากหลายทุกรายวิชาที่จัดการเรียนการสอน',
        'formula_label' => 'ร้อยละของครูผู้สอนที่จัดการเรียนการสอน<br>ด้วยเทคนิควิธีการสอนที่หลากหลาย',
        'formula_num' => 'จำนวนครูผู้สอนที่จัดการเรียนการสอน<br>ด้วยเทคนิควิธีการสอนที่หลากหลาย',
        'director_action' => 'ใช้เป็นข้อมูลในการส่งเสริม สนับสนุนและพัฒนาครูผู้สอนให้มีความรู้ ความสามารถในการจัดการเรียนการสอนด้วยเทคนิควิธีการสอนที่หลากหลายของสถานศึกษา',
    ],
    '225' => [
        'title_short' => 'รายงานผลการบริหารจัดการชั้นเรียนที่เหมาะสมของครูผู้สอน',
        'title_line1' => 'รายงานผลการบริหารจัดการชั้นเรียนที่เหมาะสมของครูผู้สอน',
        'title_line2_prefix' => '',
        'qualified_phrase' => 'ที่มีการบริหารจัดการชั้นเรียนที่เหมาะสมครบทั้ง 5 ด้าน ในทุกรายวิชาที่ทำการสอน',
        'col_college_qualified' => 'จำนวนครูผู้สอนที่บริหารจัดการชั้นเรียนครบทั้ง 5 ด้าน ในทุกรายวิชาที่ทำการสอน',
        'formula_label' => 'ร้อยละของครูผู้สอนที่บริหารจัดการ<br>ชั้นเรียนที่เหมาะสม',
        'formula_num' => 'จำนวนครูผู้สอนที่บริหารจัดการชั้นเรียนที่เหมาะสม',
        'director_action' => 'ใช้เป็นข้อมูลในการส่งเสริม สนับสนุนให้ครูผู้สอนสามารถบริหารจัดการชั้นเรียนได้อย่างมีประสิทธิภาพ',
    ],
][$ind];

// Strict /thai-official-saraban calibrated CSS for mPDF
$css = '
<style>
    body, div, span, p {
        font-family: "sarabun", sans-serif;
        font-size: 11pt;
        line-height: 1.45;
        color: #000000;
    }
    .memo-top-table { width: 100%; border-collapse: collapse; margin-bottom: 2px; }
    .memo-top-table td { border: none; padding: 0; vertical-align: bottom; }
    .memo-heading { font-size: 20pt; font-weight: bold; text-align: center; line-height: 1.1; }
    .memo-field-table { width: 100%; border-collapse: collapse; margin-top: 2px; margin-bottom: 2px; }
    .memo-field-table td { border: none; padding: 1px 0; vertical-align: bottom; font-size: 11pt; line-height: 1.4; }
    .memo-label { font-size: 14pt; font-weight: bold; white-space: nowrap; padding-right: 4px; }
    .memo-dotted { border-bottom: 1px dotted #000000; font-size: 11pt; padding-bottom: 1px; }
    .memo-rule { border-bottom: 1.5pt solid #000000; height: 1px; margin: 4px 0 8px 0; }
    .memo-indent { text-indent: 2.0cm; text-align: left; margin: 4px 0; font-size: 11pt; line-height: 1.48; }
    .memo-list-item { margin: 2px 0; text-indent: 1.5cm; font-size: 11pt; line-height: 1.45; }
    .sig-table { width: 100%; border-collapse: collapse; page-break-inside: avoid; }
    .sig-table td { border: none; vertical-align: top; font-size: 11pt; line-height: 1.45; }
    .report-header { text-align: center; margin-bottom: 4px; }
    .report-title { font-size: 11pt; font-weight: bold; text-align: center; line-height: 1.45; margin: 2px 0; }
    .report-dots { text-align: center; font-size: 10pt; letter-spacing: 0.5px; margin: 2px 0 8px 0; }
    table.qa-table { width: 100%; border-collapse: collapse; margin-top: 4px; margin-bottom: 10px; table-layout: fixed; }
    table.qa-table thead { display: table-header-group; }
    table.qa-table th, table.qa-table td { border: 1px solid #000000; padding: 4px 5px; font-size: 10pt; line-height: 1.42; vertical-align: middle; }
    table.qa-table th { background-color: #d9d9d9; font-weight: bold; text-align: center; }
    .text-center { text-align: center; }
    .note-section { font-size: 10pt; line-height: 1.45; margin-top: 8px; }
    .summary-heading { font-size: 11pt; font-weight: bold; margin-bottom: 6px; }
    .summary-line { font-size: 11pt; line-height: 1.5; text-indent: 1.5cm; margin: 3px 0; }
    table.formula-table { width: 100%; border-collapse: collapse; margin-top: 22px; }
    table.formula-table td { border: none; font-size: 10pt; line-height: 1.4; vertical-align: middle; text-align: center; padding: 2px 4px; }
</style>
';

$html = $css;
$pdf_filename = "QA_{$ind}_{$type}_" . date('Ymd_His') . '.pdf';

if ($type === 'department') {
    if ($department === '') {
        die("กรุณาระบุสาขาวิชาที่ต้องการพิมพ์รายงาน");
    }
    $data = computeQaSupervisionData($pdo, $year_id, $ind, $department);
    $dinfo = $data['departments'][$department] ?? null;
    if (!$dinfo) {
        die("ไม่พบข้อมูลสาขาวิชา: " . htmlspecialchars($department));
    }

    $dept_esc = htmlspecialchars($department);
    $dept_head_raw = trim((string)($dept_heads[$department] ?? ''));
    $dept_head_disp = $dept_head_raw !== '' ? htmlspecialchars($dept_head_raw) : '.............................................';

    // ==================== PAGE 1: บันทึกข้อความระดับสาขา (หน้า 191 / 211 / 221) ====================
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
                . thaiWrapForMpdf($cfg['title_short'] . ' สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year)
            . '</td>
        </tr>
    </table>';
    $html .= '<div class="memo-rule"></div>';

    $html .= '<div style="margin: 2px 0;"><strong>เรียน</strong>&nbsp;&nbsp;ผู้อำนวยการ' . $college_name . '</div>';
    $html .= '<table class="memo-field-table" style="margin-top: 3px; margin-bottom: 4px;">
        <tr>
            <td style="width: 17%; vertical-align: top; font-weight: bold;">สิ่งที่ส่งมาด้วย</td>
            <td style="width: 83%; vertical-align: top;">'
                . thaiWrapForMpdf('1. ' . $cfg['title_short'] . ' สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' จำนวน 1 ชุด')
            . '</td>
        </tr>
    </table>';

    $p1_sup_dept = 'ตามที่ ' . $college_name . ' ได้ดำเนินการนิเทศและติดตามการจัดการเรียนการสอนของครูผู้สอน ประจำภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' นั้น';
    $p2_sup_dept = 'ในการนี้ แผนกวิชา' . $dept_esc . ' ได้ดำเนินการรวบรวมและสรุปผลเรียบร้อยแล้ว โดยมีครูผู้สอนทั้งหมดจำนวน ' . $dinfo['total_teachers'] . ' คน มีครูผู้สอน' . $cfg['qualified_phrase'] . ' จำนวน ' . $dinfo['qualified_teachers'] . ' คน คิดเป็นร้อยละ ' . number_format($dinfo['percent_teachers'], 2) . ' ดังรายละเอียดปรากฏตามสิ่งที่ส่งมาด้วย';
    $html .= '<div class="memo-indent" style="margin-top: 8px;">' . thaiWrapForMpdf($p1_sup_dept) . '</div>';
    $html .= '<div class="memo-indent">' . thaiWrapForMpdf($p2_sup_dept) . '</div>';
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
        ' . $box_empty . ' มอบ รองฯวิชาการ/หน.งานพัฒนาหลักสูตรฯ/หน.แผนกวิชา ' . $cfg['director_action'] . '
        <div style="text-align: center; margin-top: 12px; margin-left: -1.5cm;">
            ลงชื่อ............................................................<br>
            (' . $director_name . ')
        </div>
    </div>';

    // ==================== PAGE 2: ตารางระดับสาขาวิชา (หน้า 192 / 212 / 222) ====================
    $html .= '<pagebreak />';
    $html .= '<div class="report-header">' . $logo_img . '</div>';
    $html .= '<div class="report-title">' . $cfg['title_line1'] . '<br>' . $cfg['title_line2_prefix'] . 'สาขาวิชา' . $dept_esc . ' ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<div class="report-dots">' . $dotted_sep . '</div>';

    if ($ind === '222') {
        $html .= '<table class="qa-table" autosize="1">
            <thead>
                <tr>
                    <th style="width: 7%;">ที่</th>
                    <th style="width: 34%;">ชื่อ - สกุล ครูผู้สอน</th>
                    <th style="width: 15%;">จำนวนรายวิชา<br>ที่ทำการสอน</th>
                    <th style="width: 32%;">จำนวนแผนการจัดการเรียนรู้ฯ<br>ที่นำไปใช้ในการจัดการเรียนการสอนจริง</th>
                    <th style="width: 12%;">ร้อยละ</th>
                </tr>
            </thead>
            <tbody>';
        $idx = 1;
        foreach ($dinfo['teachers'] as $t) {
            $html .= '<tr>
                <td class="text-center">' . $idx++ . '.</td>
                <td>' . thaiWrapForMpdf(htmlspecialchars($t['name'])) . '</td>
                <td class="text-center">' . $t['total_subjects'] . '</td>
                <td class="text-center">' . $t['passed_count'] . '</td>
                <td class="text-center">' . number_format($t['percent'], 2) . '</td>
            </tr>';
        }
        $html .= '<tr style="font-weight: bold;">
            <td colspan="2" class="text-center">รวม</td>
            <td class="text-center">' . $dinfo['total_subjects_sum'] . '</td>
            <td class="text-center">' . $dinfo['passed_subjects_sum'] . '</td>
            <td class="text-center">' . number_format($dinfo['percent_subjects'], 2) . '</td>
        </tr></tbody></table>';
    } elseif ($ind === '224') {
        $method_headers = [
            1 => 'บรรยาย',
            2 => 'สาธิต/<br>ทดลอง',
            3 => 'ฝึกปฏิบัติ<br>งานจริง',
            4 => 'กิจกรรม<br>กลุ่ม',
            5 => 'สืบค้นด้วย<br>ตนเอง',
            6 => 'อื่น ๆ',
        ];
        $html .= '<table class="qa-table" autosize="1">
            <thead>
                <tr>
                    <th rowspan="2" style="width: 6%;">ที่</th>
                    <th rowspan="2" style="width: 37%;">ชื่อ – สกุล ครูผู้สอน / รายวิชา</th>
                    <th colspan="6" style="width: 57%;">เทคนิควิธีการสอนที่หลากหลาย</th>
                </tr>
                <tr>';
        foreach ($method_headers as $mh) {
            $html .= '<th style="width: 9.5%; padding: 4px 2px; white-space: nowrap;">' . $mh . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        $tno = 1;
        foreach ($dinfo['teachers'] as $t) {
            $html .= '<tr>
                <td class="text-center" style="border-bottom: none;">' . $tno++ . '.</td>
                <td colspan="7">' . thaiWrapForMpdf(htmlspecialchars($t['name'])) . '</td>
            </tr>';
            if (empty($t['supervisions'])) {
                $html .= '<tr><td style="border-top: none;"></td><td style="padding-left: 14px; color: #555;">- ยังไม่มีข้อมูลการนิเทศ</td><td></td><td></td><td></td><td></td><td></td><td></td></tr>';
            } else {
                $cnt_s = count($t['supervisions']);
                foreach ($t['supervisions'] as $si => $sp) {
                    $b_td = ($si < $cnt_s - 1) ? 'border-top: none; border-bottom: none;' : 'border-top: none;';
                    $stitle = trim(($sp['subject_code'] ?? '') . ' ' . ($sp['subject_name'] ?? ''));
                    $html .= '<tr><td style="' . $b_td . '"></td><td style="padding-left: 14px;">- วิชา ' . thaiWrapForMpdf(htmlspecialchars($stitle)) . '</td>';
                    foreach ($methods_224 as $mno => $mlabel) {
                        $html .= '<td class="text-center">' . (in_array($mno, $sp['methods'], true) ? $check_mark : '') . '</td>';
                    }
                    $html .= '</tr>';
                }
            }
        }
        $html .= '</tbody></table>';
        $html .= '<div class="note-section"><strong>หมายเหตุ :</strong> เทคนิควิธีการสอนที่หลากหลาย ให้ใส่เครื่องหมาย ' . $check_mark . ' ในช่องที่มีการดำเนินการ</div>';
    } else {
        // 225
        $html .= '<table class="qa-table" autosize="1">
            <thead>
                <tr>
                    <th rowspan="2" style="width: 7%;">ที่</th>
                    <th rowspan="2" style="width: 43%;">ชื่อ – สกุล/รายวิชา</th>
                    <th colspan="5" style="width: 50%;">การบริหารจัดการชั้นเรียนที่เหมาะสมของครูผู้สอน 5 ด้าน</th>
                </tr>
                <tr>';
        foreach ($aspects_225 as $ainfo) {
            $html .= '<th style="width: 10%; padding: 4px 2px; white-space: nowrap;">' . htmlspecialchars($ainfo['short']) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        $tno = 1;
        foreach ($dinfo['teachers'] as $t) {
            $html .= '<tr>
                <td class="text-center" style="border-bottom: none;">' . $tno++ . '.</td>
                <td colspan="6">' . thaiWrapForMpdf(htmlspecialchars($t['name'])) . '</td>
            </tr>';
            if (empty($t['supervisions'])) {
                $html .= '<tr><td style="border-top: none;"></td><td style="padding-left: 14px; color: #555;">- ยังไม่มีข้อมูลการนิเทศ</td><td></td><td></td><td></td><td></td><td></td></tr>';
            } else {
                $cnt_s = count($t['supervisions']);
                foreach ($t['supervisions'] as $si => $sp) {
                    $b_td = ($si < $cnt_s - 1) ? 'border-top: none; border-bottom: none;' : 'border-top: none;';
                    $stitle = trim(($sp['subject_code'] ?? '') . ' ' . ($sp['subject_name'] ?? ''));
                    $html .= '<tr><td style="' . $b_td . '"></td><td style="padding-left: 14px;">- วิชา ' . thaiWrapForMpdf(htmlspecialchars($stitle)) . '</td>';
                    foreach ($aspects_225 as $ano => $ainfo) {
                        $html .= '<td class="text-center">' . (in_array($ano, $sp['aspects'], true) ? $check_mark : '') . '</td>';
                    }
                    $html .= '</tr>';
                }
            }
        }
        $html .= '</tbody></table>';
        $html .= '<div class="note-section">
            <strong>หมายเหตุ :</strong> 1. การบริหารจัดการชั้นเรียนที่เหมาะสมของครูผู้สอน 5 ด้าน ให้ใส่เครื่องหมาย ' . $check_mark . ' ในช่องที่มีการดำเนินการ<br>
            2. การบริหารจัดการชั้นเรียนที่เหมาะสม มีการดำเนินการ 5 ด้าน ดังนี้<br>';
        foreach ($aspects_225 as $ano => $ainfo) {
            $html .= '&nbsp;&nbsp;&nbsp;&nbsp;' . $ano . ') ' . thaiWrapForMpdf(htmlspecialchars($ainfo['full'])) . '<br>';
        }
        $html .= '</div>';
    }

    // ==================== PAGE 3: หน้าสรุประดับสาขาวิชา (หน้า 193 / 213 / 223) ====================
    $html .= '<pagebreak />';
    $html .= '<div style="margin-top: 10mm;">';
    $html .= '<div class="summary-heading">สรุป</div>';
    $html .= '<div class="summary-line">' . thaiWrapForMpdf('1. ในภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' สาขาวิชา' . $dept_esc . ' มีครูผู้สอน ทั้งหมด จำนวน ' . $dinfo['total_teachers'] . ' คน') . '</div>';
    $html .= '<div class="summary-line">' . thaiWrapForMpdf('2. มีครูผู้สอน' . $cfg['qualified_phrase'] . ' จำนวน ' . $dinfo['qualified_teachers'] . ' คน คิดเป็นร้อยละ ' . number_format($dinfo['percent_teachers'], 2) . ' ของครูผู้สอนสาขาวิชา' . $dept_esc . 'ทั้งหมด') . '</div>';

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
    // ==================== COLLEGE-WIDE REPORT (หน้า 194-197 / 214-217 / 224-227) ====================
    $data = computeQaSupervisionData($pdo, $year_id, $ind, '');
    $college = $data['college'];

    // PAGE 1: บันทึกข้อความภาพรวมสถานศึกษา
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
                . thaiWrapForMpdf($cfg['title_short'] . ' ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year)
            . '</td>
        </tr>
    </table>';
    $html .= '<div class="memo-rule"></div>';

    $html .= '<div style="margin: 2px 0;"><strong>เรียน</strong>&nbsp;&nbsp;ผู้อำนวยการ' . $college_name . '</div>';
    $html .= '<table class="memo-field-table" style="margin-top: 3px; margin-bottom: 4px;">
        <tr>
            <td style="width: 17%; vertical-align: top; font-weight: bold;">สิ่งที่ส่งมาด้วย</td>
            <td style="width: 83%; vertical-align: top;">'
                . thaiWrapForMpdf('1. ' . $cfg['title_short'] . ' ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' จำนวน 1 ชุด')
            . '</td>
        </tr>
    </table>';

    $p1_sup_col = 'ตามที่ ' . $college_name . ' ได้มอบหมายให้งานพัฒนาหลักสูตรการเรียนการสอนดำเนินการนิเทศและติดตามการจัดการเรียนการสอนของครูผู้สอน ประจำภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' นั้น';
    $p2_sup_col = 'ในการนี้ งานพัฒนาหลักสูตรการเรียนการสอนได้ดำเนินการรวบรวมและสรุปผลในภาพรวมของสถานศึกษาเรียบร้อยแล้ว โดยมีครูผู้สอนทั้งหมดจำนวน ' . $college['total_teachers'] . ' คน มีครูผู้สอน' . $cfg['qualified_phrase'] . ' จำนวน ' . $college['qualified_teachers'] . ' คน คิดเป็นร้อยละ ' . number_format($college['percent'], 2) . ' ดังรายละเอียดปรากฏตามสิ่งที่ส่งมาด้วย';
    $html .= '<div class="memo-indent" style="margin-top: 8px;">' . thaiWrapForMpdf($p1_sup_col) . '</div>';
    $html .= '<div class="memo-indent">' . thaiWrapForMpdf($p2_sup_col) . '</div>';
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
        ' . $box_empty . ' มอบ รองฯวิชาการ/หน.งานพัฒนาหลักสูตรฯ/หน.แผนกวิชา ' . $cfg['director_action'] . '
        <div style="text-align: center; margin-top: 12px; margin-left: -1.5cm;">
            ลงชื่อ............................................................<br>
            (' . $director_name . ')
        </div>
    </div>';

    // PAGE 2: ตารางสรุปรายสาขาวิชา
    $html .= '<pagebreak />';
    $html .= '<div class="report-header">' . $logo_img . '</div>';
    $html .= '<div class="report-title">' . $cfg['title_line1'] . '<br>' . $cfg['title_line2_prefix'] . 'ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<div class="report-dots">' . $dotted_sep . '</div>';

    $html .= '<table class="qa-table" autosize="1">
        <thead>
            <tr>
                <th style="width: 7%;">ที่</th>
                <th style="width: 34%;">สาขาวิชา</th>
                <th style="width: 13%;">จำนวน<br>ครูผู้สอน</th>
                <th style="width: 34%;">' . thaiWrapForMpdf($cfg['col_college_qualified']) . '</th>
                <th style="width: 12%;">ร้อยละ</th>
            </tr>
        </thead>
        <tbody>';
    $idx = 1;
    foreach ($data['departments'] as $dname => $dinfo) {
        $html .= '<tr>
            <td class="text-center">' . $idx++ . '.</td>
            <td>สาขาวิชา' . thaiWrapForMpdf(htmlspecialchars($dname)) . '</td>
            <td class="text-center">' . $dinfo['total_teachers'] . '</td>
            <td class="text-center">' . $dinfo['qualified_teachers'] . '</td>
            <td class="text-center">' . number_format($dinfo['percent_teachers'], 2) . '</td>
        </tr>';
    }
    $html .= '<tr style="font-weight: bold;">
        <td colspan="2" class="text-center">รวม</td>
        <td class="text-center">' . $college['total_teachers'] . '</td>
        <td class="text-center">' . $college['qualified_teachers'] . '</td>
        <td class="text-center">' . number_format($college['percent'], 2) . '</td>
    </tr></tbody></table>';

    if ($ind === '225') {
        $html .= '<div class="note-section"><strong>หมายเหตุ :</strong> การบริหารจัดการชั้นเรียนที่เหมาะสม มีการดำเนินการ 5 ด้าน ดังนี้<br>';
        foreach ($aspects_225 as $ano => $ainfo) {
            $html .= '&nbsp;&nbsp;&nbsp;&nbsp;' . $ano . ') ' . thaiWrapForMpdf(htmlspecialchars($ainfo['full'])) . '<br>';
        }
        $html .= '</div>';
    }

    // PAGE 3: ตารางเทียบค่าเป้าหมายกลาง 80% + สูตรคำนวณ
    $html .= '<pagebreak />';
    $html .= '<div class="report-header">' . $logo_img . '</div>';
    $html .= '<div class="report-title">' . $cfg['title_line1'] . '<br>' . $cfg['title_line2_prefix'] . 'ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<div class="report-dots">' . $dotted_sep . '</div>';

    $th_num = implode('<br>', array_map('thaiWrapForMpdf', explode('<br>', $cfg['formula_num'])));
    $th_lbl = implode('<br>', array_map('thaiWrapForMpdf', explode('<br>', $cfg['formula_label'])));

    $html .= '<table class="qa-table" autosize="1">
        <thead>
            <tr>
                <th style="width: 16%;">' . thaiWrapForMpdf('จำนวนครูผู้สอนทั้งหมด') . '</th>
                <th style="width: 26%;">' . $th_num . '</th>
                <th style="width: 26%;">' . $th_lbl . '</th>
                <th style="width: 16%;">ค่าเป้าหมายของ<br>สถานศึกษา<br>(ร้อยละ)</th>
                <th style="width: 16%;">ค่าเป้าหมายกลาง<br>(ร้อยละ)</th>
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

    $html .= '<div class="note-section"><strong>หมายเหตุ :</strong> ' . thaiWrapForMpdf('การคำนวณ' . strip_tags(str_replace('<br>', '', $cfg['formula_label']))) . '</div>';

    $html .= '<table class="formula-table">
        <tr>
            <td rowspan="2" style="width: 39%;">' . $cfg['formula_label'] . '</td>
            <td rowspan="2" style="width: 5%; font-size: 12pt;">=</td>
            <td style="width: 44%; border-bottom: 1px solid #000000; padding-bottom: 4px;">' . $cfg['formula_num'] . '</td>
            <td rowspan="2" style="width: 12%; text-align: left; padding-left: 8px;">X 100</td>
        </tr>
        <tr>
            <td style="padding-top: 4px;">จำนวนครูผู้สอนทั้งหมด</td>
        </tr>
    </table>';

    // PAGE 4: หน้าสรุปภาพรวมสถานศึกษา
    $html .= '<pagebreak />';
    $html .= '<div style="margin-top: 10mm;">';
    $html .= '<div class="report-title" style="margin-bottom: 12px;">สรุป' . $cfg['title_line1'] . '<br>' . $cfg['title_line2_prefix'] . 'ในภาพรวมของสถานศึกษา ภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . '</div>';
    $html .= '<div class="summary-line">' . thaiWrapForMpdf('1. ในภาคเรียนที่ ' . $term . ' ปีการศึกษา ' . $year . ' ' . $college_name . ' มีครูผู้สอน ทั้งหมด จำนวน ' . $college['total_teachers'] . ' คน') . '</div>';
    $html .= '<div class="summary-line">' . thaiWrapForMpdf('2. มีครูผู้สอน' . $cfg['qualified_phrase'] . ' จำนวน ' . $college['qualified_teachers'] . ' คน คิดเป็นร้อยละ ' . number_format($college['percent'], 2) . ' ของครูผู้สอนทั้งหมด') . '</div>';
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
    $mpdf->SetTitle('รายงานประกันคุณภาพ ' . $ind);
    $mpdf->WriteHTML($html);
    $mpdf->Output($pdf_filename, 'I');
} catch (Exception $e) {
    die("<h3>เกิดข้อผิดพลาดในการสร้าง PDF:</h3><pre>" . htmlspecialchars($e->getMessage()) . "</pre>");
}
?>
