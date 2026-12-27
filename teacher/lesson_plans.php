<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if ($_SESSION['role'] !== 'teacher' && $_SESSION['role'] !== 'supervisor' && $_SESSION['role'] !== 'executive') {
    header("Location: /nited/index.php");
    exit;
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/qa_report_helper.php';
ensureQa221Tables($pdo);
require_once __DIR__ . '/../includes/header.php';

$teacher_id = $_SESSION['user_id'];

// Get active academic year
$stmt = $pdo->query("SELECT * FROM academic_years WHERE is_active = 1 LIMIT 1");
$active_year = $stmt->fetch();
$year_id = $active_year ? $active_year['id'] : 0;
$year_txt = $active_year ? ($active_year['term'] . '/' . $active_year['year']) : 'ยังไม่ได้กำหนดปีการศึกษา';

// Get teacher's configured total subjects & other subject names for active term
$total_subjects_taught = 0;
$other_subjects_text = '';
if ($year_id > 0) {
    $stmt_load = $pdo->prepare("SELECT total_subjects, other_subjects FROM teacher_teaching_loads WHERE teacher_id = ? AND academic_year_id = ?");
    $stmt_load->execute([$teacher_id, $year_id]);
    $load_row = $stmt_load->fetch();
    if ($load_row) {
        $total_subjects_taught = (int)$load_row['total_subjects'];
        $other_subjects_text = (string)($load_row['other_subjects'] ?? '');
    }
}
$qa_settings = getQaReportSettings($pdo);
$qa_policy_mode = $qa_settings['policy_mode'] ?? 'per_subject';

// Fetch submitted lesson plans
$stmt = $pdo->prepare("
    SELECT lp.*, u.name as reviewer_name, ay.year, ay.term 
    FROM lesson_plans lp
    LEFT JOIN users u ON lp.reviewer_id = u.id
    LEFT JOIN academic_years ay ON lp.academic_year_id = ay.id
    WHERE lp.teacher_id = ?
    ORDER BY lp.submitted_at DESC
");
$stmt->execute([$teacher_id]);
$lesson_plans = $stmt->fetchAll();

$term_submitted_count = 0;
$term_approved_count = 0;
foreach ($lesson_plans as $lp_item) {
    if ((int)$lp_item['academic_year_id'] === (int)$year_id) {
        $term_submitted_count++;
        if ($lp_item['status'] === 'approved') {
            $term_approved_count++;
        }
    }
}
?>

<div class="content-header" style="margin-bottom: 20px;">
    <h2><i class="fas fa-file-upload"></i> ส่งแผนการจัดการเรียนรู้ (แบบสมรรถนะวิชาชีพเต็มเล่ม)</h2>
    <p class="text-muted">ปีการศึกษาปัจจุบัน: <strong><?php echo htmlspecialchars($year_txt); ?></strong></p>
</div>

<!-- Teaching Load (Total Subjects Taught) Card for QA 2.2.1 -->
<?php
$effective_approved = $term_approved_count;
$is_covered_by_policy = ($qa_policy_mode === 'one_plan_covers_all' && $term_approved_count >= 1 && $total_subjects_taught > $term_approved_count);
if ($is_covered_by_policy) {
    $effective_approved = $total_subjects_taught;
}
$is_complete_all = ($total_subjects_taught > 0 && $effective_approved >= $total_subjects_taught);
?>
<div class="content-card" style="margin-bottom: 20px; border-left: 4px solid #0d6efd; background: #f8fbff;">
    <form id="teachingLoadForm">
        <input type="hidden" name="action" value="save_teaching_load">
        <input type="hidden" name="academic_year_id" value="<?php echo $year_id; ?>">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 15px;">
            <div style="flex: 1; min-width: 280px;">
                <h4 style="margin: 0 0 6px 0; color: #0d6efd;"><i class="fas fa-book-reader"></i> จำนวนรายวิชาที่ทำการสอนในภาคเรียนที่ <?php echo htmlspecialchars($year_txt); ?></h4>
                <div style="font-size: 13px; color: #555; line-height: 1.5;">
                    <?php if ($qa_policy_mode === 'one_plan_covers_all'): ?>
                        <span style="display:inline-block; background:#ede9fe; color:#6d28d9; padding:2px 8px; border-radius:10px; font-size:12px; font-weight:bold; margin-bottom:4px;">โหมดนโยบายวิทยาลัย</span><br>
                        ระบุจำนวนรายวิชาทั้งหมดที่ท่านสอน (และสามารถระบุรายชื่อวิชาอื่น ๆ เพิ่มเติมด้านล่าง) เมื่อส่งแผนฉบับเต็มอย่างน้อย 1 วิชาและได้รับอนุมัติ ระบบจะนำผลประเมินไปนับครอบคลุมทุกรายวิชาที่ท่านสอนในรายงาน 2.2.1 (และยังคงสามารถแนบไฟล์แผนฯ ของรายวิชาอื่นเพิ่มได้ตามต้องการ)
                    <?php else: ?>
                        ระบุจำนวนรายวิชาทั้งหมดที่ท่านทำการสอนในภาคเรียนนี้ เพื่อใช้คำนวณร้อยละในรายงานการตรวจแผนฯ (ตัวชี้วัด 2.2.1) และสามารถทยอยส่งไฟล์แผนฯ ของทุกรายวิชาด้านล่างได้
                    <?php endif; ?>
                </div>
                <div style="margin-top: 8px; display: flex; gap: 10px; flex-wrap: wrap; font-size: 13px;">
                    <span style="background: #e0e7ff; color: #3730a3; padding: 3px 10px; border-radius: 12px; font-weight: bold;">
                        ส่งไฟล์แผนแล้ว: <?php echo $term_submitted_count; ?><?php echo $total_subjects_taught > 0 ? ' / ' . $total_subjects_taught : ''; ?> วิชา
                    </span>
                    <span style="background: <?php echo $is_complete_all ? '#dcfce7' : '#fef3c7'; ?>; color: <?php echo $is_complete_all ? '#15803d' : '#92400e'; ?>; padding: 3px 10px; border-radius: 12px; font-weight: bold;">
                        ผ่านการประเมิน (อนุมัติ): <?php echo $effective_approved; ?><?php echo $total_subjects_taught > 0 ? ' / ' . $total_subjects_taught : ''; ?> วิชา
                        <?php if ($is_covered_by_policy): ?>
                            <i class="fas fa-check-circle"></i> ครบทุกรายวิชา (ตามนโยบายส่ง 1 ฉบับเต็ม)
                        <?php elseif ($is_complete_all): ?>
                            <i class="fas fa-check-circle"></i> ครบทุกรายวิชา
                        <?php elseif ($total_subjects_taught > 0): ?>
                            (ยังขาดอีก <?php echo max(0, $total_subjects_taught - $effective_approved); ?> วิชา)
                        <?php endif; ?>
                    </span>
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 10px;">
                <label for="totalSubjectsInput" style="font-weight: bold; font-size: 14px; white-space: nowrap;">จำนวนวิชาที่สอน:</label>
                <input type="number" id="totalSubjectsInput" name="total_subjects" class="form-control" min="1" max="30" style="width: 90px; text-align: center;" value="<?php echo $total_subjects_taught > 0 ? $total_subjects_taught : ''; ?>" placeholder="เช่น 4" required>
                <button type="submit" class="btn-gradient" style="padding: 8px 16px; white-space: nowrap;"><i class="fas fa-save"></i> บันทึก</button>
            </div>
        </div>
        <?php if ($qa_policy_mode === 'one_plan_covers_all'): ?>
        <div style="margin-top: 12px; padding-top: 10px; border-top: 1px dashed #cbd5e1;">
            <label for="otherSubjectsInput" style="display: block; font-size: 13px; font-weight: bold; color: #334155; margin-bottom: 4px;">
                รายชื่อรายวิชาอื่น ๆ ที่สอนในภาคเรียนนี้ (ถ้ามี — ใส่บรรทัดละ 1 วิชา เพื่อแสดงชื่อวิชาในตารางรายงาน 2.2.1)
            </label>
            <textarea id="otherSubjectsInput" name="other_subjects" class="form-control" rows="2" placeholder="ตัวอย่าง:&#10;20104-2002 การติดตั้งไฟฟ้าในอาคาร&#10;20104-2003 เครื่องกลไฟฟ้ากระแสตรง"><?php echo htmlspecialchars($other_subjects_text); ?></textarea>
        </div>
        <?php endif; ?>
    </form>
</div>

<!-- Upload New Plan Form -->
<div class="content-card" style="margin-bottom: 30px;">
    <h3><i class="fas fa-plus-circle"></i> ส่งแผนการสอนใหม่</h3>
    <form id="submitPlanForm" enctype="multipart/form-data">
        <input type="hidden" name="action" value="submit_plan">
        <input type="hidden" name="academic_year_id" value="<?php echo $year_id; ?>">
        
        <div style="display: flex; gap: 20px; flex-wrap: wrap; margin-bottom: 15px;">
            <div style="flex: 1; min-width: 150px;">
                <label style="display: block; margin-bottom: 8px; font-weight: bold;">รหัสวิชา <span style="color:red">*</span></label>
                <input type="text" name="subject_code" class="form-control" placeholder="เช่น 20000-1401" required>
            </div>
            <div style="flex: 2; min-width: 250px;">
                <label style="display: block; margin-bottom: 8px; font-weight: bold;">ชื่อวิชาที่สอน <span style="color:red">*</span></label>
                <input type="text" name="subject_name" class="form-control" placeholder="เช่น คณิตศาสตร์อุตสาหกรรม" required>
            </div>
        </div>
        
        <div style="display: flex; gap: 20px; flex-wrap: wrap;">
            <div style="flex: 1; min-width: 150px;">
                <label style="display: block; margin-bottom: 8px; font-weight: bold;">ระดับชั้น <span style="color:red">*</span></label>
                <select name="level" class="form-control" required>
                    <option value="">-- เลือกระดับชั้น --</option>
                    <option value="ปวช. 1">ปวช. 1</option>
                    <option value="ปวช. 2">ปวช. 2</option>
                    <option value="ปวช. 3">ปวช. 3</option>
                    <option value="ปวส. 1">ปวส. 1</option>
                    <option value="ปวส. 2">ปวส. 2</option>
                    <option value="ปริญญาตรี">ปริญญาตรี</option>
                </select>
            </div>
            <div style="flex: 2; min-width: 250px;">
                <label style="display: block; margin-bottom: 8px; font-weight: bold;">ไฟล์แผนการสอน (PDF/Word) <span style="color:red">*</span></label>
                <input type="file" name="lesson_plan_file" class="form-control" accept=".pdf,.doc,.docx" required>
            </div>
        </div>
        
        <div style="margin-top: 15px; padding: 10px; background-color: #eef2ff; border-left: 4px solid #4f46e5; border-radius: 4px; font-size: 13px;">
            <i class="fas fa-info-circle"></i> เมื่อกดส่ง ระบบจะทำการสุ่มและมอบหมายให้กรรมการ 1 ท่าน เป็นผู้ประเมินแผนการสอนนี้โดยอัตโนมัติ
        </div>

        <div style="margin-top: 20px; text-align: right;">
            <button type="submit" class="btn-gradient"><i class="fas fa-paper-plane"></i> ยืนยันการส่งไฟล์</button>
        </div>
    </form>
</div>

<!-- List of Submitted Plans -->
<div class="content-card">
    <h3 style="margin-bottom: 20px;"><i class="fas fa-list"></i> ประวัติการส่งแผนการสอน</h3>
    <table style="width: 100%; border-collapse: collapse; text-align: left;">
        <thead>
            <tr style="background-color: #f8f9fa;">
                <th style="padding: 12px; border-bottom: 1px solid #ddd;">วันที่ส่ง</th>
                <th style="padding: 12px; border-bottom: 1px solid #ddd;">รายวิชา</th>
                <th style="padding: 12px; border-bottom: 1px solid #ddd;">กรรมการประเมิน</th>
                <th style="padding: 12px; border-bottom: 1px solid #ddd; text-align: center;">สถานะ</th>
                <th style="padding: 12px; border-bottom: 1px solid #ddd; text-align: center;">จัดการ</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($lesson_plans as $plan): ?>
                <tr style="border-bottom: 1px solid #eee;">
                    <td style="padding: 12px;">
                        <?php echo date('d/m/Y', strtotime($plan['submitted_at'])); ?><br>
                        <small style="color: #888;"><?php echo date('H:i', strtotime($plan['submitted_at'])); ?> น.</small>
                        <?php if (!empty($plan['year'])): ?>
                            <br><span style="display:inline-block; margin-top:3px; background:#e0e7ff; color:#3730a3; padding:2px 6px; border-radius:4px; font-size:11px;">เทอม <?php echo htmlspecialchars($plan['term'] . '/' . $plan['year']); ?></span>
                        <?php endif; ?>
                    </td>
                    <td style="padding: 12px;">
                        <strong><?php echo htmlspecialchars($plan['subject_name']); ?></strong><br>
                        <small style="color: #666;">รหัสวิชา: <?php echo htmlspecialchars($plan['subject_code']); ?></small><br>
                        <small style="color: #666;">ระดับ: <?php echo htmlspecialchars($plan['level']); ?></small>
                    </td>
                    <td style="padding: 12px;"><?php echo htmlspecialchars($plan['reviewer_name'] ?? '-'); ?></td>
                    <td style="padding: 12px; text-align: center;">
                        <?php if ($plan['status'] === 'pending'): ?>
                            <span style="background-color: #ffc107; color: #000; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: bold;">รอการตรวจ</span>
                        <?php elseif ($plan['status'] === 'approved'): ?>
                            <span style="background-color: #198754; color: #fff; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: bold;">ประเมินแล้ว (ผ่าน)</span>
                        <?php elseif ($plan['status'] === 'revision'): ?>
                            <span style="background-color: #fd7e14; color: #fff; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: bold;">กลับไปแก้ไข</span>
                        <?php elseif ($plan['status'] === 'rejected'): ?>
                            <span style="background-color: #dc3545; color: #fff; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: bold;">ไม่ผ่านการประเมิน</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding: 12px; text-align: center;">
                        <a href="/nited/<?php echo htmlspecialchars($plan['file_path']); ?>" target="_blank" style="color: #0d6efd; text-decoration: none; margin-right: 15px;" title="ดาวน์โหลดไฟล์ที่ส่ง">
                            <i class="fas fa-download"></i> โหลดไฟล์
                        </a>
                        
                        <?php if ($plan['status'] !== 'pending'): ?>
                            <a href="lesson_plan_view_result.php?id=<?php echo $plan['id']; ?>" class="btn-gradient" style="padding: 5px 10px; font-size: 13px; text-decoration: none;">ดูผลตรวจ</a>
                        <?php else: ?>
                            <span style="color: #aaa; font-size: 13px; margin-right: 15px;"><i class="fas fa-clock"></i> รอกรรมการ</span>
                        <?php endif; ?>
                        
                        <?php if ($plan['status'] !== 'approved'): ?>
                            <button onclick="deletePlan(<?php echo $plan['id']; ?>)" style="background: none; border: none; color: #dc3545; cursor: pointer; font-size: 14px; margin-left: 10px;" title="ลบข้อมูลการส่งนี้">
                                <i class="fas fa-trash-alt"></i>
                            </button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($lesson_plans)): ?>
                <tr><td colspan="5" style="padding: 30px; text-align: center; color: #888;">ยังไม่มีประวัติการส่งแผนการสอน</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<script>
document.getElementById('teachingLoadForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const yearId = <?php echo $year_id; ?>;
    if (yearId === 0) {
        Swal.fire('ข้อผิดพลาด', 'ยังไม่ได้กำหนดปีการศึกษาปัจจุบัน กรุณาติดต่อผู้ดูแลระบบ', 'error');
        return;
    }
    const formData = new FormData(this);
    fetch('lesson_plan_action.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.status === 'success') {
            Swal.fire({
                icon: 'success',
                title: 'บันทึกจำนวนรายวิชาเรียบร้อย',
                timer: 1200,
                showConfirmButton: false
            }).then(() => location.reload());
        } else {
            Swal.fire('ข้อผิดพลาด', data.message || 'ไม่สามารถบันทึกข้อมูลได้', 'error');
        }
    })
    .catch(() => Swal.fire('ข้อผิดพลาด', 'ติดต่อเซิร์ฟเวอร์ไม่ได้', 'error'));
});

document.getElementById('submitPlanForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const yearId = <?php echo $year_id; ?>;
    if (yearId === 0) {
        Swal.fire('ข้อผิดพลาด', 'ยังไม่ได้กำหนดปีการศึกษาปัจจุบัน กรุณาติดต่อผู้ดูแลระบบ', 'error');
        return;
    }

    const formData = new FormData(this);

    Swal.fire({
        title: 'กำลังอัปโหลดไฟล์...',
        text: 'ระบบกำลังมอบหมายให้กรรมการประเมิน กรุณารอสักครู่',
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); }
    });

    fetch('lesson_plan_action.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.status === 'success') {
            Swal.fire({
                icon: 'success',
                title: 'ส่งแผนการสอนสำเร็จ!',
                text: 'ได้มอบหมายให้กรรมการ: ' + data.assigned_reviewer,
            }).then(() => {
                location.reload();
            });
        } else {
            Swal.fire('ข้อผิดพลาด', data.message, 'error');
        }
    })
    .catch(error => {
        Swal.fire('ข้อผิดพลาด', 'ติดต่อเซิร์ฟเวอร์ไม่ได้', 'error');
    });
});

function deletePlan(id) {
    Swal.fire({
        title: 'ยืนยันการลบ?',
        text: "คุณต้องการลบข้อมูลการส่งแผนการสอนนี้ใช่หรือไม่? (หากลบแล้วสามารถส่งใหม่ได้)",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'ใช่, ลบเลย!',
        cancelButtonText: 'ยกเลิก'
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire({
                title: 'กำลังลบข้อมูล...',
                allowOutsideClick: false,
                didOpen: () => { Swal.showLoading(); }
            });

            const formData = new FormData();
            formData.append('action', 'delete_plan');
            formData.append('id', id);

            fetch('lesson_plan_action.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    Swal.fire({
                        icon: 'success',
                        title: 'ลบสำเร็จ!',
                        text: 'ลบข้อมูลการส่งแผนการสอนเรียบร้อยแล้ว'
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire('ข้อผิดพลาด', data.message, 'error');
                }
            })
            .catch(error => {
                Swal.fire('ข้อผิดพลาด', 'ติดต่อเซิร์ฟเวอร์ไม่ได้', 'error');
            });
        }
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
