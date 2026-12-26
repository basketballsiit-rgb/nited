<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if ($_SESSION['role'] !== 'teacher' && $_SESSION['role'] !== 'supervisor' && $_SESSION['role'] !== 'executive' && $_SESSION['role'] !== 'admin') {
    die("Unauthorized");
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/executive_helper.php';
require_once __DIR__ . '/../includes/signature_helper.php';
require_once __DIR__ . '/../vendor/autoload.php';

$teacher_id = $_SESSION['user_id'];
$lesson_plan_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Fetch Lesson Plan Info
$stmt = $pdo->prepare("
    SELECT lp.*, u.name as teacher_name, u.department, su.name as reviewer_name, ay.year, ay.term 
    FROM lesson_plans lp 
    LEFT JOIN users u ON lp.teacher_id = u.id 
    LEFT JOIN users su ON lp.reviewer_id = su.id
    LEFT JOIN academic_years ay ON lp.academic_year_id = ay.id
    WHERE lp.id = ? AND lp.status != 'pending'
");
$stmt->execute([$lesson_plan_id]);
$plan = $stmt->fetch();

if (!$plan) {
    die("No evaluated lesson plan found.");
}

// Security
if ($_SESSION['role'] === 'teacher' && $plan['teacher_id'] != $_SESSION['user_id']) {
    die("Unauthorized access to this document.");
}
if ($_SESSION['role'] === 'supervisor' && $plan['reviewer_id'] != $_SESSION['user_id'] && $plan['teacher_id'] != $_SESSION['user_id']) {
    die("Unauthorized access to this document.");
}

// Fetch active Criteria categories and items
$stmt = $pdo->query("SELECT * FROM lp_criteria_categories ORDER BY order_idx ASC, id ASC");
$categories = $stmt->fetchAll();

$items_by_cat = [];
$stmt = $pdo->query("SELECT * FROM lp_criteria_items ORDER BY order_idx ASC, id ASC");
while ($row = $stmt->fetch()) {
    $items_by_cat[$row['category_id']][] = $row;
}

// Fetch existing results
$stmt = $pdo->prepare("SELECT * FROM lesson_plan_results WHERE lesson_plan_id = ?");
$stmt->execute([$lesson_plan_id]);
$res = $stmt->fetchAll();
$results_map = [];
$total_score = 0;
$total_max = 0;
foreach ($res as $r) {
    $results_map[$r['criteria_item_id']] = $r;
}

// Variables for Header
$subject_code = htmlspecialchars($plan['subject_code'] ?? '-');
$subject_name = htmlspecialchars($plan['subject_name'] ?? '-');
$level = htmlspecialchars($plan['level'] ?? '-');
$department = htmlspecialchars($plan['department'] ?? '-');
$teacher_name = htmlspecialchars($plan['teacher_name'] ?? '-');
$term = htmlspecialchars($plan['term'] ?? '-');
$year = htmlspecialchars($plan['year'] ?? '-');
$doc_date = !empty($plan['reviewed_at']) ? date('Y-m-d', strtotime($plan['reviewed_at'])) : date('Y-m-d', strtotime($plan['submitted_at']));
$reviewer_name = htmlspecialchars(getEvaluatorNameForDate($pdo, $plan['reviewer_id'], $plan['reviewer_name'] ?? '-', $doc_date));
$exec_vp_academic = getExecutiveForDate($pdo, 'รองผู้อำนวยการฝ่ายวิชาการ', $doc_date);
$exec_director = getExecutiveForDate($pdo, 'ผู้อำนวยการ', $doc_date);
$signature_path_db = $plan['signature_path'] ?? '';
$sig_local = '';
if (!empty($signature_path_db)) {
    $clean_path = preg_replace('#^/nited/#', '', $signature_path_db);
    $sig_local = __DIR__ . '/../' . $clean_path;
}
$review_comment = htmlspecialchars($plan['review_comment'] ?? '');

$html = '
<style>
    body, div, span, p {
        font-family: "sarabun", sans-serif;
        font-size: 11pt;
        color: #000;
        line-height: 1.48;
    }
    table, th, td {
        font-family: "sarabun", sans-serif;
        font-size: 11pt;
        line-height: 1.48;
    }
    .header {
        text-align: center;
        font-size: 11pt;
        font-weight: bold;
        line-height: 1.55;
        margin-bottom: 5px;
    }
    .paragraph-intro {
        text-align: center;
        font-size: 11pt;
        font-weight: normal;
        line-height: 1.55;
        margin-bottom: 8px;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 5px;
    }
    th, td {
        border: none;
        padding: 2px 3px;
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
        padding-top: 3px;
        padding-bottom: 1px;
    }
    .signature-area {
        margin-top: 8px;
        width: 100%;
        page-break-inside: avoid;
    }
    .sig-box {
        text-align: center;
        font-size: 11pt;
        font-weight: bold;
        line-height: 1.38;
    }
</style>
';

$html .= '<div class="header">รายงานผลการประเมินแผนจัดการเรียนรู้แบบมุ่งเน้นสมรรถนะวิชาชีพ</div>';

$html .= '<div class="paragraph-intro">';
$html .= "รายงานผลการประเมินแผนจัดการเรียนรู้ มุ่งเน้นสมรรถนะวิชาชีพ รายวิชา {$subject_code} {$subject_name} ระดับ {$level} สาขาวิชา {$department} ของ {$teacher_name} ภาคเรียนที่ {$term} ปีการศึกษา {$year} โดยมีรายละเอียดผลการประเมินดังนี้";
$html .= '</div>';

$html .= '<table>';
$html .= '<thead><tr>';
$html .= '<th style="width: 50%;">รายการประเมิน</th>';
$html .= '<th class="text-center" style="width: 14%;">คะแนนสูงสุด</th>';
$html .= '<th class="text-center" style="width: 14%;">คะแนนที่ได้</th>';
$html .= '<th style="width: 22%;">ข้อเสนอแนะ</th>';
$html .= '</tr></thead>';
$html .= '<tbody>';

foreach ($categories as $cat) {
    if (isset($items_by_cat[$cat['id']])) {
        $html .= '<tr><td colspan="4" class="cat-title">' . htmlspecialchars($cat['title']) . '</td></tr>';
        $in_skipped_section = false;
        foreach ($items_by_cat[$cat['id']] as $item) {
            if (isset($item['is_header']) && $item['is_header']) {
                $in_skipped_section = (isset($plan['optional_sections']) && strpos($plan['optional_sections'], '[' . $item['id'] . ']') !== false);
                $header_desc = htmlspecialchars(trim(preg_replace("/\r|\n/", " ", $item['description'])));
                $skip_note = $in_skipped_section ? ' <span style="font-weight: normal;">(ไม่มี/ไม่นำมาคิดคะแนน)</span>' : '';
                $html .= '<tr><td colspan="4" style="font-weight: bold; padding-top: 3px;">' . $header_desc . $skip_note . '</td></tr>';
                continue;
            }

            $raw_desc = preg_replace("/\r|\n/", " ", $item['description']);
            $desc = htmlspecialchars(trim($raw_desc));
            $res_row = $results_map[$item['id']] ?? null;
            $item_comment = ($res_row && !empty(trim($res_row['comment'] ?? ''))) ? htmlspecialchars(trim($res_row['comment'])) : '-';

            if ($in_skipped_section || !$res_row || $res_row['score'] === null) {
                $max_display = '-';
                $score_display = '-';
            } else {
                $max = floatval($item['max_score']);
                $score = floatval($res_row['score']);
                $total_max += $max;
                $total_score += $score;
                $max_display = $max;
                $score_display = $score;
            }

            $html .= '<tr>';
            $html .= '<td style="padding-left: 12px;">-&nbsp;' . $desc . '</td>';
            $html .= '<td class="text-center">' . $max_display . '</td>';
            $html .= '<td class="text-center">' . $score_display . '</td>';
            $html .= '<td>' . $item_comment . '</td>';
            $html .= '</tr>';
        }
    }
}

$html .= '<tr>';
$html .= '<td class="text-right" style="font-weight:bold; padding-top:5px;">รวมคะแนนทั้งสิ้น:</td>';
$html .= '<td class="text-center" style="font-weight:bold; padding-top:5px;">' . $total_max . '</td>';
$html .= '<td class="text-center" style="font-weight:bold; padding-top:5px;">' . $total_score . '</td>';
$html .= '<td></td>';
$html .= '</tr>';

$percent = ($total_max > 0) ? round(($total_score / $total_max) * 100, 2) : 0;
$html .= '<tr>';
$html .= '<td class="text-right" style="font-weight:bold;">คิดเป็นร้อยละ:</td>';
$html .= '<td colspan="2" class="text-center" style="font-weight:bold;">' . $percent . '%</td>';
$html .= '<td></td>';
$html .= '</tr>';

$html .= '</tbody></table>';

$html .= '<div style="margin-top:4px;"><strong>ข้อเสนอแนะ / ความคิดเห็นเพิ่มเติมจากกรรมการ:</strong> ' . (!empty(trim($review_comment)) ? '<br>' . nl2br($review_comment) : '-') . '</div>';

$status_text = "อนุมัติให้ใช้แผนการจัดการเรียนรู้ (ผ่านการประเมิน)";
if ($plan['status'] === 'revision') $status_text = "ส่งกลับไปปรับปรุงแก้ไข";
if ($plan['status'] === 'rejected') $status_text = "ไม่อนุมัติให้ใช้แผนการจัดการเรียนรู้";

$html .= '<div style="margin-top:4px; font-weight:bold; text-align: center;">สรุปผลการพิจารณาของคณะกรรมการ: ' . $status_text . '</div>';

// Signature
$html .= '<table class="signature-area"><tr>';

// Left: Teacher
$html .= '<td style="width: 50%; vertical-align: top;" class="sig-box">';
$html .= '<table style="width: 100%; border: none; margin-top: 4px;">';
$html .= '<tr>';
$html .= '<td style="width: 25%; height: 50px; text-align: right; vertical-align: bottom; border: none; padding: 0 5px 4px 0; font-size: 11pt; font-weight: normal;">(ลงชื่อ)</td>';
$html .= '<td style="width: 75%; height: 50px; text-align: center; vertical-align: bottom; border: none; padding: 0 0 4px 0; font-size: 11pt; font-weight: normal;">';

$teacher_sig = $plan['teacher_signature_path'] ?? '';
$t_sig_local = !empty($teacher_sig) ? __DIR__ . '/..' . str_replace('/nited', '', $teacher_sig) : '';
$t_sig_local = !empty($t_sig_local) ? getCleanSignaturePath($t_sig_local) : '';

if (!empty($t_sig_local) && file_exists($t_sig_local)) {
    $html .= '<img src="' . $t_sig_local . '" style="max-height: 45px; max-width: 150px;">';
} else {
    $html .= '...................................................';
}

$html .= '</td>';
$html .= '</tr>';
$html .= '<tr>';
$html .= '<td style="border: none; padding: 0;"></td>';
$html .= '<td style="text-align: center; vertical-align: top; border: none; padding: 2px 0 0 0; font-size: 11pt; font-weight: normal;">';
$html .= '(' . $teacher_name . ')<br>';
$html .= 'ผู้จัดทำแผนการจัดการเรียนรู้<br>';
if (!empty($plan['teacher_signed_at'])) {
    $html .= '<span style="font-size: 9pt; color: #555;">วันที่รับทราบ: ' . date('d/m/Y', strtotime($plan['teacher_signed_at'])) . '</span>';
}
$html .= '</td>';
$html .= '</tr>';
$html .= '</table>';
$html .= '</td>';

// Right: Reviewer
$html .= '<td style="width: 50%; vertical-align: top;" class="sig-box">';
$html .= '<table style="width: 100%; border: none; margin-top: 4px;">';
$html .= '<tr>';
$html .= '<td style="width: 25%; height: 50px; text-align: right; vertical-align: bottom; border: none; padding: 0 5px 4px 0; font-size: 11pt; font-weight: normal;">(ลงชื่อ)</td>';
$html .= '<td style="width: 75%; height: 50px; text-align: center; vertical-align: bottom; border: none; padding: 0 0 4px 0; font-size: 11pt; font-weight: normal;">';
if (!empty($sig_local) && file_exists($sig_local)) {
    $sig_local = getCleanSignaturePath($sig_local);
    $html .= '<img src="' . $sig_local . '" style="max-height: 45px; max-width: 150px;">';
} else {
    $html .= '...................................................';
}
$html .= '</td>';
$html .= '</tr>';
$html .= '<tr>';
$html .= '<td style="border: none; padding: 0;"></td>';
$html .= '<td style="text-align: center; vertical-align: top; border: none; padding: 2px 0 0 0; font-size: 11pt; font-weight: normal;">';
$html .= '(' . $reviewer_name . ')<br>';
$html .= 'กรรมการผู้ตรวจ/ประเมินแผนฯ';
$html .= '</td>';
$html .= '</tr>';
$html .= '</table>';
$html .= '</td>';

$html .= '</tr></table>';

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
        'default_font_size' => 11,
        'format' => 'A4',
        'margin_left' => 15,
        'margin_right' => 12,
        'margin_top' => 8,
        'margin_bottom' => 8,
        // Set tempDir to our uploads folder which is guaranteed to be 777 writable
        'tempDir' => __DIR__ . '/../uploads'
    ]);
    $mpdf->shrink_tables_to_fit = 1;

    $mpdf->SetTitle('Lesson Plan Report - ' . $subject_name);
    $mpdf->WriteHTML($html);
    $mpdf->Output('Lesson_Plan_Report_' . date('Ymd_His') . '.pdf', 'I');
} catch (Exception $e) {
    die("<h3>เกิดข้อผิดพลาดในการสร้าง PDF:</h3><pre>" . $e->getMessage() . "</pre>");
}
?>
