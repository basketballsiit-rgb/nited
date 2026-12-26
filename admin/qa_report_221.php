<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'executive') {
    header("Location: /nited/index.php");
    exit;
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/executive_helper.php';
require_once __DIR__ . '/../includes/qa_report_helper.php';
ensureExecutiveTables($pdo);
ensureQa221Tables($pdo);

// Handle settings save (POST)
$save_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'save_qa_settings') {
        $college_name = trim($_POST['college_name'] ?? 'วิทยาลัยสารพัดช่างน่าน');
        $curriculum_head = trim($_POST['curriculum_head_name'] ?? '');
        $target_pct = floatval($_POST['school_target_percent'] ?? 80);
        if ($target_pct <= 0 || $target_pct > 100) $target_pct = 80;
        $policy_mode_post = ($_POST['policy_mode'] ?? 'per_subject') === 'one_plan_covers_all' ? 'one_plan_covers_all' : 'per_subject';

        $stmt = $pdo->prepare("INSERT INTO qa_report_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $stmt->execute(['college_name', $college_name]);
        $stmt->execute(['curriculum_head_name', $curriculum_head]);
        $stmt->execute(['school_target_percent', (string)$target_pct]);
        $stmt->execute(['policy_mode', $policy_mode_post]);

        if (!empty($_POST['dept_head_dept'])) {
            $d_name = trim($_POST['dept_head_dept']);
            $d_head = trim($_POST['dept_head_name'] ?? '');
            $stmt_dh = $pdo->prepare("INSERT INTO qa_department_heads (department, head_name) VALUES (?, ?) ON DUPLICATE KEY UPDATE head_name = VALUES(head_name)");
            $stmt_dh->execute([$d_name, $d_head]);
        }
        $save_msg = 'บันทึกการตั้งค่ารายงานเรียบร้อยแล้ว';
    }
}

require_once __DIR__ . '/../includes/header.php';

// Load academic years
$years = $pdo->query("SELECT * FROM academic_years ORDER BY year DESC, term DESC")->fetchAll();
$active_year_id = 0;
foreach ($years as $y) {
    if (!empty($y['is_active'])) {
        $active_year_id = (int)$y['id'];
        break;
    }
}
if ($active_year_id === 0 && !empty($years)) {
    $active_year_id = (int)$years[0]['id'];
}

$selected_year_id = isset($_GET['year_id']) ? intval($_GET['year_id']) : $active_year_id;
$selected_dept = isset($_GET['department']) ? trim($_GET['department']) : '';

$selected_year_obj = null;
foreach ($years as $y) {
    if ((int)$y['id'] === $selected_year_id) {
        $selected_year_obj = $y;
        break;
    }
}
$term_txt = $selected_year_obj ? ($selected_year_obj['term'] . '/' . $selected_year_obj['year']) : '-';

// Compute full college data (for department list & college overview)
$full_data = computeQa221Data($pdo, $selected_year_id, '');
$all_depts = array_keys($full_data['departments']);
$qa_processes = getQa221Processes();
$settings = getQaReportSettings($pdo);
$dept_heads = getQaDepartmentHeads($pdo);

$target_school = floatval($settings['school_target_percent'] ?? 80);
$target_central = 80.0;
$policy_mode = $settings['policy_mode'] ?? 'per_subject';
$college = $full_data['college'];
$selected_dept_data = ($selected_dept !== '' && isset($full_data['departments'][$selected_dept])) ? $full_data['departments'][$selected_dept] : null;
?>

<div class="content-header" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
    <div>
        <h2><i class="fas fa-file-contract"></i> รายงานการตรวจแผนการจัดการเรียนรู้ (ตัวชี้วัด 2.2.1)</h2>
        <p class="text-muted">
            สอดคล้องตามคู่มือการขับเคลื่อนการประกันคุณภาพการอาชีวศึกษา พ.ศ. 2569 (หน้า 180–187)
            <?php if ($policy_mode === 'one_plan_covers_all'): ?>
                <span style="display:inline-block; margin-left: 8px; background:#ede9fe; color:#6d28d9; padding:2px 8px; border-radius:10px; font-size:12px; font-weight:bold;">
                    โหมดนโยบายวิทยาลัย: ส่งแผนฉบับเต็ม 1 วิชา ครอบคลุมทุกรายวิชาที่สอน
                </span>
            <?php else: ?>
                <span style="display:inline-block; margin-left: 8px; background:#e0f2fe; color:#0369a1; padding:2px 8px; border-radius:10px; font-size:12px; font-weight:bold;">
                    โหมดปกติ: นับตามรายวิชาที่ส่งแผนและอนุมัติจริง
                </span>
            <?php endif; ?>
        </p>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <?php if ($_SESSION['role'] === 'admin'): ?>
            <a href="/nited/admin/lp_criteria_manage.php" style="padding: 9px 14px; border: 1px solid #64748b; color: #334155; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: bold;">
                <i class="fas fa-sliders-h"></i> ตั้งค่าเกณฑ์ 5 กระบวนการ
            </a>
        <?php endif; ?>
        <a href="/nited/admin/export_qa_221_pdf.php?type=college&year_id=<?php echo $selected_year_id; ?>" target="_blank" class="btn-gradient" style="padding: 9px 16px; text-decoration: none; font-size: 14px;">
            <i class="fas fa-file-pdf"></i> พิมพ์ PDF ภาพรวมสถานศึกษา (หน้า 184–187)
        </a>
    </div>
</div>

<?php if ($save_msg !== ''): ?>
    <div style="background: #dcfce7; border: 1px solid #86efac; color: #166534; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;">
        <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($save_msg); ?>
    </div>
<?php endif; ?>

<?php if (!empty($full_data['unmapped_processes'])): ?>
    <div style="background: #fffbeb; border: 1px solid #fcd34d; color: #92400e; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 14px;">
        <i class="fas fa-exclamation-triangle"></i>
        <strong>หมายเหตุการเชื่อมโยง 5 กระบวนการ:</strong>
        กระบวนการที่ <?php echo implode(', ', $full_data['unmapped_processes']); ?> ยังไม่ได้ผูกกับข้อเกณฑ์ตรวจแผนในระบบ
        (ระบบจะแสดง ✓ โดยอัตโนมัติสำหรับแผนที่ได้รับการอนุมัติไปก่อน)
        <?php if ($_SESSION['role'] === 'admin'): ?>
            — <a href="/nited/admin/lp_criteria_manage.php" style="color: #b45309; font-weight: bold; text-decoration: underline;">คลิกที่นี่เพื่อกำหนดการผูกเกณฑ์</a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Filter & Settings Card -->
<div class="content-card" style="margin-bottom: 20px;">
    <form method="GET" style="display: flex; gap: 15px; flex-wrap: wrap; align-items: flex-end;">
        <div style="min-width: 200px;">
            <label style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 13px;">ภาคเรียน / ปีการศึกษา</label>
            <select name="year_id" class="form-control" onchange="this.form.submit()">
                <?php foreach ($years as $y): ?>
                    <option value="<?php echo $y['id']; ?>" <?php echo ((int)$y['id'] === $selected_year_id) ? 'selected' : ''; ?>>
                        ภาคเรียนที่ <?php echo htmlspecialchars($y['term'] . '/' . $y['year']); ?><?php echo !empty($y['is_active']) ? ' (ปัจจุบัน)' : ''; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="min-width: 260px; flex: 1;">
            <label style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 13px;">ดูรายละเอียดระดับสาขาวิชา (แบบฟอร์มหน้า 180–183)</label>
            <select name="department" class="form-control" onchange="this.form.submit()">
                <option value="">-- แสดงเฉพาะภาพรวมสถานศึกษา --</option>
                <?php foreach ($all_depts as $d): ?>
                    <option value="<?php echo htmlspecialchars($d); ?>" <?php echo ($selected_dept === $d) ? 'selected' : ''; ?>>
                        สาขาวิชา<?php echo htmlspecialchars($d); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <button type="button" onclick="toggleSettingsBox()" style="padding: 9px 14px; border: 1px solid #cbd5e1; background: #f8fafc; color: #334155; border-radius: 6px; cursor: pointer; font-size: 13px;">
                <i class="fas fa-cog"></i> ตั้งค่าชื่อลงนาม / ค่าเป้าหมาย
            </button>
        </div>
    </form>

    <!-- Collapsible Report Settings Form -->
    <div id="qaSettingsBox" style="display: none; margin-top: 18px; padding-top: 15px; border-top: 1px dashed #cbd5e1;">
        <form method="POST">
            <input type="hidden" name="action" value="save_qa_settings">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px;">
                <div>
                    <label style="display: block; font-size: 13px; font-weight: bold; margin-bottom: 4px;">ชื่อสถานศึกษา</label>
                    <input type="text" name="college_name" class="form-control" value="<?php echo htmlspecialchars($settings['college_name'] ?? 'วิทยาลัยสารพัดช่างน่าน'); ?>">
                </div>
                <div>
                    <label style="display: block; font-size: 13px; font-weight: bold; margin-bottom: 4px;">ชื่อหัวหน้างานพัฒนาหลักสูตรการเรียนการสอน</label>
                    <input type="text" name="curriculum_head_name" class="form-control" placeholder="ระบุชื่อ-สกุล (สำหรับใส่ในบันทึกข้อความ)" value="<?php echo htmlspecialchars($settings['curriculum_head_name'] ?? ''); ?>">
                </div>
                <div>
                    <label style="display: block; font-size: 13px; font-weight: bold; margin-bottom: 4px;">ค่าเป้าหมายของสถานศึกษา (ร้อยละ)</label>
                    <input type="number" step="0.01" min="1" max="100" name="school_target_percent" class="form-control" value="<?php echo htmlspecialchars($settings['school_target_percent'] ?? '80'); ?>">
                </div>
                <div style="grid-column: span 2;">
                    <label style="display: block; font-size: 13px; font-weight: bold; margin-bottom: 4px;">รูปแบบการนับจำนวนแผนฯ (นโยบายสถานศึกษา)</label>
                    <select name="policy_mode" class="form-control">
                        <option value="per_subject" <?php echo ($policy_mode === 'per_subject') ? 'selected' : ''; ?>>
                            โหมดปกติ: นับตามจำนวนรายวิชาที่ครูส่งแผนและได้รับอนุมัติจริงทีละรายวิชา
                        </option>
                        <option value="one_plan_covers_all" <?php echo ($policy_mode === 'one_plan_covers_all') ? 'selected' : ''; ?>>
                            โหมดนโยบายวิทยาลัย: ครูส่งแผนฉบับเต็ม 1 วิชา (อนุมัติแล้ว) ให้นับครบทุกรายวิชาที่ครูระบุและใช้ผล 5 กระบวนการร่วมกัน
                        </option>
                    </select>
                </div>
                <?php if ($selected_dept !== ''): ?>
                    <div>
                        <label style="display: block; font-size: 13px; font-weight: bold; margin-bottom: 4px;">ชื่อหัวหน้าแผนกวิชา (<?php echo htmlspecialchars($selected_dept); ?>)</label>
                        <input type="hidden" name="dept_head_dept" value="<?php echo htmlspecialchars($selected_dept); ?>">
                        <input type="text" name="dept_head_name" class="form-control" placeholder="ระบุชื่อ-สกุลหัวหน้าแผนกวิชา" value="<?php echo htmlspecialchars($dept_heads[$selected_dept] ?? ''); ?>">
                    </div>
                <?php endif; ?>
            </div>
            <div style="margin-top: 12px; text-align: right;">
                <button type="submit" class="btn-gradient" style="padding: 8px 18px; font-size: 13px;"><i class="fas fa-save"></i> บันทึกการตั้งค่า</button>
            </div>
        </form>
    </div>
</div>

<!-- Summary KPI Cards (College Overview) -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 15px; margin-bottom: 20px;">
    <div class="content-card" style="text-align: center; border-top: 4px solid #3b82f6;">
        <div style="font-size: 13px; color: #64748b;">ครูผู้สอนทั้งหมด</div>
        <div style="font-size: 28px; font-weight: bold; color: #1e293b; margin-top: 4px;"><?php echo $college['total_teachers']; ?> <span style="font-size: 14px; font-weight: normal;">คน</span></div>
    </div>
    <div class="content-card" style="text-align: center; border-top: 4px solid #10b981;">
        <div style="font-size: 13px; color: #64748b;">จัดทำแผนฯ มีคุณภาพครบทุกรายวิชา</div>
        <div style="font-size: 28px; font-weight: bold; color: #15803d; margin-top: 4px;"><?php echo $college['qualified_teachers']; ?> <span style="font-size: 14px; font-weight: normal;">คน</span></div>
    </div>
    <div class="content-card" style="text-align: center; border-top: 4px solid #8b5cf6;">
        <div style="font-size: 13px; color: #64748b;">ร้อยละภาพรวมสถานศึกษา</div>
        <div style="font-size: 28px; font-weight: bold; color: #6d28d9; margin-top: 4px;"><?php echo number_format($college['percent'], 2); ?>%</div>
    </div>
    <div class="content-card" style="text-align: center; border-top: 4px solid <?php echo $college['percent'] >= $target_central ? '#16a34a' : '#f59e0b'; ?>;">
        <div style="font-size: 13px; color: #64748b;">เทียบค่าเป้าหมายกลาง (80%)</div>
        <div style="font-size: 20px; font-weight: bold; color: <?php echo $college['percent'] >= $target_central ? '#16a34a' : '#d97706'; ?>; margin-top: 10px;">
            <?php echo $college['percent'] >= $target_central ? 'ผ่านเกณฑ์เป้าหมายกลาง' : 'ยังไม่ถึงเกณฑ์เป้าหมายกลาง'; ?>
        </div>
    </div>
</div>

<!-- Section 1: College-wide Overview Table (Form 4: pages 185-186) -->
<div class="content-card" style="margin-bottom: 25px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 10px;">
        <h3 style="margin: 0;"><i class="fas fa-university" style="color: #4f46e5;"></i> ตารางสรุปภาพรวมของสถานศึกษา ภาคเรียนที่ <?php echo htmlspecialchars($term_txt); ?> (แบบฟอร์มหน้า 185–186)</h3>
    </div>
    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
            <thead>
                <tr style="background: #f1f5f9;">
                    <th style="padding: 10px; border: 1px solid #cbd5e1; text-align: center; width: 60px;">ที่</th>
                    <th style="padding: 10px; border: 1px solid #cbd5e1; text-align: left;">สาขาวิชา</th>
                    <th style="padding: 10px; border: 1px solid #cbd5e1; text-align: center; width: 130px;">จำนวนครูผู้สอน</th>
                    <th style="padding: 10px; border: 1px solid #cbd5e1; text-align: center; width: 220px;">ครูที่จัดทำแผนฯ มีคุณภาพ<br>ครบทุกรายวิชาที่สอน</th>
                    <th style="padding: 10px; border: 1px solid #cbd5e1; text-align: center; width: 100px;">ร้อยละ</th>
                    <th style="padding: 10px; border: 1px solid #cbd5e1; text-align: center; width: 210px;">รายงานระดับสาขา (หน้า 180–183)</th>
                </tr>
            </thead>
            <tbody>
                <?php $i = 1; foreach ($full_data['departments'] as $dname => $dinfo): ?>
                    <tr style="<?php echo ($selected_dept === $dname) ? 'background: #eef2ff;' : ''; ?>">
                        <td style="padding: 9px; border: 1px solid #e2e8f0; text-align: center;"><?php echo $i++; ?></td>
                        <td style="padding: 9px; border: 1px solid #e2e8f0; font-weight: bold;"><?php echo htmlspecialchars($dname); ?></td>
                        <td style="padding: 9px; border: 1px solid #e2e8f0; text-align: center;"><?php echo $dinfo['total_teachers']; ?></td>
                        <td style="padding: 9px; border: 1px solid #e2e8f0; text-align: center; font-weight: bold; color: #15803d;"><?php echo $dinfo['qualified_teachers']; ?></td>
                        <td style="padding: 9px; border: 1px solid #e2e8f0; text-align: center; font-weight: bold;"><?php echo number_format($dinfo['percent_teachers'], 2); ?></td>
                        <td style="padding: 9px; border: 1px solid #e2e8f0; text-align: center;">
                            <a href="?year_id=<?php echo $selected_year_id; ?>&department=<?php echo urlencode($dname); ?>#deptDetail" style="color: #4f46e5; text-decoration: none; font-size: 13px; margin-right: 10px;">
                                <i class="fas fa-eye"></i> ดูตาราง
                            </a>
                            <a href="/nited/admin/export_qa_221_pdf.php?type=department&year_id=<?php echo $selected_year_id; ?>&department=<?php echo urlencode($dname); ?>" target="_blank" style="color: #dc2626; text-decoration: none; font-size: 13px; font-weight: bold;">
                                <i class="fas fa-file-pdf"></i> พิมพ์ PDF
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr style="background: #f8fafc; font-weight: bold;">
                    <td colspan="2" style="padding: 10px; border: 1px solid #cbd5e1; text-align: center;">รวมทั้งสถานศึกษา</td>
                    <td style="padding: 10px; border: 1px solid #cbd5e1; text-align: center;"><?php echo $college['total_teachers']; ?></td>
                    <td style="padding: 10px; border: 1px solid #cbd5e1; text-align: center; color: #15803d;"><?php echo $college['qualified_teachers']; ?></td>
                    <td style="padding: 10px; border: 1px solid #cbd5e1; text-align: center;"><?php echo number_format($college['percent'], 2); ?></td>
                    <td style="padding: 10px; border: 1px solid #cbd5e1; text-align: center; font-size: 12px; color: #475569;">
                        เป้าหมายสถานศึกษา <?php echo number_format($target_school, 0); ?>% | เป้าหมายกลาง 80%
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Section 2: Selected Department Detail (Form 1 & Form 2: pages 181-183) -->
<?php if ($selected_dept_data): ?>
<div id="deptDetail" class="content-card" style="margin-bottom: 25px; border-top: 4px solid #4f46e5;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 10px;">
        <div>
            <h3 style="margin: 0; color: #1e293b;"><i class="fas fa-building" style="color: #4f46e5;"></i> รายงานระดับสาขาวิชา: <?php echo htmlspecialchars($selected_dept); ?></h3>
            <span style="font-size: 13px; color: #64748b;">ภาคเรียนที่ <?php echo htmlspecialchars($term_txt); ?> (แบบฟอร์มข้อที่ 2–3 หน้า 180–183)</span>
        </div>
        <a href="/nited/admin/export_qa_221_pdf.php?type=department&year_id=<?php echo $selected_year_id; ?>&department=<?php echo urlencode($selected_dept); ?>" target="_blank" class="btn-gradient" style="padding: 9px 16px; text-decoration: none; font-size: 14px;">
            <i class="fas fa-file-pdf"></i> พิมพ์ PDF สาขาวิชา<?php echo htmlspecialchars($selected_dept); ?> (หน้า 180–183)
        </a>
    </div>

    <!-- Table 1: 5 Processes (Page 181) -->
    <h4 style="margin: 10px 0; color: #334155;">1) ตารางตรวจสอบ 5 กระบวนการจัดทำแผนการจัดการเรียนรู้ (หน้า 181)</h4>
    <div style="overflow-x: auto; margin-bottom: 22px;">
        <table style="width: 100%; border-collapse: collapse; font-size: 13.5px;">
            <thead>
                <tr style="background: #f1f5f9;">
                    <th rowspan="2" style="padding: 8px; border: 1px solid #cbd5e1; text-align: center; width: 55px;">ลำดับ</th>
                    <th rowspan="2" style="padding: 8px; border: 1px solid #cbd5e1; text-align: left;">ชื่อ – สกุล / รายวิชาที่ทำการสอน</th>
                    <th colspan="5" style="padding: 8px; border: 1px solid #cbd5e1; text-align: center;">แผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญที่มีคุณภาพตามกระบวนการจัดทำแผนการเรียนรู้</th>
                </tr>
                <tr style="background: #f8fafc;">
                    <?php for ($p = 1; $p <= 5; $p++): ?>
                        <th title="<?php echo htmlspecialchars($qa_processes[$p]['full']); ?>" style="padding: 6px; border: 1px solid #cbd5e1; text-align: center; width: 95px;">กระบวนการที่ <?php echo $p; ?></th>
                    <?php endfor; ?>
                </tr>
            </thead>
            <tbody>
                <?php $tno = 1; foreach ($selected_dept_data['teachers'] as $t): ?>
                    <tr style="background: #f8fafc;">
                        <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center; font-weight: bold;"><?php echo $tno++; ?></td>
                        <td colspan="6" style="padding: 8px; border: 1px solid #e2e8f0; font-weight: bold; color: #1e293b;">
                            <?php echo htmlspecialchars($t['name']); ?>
                            <?php if (empty($t['plans'])): ?>
                                <span style="font-weight: normal; color: #94a3b8; font-size: 12px; margin-left: 8px;">(ยังไม่มีรายวิชาที่ส่งแผนฯ ในภาคเรียนนี้)</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php foreach ($t['plans'] as $pl): ?>
                        <tr>
                            <td style="padding: 7px; border: 1px solid #e2e8f0;"></td>
                            <td style="padding: 7px 7px 7px 22px; border: 1px solid #e2e8f0;">
                                - วิชา <?php echo htmlspecialchars(trim($pl['subject_code'] . ' ' . $pl['subject_name'])); ?>
                                <?php if (!empty($pl['is_policy_covered'])): ?>
                                    <span style="font-size: 11px; color: #6d28d9; background: #ede9fe; padding: 1px 6px; border-radius: 8px; margin-left: 6px;">เทียบผลจากแผนฉบับเต็ม</span>
                                <?php elseif (!$pl['is_approved']): ?>
                                    <span style="font-size: 11px; color: #d97706; background: #fef3c7; padding: 1px 6px; border-radius: 8px; margin-left: 6px;">ยังไม่ผ่านอนุมัติ</span>
                                <?php endif; ?>
                            </td>
                            <?php for ($p = 1; $p <= 5; $p++): ?>
                                <td style="padding: 7px; border: 1px solid #e2e8f0; text-align: center; font-size: 15px; color: #15803d; font-weight: bold;">
                                    <?php echo !empty($pl['processes'][$p]) ? '✓' : ''; ?>
                                </td>
                            <?php endfor; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Legend for 5 Processes -->
    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 15px; margin-bottom: 22px; font-size: 13px; color: #334155;">
        <strong>หมายเหตุ:</strong> คุณภาพการจัดทำแผนการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญ ประกอบด้วย 5 กระบวนการ ดังนี้
        <ol style="margin: 6px 0 0 0; padding-left: 20px; line-height: 1.6;">
            <?php foreach ($qa_processes as $pinfo): ?>
                <li><?php echo htmlspecialchars($pinfo['full']); ?></li>
            <?php endforeach; ?>
        </ol>
    </div>

    <!-- Table 2: Individual Summary (Page 182-183) -->
    <h4 style="margin: 10px 0; color: #334155;">2) ตารางสรุปร้อยละรายบุคคลของสาขาวิชา (หน้า 182–183)</h4>
    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
            <thead>
                <tr style="background: #f1f5f9;">
                    <th style="padding: 9px; border: 1px solid #cbd5e1; text-align: center; width: 55px;">ที่</th>
                    <th style="padding: 9px; border: 1px solid #cbd5e1; text-align: left;">ชื่อ - สกุล</th>
                    <th style="padding: 9px; border: 1px solid #cbd5e1; text-align: center; width: 150px;">จำนวนรายวิชา<br>ที่ทำการสอน</th>
                    <th style="padding: 9px; border: 1px solid #cbd5e1; text-align: center; width: 220px;">จำนวนรายวิชาที่จัดทำแผนฯ ที่มีคุณภาพ<br>ตามกระบวนการจัดทำแผนการเรียนรู้</th>
                    <th style="padding: 9px; border: 1px solid #cbd5e1; text-align: center; width: 100px;">ร้อยละ</th>
                </tr>
            </thead>
            <tbody>
                <?php $idx = 1; foreach ($selected_dept_data['teachers'] as $t): ?>
                    <tr>
                        <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center;"><?php echo $idx++; ?></td>
                        <td style="padding: 8px; border: 1px solid #e2e8f0;">
                            <?php echo htmlspecialchars($t['name']); ?>
                            <?php if ($t['configured_subjects'] === 0): ?>
                                <span style="font-size: 11px; color: #94a3b8;">(ยังไม่กรอกจำนวนวิชาที่สอน)</span>
                            <?php endif; ?>
                        </td>
                        <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center;"><?php echo $t['total_subjects']; ?></td>
                        <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center; font-weight: bold; color: <?php echo $t['is_qualified'] ? '#15803d' : '#b45309'; ?>;">
                            <?php echo $t['approved_count']; ?>
                            <?php if (!empty($t['is_policy_applied'])): ?>
                                <div style="font-size: 11px; font-weight: normal; color: #6d28d9;">(ส่งจริง <?php echo $t['actual_approved_count']; ?> ฉบับเต็ม)</div>
                            <?php endif; ?>
                        </td>
                        <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center; font-weight: bold;"><?php echo number_format($t['percent'], 2); ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr style="background: #f8fafc; font-weight: bold;">
                    <td colspan="2" style="padding: 9px; border: 1px solid #cbd5e1; text-align: center;">รวม</td>
                    <td style="padding: 9px; border: 1px solid #cbd5e1; text-align: center;"><?php echo $selected_dept_data['total_subjects_sum']; ?></td>
                    <td style="padding: 9px; border: 1px solid #cbd5e1; text-align: center; color: #15803d;"><?php echo $selected_dept_data['approved_subjects_sum']; ?></td>
                    <td style="padding: 9px; border: 1px solid #cbd5e1; text-align: center;"><?php echo number_format($selected_dept_data['percent_subjects'], 2); ?></td>
                </tr>
            </tbody>
        </table>
    </div>
    <div style="margin-top: 14px; padding: 12px 15px; background: #eef2ff; border-radius: 8px; font-size: 14px; color: #1e293b;">
        <strong>สรุปผลระดับสาขาวิชา:</strong>
        1. มีครูผู้สอนทั้งหมด <strong><?php echo $selected_dept_data['total_teachers']; ?></strong> คน &nbsp;|&nbsp;
        2. มีครูผู้สอนที่จัดทำแผนฯ ที่มีคุณภาพ<strong>ครบทุกรายวิชาที่ทำการสอน</strong> จำนวน <strong><?php echo $selected_dept_data['qualified_teachers']; ?></strong> คน
        คิดเป็นร้อยละ <strong><?php echo number_format($selected_dept_data['percent_teachers'], 2); ?></strong> ของครูผู้สอนสาขาวิชา<?php echo htmlspecialchars($selected_dept); ?>ทั้งหมด
    </div>
</div>
<?php endif; ?>

<script>
function toggleSettingsBox() {
    const box = document.getElementById('qaSettingsBox');
    box.style.display = (box.style.display === 'none' || box.style.display === '') ? 'block' : 'none';
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
