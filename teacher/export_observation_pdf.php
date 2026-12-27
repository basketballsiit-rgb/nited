<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if ($_SESSION['role'] !== 'teacher' && $_SESSION['role'] !== 'supervisor' && $_SESSION['role'] !== 'executive' && $_SESSION['role'] !== 'admin') {
    die("Unauthorized");
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/executive_helper.php';
require_once __DIR__ . '/../includes/qa_report_helper.php';
ensureQa221Tables($pdo);
require_once __DIR__ . '/../includes/signature_helper.php';

// Check if vendor folder exists
if (!file_exists(__DIR__ . '/../vendor/autoload.php')) {
    die("<h3>ข้อผิดพลาด: ไม่พบโฟลเดอร์ vendor</h3><p>คุณลืมอัปโหลดโฟลเดอร์ 'vendor' ขึ้นเซิร์ฟเวอร์ หรือยังไม่ได้รัน 'composer install' ครับ</p>");
}
require_once __DIR__ . '/../vendor/autoload.php';

$teacher_id = $_SESSION['user_id'];
$supervision_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// If executive or supervisor is viewing, we allow them if they are evaluating or are admins/exec.
// For simplicity, let's just allow if supervision exists.
$stmt = $pdo->prepare("
    SELECT s.*, u.name as teacher_name, u.department, su.name as supervisor_name, ay.year, ay.term 
    FROM supervisions s 
    LEFT JOIN users u ON s.teacher_id = u.id 
    LEFT JOIN users su ON s.supervisor_id = su.id
    LEFT JOIN academic_years ay ON s.academic_year_id = ay.id
    WHERE s.id = ? AND s.status = 'completed'
");
$stmt->execute([$supervision_id]);
$supervision = $stmt->fetch();

if (!$supervision) {
    die("No completed observation found.");
}

// Security: Check if user is the teacher, supervisor, or executive
if ($_SESSION['role'] === 'teacher' && $supervision['teacher_id'] != $_SESSION['user_id']) {
    die("Unauthorized access to this document.");
}
if ($_SESSION['role'] === 'supervisor' && $supervision['supervisor_id'] != $_SESSION['user_id']) {
    if ($supervision['teacher_id'] != $_SESSION['user_id']) {
         die("Unauthorized access to this document.");
    }
}

// Fetch results
$stmt = $pdo->prepare("
    SELECT r.score, r.comment, i.description, i.max_score, c.title as category_title, c.weight
    FROM supervision_results r
    JOIN criteria_items i ON r.criteria_item_id = i.id
    JOIN criteria_categories c ON i.category_id = c.id
    WHERE r.supervision_id = ?
    ORDER BY c.id ASC, i.id ASC
");
$stmt->execute([$supervision_id]);
$results = $stmt->fetchAll();

$grouped_results = [];
foreach ($results as $r) {
    $cat = $r['category_title'];
    if (!isset($grouped_results[$cat])) {
        $grouped_results[$cat] = [];
    }
    $grouped_results[$cat][] = $r;
}

// Variables for Header
$subject_code = htmlspecialchars($supervision['subject_code'] ?? '-');
$subject_name = htmlspecialchars($supervision['subject_name'] ?? '-');
$level = htmlspecialchars($supervision['level'] ?? '-');
$department = !empty($supervision['teaching_department']) ? htmlspecialchars($supervision['teaching_department']) : htmlspecialchars($supervision['department'] ?? '-');
$teacher_name = htmlspecialchars($supervision['teacher_name'] ?? '-');
$term = htmlspecialchars($supervision['term'] ?? '-');
$year = htmlspecialchars($supervision['year'] ?? '-');
$date = date('d/m/Y', strtotime($supervision['scheduled_date']));
$doc_date = date('Y-m-d', strtotime($supervision['scheduled_date']));
$start_time = date('H:i', strtotime($supervision['scheduled_date']));
$end_time = date('H:i', strtotime($supervision['end_time']));
$supervisor_name = htmlspecialchars(getEvaluatorNameForDate($pdo, $supervision['supervisor_id'], $supervision['supervisor_name'] ?? '-', $doc_date));
$exec_vp_academic = getExecutiveForDate($pdo, 'รองผู้อำนวยการฝ่ายวิชาการ', $doc_date);
$exec_director = getExecutiveForDate($pdo, 'ผู้อำนวยการ', $doc_date);
$signature_path_db = $supervision['signature_path'] ?? '';
$sig_local = '';
if (!empty($signature_path_db)) {
    $clean_path = preg_replace('#^/nited/#', '', $signature_path_db);
    $sig_local = __DIR__ . '/../' . $clean_path;
}

$html = '
<style>
    body, div, span, p {
        font-family: "sarabun", sans-serif;
        font-size: 10.5pt;
        color: #000;
        line-height: 1.32;
    }
    table, th, td {
        font-family: "sarabun", sans-serif;
        font-size: 10.5pt;
        line-height: 1.32;
    }
    .header {
        text-align: center;
        font-size: 11pt;
        font-weight: bold;
        line-height: 1.35;
        margin-bottom: 2px;
    }
    .paragraph-intro {
        text-align: center;
        font-size: 10.5pt;
        font-weight: normal;
        line-height: 1.32;
        margin-bottom: 4px;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 3px;
    }
    th, td {
        border: none;
        padding: 0.5px 2px;
        vertical-align: top;
    }
    th {
        text-align: left;
        font-weight: bold;
    }
    .text-right {
        text-align: right;
    }
    .text-center {
        text-align: center;
    }
    .cat-title {
        font-weight: bold;
        padding-top: 2px;
        padding-bottom: 0px;
    }
    .signature-area {
        margin-top: 2px;
        width: 100%;
        page-break-inside: avoid;
    }
    .sig-box {
        text-align: center;
        font-size: 10.5pt;
        font-weight: bold;
        line-height: 1.32;
    }
</style>
';

$html .= '<div class="header">รายงานผลการนิเทศการจัดการเรียนการสอน</div>';

$html .= '<div class="paragraph-intro">';
$html .= "รายงานผลการนิเทศการจัดการเรียนการสอน รายวิชา {$subject_code} {$subject_name} ระดับ {$level} สาขาวิชา {$department} ของ {$teacher_name} ภาคเรียนที่ {$term} ปีการศึกษา {$year} วันที่ทำการนิเทศ {$date} เวลา {$start_time} - {$end_time} น. โดยมีรายละเอียดผลการประเมินดังนี้";
$html .= '</div>';


$html .= '<table autosize="1">';
$html .= '<thead><tr>';
$html .= '<th style="width: 72%;">รายการประเมิน</th>';
$html .= '<th class="text-center" style="width: 14%;">คะแนนสูงสุด</th>';
$html .= '<th class="text-center" style="width: 14%;">คะแนนที่ได้</th>';
$html .= '</tr></thead>';
$html .= '<tbody>';

$total_score = 0;
$total_max = 0;

foreach ($grouped_results as $cat => $items) {
    $html .= '<tr><td colspan="3" class="cat-title">' . htmlspecialchars($cat) . '</td></tr>';
    foreach ($items as $item) {
        $raw_desc = $item['description'];
        $raw_desc = preg_replace("/\r|\n/", " ", $raw_desc);
        $desc = htmlspecialchars(trim($raw_desc));
        
        $max = $item['max_score'];
        $score = $item['score'];
        $total_max += $max;
        $total_score += $score;
        
        $html .= '<tr>';
        $html .= '<td style="padding-left: 12px;">-&nbsp;' . thaiWrapForMpdf($desc) . '</td>';
        $html .= '<td class="text-center">' . $max . '</td>';
        $html .= '<td class="text-center">' . $score . '</td>';
        $html .= '</tr>';
        
        if (!empty($item['comment'])) {
            $html .= '<tr>';
            $html .= '<td colspan="3" style="padding-left: 30px; color: #555; font-size: 11pt;">หมายเหตุ: ' . htmlspecialchars($item['comment']) . '</td>';
            $html .= '</tr>';
        }
    }
}

$html .= '<tr>';
$html .= '<td class="text-right" style="font-weight:bold; padding-top:4px;">รวมคะแนนทั้งสิ้น:</td>';
$html .= '<td class="text-center" style="font-weight:bold; padding-top:4px;">' . $total_max . '</td>';
$html .= '<td class="text-center" style="font-weight:bold; padding-top:4px;">' . $total_score . '</td>';
$html .= '</tr>';

$percent = ($total_max > 0) ? round(($total_score / $total_max) * 100, 2) : 0;
$html .= '<tr>';
$html .= '<td class="text-right" style="font-weight:bold;">คิดเป็นร้อยละ:</td>';
$html .= '<td colspan="2" class="text-center" style="font-weight:bold;">' . $percent . '%</td>';
$html .= '</tr>';

$html .= '</tbody></table>';

// QA 2.2.4 & 2.2.5 Details (if recorded)
$obs_methods = [];
if (!empty($supervision['qa_teaching_methods'])) {
    $dec = json_decode($supervision['qa_teaching_methods'], true);
    if (is_array($dec)) $obs_methods = array_map('intval', $dec);
}
$obs_aspects = [];
if (!empty($supervision['qa_classroom_aspects'])) {
    $dec = json_decode($supervision['qa_classroom_aspects'], true);
    if (is_array($dec)) $obs_aspects = array_map('intval', $dec);
}

if (!empty($obs_methods) || !empty($obs_aspects)) {
    $box_checked = '<span style="font-family: dejavusans; font-size: 9pt;">&#9745;</span>';
    $box_empty   = '<span style="font-family: dejavusans; font-size: 9pt;">&#9744;</span>';
    $qa_224_list = getQa224Methods();
    $qa_225_list = getQa225Aspects();

    $html .= '<div style="margin-top: 3px; padding: 4px 8px; border: 1px solid #000; font-size: 10.5pt; line-height: 1.3; page-break-inside: avoid;">';
    if (!empty($obs_methods)) {
        $m_parts = [];
        foreach ($qa_224_list as $mno => $mlabel) {
            $ic = in_array($mno, $obs_methods, true) ? $box_checked : $box_empty;
            $m_parts[] = '<span style="white-space: nowrap;">' . $ic . '&nbsp;' . htmlspecialchars($mlabel) . '</span>';
        }
        $html .= '<div style="margin-bottom: 2px; font-size: 10.5pt; line-height: 1.3;"><strong>เทคนิควิธีการสอนที่หลากหลาย :</strong><br>'
               . implode('&nbsp;&nbsp;&nbsp;', $m_parts) . '</div>';
    }
    if (!empty($obs_aspects)) {
        $html .= '<div style="font-size: 10.5pt; line-height: 1.3;"><strong>การบริหารจัดการชั้นเรียนที่เหมาะสม 5 ด้าน :</strong><br>';
        foreach ($qa_225_list as $ano => $ainfo) {
            $ic = in_array($ano, $obs_aspects, true) ? $box_checked : $box_empty;
            $html .= $ic . '&nbsp;' . htmlspecialchars($ainfo['short'] . ' ' . $ainfo['full']) . '<br>';
        }
        $html .= '</div>';
    }
    $html .= '</div>';
}

// Signature
$html .= '<table class="signature-area"><tr>';

// Left: Teacher
$html .= '<td style="width: 50%; vertical-align: top;" class="sig-box">';
$html .= '<table style="width: 100%; border: none; margin-top: 2px;">';
$html .= '<tr>';
$html .= '<td style="width: 25%; height: 38px; text-align: right; vertical-align: bottom; border: none; padding: 0 5px 2px 0; font-size: 10.5pt; font-weight: normal;">(ลงชื่อ)</td>';
$html .= '<td style="width: 75%; height: 38px; text-align: center; vertical-align: bottom; border: none; padding: 0 0 2px 0; font-size: 10.5pt; font-weight: normal;">';

$teacher_sig = $supervision['teacher_signature_path'] ?? '';
$t_sig_local = !empty($teacher_sig) ? __DIR__ . '/..' . str_replace('/nited', '', $teacher_sig) : '';
$t_sig_local = !empty($t_sig_local) ? getCleanSignaturePath($t_sig_local) : '';

if (!empty($t_sig_local) && file_exists($t_sig_local)) {
    $html .= '<img src="' . $t_sig_local . '" style="max-height: 35px; max-width: 130px;">';
} else {
    $html .= '...................................................';
}

$html .= '</td>';
$html .= '</tr>';
$html .= '<tr>';
$html .= '<td style="border: none; padding: 0;"></td>';
$html .= '<td style="text-align: center; vertical-align: top; border: none; padding: 1px 0 0 0; font-size: 10.5pt; font-weight: normal;">';
$html .= '(' . $teacher_name . ')<br>';
$html .= 'ครูผู้สอน / ผู้รับการนิเทศ<br>';
if (!empty($supervision['teacher_signed_at'])) {
    $html .= '<span style="font-size: 9pt; color: #555;">วันที่รับทราบ: ' . date('d/m/Y', strtotime($supervision['teacher_signed_at'])) . '</span>';
}
$html .= '</td>';
$html .= '</tr>';
$html .= '</table>';
$html .= '</td>';

// Right: Supervisor
$html .= '<td style="width: 50%; vertical-align: top;" class="sig-box">';
$html .= '<table style="width: 100%; border: none; margin-top: 2px;">';
$html .= '<tr>';
$html .= '<td style="width: 25%; height: 38px; text-align: right; vertical-align: bottom; border: none; padding: 0 5px 2px 0; font-size: 10.5pt; font-weight: normal;">(ลงชื่อ)</td>';
$html .= '<td style="width: 75%; height: 38px; text-align: center; vertical-align: bottom; border: none; padding: 0 0 2px 0; font-size: 10.5pt; font-weight: normal;">';
if (!empty($sig_local) && file_exists($sig_local)) {
    $sig_local = getCleanSignaturePath($sig_local);
    $html .= '<img src="' . $sig_local . '" style="max-height: 35px; max-width: 130px;">';
} else {
    $html .= '...................................................';
}
$html .= '</td>';
$html .= '</tr>';
$html .= '<tr>';
$html .= '<td style="border: none; padding: 0;"></td>';
$html .= '<td style="text-align: center; vertical-align: top; border: none; padding: 1px 0 0 0; font-size: 10.5pt; font-weight: normal;">';
$html .= '(' . $supervisor_name . ')<br>';
$html .= 'กรรมการนิเทศ';
$html .= '</td>';
$html .= '</tr>';
$html .= '</table>';
$html .= '</td>';

$html .= '</tr></table>';

// Photos (if any)
$photo_path_1 = $supervision['photo_path'] ?? '';
$photo_path_2 = $supervision['photo_path_2'] ?? '';

if (!empty($photo_path_1) || !empty($photo_path_2)) {
    $html .= '<div style="text-align: center; page-break-before: always; padding-top: 20px;">';
    $html .= '<div style="font-size: 11pt; font-weight: bold; margin-bottom: 20px;">ภาพถ่ายประกอบการนิเทศ</div>';
    
    if (!empty($photo_path_1)) {
        $p1_local = __DIR__ . '/../' . $photo_path_1;
        if (file_exists($p1_local)) {
            $html .= '<div style="margin-bottom: 30px; text-align: center;">';
            $html .= '<img src="' . $p1_local . '" style="max-height: 380px; max-width: 600px; border: 1px solid #ccc; padding: 5px;">';
            $html .= '</div>';
        } else {
            $html .= '<div style="color:red; font-size:11pt; border:1px dashed red; padding:5px; margin-bottom: 30px;">ไม่พบไฟล์รูปภาพที่ 1</div>';
        }
    }
    
    if (!empty($photo_path_2)) {
        $p2_local = __DIR__ . '/../' . $photo_path_2;
        if (file_exists($p2_local)) {
            $html .= '<div style="margin-bottom: 30px; text-align: center;">';
            $html .= '<img src="' . $p2_local . '" style="max-height: 380px; max-width: 600px; border: 1px solid #ccc; padding: 5px;">';
            $html .= '</div>';
        } else {
            $html .= '<div style="color:red; font-size:11pt; border:1px dashed red; padding:5px; margin-bottom: 30px;">ไม่พบไฟล์รูปภาพที่ 2</div>';
        }
    }
    
    $html .= '</div>';
} else {
    // If DB is empty, tell the user explicitly
    $html .= '<div style="margin-top: 15px; text-align: center; color: red; font-size: 11pt; border: 1px dashed red; padding: 5px; page-break-inside: avoid;">';
    $html .= '<strong>ไม่พบภาพถ่ายในฐานข้อมูล</strong><br>สาเหตุอาจเกิดจากตอนที่กรรมการกด "บันทึกผลการประเมิน" ระบบเซิร์ฟเวอร์ปฏิเสธการอัปโหลดไฟล์รูปภาพ (Permission Denied)';
    $html .= '</div>';
}

try {
    // Config mPDF custom fonts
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
        'default_font_size' => 10.5,
        'format' => 'A4',
        'margin_left' => 20,
        'margin_right' => 15,
        'margin_top' => 13,
        'margin_bottom' => 6,
        // Set tempDir to our uploads folder which is guaranteed to be 777 writable
        'tempDir' => __DIR__ . '/../uploads'
    ]);
    $mpdf->shrink_tables_to_fit = 1;

    $mpdf->SetTitle('Observation Report - ' . $subject_name);
    $mpdf->WriteHTML($html);
    $mpdf->Output('Observation_Report_' . date('Ymd_His') . '.pdf', 'I'); // I = inline browser, D = download
} catch (Exception $e) {
    die("<h3>เกิดข้อผิดพลาดในการสร้าง PDF:</h3><pre>" . $e->getMessage() . "</pre>");
}
?>
