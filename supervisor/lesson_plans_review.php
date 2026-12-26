<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if ($_SESSION['role'] !== 'supervisor' && $_SESSION['role'] !== 'executive') {
    header("Location: /nited/index.php");
    exit;
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/header.php';

$reviewer_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

// Get available academic years for filter
$stmt = $pdo->query("SELECT * FROM academic_years ORDER BY year DESC, term DESC");
$years = $stmt->fetchAll();

$selected_year_id = isset($_GET['year_id']) ? $_GET['year_id'] : '';
if ($selected_year_id === '' && !empty($years)) {
    // defaults to active year or first available
    $active = array_filter($years, fn($y) => $y['is_active'] == 1);
    $selected_year_id = !empty($active) ? strval(array_values($active)[0]['id']) : strval($years[0]['id']);
}

$year_id = intval($selected_year_id);
$active_year = null;
foreach ($years as $y) {
    if ($y['id'] == $year_id) {
        $active_year = $y;
        break;
    }
}
$year_txt = ($selected_year_id === 'all') ? 'ทั้งหมดทุกภาคเรียน' : ($active_year ? ($active_year['term'] . '/' . $active_year['year']) : 'ยังไม่ได้กำหนด');

// Fetch plans assigned to this reviewer
$query = "
    SELECT lp.*, t.name as teacher_name, ay.year, ay.term 
    FROM lesson_plans lp
    JOIN users t ON lp.teacher_id = t.id
    LEFT JOIN academic_years ay ON lp.academic_year_id = ay.id
    WHERE lp.reviewer_id = ?
";
$params = [$reviewer_id];

if ($selected_year_id !== 'all' && $year_id > 0) {
    $query .= " AND lp.academic_year_id = ?";
    $params[] = $year_id;
}

$query .= " ORDER BY lp.submitted_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$assigned_plans = $stmt->fetchAll();
?>

<div class="content-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
    <div>
        <h2><i class="fas fa-file-signature"></i> ตรวจแผนการจัดการเรียนรู้ (แบบสมรรถนะวิชาชีพเต็มเล่ม)</h2>
        <p class="text-muted">รายการแผนการสอนที่ส่งมาให้ท่านเป็นผู้ประเมิน ภาคเรียน/ปีการศึกษา: <strong style="color: #4f46e5;"><?php echo htmlspecialchars($year_txt); ?></strong></p>
    </div>
    <form method="GET" style="display: flex; gap: 10px; align-items: center; margin: 0;">
        <label for="year_id" style="font-weight: bold; white-space: nowrap;"><i class="fas fa-filter"></i> ภาคเรียน/ปีการศึกษา:</label>
        <select name="year_id" id="year_id" class="form-control" style="width: 190px; padding: 6px 12px; border-radius: 5px; border: 1px solid #ccc;" onchange="this.form.submit()">
            <?php foreach ($years as $y): ?>
                <option value="<?php echo $y['id']; ?>" <?php echo ($selected_year_id == $y['id']) ? 'selected' : ''; ?>>
                    <?php echo $y['term'] . '/' . $y['year']; ?>
                    <?php echo ($y['is_active']) ? ' (ปัจจุบัน)' : ''; ?>
                </option>
            <?php endforeach; ?>
            <option value="all" <?php echo ($selected_year_id === 'all') ? 'selected' : ''; ?>>-- ทั้งหมดทุกภาคเรียน --</option>
        </select>
    </form>
</div>

<div class="content-card">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
        <h3 style="margin: 0;"><i class="fas fa-tasks"></i> รายการที่ต้องดำเนินการ</h3>
    </div>
    
    <table style="width: 100%; border-collapse: collapse; text-align: left;">
        <thead>
            <tr style="background-color: #f8f9fa;">
                <th style="padding: 10px; border-bottom: 1px solid #ddd;">วันที่ส่ง</th>
                <th style="padding: 10px; border-bottom: 1px solid #ddd;">ครูผู้ส่ง</th>
                <th style="padding: 10px; border-bottom: 1px solid #ddd;">รายวิชา</th>
                <th style="padding: 10px; border-bottom: 1px solid #ddd; text-align: center;">สถานะ</th>
                <th style="padding: 10px; border-bottom: 1px solid #ddd; text-align: center;">จัดการ</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($assigned_plans as $plan): ?>
                <tr style="border-bottom: 1px solid #eee;">
                    <td style="padding: 10px;">
                        <?php echo date('d/m/Y', strtotime($plan['submitted_at'])); ?><br>
                        <small style="color:#666;"><?php echo date('H:i', strtotime($plan['submitted_at'])); ?> น.</small>
                        <?php if ($selected_year_id === 'all' && !empty($plan['year'])): ?>
                            <br><span style="display:inline-block; margin-top:3px; background:#e0e7ff; color:#3730a3; padding:2px 6px; border-radius:4px; font-size:11px;">เทอม <?php echo htmlspecialchars($plan['term'] . '/' . $plan['year']); ?></span>
                        <?php endif; ?>
                    </td>
                    <td style="padding: 10px;"><strong><?php echo htmlspecialchars($plan['teacher_name']); ?></strong></td>
                    <td style="padding: 10px;"><?php echo htmlspecialchars($plan['subject_name']); ?></td>
                    <td style="padding: 10px; text-align: center;">
                        <?php if ($plan['status'] === 'pending'): ?>
                            <span style="background-color: #ffc107; color: #000; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: bold;">รอการตรวจ</span>
                        <?php elseif ($plan['status'] === 'approved'): ?>
                            <span style="background-color: #198754; color: #fff; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: bold;">ประเมินครบถ้วน</span>
                        <?php elseif ($plan['status'] === 'revision'): ?>
                            <span style="background-color: #fd7e14; color: #fff; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: bold;">กลับไปแก้ไข</span>
                        <?php elseif ($plan['status'] === 'rejected'): ?>
                            <span style="background-color: #dc3545; color: #fff; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: bold;">ไม่อนุมัติ</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding: 10px; text-align: center;">
                        <a href="/nited/<?php echo htmlspecialchars($plan['file_path']); ?>" target="_blank" style="color: #0d6efd; text-decoration: none; margin-right: 15px;" title="ดาวน์โหลดไฟล์ที่ส่ง">
                            <i class="fas fa-download"></i> โหลดไฟล์
                        </a>
                        
                        <?php if ($plan['status'] === 'pending' || $plan['status'] === 'draft'): ?>
                            <a href="lesson_plan_evaluate.php?id=<?php echo $plan['id']; ?>" class="btn-gradient" style="background: linear-gradient(135deg, #f39c12, #d35400); padding: 5px 10px; font-size: 12px; text-decoration: none;"><i class="fas fa-edit"></i> ทำการตรวจ</a>
                        <?php else: ?>
                            <a href="lesson_plan_evaluate.php?id=<?php echo $plan['id']; ?>" class="btn-gradient" style="padding: 5px 10px; font-size: 12px; text-decoration: none;"><i class="fas fa-eye"></i> ดูผลประเมิน</a>
                            <a href="/nited/teacher/export_lesson_plan_pdf.php?id=<?php echo $plan['id']; ?>" target="_blank" style="display: inline-block; background: #dc3545; color: #fff; padding: 5px 10px; border-radius: 5px; font-size: 12px; text-decoration: none; margin-left: 5px;" title="พิมพ์แบบฟอร์มรายงานผลการตรวจ (PDF)"><i class="fas fa-file-pdf"></i> พิมพ์รายงาน</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($assigned_plans)): ?>
                <tr><td colspan="5" style="padding: 30px; text-align: center; color: #888;">ยังไม่มีรายการให้ตรวจในขณะนี้</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
