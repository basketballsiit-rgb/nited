<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if ($_SESSION['role'] !== 'teacher' && $_SESSION['role'] !== 'supervisor' && $_SESSION['role'] !== 'executive' && $_SESSION['role'] !== 'admin') {
    die("Unauthorized");
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/executive_helper.php';
require_once __DIR__ . '/../includes/qa_report_helper.php';
require_once __DIR__ . '/../includes/signature_helper.php';
require_once __DIR__ . '/../vendor/autoload.php';

ensureQa221Tables($pdo);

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
    die("ไม่พบข้อมูลผลการประเมินแผนการจัดการเรียนรู้");
}

// Security
if ($_SESSION['role'] === 'teacher' && $plan['teacher_id'] != $_SESSION['user_id']) {
    die("Unauthorized access to this document.");
}
if ($_SESSION['role'] === 'supervisor' && $plan['reviewer_id'] != $_SESSION['user_id'] && $plan['teacher_id'] != $_SESSION['user_id']) {
    die("Unauthorized access to this document.");
}

// Fetch active Criteria categories and items
$categories = $pdo->query("SELECT * FROM lp_criteria_categories ORDER BY order_idx ASC, id ASC")->fetchAll();
$items_by_cat = [];
$stmt = $pdo->query("SELECT * FROM lp_criteria_items ORDER BY order_idx ASC, id ASC");
while ($row = $stmt->fetch()) {
    $items_by_cat[$row['category_id']][] = $row;
}

// Fetch existing results
$stmt = $pdo->prepare("SELECT * FROM lesson_plan_results WHERE lesson_plan_id = ?");
$stmt->execute([$lesson_plan_id]);
$results_map = [];
foreach ($stmt->fetchAll() as $r) {
    $results_map[$r['criteria_item_id']] = $r;
}

$qa_settings = getQaReportSettings($pdo);
$college_name = htmlspecialchars($qa_settings['college_name'] ?: 'วิทยาลัยสารพัดช่างน่าน');

$subject_code = htmlspecialchars($plan['subject_code'] ?? '-');
$subject_name = htmlspecialchars($plan['subject_name'] ?? '-');
$level = htmlspecialchars($plan['level'] ?? '-');
$department = htmlspecialchars($plan['department'] ?? '-');
$teacher_name = htmlspecialchars($plan['teacher_name'] ?? '-');
$term = htmlspecialchars($plan['term'] ?? '-');
$year = htmlspecialchars($plan['year'] ?? '-');
$doc_date = !empty($plan['reviewed_at']) ? date('Y-m-d', strtotime($plan['reviewed_at'])) : date('Y-m-d', strtotime($plan['submitted_at']));
$reviewer_name = htmlspecialchars(getEvaluatorNameForDate($pdo, $plan['reviewer_id'], $plan['reviewer_name'] ?? '-', $doc_date));
$opt_sections_str = (string)($plan['optional_sections'] ?? '');
$review_comment = trim((string)($plan['review_comment'] ?? ''));

$signature_path_db = $plan['signature_path'] ?? '';
$sig_local = '';
if (!empty($signature_path_db)) {
    $clean_path = preg_replace('#^/nited/#', '', $signature_path_db);
    $sig_local = __DIR__ . '/../' . $clean_path;
}

$teacher_sig_db = $plan['teacher_signature_path'] ?? '';
$teacher_sig_local = '';
if (!empty($teacher_sig_db)) {
    $clean_t = preg_replace('#^/nited/#', '', $teacher_sig_db);
    $teacher_sig_local = __DIR__ . '/../' . $clean_t;
}

$logo_path = __DIR__ . '/../assets/images/logo.png';
$logo_img = file_exists($logo_path) ? '<img src="' . $logo_path . '" style="height: 15mm; width: auto; margin-bottom: 3px;">' : '';

$check_mark = '<span style="font-family: dejavusans; font-size: 10pt;">&#10004;</span>';
$box_empty = '<span style="font-family: dejavusans; font-size: 10pt;">&#9744;</span>';
$box_checked = '<span style="font-family: dejavusans; font-size: 10pt;">&#9745;</span>';

$html = '
<style>
    body, div, span, p {
        font-family: "sarabun", sans-serif;
        font-size: 11pt;
        color: #000000;
        line-height: 1.45;
    }
    .doc-header {
        text-align: center;
        margin-bottom: 8px;
    }
    .doc-title-main {
        font-size: 11pt;
        font-weight: bold;
        line-height: 1.45;
    }
    .doc-title-sub {
        font-size: 11pt;
        font-weight: bold;
        line-height: 1.45;
    }
    table.info-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 6px;
    }
    table.info-table td {
        border: none;
        padding: 1px 4px;
        font-size: 11pt;
        line-height: 1.45;
        vertical-align: top;
    }
    .section-heading {
        font-size: 11pt;
        font-weight: bold;
        background-color: #e5e7eb;
        border: 1px solid #000000;
        border-bottom: none;
        padding: 4px 8px;
        margin-top: 8px;
    }
    table.rubric-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 8px;
        table-layout: fixed;
    }
    table.rubric-table thead {
        display: table-header-group;
    }
    table.rubric-table th, table.rubric-table td {
        border: 1px solid #000000;
        padding: 3px 4px;
        font-size: 10pt;
        line-height: 1.42;
        vertical-align: top;
        word-wrap: break-word;
    }
    table.rubric-table th {
        background-color: #d9d9d9;
        font-weight: bold;
        text-align: center;
        vertical-align: middle;
    }
    .sub-header-row td {
        background-color: #f3f4f6;
        font-weight: bold;
    }
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .text-left { text-align: left; }
    table.summary-table {
        width: 85%;
        margin: 8px auto;
        border-collapse: collapse;
        table-layout: fixed;
    }
    table.summary-table th, table.summary-table td {
        border: 1px solid #000000;
        padding: 4px 8px;
        font-size: 10pt;
        line-height: 1.42;
    }
    table.summary-table th {
        background-color: #d9d9d9;
        font-weight: bold;
        text-align: center;
    }
    .sig-wrapper {
        width: 100%;
        border-collapse: collapse;
        margin-top: 14px;
        page-break-inside: avoid;
    }
    .sig-wrapper td {
        border: none;
        vertical-align: top;
        font-size: 11pt;
        line-height: 1.45;
    }
</style>
';

// Header
$html .= '<div class="doc-header">';
$html .= $logo_img;
$html .= '<div class="doc-title-main">แบบประเมินคุณภาพแผนการจัดการเรียนรู้</div>';
$html .= '<div class="doc-title-sub">หลักสูตรประกาศนียบัตรวิชาชีพ (ปวช.) และหลักสูตรประกาศนียบัตรวิชาชีพชั้นสูง (ปวส.)<br>พุทธศักราช 2567</div>';
$html .= '</div>';

$html .= '<table class="info-table">
    <tr>
        <td style="width: 55%;"><strong>ชื่อผู้รับการประเมิน</strong> ' . $teacher_name . '</td>
        <td style="width: 45%;"><strong>สาขาวิชา</strong> ' . $department . '</td>
    </tr>
    <tr>
        <td><strong>สถานศึกษา</strong> ' . $college_name . '</td>
        <td><strong>ภาคเรียนที่</strong> ' . $term . ' <strong>ปีการศึกษา</strong> ' . $year . '</td>
    </tr>
    <tr>
        <td><strong>รหัสวิชา</strong> ' . $subject_code . ' &nbsp;&nbsp;<strong>ชื่อวิชา</strong> ' . $subject_name . '</td>
        <td><strong>ระดับชั้น</strong> ' . $level . '</td>
    </tr>
</table>';

$html .= '<div style="margin-bottom: 6px; font-size: 11pt;"><strong>คำชี้แจง</strong> พิจารณาตรวจสอบคุณภาพแผนการจัดการเรียนรู้โดยทำเครื่องหมาย ' . $check_mark . ' ตามรายการพร้อมข้อเสนอแนะ (5 = ดีเยี่ยม, 4 = ดีมาก, 3 = ดี, 2 = พอใช้, 1 = ปรับปรุง)</div>';

$cat_summaries = [];
$grand_score = 0;
$grand_max = 0;

foreach ($categories as $cat_idx => $cat) {
    $cid = $cat['id'];
    if (empty($items_by_cat[$cid])) continue;

    // Start Part 2 on a new page as requested
    if ($cat_idx === 1) {
        $html .= '<pagebreak />';
    }

    $cat_got = 0;
    $cat_max = 0;

    $rubric_thead = '<thead>
            <tr>
                <th rowspan="2" style="width: 32.5%;">หัวข้อ</th>
                <th rowspan="2" style="width: 45%;">ตัวชี้วัด</th>
                <th colspan="5" style="width: 22.5%;">ระดับคุณภาพ</th>
            </tr>
            <tr>
                <th style="width: 4.5%;">5</th>
                <th style="width: 4.5%;">4</th>
                <th style="width: 4.5%;">3</th>
                <th style="width: 4.5%;">2</th>
                <th style="width: 4.5%;">1</th>
            </tr>
        </thead>';

    $html .= '<div class="section-heading">' . htmlspecialchars($cat['title']) . '</div>';
    $html .= '<table class="rubric-table" autosize="1">' . $rubric_thead . '<tbody>';

    $in_skipped = false;
    foreach ($items_by_cat[$cid] as $item) {
        if (!empty($item['is_header'])) {
            $is_behavior_2 = (strpos($item['description'], 'แบบที่ 2') !== false);
            // Move item 5 (แบบที่ 2) cleanly to the next page so its header never orphans at bottom of page 1
            if ($cat_idx === 0 && $is_behavior_2) {
                $html .= '</tbody></table><pagebreak /><table class="rubric-table" autosize="1">' . $rubric_thead . '<tbody>';
            }
            if ($opt_sections_str !== '') {
                $in_skipped = (!empty($item['is_optional']) && strpos($opt_sections_str, '[' . $item['id'] . ']') !== false);
            } else {
                // Default when not yet evaluated under 2567: แบบที่ 2 is skipped (only 1 of 4/5 counts)
                $in_skipped = $is_behavior_2;
            }
            $skip_tag = $in_skipped ? ' <span style="font-weight: normal;">(ไม่มี / ไม่นำมาคิดคะแนน)</span>' : '';
            $html .= '<tr class="sub-header-row"><td colspan="7">' . thaiWrapForMpdf(htmlspecialchars($item['description'])) . $skip_tag . '</td></tr>';
            continue;
        }

        $r = $results_map[$item['id']] ?? null;
        $score_val = null;
        $item_comment = '';
        if (!$in_skipped) {
            $cat_max += (int)$item['max_score'];
            if ($r && $r['score'] !== null) {
                $score_val = (int)round((float)$r['score']);
                $cat_got += $score_val;
            }
            if ($r && !empty($r['comment'])) {
                $item_comment = trim((string)$r['comment']);
            }
        }

        $indicator_html = nl2br(thaiWrapForMpdf(htmlspecialchars($item['indicator'] ?? '-')));
        if ($item_comment !== '') {
            $indicator_html .= '<br><i>ข้อเสนอแนะ: ' . thaiWrapForMpdf(htmlspecialchars($item_comment)) . '</i>';
        }

        $html .= '<tr>';
        $html .= '<td>' . formatRubricTopicHtml($item['description'], true) . '</td>';
        $html .= '<td>' . $indicator_html . '</td>';

        for ($sc = 5; $sc >= 1; $sc--) {
            if ($in_skipped) {
                $html .= '<td class="text-center" style="vertical-align: middle;">-</td>';
            } else {
                $mark = ($score_val !== null && $score_val === $sc) ? $check_mark : '';
                $html .= '<td class="text-center" style="vertical-align: middle;">' . $mark . '</td>';
            }
        }
        $html .= '</tr>';
    }

    $html .= '<tr style="background-color: #f3f4f6; font-weight: bold;">
        <td colspan="2" class="text-right">รวม ' . htmlspecialchars($cat['title']) . ' (คะแนนเต็ม ' . $cat_max . ' คะแนน) คะแนนที่ได้</td>
        <td colspan="5" class="text-center">' . $cat_got . ' คะแนน</td>
    </tr>';
    $html .= '</tbody></table>';

    $cat_summaries[] = [
        'title' => $cat['title'],
        'max' => $cat_max,
        'got' => $cat_got,
    ];
    $grand_score += $cat_got;
    $grand_max += $cat_max;
}

$percentage = ($grand_max > 0) ? round(($grand_score / $grand_max) * 100, 2) : 0.0;
$quality_level = getQualityLevel2567($percentage);

// Summary Table (ตามหน้า 9 ของเอกสารแนบ)
$html .= '<div style="page-break-inside: avoid; margin-top: 8px;">';
$html .= '<div style="font-weight: bold; text-align: center; font-size: 11pt; margin-bottom: 4px;">สรุปคะแนนการประเมินคุณภาพแผนการจัดการเรียนรู้</div>';
$html .= '<table class="summary-table" autosize="1">
    <thead>
        <tr>
            <th style="width: 56%;">ส่วนที่</th>
            <th style="width: 22%;">คะแนนเต็ม</th>
            <th style="width: 22%;">คะแนนที่ได้</th>
        </tr>
    </thead>
    <tbody>';
foreach ($cat_summaries as $cs) {
    $html .= '<tr>
        <td>' . htmlspecialchars($cs['title']) . '</td>
        <td class="text-center">' . $cs['max'] . '</td>
        <td class="text-center">' . $cs['got'] . '</td>
    </tr>';
}
$html .= '<tr style="font-weight: bold; background-color: #f3f4f6;">
        <td class="text-center">รวม</td>
        <td class="text-center">' . $grand_max . '</td>
        <td class="text-center">' . $grand_score . '</td>
    </tr>
    <tr style="font-weight: bold;">
        <td colspan="2" class="text-center">คิดเป็นร้อยละ</td>
        <td class="text-center">' . number_format($percentage, 2) . '%</td>
    </tr>
    </tbody>
</table>';

$b_exc = ($quality_level === 'ดีเยี่ยม') ? $box_checked : $box_empty;
$b_vgd = ($quality_level === 'ดีมาก') ? $box_checked : $box_empty;
$b_gd  = ($quality_level === 'ดี') ? $box_checked : $box_empty;
$b_fr  = ($quality_level === 'พอใช้') ? $box_checked : $box_empty;

$status_label = 'รอพิจารณา';
if ($plan['status'] === 'approved') {
    $status_label = 'อนุมัติให้ใช้แผนการจัดการเรียนรู้ (ผ่านการประเมิน)';
} elseif ($plan['status'] === 'revision') {
    $status_label = 'ส่งกลับไปปรับปรุงแก้ไข';
} elseif ($plan['status'] === 'rejected') {
    $status_label = 'ไม่อนุมัติ (ไม่ผ่านการประเมิน)';
}

$html .= '<div style="margin-top: 8px; font-size: 11pt; line-height: 1.55;">
    <strong>สรุป</strong> คะแนนคุณภาพ = <strong>' . $grand_score . ' / ' . $grand_max . '</strong> คะแนน (คิดเป็นร้อยละ <strong>' . number_format($percentage, 2) . '</strong>)<br>
    <strong>อยู่ในระดับคุณภาพ</strong> = &nbsp; ' . $b_exc . ' ดีเยี่ยม &nbsp;&nbsp;&nbsp; ' . $b_vgd . ' ดีมาก &nbsp;&nbsp;&nbsp; ' . $b_gd . ' ดี &nbsp;&nbsp;&nbsp; ' . $b_fr . ' พอใช้<br>
    <strong>สรุปผลการพิจารณาของคณะกรรมการ :</strong> ' . $status_label . '<br>
    <strong>ข้อเสนอแนะ :</strong> ' . ($review_comment !== '' ? nl2br(htmlspecialchars($review_comment)) : '-') . '
</div>';

// Signatures (aligned cleanly, transparent signatures)
$html .= '<table class="sig-wrapper"><tr>';

// Left: Teacher
$html .= '<td style="width: 50%; text-align: center;">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="width: 24%; height: 48px; text-align: right; vertical-align: bottom; padding: 0 4px 4px 0;">(ลงชื่อ)</td>
            <td style="width: 76%; height: 48px; text-align: center; vertical-align: bottom; padding: 0 0 4px 0;">';
if (!empty($teacher_sig_local) && file_exists($teacher_sig_local)) {
    $clean_t_sig = getCleanSignaturePath($teacher_sig_local);
    $html .= '<img src="' . $clean_t_sig . '" style="max-height: 44px; max-width: 140px;">';
} else {
    $html .= '......................................................';
}
$html .= '  </td>
        </tr>
        <tr>
            <td></td>
            <td style="text-align: center; padding-top: 2px;">
                (' . $teacher_name . ')<br>
                ผู้จัดทำแผนการจัดการเรียนรู้' . (!empty($plan['teacher_signed_at']) ? '<br>วันที่รับทราบ: ' . formatThaiDateFull($plan['teacher_signed_at']) : '') . '
            </td>
        </tr>
    </table>
</td>';

// Right: Reviewer
$html .= '<td style="width: 50%; text-align: center;">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="width: 24%; height: 48px; text-align: right; vertical-align: bottom; padding: 0 4px 4px 0;">(ลงชื่อ)</td>
            <td style="width: 76%; height: 48px; text-align: center; vertical-align: bottom; padding: 0 0 4px 0;">';
if (!empty($sig_local) && file_exists($sig_local)) {
    $clean_r_sig = getCleanSignaturePath($sig_local);
    $html .= '<img src="' . $clean_r_sig . '" style="max-height: 44px; max-width: 140px;">';
} else {
    $html .= '......................................................';
}
$html .= '  </td>
        </tr>
        <tr>
            <td></td>
            <td style="text-align: center; padding-top: 2px;">
                (' . $reviewer_name . ')<br>
                กรรมการผู้ตรวจ/ประเมินแผนฯ<br>
                วันที่ประเมิน: ' . formatThaiDateFull($doc_date) . '
            </td>
        </tr>
    </table>
</td>';

$html .= '</tr></table>';

// เกณฑ์การพิจารณาให้ระดับคะแนน (ต่อจากการลงลายมือชื่อ)
$html .= '<div style="margin-top: 14px; padding: 8px 10px; border: 1px solid #000000; font-size: 10pt; line-height: 1.45; page-break-inside: avoid;">
    <strong>หมายเหตุ : เกณฑ์การพิจารณาให้ระดับคะแนนและการแปลผลระดับคุณภาพ</strong><br>
    1. <strong>ความหมายระดับคุณภาพ :</strong> ระดับ 5 = ดีเยี่ยม, ระดับ 4 = ดีมาก, ระดับ 3 = ดี, ระดับ 2 = พอใช้, ระดับ 1 = ปรับปรุง<br>
    2. <strong>เกณฑ์การให้ระดับคะแนนกรณีมีหัวข้อย่อย (คิดตามสัดส่วนร้อยละของหัวข้อย่อยที่มี) :</strong>
    มีครบ 100% = ระดับ 5 | 75% – 99% = ระดับ 4 | 50% – 74% = ระดับ 3 | 25% – 49% = ระดับ 2 | ต่ำกว่า 25% = ระดับ 1
    (ทั้งนี้ กรรมการผู้ประเมินสามารถพิจารณาปรับระดับคะแนนตามคุณภาพความสมบูรณ์ของเนื้อหาได้ตามความเหมาะสม)<br>
    3. <strong>เกณฑ์การแปลผลระดับคุณภาพรวม :</strong> ร้อยละ 80.00 – 100.00 = ดีเยี่ยม | ร้อยละ 70.00 – 79.99 = ดีมาก | ร้อยละ 60.00 – 69.99 = ดี | ร้อยละ 50.00 – 59.99 = พอใช้ | ต่ำกว่าร้อยละ 50.00 = ควรปรับปรุง
</div>';

$html .= '</div>';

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
        'margin_left' => 22,
        'margin_right' => 18,
        'margin_top' => 15,
        'margin_bottom' => 15,
        'tempDir' => __DIR__ . '/../uploads'
    ]);
    $mpdf->shrink_tables_to_fit = 1;
    $mpdf->SetTitle('แบบประเมินคุณภาพแผนการจัดการเรียนรู้ 2567 - ' . $subject_name);
    $mpdf->WriteHTML($html);
    $mpdf->Output('Lesson_Plan_2567_' . date('Ymd_His') . '.pdf', 'I');
} catch (Exception $e) {
    die("<h3>เกิดข้อผิดพลาดในการสร้าง PDF:</h3><pre>" . htmlspecialchars($e->getMessage()) . "</pre>");
}
?>
