<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireRole('admin');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/header.php';

// Get available academic years for filter
$stmt = $pdo->query("SELECT * FROM academic_years ORDER BY year DESC, term DESC");
$years = $stmt->fetchAll();

$selected_year_id = isset($_GET['year_id']) ? intval($_GET['year_id']) : 0;
if ($selected_year_id === 0 && !empty($years)) {
    // defaults to active year or first available
    $active = array_filter($years, fn($y) => $y['is_active'] == 1);
    $selected_year_id = !empty($active) ? array_values($active)[0]['id'] : $years[0]['id'];
}

$year_id = $selected_year_id;
$active_year = null;
foreach ($years as $y) {
    if ($y['id'] == $year_id) {
        $active_year = $y;
        break;
    }
}
$year_txt = $active_year ? ($active_year['term'] . '/' . $active_year['year']) : 'ยังไม่ได้กำหนด';

// Fetch summary dashboard stats for the selected year
$stmt_supervisions = $pdo->prepare("SELECT COUNT(*) FROM supervisions WHERE academic_year_id = ?");
$stmt_supervisions->execute([$year_id]);
$total_supervisions = $stmt_supervisions->fetchColumn();

$stmt_completed = $pdo->prepare("SELECT COUNT(*) FROM supervisions WHERE academic_year_id = ? AND status = 'completed'");
$stmt_completed->execute([$year_id]);
$completed_supervisions = $stmt_completed->fetchColumn();

$stats = [
    'teachers' => $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'teacher'")->fetchColumn(),
    'supervisors' => $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'supervisor'")->fetchColumn(),
    'total_supervisions' => $total_supervisions,
    'completed' => $completed_supervisions
];

// Fetch stats by department
$dept_stats = [];
if ($year_id > 0) {
    $stmt = $pdo->prepare("
        SELECT 
            u.department, 
            COUNT(DISTINCT u.id) as total_teachers,
            COUNT(DISTINCT CASE WHEN s.status = 'completed' THEN u.id END) as supervised_count,
            COUNT(DISTINCT CASE WHEN lp.status IN ('approved', 'revision', 'rejected') THEN u.id END) as plan_evaluated_count
        FROM users u
        LEFT JOIN supervisions s ON u.id = s.teacher_id AND s.academic_year_id = ?
        LEFT JOIN lesson_plans lp ON u.id = lp.teacher_id AND lp.academic_year_id = ?
        WHERE u.role IN ('teacher', 'supervisor') 
          AND u.department IS NOT NULL 
          AND u.department != ''
        GROUP BY u.department
        ORDER BY u.department ASC
    ");
    $stmt->execute([$year_id, $year_id]);
    $dept_stats = $stmt->fetchAll();
}

// Average Score Data per Category (Overall)
$chart_labels = [];
$chart_data = [];

if ($year_id > 0) {
    $stmt = $pdo->prepare("
        SELECT c.title, AVG((r.score / i.max_score) * 100) as avg_percent
        FROM supervision_results r
        JOIN criteria_items i ON r.criteria_item_id = i.id
        JOIN criteria_categories c ON i.category_id = c.id
        JOIN supervisions s ON r.supervision_id = s.id
        WHERE s.academic_year_id = ? AND s.status = 'completed'
        GROUP BY c.id
        ORDER BY c.id ASC
    ");
    $stmt->execute([$year_id]);
    $cat_stats = $stmt->fetchAll();

    foreach ($cat_stats as $c) {
        $chart_labels[] = mb_substr($c['title'], 0, 40) . (mb_strlen($c['title']) > 40 ? '...' : ''); 
        $chart_data[] = round($c['avg_percent'], 2);
    }
}
?>

<div class="content-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
    <div>
        <h2><i class="fas fa-tachometer-alt"></i> แดชบอร์ดผู้ดูแลระบบ</h2>
        <p class="text-muted">ภาพรวมของระบบนิเทศการจัดการเรียนการสอน ภาคเรียน/ปีการศึกษา: <strong style="color: #4f46e5;"><?php echo htmlspecialchars($year_txt); ?></strong></p>
    </div>
    <form method="GET" style="display: flex; gap: 10px; align-items: center;">
        <label for="year_id" style="font-weight: bold; white-space: nowrap;"><i class="fas fa-filter"></i> ภาคเรียน/ปีการศึกษา:</label>
        <select name="year_id" id="year_id" class="form-control" style="width: 200px; padding: 6px 12px; border-radius: 5px; border: 1px solid #ccc;" onchange="this.form.submit()">
            <?php foreach ($years as $y): ?>
                <option value="<?php echo $y['id']; ?>" <?php echo ($selected_year_id == $y['id']) ? 'selected' : ''; ?>>
                    <?php echo $y['term'] . '/' . $y['year']; ?>
                    <?php echo ($y['is_active']) ? ' (ปัจจุบัน)' : ''; ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<div class="stat-grid">
    <div class="stat-card bg-blue">
        <h3><i class="fas fa-chalkboard-teacher"></i> จำนวนครูทั้งหมด</h3>
        <p class="value">
            <?php echo $stats['teachers']; ?>
        </p>
        <i class="fas fa-users icon"></i>
    </div>
    <div class="stat-card bg-orange">
        <h3><i class="fas fa-user-tie"></i> จำนวนกรรมการนิเทศ</h3>
        <p class="value">
            <?php echo $stats['supervisors']; ?>
        </p>
        <i class="fas fa-user-check icon"></i>
    </div>
    <div class="stat-card bg-green">
        <h3><i class="fas fa-clipboard-check"></i> จำนวนการนิเทศที่เสร็จสิ้น</h3>
        <p class="value">
            <?php echo $stats['completed']; ?>
        </p>
        <i class="fas fa-tasks icon"></i>
    </div>
    <div class="stat-card bg-red">
        <h3><i class="fas fa-calendar-alt"></i> การจัดสอนทั้งหมดในระบบ</h3>
        <p class="value">
            <?php echo $stats['total_supervisions']; ?>
        </p>
        <i class="fas fa-layer-group icon"></i>
    </div>
</div>

<?php
$stmt_lp_total = $pdo->prepare("SELECT COUNT(*) FROM lesson_plans WHERE academic_year_id = ?");
$stmt_lp_total->execute([$year_id]);
$total_plans = $stmt_lp_total->fetchColumn();

$stmt_lp_completed = $pdo->prepare("SELECT COUNT(*) FROM lesson_plans WHERE academic_year_id = ? AND status IN ('approved', 'revision', 'rejected')");
$stmt_lp_completed->execute([$year_id]);
$completed_plans = $stmt_lp_completed->fetchColumn();

$stmt_lp_pending = $pdo->prepare("SELECT COUNT(*) FROM lesson_plans WHERE academic_year_id = ? AND status = 'pending'");
$stmt_lp_pending->execute([$year_id]);
$pending_plans = $stmt_lp_pending->fetchColumn();

$lp_stats = [
    'total_plans' => $total_plans,
    'completed_plans' => $completed_plans,
    'pending_plans' => $pending_plans
];

// Fetch reviewer workload for lesson plans in selected year
$stmt_workload = $pdo->prepare("
    SELECT u.name, 
           COUNT(lp.id) as total_assigned,
           SUM(CASE WHEN lp.status = 'pending' THEN 1 ELSE 0 END) as pending_count,
           SUM(CASE WHEN lp.status != 'pending' THEN 1 ELSE 0 END) as completed_count
    FROM users u
    JOIN lesson_plans lp ON u.id = lp.reviewer_id
    WHERE lp.academic_year_id = ?
    GROUP BY u.id
    ORDER BY pending_count DESC, total_assigned DESC
");
$stmt_workload->execute([$year_id]);
$reviewer_workload = $stmt_workload->fetchAll();

// Fetch detailed list of completed supervisions for selected year
$stmt_sup_details = $pdo->prepare("
    SELECT s.id, s.subject_code, s.subject_name, s.level, s.scheduled_date, s.end_time, s.teaching_department,
           t.name as teacher_name, t.department as teacher_department,
           su.name as supervisor_name
    FROM supervisions s
    JOIN users t ON s.teacher_id = t.id
    LEFT JOIN users su ON s.supervisor_id = su.id
    WHERE s.academic_year_id = ? AND s.status = 'completed'
    ORDER BY s.scheduled_date DESC
");
$stmt_sup_details->execute([$year_id]);
$completed_supervision_list = $stmt_sup_details->fetchAll();

// Fetch detailed list of submitted lesson plans for selected year
$stmt_lp_details = $pdo->prepare("
    SELECT lp.id, lp.subject_code, lp.subject_name, lp.level, lp.file_path, lp.status, lp.submitted_at,
           t.name as teacher_name, t.department as teacher_department,
           r.name as reviewer_name
    FROM lesson_plans lp
    JOIN users t ON lp.teacher_id = t.id
    LEFT JOIN users r ON lp.reviewer_id = r.id
    WHERE lp.academic_year_id = ?
    ORDER BY lp.submitted_at DESC
");
$stmt_lp_details->execute([$year_id]);
$submitted_plan_list = $stmt_lp_details->fetchAll();
?>

<div class="content-header" style="margin-top: 40px; margin-bottom: 20px;">
    <h2><i class="fas fa-file-signature"></i> สถิติการตรวจแผนการจัดการเรียนรู้เต็มเล่ม</h2>
</div>

<div class="stat-grid" style="grid-template-columns: repeat(3, 1fr);">
    <div class="stat-card" style="background: linear-gradient(135deg, #667eea, #764ba2);">
        <h3><i class="fas fa-file-upload"></i> แผนที่ส่งมาทั้งหมด</h3>
        <p class="value"><?php echo $lp_stats['total_plans']; ?></p>
        <i class="fas fa-copy icon"></i>
    </div>
    <div class="stat-card" style="background: linear-gradient(135deg, #43e97b, #38f9d7); color: #000;">
        <h3 style="color: #000;"><i class="fas fa-check-circle"></i> ตรวจเสร็จแล้ว</h3>
        <p class="value" style="color: #000;"><?php echo $lp_stats['completed_plans']; ?></p>
        <i class="fas fa-clipboard-check icon" style="color: rgba(0,0,0,0.1);"></i>
    </div>
    <div class="stat-card" style="background: linear-gradient(135deg, #f6d365, #fda085); color: #000;">
        <h3 style="color: #000;"><i class="fas fa-hourglass-half"></i> ค้างตรวจ</h3>
        <p class="value" style="color: #000;"><?php echo $lp_stats['pending_plans']; ?></p>
        <i class="fas fa-clock icon" style="color: rgba(0,0,0,0.1);"></i>
    </div>
</div>

<div class="content-card" style="margin-top: 20px;">
    <h3><i class="fas fa-tasks"></i> ภาระงานกรรมการ (ตรวจแผนเต็มเล่ม)</h3>
    <table style="width: 100%; border-collapse: collapse; text-align: left; margin-top: 15px;">
        <thead>
            <tr style="background-color: #f8f9fa;">
                <th style="padding: 10px; border-bottom: 2px solid #ddd;">ชื่อกรรมการ</th>
                <th style="padding: 10px; border-bottom: 2px solid #ddd; text-align: center;">ได้รับมอบหมายทั้งหมด</th>
                <th style="padding: 10px; border-bottom: 2px solid #ddd; text-align: center;">ตรวจแล้ว</th>
                <th style="padding: 10px; border-bottom: 2px solid #ddd; text-align: center;">ค้างตรวจ</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($reviewer_workload as $rw): ?>
                <tr style="border-bottom: 1px solid #eee;">
                    <td style="padding: 10px;"><?php echo htmlspecialchars($rw['name']); ?></td>
                    <td style="padding: 10px; text-align: center; font-weight: bold;"><?php echo $rw['total_assigned']; ?></td>
                    <td style="padding: 10px; text-align: center; color: #198754;"><?php echo $rw['completed_count']; ?></td>
                    <td style="padding: 10px; text-align: center; <?php echo ($rw['pending_count'] > 0) ? 'color: #dc3545; font-weight: bold;' : 'color: #aaa;'; ?>">
                        <?php echo $rw['pending_count']; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($reviewer_workload)): ?>
                <tr><td colspan="4" style="padding: 20px; text-align: center; color: #888;">ยังไม่มีการมอบหมายงานตรวจแผน</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="content-header" style="margin-top: 40px; margin-bottom: 20px;">
    <h2><i class="fas fa-building"></i> ความคืบหน้าแยกตามสาขาวิชา</h2>
</div>

<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; margin-bottom: 30px;">
    <?php foreach ($dept_stats as $ds): ?>
    <div style="background: white; border-radius: 10px; padding: 20px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border-top: 4px solid #4f46e5;">
        <h3 style="margin-top: 0; margin-bottom: 15px; color: #333; font-size: 1.1rem;"><?php echo htmlspecialchars($ds['department']); ?></h3>
        
        <div style="display: flex; justify-content: space-between; margin-bottom: 10px; border-bottom: 1px solid #eee; padding-bottom: 5px;">
            <span style="color: #666;"><i class="fas fa-users"></i> จำนวนครูทั้งหมด</span>
            <span style="font-weight: bold;"><?php echo $ds['total_teachers']; ?> คน</span>
        </div>
        
        <div style="display: flex; justify-content: space-between; margin-bottom: 10px; border-bottom: 1px solid #eee; padding-bottom: 5px;">
            <span style="color: #666;"><i class="fas fa-chalkboard-teacher"></i> ได้รับการนิเทศแล้ว</span>
            <span style="font-weight: bold; color: <?php echo ($ds['supervised_count'] == $ds['total_teachers'] && $ds['total_teachers'] > 0) ? '#198754' : '#f59e0b'; ?>;">
                <?php echo $ds['supervised_count']; ?> / <?php echo $ds['total_teachers']; ?>
            </span>
        </div>
        
        <div style="display: flex; justify-content: space-between;">
            <span style="color: #666;"><i class="fas fa-file-signature"></i> ประเมินแผนการสอนแล้ว</span>
            <span style="font-weight: bold; color: <?php echo ($ds['plan_evaluated_count'] == $ds['total_teachers'] && $ds['total_teachers'] > 0) ? '#198754' : '#f59e0b'; ?>;">
                <?php echo $ds['plan_evaluated_count']; ?> / <?php echo $ds['total_teachers']; ?>
            </span>
        </div>
    </div>
    <?php endforeach; ?>
    <?php if (empty($dept_stats)): ?>
        <p style="grid-column: 1 / -1; text-align: center; color: #888; background: white; padding: 20px; border-radius: 10px;">ยังไม่มีข้อมูลสาขาวิชา</p>
    <?php endif; ?>
</div>

<div class="content-card" style="margin-top: 30px;">
    <h3>ยินดีต้อนรับสู่ระบบบริหารจัดการ</h3>
    <p>คุณสามารถจัดการผู้ใช้งาน หัวข้อการประเมินการนิเทศ และแบบฟอร์มตรวจแผน ได้จากเมนูด้านซ้ายมือ</p>
</div>

<div class="content-header" style="margin-top: 40px; margin-bottom: 20px;">
    <h2><i class="fas fa-chart-bar"></i> คะแนนเฉลี่ยผลการประเมิน (รายด้าน) ของวิทยาลัย</h2>
</div>

<div class="content-card" style="margin-bottom: 30px;">
    <div style="height: 400px; width: 100%;">
        <canvas id="overallChart"></canvas>
    </div>
    <?php if (empty($chart_data)): ?>
        <p style="text-align: center; color: #888; margin-top: 20px;">ยังไม่มีข้อมูลการประเมินในเทอมนี้</p>
    <?php endif; ?>
</div>

<!-- Collapsible Section 1: Completed Supervisions Detail -->
<div class="content-card" style="margin-bottom: 25px;">
    <div onclick="toggleSection('supDetailsBody', 'supDetailsIcon', 'supDetailsLabel')" style="display: flex; justify-content: space-between; align-items: center; cursor: pointer; user-select: none; flex-wrap: wrap; gap: 10px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <h3 style="margin: 0;"><i class="fas fa-clipboard-check" style="color: #198754;"></i> รายละเอียดการนิเทศที่ได้รับการนิเทศแล้ว</h3>
            <span style="background: #d1e7dd; color: #0f5132; padding: 3px 10px; border-radius: 12px; font-size: 13px; font-weight: bold;">
                <?php echo count($completed_supervision_list); ?> รายการ
            </span>
        </div>
        <button type="button" style="background: #f8f9fa; border: 1px solid #ddd; padding: 6px 14px; border-radius: 6px; cursor: pointer; font-size: 13px; color: #333; display: flex; align-items: center; gap: 6px;">
            <span id="supDetailsLabel">แสดงรายละเอียด</span>
            <i id="supDetailsIcon" class="fas fa-chevron-down"></i>
        </button>
    </div>

    <div id="supDetailsBody" style="display: none; margin-top: 15px; border-top: 1px solid #eee; padding-top: 15px;">
        <?php if (!empty($completed_supervision_list)): ?>
            <div style="margin-bottom: 12px;">
                <input type="text" onkeyup="filterTable('supDetailsTable', this.value)" placeholder="ค้นหาชื่อครู, สาขาวิชา, รายวิชา หรือกรรมการ..." style="width: 100%; max-width: 380px; padding: 8px 12px; border: 1px solid #ccc; border-radius: 6px;">
            </div>
            <div style="overflow-x: auto; max-height: 450px; overflow-y: auto;">
                <table id="supDetailsTable" style="width: 100%; border-collapse: collapse; text-align: left; font-size: 14px;">
                    <thead style="position: sticky; top: 0; background-color: #f8f9fa; z-index: 1;">
                        <tr>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd; width: 50px; text-align: center;">ลำดับ</th>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd;">วันเวลาที่นิเทศ</th>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd;">ครูผู้รับการนิเทศ / สาขาวิชา</th>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd;">รายวิชา / ระดับชั้น</th>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd;">กรรมการผู้นิเทศ</th>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd; text-align: center;">เอกสาร</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($completed_supervision_list as $idx => $sup):
                            $dept = !empty($sup['teaching_department']) ? $sup['teaching_department'] : ($sup['teacher_department'] ?? '-');
                        ?>
                        <tr style="border-bottom: 1px solid #eee;">
                            <td style="padding: 10px; text-align: center;"><?php echo $idx + 1; ?></td>
                            <td style="padding: 10px; white-space: nowrap;">
                                <?php echo date('d/m/Y', strtotime($sup['scheduled_date'])); ?><br>
                                <small style="color: #666;"><?php echo date('H:i', strtotime($sup['scheduled_date'])) . ' - ' . date('H:i', strtotime($sup['end_time'])); ?> น.</small>
                            </td>
                            <td style="padding: 10px;">
                                <strong><?php echo htmlspecialchars($sup['teacher_name']); ?></strong><br>
                                <small style="color: #666;"><?php echo htmlspecialchars($dept); ?></small>
                            </td>
                            <td style="padding: 10px;">
                                <?php echo htmlspecialchars($sup['subject_code'] . ' ' . $sup['subject_name']); ?><br>
                                <small style="color: #666;">ระดับ: <?php echo htmlspecialchars($sup['level']); ?></small>
                            </td>
                            <td style="padding: 10px;"><?php echo htmlspecialchars($sup['supervisor_name'] ?? '-'); ?></td>
                            <td style="padding: 10px; text-align: center;">
                                <a href="/nited/teacher/export_observation_pdf.php?id=<?php echo $sup['id']; ?>" target="_blank" style="background: #dc3545; color: #fff; padding: 4px 10px; border-radius: 4px; text-decoration: none; font-size: 12px; white-space: nowrap;">
                                    <i class="fas fa-file-pdf"></i> PDF
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p style="text-align: center; color: #888; padding: 15px 0; margin: 0;">ยังไม่มีรายการนิเทศที่เสร็จสิ้นในภาคเรียนนี้</p>
        <?php endif; ?>
    </div>
</div>

<!-- Collapsible Section 2: Submitted Lesson Plans Detail -->
<div class="content-card" style="margin-bottom: 30px;">
    <div onclick="toggleSection('lpDetailsBody', 'lpDetailsIcon', 'lpDetailsLabel')" style="display: flex; justify-content: space-between; align-items: center; cursor: pointer; user-select: none; flex-wrap: wrap; gap: 10px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <h3 style="margin: 0;"><i class="fas fa-file-upload" style="color: #667eea;"></i> รายละเอียดแผนการจัดการเรียนรู้ที่ได้ส่งมาแล้ว</h3>
            <span style="background: #e0e7ff; color: #3730a3; padding: 3px 10px; border-radius: 12px; font-size: 13px; font-weight: bold;">
                <?php echo count($submitted_plan_list); ?> รายการ
            </span>
        </div>
        <button type="button" style="background: #f8f9fa; border: 1px solid #ddd; padding: 6px 14px; border-radius: 6px; cursor: pointer; font-size: 13px; color: #333; display: flex; align-items: center; gap: 6px;">
            <span id="lpDetailsLabel">แสดงรายละเอียด</span>
            <i id="lpDetailsIcon" class="fas fa-chevron-down"></i>
        </button>
    </div>

    <div id="lpDetailsBody" style="display: none; margin-top: 15px; border-top: 1px solid #eee; padding-top: 15px;">
        <?php if (!empty($submitted_plan_list)): ?>
            <div style="margin-bottom: 12px;">
                <input type="text" onkeyup="filterTable('lpDetailsTable', this.value)" placeholder="ค้นหาชื่อครู, สาขาวิชา, รายวิชา, กรรมการ หรือสถานะ..." style="width: 100%; max-width: 380px; padding: 8px 12px; border: 1px solid #ccc; border-radius: 6px;">
            </div>
            <div style="overflow-x: auto; max-height: 450px; overflow-y: auto;">
                <table id="lpDetailsTable" style="width: 100%; border-collapse: collapse; text-align: left; font-size: 14px;">
                    <thead style="position: sticky; top: 0; background-color: #f8f9fa; z-index: 1;">
                        <tr>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd; width: 50px; text-align: center;">ลำดับ</th>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd;">วันที่ส่ง</th>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd;">ครูผู้ส่ง / สาขาวิชา</th>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd;">รายวิชา / ระดับชั้น</th>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd;">กรรมการผู้ตรวจ</th>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd; text-align: center;">สถานะ</th>
                            <th style="padding: 10px; border-bottom: 2px solid #ddd; text-align: center;">ไฟล์แผนฯ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($submitted_plan_list as $idx => $lp): ?>
                        <tr style="border-bottom: 1px solid #eee;">
                            <td style="padding: 10px; text-align: center;"><?php echo $idx + 1; ?></td>
                            <td style="padding: 10px; white-space: nowrap;">
                                <?php echo date('d/m/Y', strtotime($lp['submitted_at'])); ?><br>
                                <small style="color: #666;"><?php echo date('H:i', strtotime($lp['submitted_at'])); ?> น.</small>
                            </td>
                            <td style="padding: 10px;">
                                <strong><?php echo htmlspecialchars($lp['teacher_name']); ?></strong><br>
                                <small style="color: #666;"><?php echo htmlspecialchars($lp['teacher_department'] ?? '-'); ?></small>
                            </td>
                            <td style="padding: 10px;">
                                <?php echo htmlspecialchars($lp['subject_code'] . ' ' . $lp['subject_name']); ?><br>
                                <small style="color: #666;">ระดับ: <?php echo htmlspecialchars($lp['level']); ?></small>
                            </td>
                            <td style="padding: 10px;"><?php echo htmlspecialchars($lp['reviewer_name'] ?? '-'); ?></td>
                            <td style="padding: 10px; text-align: center; white-space: nowrap;">
                                <?php if ($lp['status'] === 'pending'): ?>
                                    <span style="background-color: #ffc107; color: #000; padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: bold;">รอการตรวจ</span>
                                <?php elseif ($lp['status'] === 'approved'): ?>
                                    <span style="background-color: #198754; color: #fff; padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: bold;">ตรวจแล้ว (ผ่าน)</span>
                                <?php elseif ($lp['status'] === 'revision'): ?>
                                    <span style="background-color: #fd7e14; color: #fff; padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: bold;">กลับไปแก้ไข</span>
                                <?php elseif ($lp['status'] === 'rejected'): ?>
                                    <span style="background-color: #dc3545; color: #fff; padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: bold;">ไม่ผ่าน</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 10px; text-align: center; white-space: nowrap;">
                                <?php if (!empty($lp['file_path'])): ?>
                                    <a href="/nited/<?php echo htmlspecialchars($lp['file_path']); ?>" target="_blank" style="color: #0d6efd; text-decoration: none; font-size: 13px; white-space: nowrap;">
                                        <i class="fas fa-download"></i> โหลดไฟล์
                                    </a>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                                <?php if ($lp['status'] !== 'pending' && $lp['status'] !== 'draft'): ?>
                                    <a href="/nited/teacher/export_lesson_plan_pdf.php?id=<?php echo $lp['id']; ?>" target="_blank" style="background: #dc3545; color: #fff; padding: 3px 8px; border-radius: 4px; text-decoration: none; font-size: 12px; margin-left: 6px; white-space: nowrap;" title="รายงานผลการตรวจ (PDF)">
                                        <i class="fas fa-file-pdf"></i> PDF
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p style="text-align: center; color: #888; padding: 15px 0; margin: 0;">ยังไม่มีการส่งแผนการจัดการเรียนรู้ในภาคเรียนนี้</p>
        <?php endif; ?>
    </div>
</div>

<script>
function toggleSection(bodyId, iconId, labelId) {
    const body = document.getElementById(bodyId);
    const icon = document.getElementById(iconId);
    const label = document.getElementById(labelId);
    if (body.style.display === 'none') {
        body.style.display = 'block';
        icon.className = 'fas fa-chevron-up';
        label.innerText = 'ซ่อนรายละเอียด';
    } else {
        body.style.display = 'none';
        icon.className = 'fas fa-chevron-down';
        label.innerText = 'แสดงรายละเอียด';
    }
}

function filterTable(tableId, query) {
    const filter = query.toLowerCase().trim();
    const rows = document.querySelectorAll('#' + tableId + ' tbody tr');
    rows.forEach(row => {
        const text = row.innerText.toLowerCase();
        row.style.display = text.includes(filter) ? '' : 'none';
    });
}
</script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const ctx = document.getElementById('overallChart');
        if(!ctx) return;
        const context = ctx.getContext('2d');

        let gradient = context.createLinearGradient(0, 0, 0, 400);
        gradient.addColorStop(0, 'rgba(233, 64, 87, 0.8)');
        gradient.addColorStop(1, 'rgba(242, 113, 33, 0.8)');

        const data = {
            labels: <?php echo json_encode($chart_labels); ?>,
            datasets: [{
                label: 'คะแนนเฉลี่ย (%)',
                data: <?php echo json_encode($chart_data); ?>,
                backgroundColor: gradient,
                borderColor: '#E94057',
                borderWidth: 1,
                borderRadius: 5
            }]
        };

        const config = {
            type: 'bar',
            data: data,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        max: 100,
                        ticks: {
                            callback: function (value) { return value + '%' }
                        }
                    }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (context) { return context.parsed.y + '%'; }
                        }
                    }
                }
            }
        };

        new Chart(context, config);
    });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>