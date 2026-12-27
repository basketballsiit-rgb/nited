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

$ind = $_GET['ind'] ?? '222';
if (!in_array($ind, ['222', '224', '225'], true)) {
    $ind = '222';
}

$ind_meta = [
    '222' => [
        'code' => '2.2.2',
        'title' => 'การนำแผนการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญไปใช้ในการจัดการเรียนการสอน',
        'short' => '2.2.2 การนำแผนฯ ไปใช้สอนจริง',
        'pages_branch' => 'หน้า 191–193',
        'pages_college' => 'หน้า 194–197',
        'col_passed' => 'ครูที่นำแผนฯ ไปใช้สอนจริงครบทุกรายวิชา',
    ],
    '224' => [
        'code' => '2.2.4',
        'title' => 'การจัดการเรียนการสอนด้วยเทคนิควิธีการสอนที่หลากหลาย',
        'short' => '2.2.4 เทคนิควิธีสอนหลากหลาย',
        'pages_branch' => 'หน้า 211–213',
        'pages_college' => 'หน้า 214–217',
        'col_passed' => 'ครูที่สอนด้วยวิธีหลากหลายครบทุกรายวิชา',
    ],
    '225' => [
        'code' => '2.2.5',
        'title' => 'การบริหารจัดการชั้นเรียนที่เหมาะสม',
        'short' => '2.2.5 บริหารจัดการชั้นเรียน (5 ด้าน)',
        'pages_branch' => 'หน้า 221–223',
        'pages_college' => 'หน้า 224–227',
        'col_passed' => 'ครูที่บริหารชั้นเรียนครบ 5 ด้านทุกรายวิชา',
    ],
];
$meta = $ind_meta[$ind];

// Handle settings save (POST)
$save_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_qa_sup_settings') {
    $college_name = trim($_POST['college_name'] ?? 'วิทยาลัยสารพัดช่างน่าน');
    $curriculum_head = trim($_POST['curriculum_head_name'] ?? '');
    $target_pct = floatval($_POST['school_target_percent'] ?? 80);
    if ($target_pct <= 0 || $target_pct > 100) $target_pct = 80;
    $policy_val = ($_POST['policy_mode_ind'] ?? 'per_subject') === 'one_sup_covers_all' ? 'one_sup_covers_all' : 'per_subject';

    $stmt = $pdo->prepare("INSERT INTO qa_report_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->execute(['college_name', $college_name]);
    $stmt->execute(['curriculum_head_name', $curriculum_head]);
    $stmt->execute(['school_target_percent', (string)$target_pct]);
    $stmt->execute(['policy_mode_' . $ind, $policy_val]);

    if (!empty($_POST['dept_head_dept'])) {
        $d_name = trim($_POST['dept_head_dept']);
        $d_head = trim($_POST['dept_head_name'] ?? '');
        $stmt_dh = $pdo->prepare("INSERT INTO qa_department_heads (department, head_name) VALUES (?, ?) ON DUPLICATE KEY UPDATE head_name = VALUES(head_name)");
        $stmt_dh->execute([$d_name, $d_head]);
    }
    $save_msg = 'บันทึกการตั้งค่ารายงาน ' . $meta['code'] . ' เรียบร้อยแล้ว';
}

require_once __DIR__ . '/../includes/header.php';

$years = $pdo->query("SELECT * FROM academic_years ORDER BY year DESC, term DESC")->fetchAll();
$active_year_id = 0;
foreach ($years as $y) {
    if (!empty($y['is_active'])) { $active_year_id = (int)$y['id']; break; }
}
if ($active_year_id === 0 && !empty($years)) {
    $active_year_id = (int)$years[0]['id'];
}

$selected_year_id = isset($_GET['year_id']) ? intval($_GET['year_id']) : $active_year_id;
$selected_dept = isset($_GET['department']) ? trim($_GET['department']) : '';

$selected_year_obj = null;
foreach ($years as $y) {
    if ((int)$y['id'] === $selected_year_id) { $selected_year_obj = $y; break; }
}
$term_txt = $selected_year_obj ? ($selected_year_obj['term'] . '/' . $selected_year_obj['year']) : '-';

$full_data = computeQaSupervisionData($pdo, $selected_year_id, $ind, '');
$all_depts = array_keys($full_data['departments']);
$settings = getQaReportSettings($pdo);
$dept_heads = getQaDepartmentHeads($pdo);
$methods_224 = getQa224Methods();
$aspects_225 = getQa225Aspects();

$target_school = floatval($settings['school_target_percent'] ?? 80);
$target_central = 80.0;
$policy_mode = $full_data['policy_mode'];
$college = $full_data['college'];
$selected_dept_data = ($selected_dept !== '' && isset($full_data['departments'][$selected_dept])) ? $full_data['departments'][$selected_dept] : null;
?>

<!-- Indicator Switcher Tabs -->
<div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 18px;">
    <?php foreach ($ind_meta as $k => $m): ?>
        <?php $is_active = ($k === $ind); ?>
        <a href="?ind=<?php echo $k; ?>&year_id=<?php echo $selected_year_id; ?>&department=<?php echo urlencode($selected_dept); ?>"
           style="padding: 10px 18px; border-radius: 8px; text-decoration: none; font-weight: bold; font-size: 14px;
                  background: <?php echo $is_active ? 'linear-gradient(135deg, #4f46e5, #6366f1)' : '#fff'; ?>;
                  color: <?php echo $is_active ? '#fff' : '#334155'; ?>;
                  border: 1px solid <?php echo $is_active ? '#4f46e5' : '#cbd5e1'; ?>;">
            <i class="fas fa-file-alt"></i> <?php echo htmlspecialchars($m['short']); ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="content-header" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
    <div>
        <h2><i class="fas fa-clipboard-list"></i> รายงานตัวชี้วัด <?php echo htmlspecialchars($meta['code'] . ' ' . $meta['title']); ?></h2>
        <p class="text-muted">
            สอดคล้องตามคู่มือการประกันคุณภาพฯ พ.ศ. 2569 (<?php echo htmlspecialchars($meta['pages_branch'] . ' และ ' . $meta['pages_college']); ?>)
            <?php if ($policy_mode === 'one_sup_covers_all'): ?>
                <span style="display:inline-block; margin-left: 8px; background:#ede9fe; color:#6d28d9; padding:2px 8px; border-radius:10px; font-size:12px; font-weight:bold;">
                    โหมดนโยบายวิทยาลัย: นิเทศผ่านอย่างน้อย 1 วิชา ครอบคลุมทุกรายวิชาที่สอน
                </span>
            <?php else: ?>
                <span style="display:inline-block; margin-left: 8px; background:#e0f2fe; color:#0369a1; padding:2px 8px; border-radius:10px; font-size:12px; font-weight:bold;">
                    โหมดปกติ: นับตามจำนวนรายวิชาที่ได้รับการนิเทศจริง
                </span>
            <?php endif; ?>
        </p>
    </div>
    <div>
        <a href="/nited/admin/export_qa_supervision_pdf.php?ind=<?php echo $ind; ?>&type=college&year_id=<?php echo $selected_year_id; ?>" target="_blank" class="btn-gradient" style="padding: 9px 16px; text-decoration: none; font-size: 14px;">
            <i class="fas fa-file-pdf"></i> พิมพ์ PDF ภาพรวมสถานศึกษา (<?php echo htmlspecialchars($meta['pages_college']); ?>)
        </a>
    </div>
</div>

<?php if ($save_msg !== ''): ?>
    <div style="background: #dcfce7; border: 1px solid #86efac; color: #166534; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;">
        <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($save_msg); ?>
    </div>
<?php endif; ?>

<!-- Filter & Settings Card -->
<div class="content-card" style="margin-bottom: 20px;">
    <form method="GET" style="display: flex; gap: 15px; flex-wrap: wrap; align-items: flex-end;">
        <input type="hidden" name="ind" value="<?php echo htmlspecialchars($ind); ?>">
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
            <label style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 13px;">ดูรายละเอียดระดับสาขาวิชา (<?php echo htmlspecialchars($meta['pages_branch']); ?>)</label>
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
                <i class="fas fa-cog"></i> ตั้งค่าโหมดนโยบาย / ชื่อลงนาม
            </button>
        </div>
    </form>

    <div id="qaSettingsBox" style="display: none; margin-top: 18px; padding-top: 15px; border-top: 1px dashed #cbd5e1;">
        <form method="POST">
            <input type="hidden" name="action" value="save_qa_sup_settings">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px;">
                <div>
                    <label style="display: block; font-size: 13px; font-weight: bold; margin-bottom: 4px;">ชื่อสถานศึกษา</label>
                    <input type="text" name="college_name" class="form-control" value="<?php echo htmlspecialchars($settings['college_name'] ?? 'วิทยาลัยสารพัดช่างน่าน'); ?>">
                </div>
                <div>
                    <label style="display: block; font-size: 13px; font-weight: bold; margin-bottom: 4px;">ชื่อหัวหน้างานพัฒนาหลักสูตรการเรียนการสอน</label>
                    <input type="text" name="curriculum_head_name" class="form-control" value="<?php echo htmlspecialchars($settings['curriculum_head_name'] ?? ''); ?>">
                </div>
                <div>
                    <label style="display: block; font-size: 13px; font-weight: bold; margin-bottom: 4px;">ค่าเป้าหมายของสถานศึกษา (ร้อยละ)</label>
                    <input type="number" step="0.01" min="1" max="100" name="school_target_percent" class="form-control" value="<?php echo htmlspecialchars($settings['school_target_percent'] ?? '80'); ?>">
                </div>
                <div style="grid-column: span 2;">
                    <label style="display: block; font-size: 13px; font-weight: bold; margin-bottom: 4px;">รูปแบบการนับจำนวนรายวิชาสำหรับตัวชี้วัด <?php echo htmlspecialchars($meta['code']); ?></label>
                    <select name="policy_mode_ind" class="form-control">
                        <option value="per_subject" <?php echo ($policy_mode === 'per_subject') ? 'selected' : ''; ?>>
                            โหมดปกติ: นับตามจำนวนรายวิชาที่ได้รับการนิเทศและผ่านเกณฑ์จริงทีละรายวิชา
                        </option>
                        <option value="one_sup_covers_all" <?php echo ($policy_mode === 'one_sup_covers_all') ? 'selected' : ''; ?>>
                            โหมดนโยบายวิทยาลัย: นิเทศผ่านเกณฑ์อย่างน้อย 1 รายวิชา ให้นับผลครอบคลุมครบทุกรายวิชาที่ครูสอน
                        </option>
                    </select>
                </div>
                <?php if ($selected_dept !== ''): ?>
                    <div>
                        <label style="display: block; font-size: 13px; font-weight: bold; margin-bottom: 4px;">ชื่อหัวหน้าแผนกวิชา (<?php echo htmlspecialchars($selected_dept); ?>)</label>
                        <input type="hidden" name="dept_head_dept" value="<?php echo htmlspecialchars($selected_dept); ?>">
                        <input type="text" name="dept_head_name" class="form-control" value="<?php echo htmlspecialchars($dept_heads[$selected_dept] ?? ''); ?>">
                    </div>
                <?php endif; ?>
            </div>
            <div style="margin-top: 12px; text-align: right;">
                <button type="submit" class="btn-gradient" style="padding: 8px 18px; font-size: 13px;"><i class="fas fa-save"></i> บันทึกการตั้งค่า</button>
            </div>
        </form>
    </div>
</div>

<!-- KPI Cards -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 15px; margin-bottom: 20px;">
    <div class="content-card" style="text-align: center; border-top: 4px solid #3b82f6;">
        <div style="font-size: 13px; color: #64748b;">ครูผู้สอนทั้งหมด</div>
        <div style="font-size: 28px; font-weight: bold; color: #1e293b; margin-top: 4px;"><?php echo $college['total_teachers']; ?> <span style="font-size: 14px; font-weight: normal;">คน</span></div>
    </div>
    <div class="content-card" style="text-align: center; border-top: 4px solid #10b981;">
        <div style="font-size: 13px; color: #64748b;"><?php echo htmlspecialchars($meta['col_passed']); ?></div>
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

<!-- College-wide Table -->
<div class="content-card" style="margin-bottom: 25px;">
    <h3 style="margin: 0 0 15px 0;"><i class="fas fa-university" style="color: #4f46e5;"></i> ตารางสรุปภาพรวมของสถานศึกษา ภาคเรียนที่ <?php echo htmlspecialchars($term_txt); ?> (<?php echo htmlspecialchars($meta['pages_college']); ?>)</h3>
    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
            <thead>
                <tr style="background: #f1f5f9;">
                    <th style="padding: 10px; border: 1px solid #cbd5e1; text-align: center; width: 60px;">ที่</th>
                    <th style="padding: 10px; border: 1px solid #cbd5e1; text-align: left;">สาขาวิชา</th>
                    <th style="padding: 10px; border: 1px solid #cbd5e1; text-align: center; width: 130px;">จำนวนครูผู้สอน</th>
                    <th style="padding: 10px; border: 1px solid #cbd5e1; text-align: center; width: 240px;"><?php echo htmlspecialchars($meta['col_passed']); ?></th>
                    <th style="padding: 10px; border: 1px solid #cbd5e1; text-align: center; width: 100px;">ร้อยละ</th>
                    <th style="padding: 10px; border: 1px solid #cbd5e1; text-align: center; width: 210px;">รายงานระดับสาขา (<?php echo htmlspecialchars($meta['pages_branch']); ?>)</th>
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
                            <a href="?ind=<?php echo $ind; ?>&year_id=<?php echo $selected_year_id; ?>&department=<?php echo urlencode($dname); ?>#deptDetail" style="color: #4f46e5; text-decoration: none; font-size: 13px; margin-right: 10px;">
                                <i class="fas fa-eye"></i> ดูตาราง
                            </a>
                            <a href="/nited/admin/export_qa_supervision_pdf.php?ind=<?php echo $ind; ?>&type=department&year_id=<?php echo $selected_year_id; ?>&department=<?php echo urlencode($dname); ?>" target="_blank" style="color: #dc2626; text-decoration: none; font-size: 13px; font-weight: bold;">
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

<!-- Selected Department Detail -->
<?php if ($selected_dept_data): ?>
<div id="deptDetail" class="content-card" style="margin-bottom: 25px; border-top: 4px solid #4f46e5;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 10px;">
        <div>
            <h3 style="margin: 0; color: #1e293b;"><i class="fas fa-building" style="color: #4f46e5;"></i> รายงานระดับสาขาวิชา: <?php echo htmlspecialchars($selected_dept); ?> (<?php echo htmlspecialchars($meta['code']); ?>)</h3>
            <span style="font-size: 13px; color: #64748b;">ภาคเรียนที่ <?php echo htmlspecialchars($term_txt); ?> (<?php echo htmlspecialchars($meta['pages_branch']); ?>)</span>
        </div>
        <a href="/nited/admin/export_qa_supervision_pdf.php?ind=<?php echo $ind; ?>&type=department&year_id=<?php echo $selected_year_id; ?>&department=<?php echo urlencode($selected_dept); ?>" target="_blank" class="btn-gradient" style="padding: 9px 16px; text-decoration: none; font-size: 14px;">
            <i class="fas fa-file-pdf"></i> พิมพ์ PDF สาขาวิชา<?php echo htmlspecialchars($selected_dept); ?> (<?php echo htmlspecialchars($meta['pages_branch']); ?>)
        </a>
    </div>

    <?php if ($ind === '222'): ?>
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
                <thead>
                    <tr style="background: #f1f5f9;">
                        <th style="padding: 9px; border: 1px solid #cbd5e1; text-align: center; width: 55px;">ที่</th>
                        <th style="padding: 9px; border: 1px solid #cbd5e1; text-align: left;">ชื่อ - สกุล ครูผู้สอน</th>
                        <th style="padding: 9px; border: 1px solid #cbd5e1; text-align: center; width: 160px;">จำนวนรายวิชา<br>ที่ทำการสอน</th>
                        <th style="padding: 9px; border: 1px solid #cbd5e1; text-align: center; width: 240px;">จำนวนแผนการจัดการเรียนรู้ฯ<br>ที่นำไปใช้ในการจัดการเรียนการสอนจริง</th>
                        <th style="padding: 9px; border: 1px solid #cbd5e1; text-align: center; width: 100px;">ร้อยละ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $idx = 1; foreach ($selected_dept_data['teachers'] as $t): ?>
                        <tr>
                            <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center;"><?php echo $idx++; ?></td>
                            <td style="padding: 8px; border: 1px solid #e2e8f0;"><?php echo htmlspecialchars($t['name']); ?></td>
                            <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center;"><?php echo $t['total_subjects']; ?></td>
                            <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center; font-weight: bold; color: <?php echo $t['is_qualified'] ? '#15803d' : '#b45309'; ?>;">
                                <?php echo $t['passed_count']; ?>
                                <?php if (!empty($t['is_policy_applied'])): ?>
                                    <div style="font-size: 11px; font-weight: normal; color: #6d28d9;">(นิเทศจริง <?php echo $t['actual_passed_count']; ?> วิชา)</div>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center; font-weight: bold;"><?php echo number_format($t['percent'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr style="background: #f8fafc; font-weight: bold;">
                        <td colspan="2" style="padding: 9px; border: 1px solid #cbd5e1; text-align: center;">รวม</td>
                        <td style="padding: 9px; border: 1px solid #cbd5e1; text-align: center;"><?php echo $selected_dept_data['total_subjects_sum']; ?></td>
                        <td style="padding: 9px; border: 1px solid #cbd5e1; text-align: center; color: #15803d;"><?php echo $selected_dept_data['passed_subjects_sum']; ?></td>
                        <td style="padding: 9px; border: 1px solid #cbd5e1; text-align: center;"><?php echo number_format($selected_dept_data['percent_subjects'], 2); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    <?php elseif ($ind === '224'): ?>
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 13.5px;">
                <thead>
                    <tr style="background: #f1f5f9;">
                        <th rowspan="2" style="padding: 8px; border: 1px solid #cbd5e1; text-align: center; width: 55px;">ที่</th>
                        <th rowspan="2" style="padding: 8px; border: 1px solid #cbd5e1; text-align: left;">ชื่อ – สกุล ครูผู้สอน / รายวิชา</th>
                        <th colspan="6" style="padding: 8px; border: 1px solid #cbd5e1; text-align: center;">เทคนิควิธีการสอนที่หลากหลาย</th>
                    </tr>
                    <tr style="background: #f8fafc;">
                        <?php foreach ($methods_224 as $mlabel): ?>
                            <th style="padding: 6px; border: 1px solid #cbd5e1; text-align: center; width: 90px;"><?php echo htmlspecialchars($mlabel); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php $tno = 1; foreach ($selected_dept_data['teachers'] as $t): ?>
                        <tr style="background: #f8fafc;">
                            <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center; font-weight: bold;"><?php echo $tno++; ?></td>
                            <td colspan="7" style="padding: 8px; border: 1px solid #e2e8f0; font-weight: bold;">
                                <?php echo htmlspecialchars($t['name']); ?>
                                <?php if (empty($t['supervisions'])): ?>
                                    <span style="font-weight: normal; color: #94a3b8; font-size: 12px; margin-left: 8px;">(ยังไม่มีข้อมูลการนิเทศที่เสร็จสิ้น)</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php foreach ($t['supervisions'] as $sp): ?>
                            <tr>
                                <td style="padding: 7px; border: 1px solid #e2e8f0;"></td>
                                <td style="padding: 7px 7px 7px 22px; border: 1px solid #e2e8f0;">
                                    - วิชา <?php echo htmlspecialchars(trim($sp['subject_code'] . ' ' . $sp['subject_name'])); ?>
                                    <?php if (!empty($sp['is_policy_covered'])): ?>
                                        <span style="font-size: 11px; color: #6d28d9; background: #ede9fe; padding: 1px 6px; border-radius: 8px; margin-left: 6px;">เทียบผลจากการนิเทศ</span>
                                    <?php endif; ?>
                                </td>
                                <?php foreach ($methods_224 as $mno => $mlabel): ?>
                                    <td style="padding: 7px; border: 1px solid #e2e8f0; text-align: center; color: #15803d; font-weight: bold; font-size: 15px;">
                                        <?php echo in_array($mno, $sp['methods'], true) ? '✓' : ''; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 13.5px;">
                <thead>
                    <tr style="background: #f1f5f9;">
                        <th rowspan="2" style="padding: 8px; border: 1px solid #cbd5e1; text-align: center; width: 55px;">ที่</th>
                        <th rowspan="2" style="padding: 8px; border: 1px solid #cbd5e1; text-align: left;">ชื่อ – สกุล / รายวิชา</th>
                        <th colspan="5" style="padding: 8px; border: 1px solid #cbd5e1; text-align: center;">การบริหารจัดการชั้นเรียนที่เหมาะสมของครูผู้สอน 5 ด้าน</th>
                    </tr>
                    <tr style="background: #f8fafc;">
                        <?php foreach ($aspects_225 as $ano => $ainfo): ?>
                            <th title="<?php echo htmlspecialchars($ainfo['full']); ?>" style="padding: 6px; border: 1px solid #cbd5e1; text-align: center; width: 95px;"><?php echo htmlspecialchars($ainfo['short']); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php $tno = 1; foreach ($selected_dept_data['teachers'] as $t): ?>
                        <tr style="background: #f8fafc;">
                            <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center; font-weight: bold;"><?php echo $tno++; ?></td>
                            <td colspan="6" style="padding: 8px; border: 1px solid #e2e8f0; font-weight: bold;">
                                <?php echo htmlspecialchars($t['name']); ?>
                                <?php if (empty($t['supervisions'])): ?>
                                    <span style="font-weight: normal; color: #94a3b8; font-size: 12px; margin-left: 8px;">(ยังไม่มีข้อมูลการนิเทศที่เสร็จสิ้น)</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php foreach ($t['supervisions'] as $sp): ?>
                            <tr>
                                <td style="padding: 7px; border: 1px solid #e2e8f0;"></td>
                                <td style="padding: 7px 7px 7px 22px; border: 1px solid #e2e8f0;">
                                    - วิชา <?php echo htmlspecialchars(trim($sp['subject_code'] . ' ' . $sp['subject_name'])); ?>
                                    <?php if (!empty($sp['is_policy_covered'])): ?>
                                        <span style="font-size: 11px; color: #6d28d9; background: #ede9fe; padding: 1px 6px; border-radius: 8px; margin-left: 6px;">เทียบผลจากการนิเทศ</span>
                                    <?php endif; ?>
                                </td>
                                <?php foreach ($aspects_225 as $ano => $ainfo): ?>
                                    <td style="padding: 7px; border: 1px solid #e2e8f0; text-align: center; color: #15803d; font-weight: bold; font-size: 15px;">
                                        <?php echo in_array($ano, $sp['aspects'], true) ? '✓' : ''; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div style="margin-top: 12px; padding: 10px 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 13px;">
            <strong>หมายเหตุ การบริหารจัดการชั้นเรียนที่เหมาะสม 5 ด้าน:</strong>
            <ol style="margin: 4px 0 0 0; padding-left: 20px;">
                <?php foreach ($aspects_225 as $ainfo): ?>
                    <li><?php echo htmlspecialchars($ainfo['full']); ?></li>
                <?php endforeach; ?>
            </ol>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<script>
function toggleSettingsBox() {
    const box = document.getElementById('qaSettingsBox');
    box.style.display = (box.style.display === 'none' || box.style.display === '') ? 'block' : 'none';
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
