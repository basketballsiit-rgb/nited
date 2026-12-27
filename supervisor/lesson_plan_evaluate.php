<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if ($_SESSION['role'] !== 'supervisor' && $_SESSION['role'] !== 'executive') {
    header("Location: /nited/index.php");
    exit;
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/qa_report_helper.php';
ensureQa221Tables($pdo);
require_once __DIR__ . '/../includes/header.php';

$reviewer_id = $_SESSION['user_id'];
$lesson_plan_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$is_edit_mode = (isset($_GET['edit']) && $_GET['edit'] == '1');

// Fetch Lesson Plan Info
$stmt = $pdo->prepare("
    SELECT lp.*, u.name as teacher_name, ay.year, ay.term 
    FROM lesson_plans lp 
    LEFT JOIN users u ON lp.teacher_id = u.id 
    LEFT JOIN academic_years ay ON lp.academic_year_id = ay.id
    WHERE lp.id = ? AND lp.reviewer_id = ?
");
$stmt->execute([$lesson_plan_id, $reviewer_id]);
$plan = $stmt->fetch();

if (!$plan) {
    echo "<div class='content-card'><h3>ข้อผิดพลาด</h3><p>ไม่พบข้อมูลแผนการสอนนี้ หรือท่านไม่มีสิทธิ์ประเมิน</p><a href='lesson_plans_review.php' class='btn-gradient'>กลับ</a></div>";
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$is_already_evaluated = ($plan['status'] !== 'pending');
$is_readonly = ($is_already_evaluated && $plan['status'] !== 'draft' && !$is_edit_mode);

// Fetch active Criteria categories and items
$stmt = $pdo->query("SELECT * FROM lp_criteria_categories ORDER BY order_idx ASC, id ASC");
$categories = $stmt->fetchAll();

$items_by_cat = [];
$stmt = $pdo->query("SELECT * FROM lp_criteria_items ORDER BY order_idx ASC, id ASC");
while ($row = $stmt->fetch()) {
    $items_by_cat[$row['category_id']][] = $row;
}

// Fetch existing results if any
$existing_results = [];
if ($is_already_evaluated) {
    $stmt = $pdo->prepare("SELECT * FROM lesson_plan_results WHERE lesson_plan_id = ?");
    $stmt->execute([$lesson_plan_id]);
    $res = $stmt->fetchAll();
    foreach ($res as $r) {
        $existing_results[$r['criteria_item_id']] = $r;
    }
}
?>

<div class="content-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px;">
    <div>
        <h2><i class="fas fa-file-signature"></i> แบบประเมินคุณภาพแผนการจัดการเรียนรู้ (ปวช./ปวส. 2567)</h2>
        <p class="text-muted">ปีการศึกษา <?php echo $plan['term'] . '/' . $plan['year']; ?> | มาตรวัด 5 ระดับ (คะแนนเต็ม 120 คะแนน)</p>
    </div>
    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
        <?php if ($is_already_evaluated && $plan['status'] !== 'draft'): ?>
            <?php if (!$is_edit_mode): ?>
                <a href="lesson_plan_evaluate.php?id=<?php echo $plan['id']; ?>&edit=1" style="background: #f59e0b; color: #fff; padding: 8px 15px; border-radius: 6px; text-decoration: none; font-size: 14px; font-weight: bold;"><i class="fas fa-redo"></i> ประเมินใหม่ / แก้ไขผลตรวจ</a>
            <?php endif; ?>
            <a href="/nited/teacher/export_lesson_plan_pdf.php?id=<?php echo $plan['id']; ?>" target="_blank" style="background: #dc3545; color: #fff; padding: 8px 15px; border-radius: 6px; text-decoration: none; font-size: 14px; font-weight: bold;"><i class="fas fa-file-pdf"></i> พิมพ์รายงานผลการตรวจ (PDF)</a>
        <?php endif; ?>
        <a href="lesson_plans_review.php" style="color: #666; text-decoration: none;"><i class="fas fa-arrow-left"></i> กลับ</a>
    </div>
</div>

<div class="stat-grid" style="grid-template-columns: repeat(2, 1fr); margin-bottom: 20px;">
    <div class="stat-card bg-orange">
        <h3 style="font-size: 14px;"><i class="fas fa-user-graduate"></i> ครูผู้ส่งแผนฯ</h3>
        <p class="value" style="font-size: 20px; margin-top: 5px;"><?php echo htmlspecialchars($plan['teacher_name']); ?></p>
    </div>
    <div class="stat-card bg-blue">
        <h3 style="font-size: 14px;"><i class="fas fa-book"></i> รายวิชา</h3>
        <p class="value" style="font-size: 18px; margin-top: 5px;">
            <?php echo htmlspecialchars($plan['subject_name']); ?><br>
            <a href="/nited/<?php echo htmlspecialchars($plan['file_path']); ?>" target="_blank" style="font-size: 14px; font-weight: normal; color: white; text-decoration: underline;"><i class="fas fa-download"></i> ดาวน์โหลดแผนการสอนเพื่อดูประกอบ</a>
        </p>
    </div>
</div>

<div class="content-card">
    <?php if ($is_readonly): ?>
        <div style="background-color: #d1e7dd; color: #0f5132; padding: 15px; border-radius: 5px; margin-bottom: 20px; border: 1px solid #badbcc;">
            <strong><i class="fas fa-check-circle"></i> ท่านได้ประเมินแผนการสอนนี้ไปแล้ว</strong>
            (สถานะปัจจุบัน: <?php 
                if ($plan['status'] === 'approved') echo "ผ่านการอนุมัติ";
                elseif ($plan['status'] === 'revision') echo "กลับไปแก้ไข";
                elseif ($plan['status'] === 'rejected') echo "ไม่ผ่าน";
            ?>) — หากต้องการประเมินใหม่ตามเกณฑ์ ปวช./ปวส. 2567 ให้กดปุ่ม <strong>"ประเมินใหม่ / แก้ไขผลตรวจ"</strong> ด้านบนขวา
        </div>
    <?php else: ?>
        <div style="background-color: #fff3cd; color: #856404; padding: 15px; border-radius: 6px; margin-bottom: 20px; border: 1px solid #ffeeba; font-size: 14px; line-height: 1.6;">
            <strong>คำชี้แจงและเกณฑ์การพิจารณาให้ระดับคะแนน:</strong><br>
            1) <strong>ความหมายระดับคุณภาพ:</strong> <strong>5</strong> = ดีเยี่ยม &nbsp;|&nbsp; <strong>4</strong> = ดีมาก &nbsp;|&nbsp; <strong>3</strong> = ดี &nbsp;|&nbsp; <strong>2</strong> = พอใช้ &nbsp;|&nbsp; <strong>1</strong> = ปรับปรุง<br>
            2) <strong>เกณฑ์กรณีมีหัวข้อย่อย (ติ๊กเช็ค มี/ไม่มี):</strong> ระบบจะคำนวณระดับคะแนนเบื้องต้นจากสัดส่วนหัวข้อย่อยที่มีให้อัตโนมัติ พร้อมเติมข้อความ <em>"ยังขาด: ..."</em> ในช่องข้อเสนอแนะ ได้แก่
            <span style="display:inline-block; background:#fff; border:1px solid #f0d98c; padding:1px 6px; border-radius:4px; margin:2px 2px;">ครบ 100% = <strong>5</strong></span>
            <span style="display:inline-block; background:#fff; border:1px solid #f0d98c; padding:1px 6px; border-radius:4px; margin:2px 2px;">75–99% = <strong>4</strong></span>
            <span style="display:inline-block; background:#fff; border:1px solid #f0d98c; padding:1px 6px; border-radius:4px; margin:2px 2px;">50–74% = <strong>3</strong></span>
            <span style="display:inline-block; background:#fff; border:1px solid #f0d98c; padding:1px 6px; border-radius:4px; margin:2px 2px;">25–49% = <strong>2</strong></span>
            <span style="display:inline-block; background:#fff; border:1px solid #f0d98c; padding:1px 6px; border-radius:4px; margin:2px 2px;">ต่ำกว่า 25% = <strong>1</strong></span>
            <em>(กรรมการสามารถกดปรับระดับคะแนนเองได้อย่างยืดหยุ่นตามคุณภาพเนื้อหาจริง)</em><br>
            <small>* หมายเหตุ: ส่วนที่ 1 ข้อ 4 และ ข้อ 5 (ตารางวิเคราะห์พฤติกรรมการเรียนรู้ แบบที่ 1 / แบบที่ 2) เลือกประเมินและให้คะแนนเพียงข้อเดียว และข้อ 2 มาตรฐานอาชีพ หากรายวิชาไม่มีสามารถเลือก "ไม่มี" เพื่อไม่นำมาคิดคะแนนได้</small>
        </div>
    <?php endif; ?>

    <form id="evalPlanForm" enctype="multipart/form-data">
        <input type="hidden" name="action" value="evaluate_plan">
        <input type="hidden" name="lesson_plan_id" value="<?php echo $plan['id']; ?>">
        <?php if ($is_edit_mode): ?>
            <input type="hidden" name="allow_reevaluate" value="1">
        <?php endif; ?>

        <?php foreach ($categories as $cat): ?>
            <?php if (isset($items_by_cat[$cat['id']])): ?>
                <?php $current_header_id = 0; ?>
                <div class="cat-block" data-cat-id="<?php echo $cat['id']; ?>" data-cat-title="<?php echo htmlspecialchars($cat['title']); ?>" style="margin-bottom: 30px;">
                    <h4 style="color: #E94057; margin-bottom: 12px; border-left: 4px solid #F27121; padding-left: 10px; display: flex; justify-content: space-between; align-items: center;">
                        <span><?php echo htmlspecialchars($cat['title']); ?></span>
                        <span class="cat-subtotal-badge" style="font-size: 13px; background: #eef2ff; color: #3730a3; padding: 3px 10px; border-radius: 12px;">ได้ <span class="cat-got">0</span> / <span class="cat-max">0</span> คะแนน</span>
                    </h4>
                    <table style="width: 100%; border-collapse: collapse; text-align: left;">
                        <thead>
                            <tr style="background-color: #dbeafe;">
                                <th rowspan="2" style="padding: 8px; border: 1px solid #cbd5e1; width: 26%;">หัวข้อ</th>
                                <th rowspan="2" style="padding: 8px; border: 1px solid #cbd5e1; width: 32%;">ตัวชี้วัด</th>
                                <th colspan="5" style="padding: 6px; border: 1px solid #cbd5e1; text-align: center; width: 24%;">ระดับคุณภาพ (เลือกคะแนน)</th>
                                <th rowspan="2" style="padding: 8px; border: 1px solid #cbd5e1; width: 18%;">ข้อสังเกต/เสนอแนะ</th>
                            </tr>
                            <tr style="background-color: #eff6ff;">
                                <th style="padding: 5px; border: 1px solid #cbd5e1; text-align: center; width: 4.8%;">5</th>
                                <th style="padding: 5px; border: 1px solid #cbd5e1; text-align: center; width: 4.8%;">4</th>
                                <th style="padding: 5px; border: 1px solid #cbd5e1; text-align: center; width: 4.8%;">3</th>
                                <th style="padding: 5px; border: 1px solid #cbd5e1; text-align: center; width: 4.8%;">2</th>
                                <th style="padding: 5px; border: 1px solid #cbd5e1; text-align: center; width: 4.8%;">1</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items_by_cat[$cat['id']] as $idx => $item): ?>
                                <?php $res = $existing_results[$item['id']] ?? null; ?>
                                <?php if (isset($item['is_header']) && $item['is_header']): ?>
                                    <?php
                                    $is_behavior_1 = (strpos($item['description'], 'แบบที่ 1') !== false);
                                    $is_behavior_2 = (strpos($item['description'], 'แบบที่ 2') !== false);
                                    $excl_group = ($is_behavior_1 || $is_behavior_2) ? 'behavior_table' : '';
                                    $has_saved_opt = !empty($plan['optional_sections']);
                                    if ($has_saved_opt) {
                                        $is_skipped = (strpos($plan['optional_sections'], '[' . $item['id'] . ']') !== false);
                                    } else {
                                        // Default: แบบที่ 1 active, แบบที่ 2 skipped
                                        $is_skipped = $is_behavior_2;
                                    }
                                    ?>
                                    <tr style="background-color: #f1f5f9; border: 1px solid #cbd5e1;" class="header-row" data-header-id="<?php echo $item['id']; ?>" data-exclusive-group="<?php echo $excl_group; ?>">
                                        <td colspan="<?php echo !empty($item['is_optional']) ? '3' : '8'; ?>" style="padding: 10px; font-weight: bold; color: #1e293b;">
                                            <?php echo htmlspecialchars($item['description']); ?>
                                        </td>
                                        <?php if (!empty($item['is_optional'])): ?>
                                            <td colspan="5" style="padding: 10px; text-align: right; font-weight: bold; color: #1e293b;">
                                                <label style="margin-right: 15px; cursor: pointer;">
                                                    <input type="radio" name="optional_header[<?php echo $item['id']; ?>]" value="1"
                                                           data-exclusive-group="<?php echo $excl_group; ?>"
                                                           onchange="handleOptionalToggle(<?php echo $item['id']; ?>, true, '<?php echo $excl_group; ?>')"
                                                           <?php echo !$is_skipped ? 'checked' : ''; ?>
                                                           <?php if ($is_readonly) echo 'disabled'; ?>>
                                                    <?php echo ($excl_group !== '') ? 'เลือกประเมินข้อนี้' : 'มี'; ?>
                                                </label>
                                                <label style="cursor: pointer;">
                                                    <input type="radio" name="optional_header[<?php echo $item['id']; ?>]" value="0"
                                                           data-exclusive-group="<?php echo $excl_group; ?>"
                                                           onchange="handleOptionalToggle(<?php echo $item['id']; ?>, false, '<?php echo $excl_group; ?>')"
                                                           <?php echo $is_skipped ? 'checked' : ''; ?>
                                                           <?php if ($is_readonly) echo 'disabled'; ?>>
                                                    <?php echo ($excl_group !== '') ? 'ไม่ประเมินข้อนี้' : 'ไม่มี'; ?>
                                                </label>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                    <?php $current_header_id = $item['id']; ?>
                                <?php else: ?>
                                    <?php
                                    $parsed_sub = parseRubricSubItems($item['description']);
                                    $sub_items = $parsed_sub['sub_items'];
                                    $saved_checked = [];
                                    if ($res && !empty($res['checked_subitems'])) {
                                        $dec = json_decode($res['checked_subitems'], true);
                                        if (is_array($dec)) $saved_checked = array_map('intval', $dec);
                                    }
                                    ?>
                                    <tr style="border: 1px solid #e2e8f0;" class="item-row header-group-<?php echo $current_header_id; ?>" data-item-id="<?php echo $item['id']; ?>" data-maxscore="<?php echo $item['max_score']; ?>">
                                        <td style="padding: 10px; border: 1px solid #e2e8f0; vertical-align: top; font-size: 14px; line-height: 1.55;">
                                            <?php if (!empty($sub_items)): ?>
                                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; gap: 6px;">
                                                    <span style="font-weight: bold; color: #1e293b;">
                                                        <?php echo $parsed_sub['title'] !== '' ? htmlspecialchars($parsed_sub['title']) : 'เช็ครายการย่อย (มี/ไม่มี):'; ?>
                                                    </span>
                                                    <?php if (!$is_readonly): ?>
                                                        <span style="white-space: nowrap;">
                                                            <button type="button" onclick="toggleAllSubItems(<?php echo $item['id']; ?>, true)" style="font-size: 11px; padding: 2px 6px; border: 1px solid #16a34a; background: #dcfce7; color: #15803d; border-radius: 4px; cursor: pointer;">มีครบ</button>
                                                            <button type="button" onclick="toggleAllSubItems(<?php echo $item['id']; ?>, false)" style="font-size: 11px; padding: 2px 6px; border: 1px solid #cbd5e1; background: #f8fafc; color: #475569; border-radius: 4px; cursor: pointer;">ล้าง</button>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="subitem-list" data-item-id="<?php echo $item['id']; ?>" style="display: flex; flex-direction: column; gap: 4px;">
                                                    <?php foreach ($sub_items as $s_idx => $s_label): ?>
                                                        <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; font-size: 13.5px; color: #334155;">
                                                            <input type="checkbox"
                                                                name="subitems[<?php echo $item['id']; ?>][]"
                                                                value="<?php echo $s_idx; ?>"
                                                                class="subitem-cb"
                                                                data-item-id="<?php echo $item['id']; ?>"
                                                                data-label="<?php echo htmlspecialchars($s_label); ?>"
                                                                onchange="onSubItemChange(<?php echo $item['id']; ?>)"
                                                                style="margin-top: 3px; transform: scale(1.1); cursor: pointer;"
                                                                <?php echo in_array($s_idx, $saved_checked, true) ? 'checked' : ''; ?>
                                                                <?php if ($is_readonly) echo 'disabled'; ?>>
                                                            <span><?php echo htmlspecialchars($s_label); ?></span>
                                                        </label>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <?php echo formatRubricTopicHtml($item['description'], false); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td style="padding: 10px; border: 1px solid #e2e8f0; vertical-align: top; color: #475569; white-space: pre-line; font-size: 13.5px;">
                                            <?php echo htmlspecialchars($item['indicator'] ?? '-'); ?>
                                        </td>
                                        <?php for ($sc = 5; $sc >= 1; $sc--): ?>
                                            <td style="padding: 8px 4px; border: 1px solid #e2e8f0; text-align: center; vertical-align: middle;">
                                                <?php if ($sc <= $item['max_score']): ?>
                                                    <label style="cursor: pointer; display: block; width: 100%; height: 100%;">
                                                        <input type="radio" name="scores[<?php echo $item['id']; ?>]" value="<?php echo $sc; ?>" class="score-input" required
                                                            onchange="recalcLiveSummary()"
                                                            style="transform: scale(1.25); cursor: pointer;"
                                                            <?php if ($res && $res['score'] !== null && floatval($res['score']) == $sc) echo 'checked'; ?>
                                                            <?php if ($is_readonly) echo 'disabled'; ?>>
                                                    </label>
                                                <?php else: ?>
                                                    <span style="color: #ccc;">-</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php endfor; ?>
                                        <td style="padding: 8px; border: 1px solid #e2e8f0; vertical-align: top;">
                                            <input type="text" name="comments[<?php echo $item['id']; ?>]" class="comment-input"
                                                value="<?php echo htmlspecialchars($res['comment'] ?? ''); ?>"
                                                style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; font-size: 13px;"
                                                placeholder="ข้อเสนอแนะ..." <?php if ($is_readonly) echo 'readonly'; ?>>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>

        <!-- Live Score Summary Box (2567 Rubric) -->
        <div id="liveSummaryBox" style="margin-bottom: 24px; background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 8px; padding: 16px;">
            <h4 style="margin: 0 0 10px 0; color: #0369a1;"><i class="fas fa-calculator"></i> สรุปคะแนนการประเมินคุณภาพแผนการจัดการเรียนรู้ (คำนวณอัตโนมัติ)</h4>
            <div style="display: flex; flex-wrap: wrap; gap: 15px; align-items: center; justify-content: space-between;">
                <div style="font-size: 16px;">
                    คะแนนรวมที่ได้: <strong id="liveTotalGot" style="font-size: 22px; color: #0284c7;">0</strong> / <strong id="liveTotalMax" style="font-size: 18px;">120</strong> คะแนน
                </div>
                <div style="font-size: 16px;">
                    คิดเป็นร้อยละ: <strong id="livePercent" style="font-size: 22px; color: #4f46e5;">0.00%</strong>
                </div>
                <div style="font-size: 16px;">
                    ระดับคุณภาพ: <span id="liveQualityBadge" style="display: inline-block; padding: 4px 14px; border-radius: 16px; font-weight: bold; background: #e2e8f0; color: #334155;">รอให้คะแนน</span>
                </div>
            </div>
        </div>

        <div style="margin-bottom: 30px; background-color: #f9f9f9; padding: 15px; border-radius: 8px; border: 1px solid #eee;">
            <h4 style="margin-top: 0; color: #333;"><i class="fas fa-comment-dots"></i> สรุปผลการประเมินและภาพรวม</h4>
            
            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px; font-weight: bold;">ผลการวิเคราะห์:</label>
                <?php if ($is_readonly): ?>
                    <input type="text" readonly class="form-control" value="<?php echo ($plan['status']==='approved' ? 'อนุมัติ / ผ่าน' : ($plan['status']==='revision' ? 'ส่งกลับไปแก้ไข' : 'ไม่อนุมัติ')); ?>">
                <?php else: ?>
                    <select name="final_status" class="form-control" required>
                        <option value="">-- เลือกสถานะ --</option>
                        <option value="approved" <?php echo ($plan['status'] === 'approved') ? 'selected' : ''; ?>>อนุมัติ / ผ่านการตรวจ</option>
                        <option value="revision" <?php echo ($plan['status'] === 'revision') ? 'selected' : ''; ?>>ส่งกลับไปปรับปรุงแก้ไข</option>
                        <option value="rejected" <?php echo ($plan['status'] === 'rejected') ? 'selected' : ''; ?>>ไม่อนุมัติ / ไม่ผ่าน</option>
                    </select>
                <?php endif; ?>
            </div>

            <div>
                <label style="display: block; margin-bottom: 5px; font-weight: bold;">ข้อเสนอแนะภาพรวมแผนการสอน (ถ้ามี):</label>
                <textarea name="overall_comment" class="form-control" rows="3" placeholder="ระบุข้อเสนอแนะต่างๆ..." <?php if ($is_readonly) echo 'readonly'; ?>><?php echo htmlspecialchars($plan['review_comment'] ?? ''); ?></textarea>
            </div>
        </div>

        <div style="margin-bottom: 30px; background-color: #f9f9f9; padding: 15px; border-radius: 8px; border: 1px solid #eee;">
            <h4 style="margin-top: 0; color: #333;"><i class="fas fa-signature"></i> ลายมือชื่อผู้ประเมิน</h4>
            
            <?php if ($is_readonly && !empty($plan['signature_path'])): ?>
                <div style="text-align: center; padding: 20px; border: 1px dashed #ccc; background: #fff; border-radius: 5px;">
                    <img src="<?php echo htmlspecialchars($plan['signature_path']); ?>" alt="ลายมือชื่อ" style="max-width: 100%; max-height: 150px;">
                </div>
            <?php else: ?>
                <input type="hidden" name="signature_base64" id="signatureBase64">
                <input type="hidden" name="has_existing_signature" id="hasExistingSignature" value="<?php echo !empty($plan['signature_path']) ? '1' : '0'; ?>">
                
                <div style="text-align: center; margin-bottom: 15px;">
                    <label style="display: block; font-weight: bold; margin-bottom: 10px;">วาดลายเซ็นที่นี่:</label>
                    <canvas id="signaturePad" width="400" height="200" style="border: 2px dashed #007bff; border-radius: 8px; background: #fff; touch-action: none; cursor: crosshair;"></canvas>
                    <br>
                    <button type="button" class="btn btn-sm" style="margin-top: 10px; background-color: #f8f9fa; border: 1px solid #ddd;" onclick="clearSignature()"><i class="fas fa-eraser"></i> ล้างกระดาน (Clear)</button>
                </div>
                
                <div style="text-align: center; margin-top: 20px; border-top: 1px dashed #ccc; padding-top: 15px;">
                    <label style="display: block; font-weight: bold; margin-bottom: 5px;">หรืออัปโหลดไฟล์รูปลายเซ็น:</label>
                    <input type="file" name="signature_file" accept="image/*" class="form-control" style="max-width: 400px; margin: 0 auto;">
                </div>
                
                <?php if (!empty($plan['signature_path'])): ?>
                    <div style="text-align: center; margin-top: 15px; padding: 10px; background-color: #d4edda; border-radius: 5px; color: #155724;">
                        <i class="fas fa-check-circle"></i> มีลายเซ็นเดิมถูกบันทึกไว้ในระบบแล้ว <br>
                        <small>(หากต้องการเปลี่ยนลายเซ็น ให้วาดใหม่หรืออัปโหลดไฟล์ใหม่)</small>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if (!$is_readonly): ?>
            <div style="text-align: center; margin-top: 30px; border-top: 2px solid #eee; padding-top: 20px; display: flex; justify-content: center; gap: 15px;">
                <button type="button" class="btn-gradient" style="padding: 12px 20px; font-size: 16px; background: linear-gradient(135deg, #dc3545, #bd2130);" onclick="clearForm()">
                    <i class="fas fa-undo"></i> ล้างข้อมูล (Clear)
                </button>
                <button type="button" class="btn-gradient" style="padding: 12px 30px; font-size: 16px; background: linear-gradient(135deg, #6c757d, #495057);" onclick="saveDraft()">
                    <i class="fas fa-save"></i> บันทึกร่าง (Save Draft)
                </button>
                <button type="submit" class="btn-gradient" style="padding: 12px 30px; font-size: 16px;">
                    <i class="fas fa-paper-plane"></i> บันทึกผลการตรวจแผนฯ (Submit)
                </button>
            </div>
        <?php endif; ?>
    </form>
</div>

<script>
    const isReadonlyMode = <?php echo $is_readonly ? 'true' : 'false'; ?>;

    function toggleOptionalSection(headerId, isChecked) {
        const rows = document.querySelectorAll('.header-group-' + headerId);
        rows.forEach(row => {
            if (isChecked) {
                row.style.opacity = '1';
                row.dataset.skipped = '0';
                row.querySelectorAll('.score-input').forEach(input => {
                    if (!isReadonlyMode) input.disabled = false;
                    input.required = true;
                });
                row.querySelectorAll('.subitem-cb').forEach(cb => {
                    if (!isReadonlyMode) cb.disabled = false;
                });
            } else {
                row.style.opacity = '0.45';
                row.dataset.skipped = '1';
                row.querySelectorAll('.score-input').forEach(input => {
                    input.disabled = true;
                    input.checked = false;
                    input.required = false;
                });
                row.querySelectorAll('.subitem-cb').forEach(cb => {
                    cb.disabled = true;
                    cb.checked = false;
                });
            }
        });
        recalcLiveSummary();
    }

    function onSubItemChange(itemId) {
        const list = document.querySelector('.subitem-list[data-item-id="' + itemId + '"]');
        if (!list) return;
        const cbs = Array.from(list.querySelectorAll('.subitem-cb'));
        const total = cbs.length;
        if (total === 0) return;

        const checkedCount = cbs.filter(cb => cb.checked).length;
        const pct = (checkedCount / total) * 100;

        // แบบที่ 1: แปลงสัดส่วนร้อยละ -> ระดับคะแนน 5, 4, 3, 2, 1
        let suggestedScore = 1;
        if (pct >= 100) suggestedScore = 5;
        else if (pct >= 75) suggestedScore = 4;
        else if (pct >= 50) suggestedScore = 3;
        else if (pct >= 25) suggestedScore = 2;
        else suggestedScore = 1;

        const radio = document.querySelector('input[name="scores[' + itemId + ']"][value="' + suggestedScore + '"]');
        if (radio && !radio.disabled) {
            radio.checked = true;
        }

        // Auto-fill comment with missing sub-items (only if empty or previously auto-filled)
        const commentInput = document.querySelector('input[name="comments[' + itemId + ']"]');
        if (commentInput && !commentInput.readOnly) {
            const curVal = commentInput.value.trim();
            const isAutoOrEmpty = (curVal === '' || curVal.startsWith('ยังขาด:'));
            if (isAutoOrEmpty) {
                const missing = cbs.filter(cb => !cb.checked).map(cb => cb.dataset.label || '');
                if (missing.length > 0) {
                    commentInput.value = 'ยังขาด: ' + missing.join(', ');
                } else {
                    commentInput.value = '';
                }
            }
        }

        recalcLiveSummary();
    }

    function toggleAllSubItems(itemId, checkAll) {
        const list = document.querySelector('.subitem-list[data-item-id="' + itemId + '"]');
        if (!list) return;
        list.querySelectorAll('.subitem-cb').forEach(cb => {
            if (!cb.disabled) cb.checked = checkAll;
        });
        onSubItemChange(itemId);
    }

    function handleOptionalToggle(headerId, isChecked, exclGroup) {
        toggleOptionalSection(headerId, isChecked);
        // If this belongs to an exclusive pair (e.g. แบบที่ 1 vs แบบที่ 2), auto-toggle sibling
        if (exclGroup && isChecked) {
            document.querySelectorAll('.header-row[data-exclusive-group="' + exclGroup + '"]').forEach(hRow => {
                const otherId = parseInt(hRow.dataset.headerId, 10);
                if (otherId !== headerId) {
                    const noRadio = document.querySelector('input[name="optional_header[' + otherId + ']"][value="0"]');
                    if (noRadio) {
                        noRadio.checked = true;
                        toggleOptionalSection(otherId, false);
                    }
                }
            });
        }
    }

    function recalcLiveSummary() {
        let grandGot = 0;
        let grandMax = 0;

        document.querySelectorAll('.cat-block').forEach(block => {
            let catGot = 0;
            let catMax = 0;
            block.querySelectorAll('.item-row').forEach(row => {
                if (row.dataset.skipped === '1') return;
                const maxS = parseFloat(row.dataset.maxscore || '5');
                catMax += maxS;
                const checked = row.querySelector('.score-input:checked');
                if (checked) {
                    catGot += parseFloat(checked.value || '0');
                }
            });
            const gotEl = block.querySelector('.cat-got');
            const maxEl = block.querySelector('.cat-max');
            if (gotEl) gotEl.innerText = catGot;
            if (maxEl) maxEl.innerText = catMax;
            grandGot += catGot;
            grandMax += catMax;
        });

        const pct = grandMax > 0 ? (grandGot / grandMax) * 100 : 0;
        const elGot = document.getElementById('liveTotalGot');
        const elMax = document.getElementById('liveTotalMax');
        const elPct = document.getElementById('livePercent');
        const elBadge = document.getElementById('liveQualityBadge');

        if (elGot) elGot.innerText = grandGot;
        if (elMax) elMax.innerText = grandMax;
        if (elPct) elPct.innerText = pct.toFixed(2) + '%';

        if (elBadge) {
            let txt = 'ควรปรับปรุง';
            let bg = '#fee2e2';
            let fg = '#b91c1c';
            if (pct >= 80) { txt = 'ดีเยี่ยม'; bg = '#dcfce7'; fg = '#15803d'; }
            else if (pct >= 70) { txt = 'ดีมาก'; bg = '#dbeafe'; fg = '#1d4ed8'; }
            else if (pct >= 60) { txt = 'ดี'; bg = '#e0f2fe'; fg = '#0369a1'; }
            else if (pct >= 50) { txt = 'พอใช้'; bg = '#fef3c7'; fg = '#b45309'; }
            elBadge.innerText = txt;
            elBadge.style.background = bg;
            elBadge.style.color = fg;
        }
    }

    // Initialize the sections on load
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('input[type="radio"][name^="optional_header"]:checked').forEach(radio => {
            const headerId = parseInt(radio.name.match(/\[(\d+)\]/)[1], 10);
            toggleOptionalSection(headerId, radio.value === '1');
        });
        recalcLiveSummary();

        // Setup Signature Pad
        const canvas = document.getElementById('signaturePad');
        if (canvas) {
            const ctx = canvas.getContext('2d');
            let drawing = false;

            // Initialize white background
            ctx.fillStyle = "white";
            ctx.fillRect(0, 0, canvas.width, canvas.height);

            const getPos = (e) => {
                const rect = canvas.getBoundingClientRect();
                if (e.touches && e.touches.length > 0) {
                    return { 
                        x: e.touches[0].clientX - rect.left, 
                        y: e.touches[0].clientY - rect.top 
                    };
                }
                return { 
                    x: e.clientX - rect.left, 
                    y: e.clientY - rect.top 
                };
            };

            const startDrawing = (e) => {
                drawing = true;
                const pos = getPos(e);
                ctx.beginPath();
                ctx.moveTo(pos.x, pos.y);
                e.preventDefault(); 
            };

            const draw = (e) => {
                if (!drawing) return;
                const pos = getPos(e);
                ctx.lineTo(pos.x, pos.y);
                ctx.strokeStyle = '#000';
                ctx.lineWidth = 3;
                ctx.lineCap = 'round';
                ctx.lineJoin = 'round';
                ctx.stroke();
                e.preventDefault();
            };

            const stopDrawing = (e) => {
                if (!drawing) return;
                drawing = false;
                ctx.closePath();
                // Store base64 whenever drawing stops, ignoring the pure white initial state
                document.getElementById('signatureBase64').value = canvas.toDataURL('image/png');
                if (e) e.preventDefault();
            };

            // Mouse Events
            canvas.addEventListener('mousedown', startDrawing);
            canvas.addEventListener('mousemove', draw);
            canvas.addEventListener('mouseup', stopDrawing);
            canvas.addEventListener('mouseout', stopDrawing);

            // Touch Events (iPad/Tablets)
            canvas.addEventListener('touchstart', startDrawing, {passive: false});
            canvas.addEventListener('touchmove', draw, {passive: false});
            canvas.addEventListener('touchend', stopDrawing, {passive: false});
        }
    });

    function clearSignature() {
        const canvas = document.getElementById('signaturePad');
        if (canvas) {
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = "white";
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            document.getElementById('signatureBase64').value = ''; // clear data
        }
    }

    function clearForm() {
        Swal.fire({
            title: 'ยืนยันการล้างข้อมูล?',
            text: "ข้อมูลคะแนนและข้อเสนอแนะที่กรอกไว้ทั้งหมดบนหน้าจอนี้จะถูกล้างค่า (ไม่ส่งผลต่อข้อมูลที่บันทึกไว้ในฐานข้อมูลจนกว่าจะกดบันทึก)",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'ล้างข้อมูล',
            cancelButtonText: 'ยกเลิก'
        }).then((result) => {
            if (result.isConfirmed) {
                // Clear all radio scores and sub-item checkboxes
                document.querySelectorAll('.score-input, .subitem-cb').forEach(input => {
                    input.checked = false;
                });
                
                // Reset optional headers to '1' (มี)
                document.querySelectorAll('input[type="radio"][name^="optional_header"][value="1"]').forEach(input => {
                    input.checked = true;
                    const headerId = input.name.match(/\[(\d+)\]/)[1];
                    toggleOptionalSection(headerId, true);
                });

                // Clear all text inputs and textareas
                document.querySelectorAll('.comment-input, textarea[name="overall_comment"]').forEach(input => {
                    input.value = '';
                });

                // Reset final status select
                const finalStatus = document.querySelector('select[name="final_status"]');
                if (finalStatus) finalStatus.value = '';
            }
        });
    }

    function saveDraft() {
        // Build the form data, bypass standard required validation since it's a draft
        Swal.fire({
            title: 'กำลังบันทึกร่าง...',
            allowOutsideClick: false,
            didOpen: () => { Swal.showLoading(); }
        });

        const formData = new FormData(document.getElementById('evalPlanForm'));
        formData.append('is_draft', '1');

        // Optional fields that might be empty and fail form validation normally
        // Final Status doesn't matter for draft, but we need something to prevent DB errors if strict
        if (!formData.get('final_status')) {
            formData.set('final_status', 'draft'); 
        }

        fetch('lesson_plan_evaluate_action.php', {
            method: 'POST', body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') {
                Swal.fire({
                    icon: 'success', title: 'บันทึกร่างสำเร็จ!', showConfirmButton: false, timer: 1500
                }).then(() => window.location.reload());
            } else {
                Swal.fire('ข้อผิดพลาด', data.message, 'error');
            }
        })
        .catch(() => Swal.fire('ข้อผิดพลาด', 'ติดต่อเซิร์ฟเวอร์ไม่ได้', 'error'));
    }
    document.querySelectorAll('.radio-group').forEach(group => {
        let th = group.closest('table').querySelector('thead th:nth-child(3) span');
        if (th && th.innerText === '0') {
            th.innerText = group.dataset.maxscore;
        }
    });

    const form = document.getElementById('evalPlanForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();

            // Validate that required inputs in non-skipped sections are filled
            let allFilled = true;
            document.querySelectorAll('.item-row').forEach(row => {
                if (row.dataset.skipped !== '1') {
                    const isChecked = Array.from(row.querySelectorAll('.score-input')).some(radio => radio.checked);
                    if (!isChecked) allFilled = false;
                }
            });

            if (!allFilled) {
                Swal.fire('ข้อมูลไม่ครบ', 'กรุณาให้คะแนนครบทุกข้อย่อยที่ไม่ถูกข้าม (มี/ไม่มี)', 'warning');
                return;
            }

            // Signature Validation on Submit
            const statusVal = document.querySelector('select[name="final_status"]').value;
            const sigBase64 = document.getElementById('signatureBase64') ? document.getElementById('signatureBase64').value : '';
            const sigFile = document.querySelector('input[name="signature_file"]') ? document.querySelector('input[name="signature_file"]').value : '';
            const hasExisting = document.getElementById('hasExistingSignature') ? document.getElementById('hasExistingSignature').value : '0';

            // Require signature if not draft and no existing signature
            if (statusVal && statusVal !== 'draft' && statusVal !== '' && !sigBase64 && !sigFile && hasExisting === '0') {
                Swal.fire('กรุณาลงลายมือชื่อ', 'โปรดวาดลายเซ็นบนกระดาน หรืออัปโหลดรูปลายเซ็น ก่อนบันทึกผลการตรวจ', 'warning');
                return;
            }

            Swal.fire({
                title: 'ยืนยันการบันทึกผลการตรวจแผนฯ?',
                text: "เมื่อบันทึกแล้ว จะไม่สามารถแก้ไขได้อีก คุณครูผู้ส่งจะเห็นผลการประเมินตามนี้",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                cancelButtonColor: '#d33',
                confirmButtonText: 'บันทึกเลย',
                cancelButtonText: 'ยกเลิก'
            }).then((result) => {
                if (result.isConfirmed) {
                    const formData = new FormData(this);

                    Swal.fire({
                        title: 'กำลังบันทึกข้อมูล...',
                        allowOutsideClick: false,
                        didOpen: () => { Swal.showLoading(); }
                    });

                    fetch('lesson_plan_evaluate_action.php', {
                        method: 'POST', body: formData
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data.status === 'success') {
                            Swal.fire({
                                icon: 'success', title: 'ประเมินแผนสำเร็จ!', showConfirmButton: false, timer: 1500
                            }).then(() => window.location = 'lesson_plans_review.php');
                        } else {
                            Swal.fire('ข้อผิดพลาด', data.message, 'error');
                        }
                    })
                    .catch(() => Swal.fire('ข้อผิดพลาด', 'ติดต่อเซิร์ฟเวอร์ไม่ได้', 'error'));
                }
            });
        });
    }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
