<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireRole('admin');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/executive_helper.php';
require_once __DIR__ . '/../includes/header.php';

ensureExecutiveTables($pdo);
$positions = getExecutivePositions();
$today = date('Y-m-d');

// Current active executive per position as of today
$current_execs = [];
foreach ($positions as $pos) {
    $current_execs[$pos] = getExecutiveForDate($pdo, $pos, $today);
}

// Fetch all history records
$stmt = $pdo->query("
    SELECT es.*, u.username as linked_username, u.name as linked_user_name
    FROM executive_settings es
    LEFT JOIN users u ON es.user_id = u.id
    ORDER BY es.effective_date DESC, es.id DESC
");
$history = $stmt->fetchAll();

// Determine which record ID is currently active for each position
$active_ids = [];
foreach ($current_execs as $pos => $row) {
    if ($row) {
        $active_ids[$row['id']] = true;
    }
}

// Fetch users for linking (executives first, then others)
$stmt_users = $pdo->query("SELECT id, name, username, role, position FROM users ORDER BY (role = 'executive') DESC, name ASC");
$all_users = $stmt_users->fetchAll();

// Fetch permissions for the 4 positions
$perms_map = [];
foreach ($positions as $pos) {
    $perms_map[$pos] = getExecutivePositionPermissions($pdo, $pos);
}

function formatThaiDateShort($dateStr) {
    if (empty($dateStr)) return '-';
    $thai_months = [1=>'ม.ค.',2=>'ก.พ.',3=>'มี.ค.',4=>'เม.ย.',5=>'พ.ค.',6=>'มิ.ย.',7=>'ก.ค.',8=>'ส.ค.',9=>'ก.ย.',10=>'ต.ค.',11=>'พ.ย.',12=>'ธ.ค.'];
    $ts = strtotime($dateStr);
    $d = date('j', $ts);
    $m = $thai_months[(int)date('n', $ts)];
    $y = (int)date('Y', $ts) + 543;
    return "$d $m $y";
}
?>

<div class="content-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
    <div>
        <h2><i class="fas fa-user-shield"></i> ตั้งค่าผู้บริหารและสิทธิ์การเข้าใช้งาน</h2>
        <p class="text-muted">กำหนดรายชื่อผู้บริหารทั้ง 4 ตำแหน่ง วันที่มีผลบังคับใช้ในเอกสาร และสิทธิ์การเข้าใช้งานในระบบ</p>
    </div>
    <button class="btn-gradient" onclick="openExecModal()"><i class="fas fa-plus"></i> เพิ่ม / เปลี่ยนแปลงผู้บริหาร</button>
</div>

<!-- Current Active Executives Summary -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 15px; margin-bottom: 25px;">
    <?php foreach ($positions as $idx => $pos): 
        $cur = $current_execs[$pos];
        $colors = ['#4f46e5', '#0d9488', '#d97706', '#dc2626'];
        $color = $colors[$idx % count($colors)];
    ?>
    <div style="background: #fff; border-radius: 10px; padding: 18px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); border-top: 4px solid <?php echo $color; ?>;">
        <div style="font-size: 13px; color: #666; font-weight: bold; margin-bottom: 8px;">
            <i class="fas fa-user-tie" style="color: <?php echo $color; ?>;"></i>
            <?php echo htmlspecialchars($cur ? $cur['display_position'] : $pos); ?>
        </div>
        <?php if ($cur): ?>
            <div style="font-size: 17px; font-weight: bold; color: #1f2937; margin-bottom: 6px;">
                <?php echo htmlspecialchars($cur['executive_name']); ?>
            </div>
            <div style="font-size: 12px; color: #198754;">
                <i class="fas fa-calendar-check"></i> มีผลตั้งแต่: <?php echo formatThaiDateShort($cur['effective_date']); ?>
            </div>
        <?php else: ?>
            <div style="font-size: 15px; color: #9ca3af; font-style: italic; margin-bottom: 6px;">
                ยังไม่ได้กำหนดรายชื่อ
            </div>
            <div style="font-size: 12px; color: #9ca3af;">
                <a href="javascript:void(0)" onclick="openExecModalForPosition('<?php echo htmlspecialchars($pos, ENT_QUOTES); ?>')" style="color: <?php echo $color; ?>; text-decoration: none;">+ กำหนดผู้บริหาร</a>
            </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<!-- Permissions Matrix by Position -->
<div class="content-card" style="margin-bottom: 25px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 10px;">
        <div>
            <h3 style="margin: 0;"><i class="fas fa-key"></i> กำหนดสิทธิ์และการเข้าใช้งานตามตำแหน่งผู้บริหาร</h3>
            <small class="text-muted">ควบคุมการเข้าถึงเมนูและสิทธิ์การนิเทศ/ตรวจแผนฯ สำหรับผู้ใช้ที่มีตำแหน่งตรงกับด้านล่างนี้</small>
        </div>
    </div>

    <form id="permissionsForm">
        <input type="hidden" name="action" value="save_permissions">
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; text-align: left;">
                <thead>
                    <tr style="background-color: #f8f9fa; border-bottom: 2px solid #ddd;">
                        <th style="padding: 12px;">ตำแหน่งผู้บริหาร</th>
                        <th style="padding: 12px; text-align: center;">ดูแดชบอร์ดและรายงาน</th>
                        <th style="padding: 12px; text-align: center;">นิเทศเร่งด่วน (Walk-in)</th>
                        <th style="padding: 12px; text-align: center;">ประเมินการสอน (ครูทั่วไป)</th>
                        <th style="padding: 12px; text-align: center;">ตรวจแผนการจัดการเรียนรู้</th>
                        <th style="padding: 12px; text-align: center;">ประเมินคณะกรรมการนิเทศ<br><small style="font-weight: normal; color: #666;">(กรณีระดับวิชาการสูงกว่า)</small></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($positions as $pos): 
                        $p = $perms_map[$pos];
                    ?>
                    <tr style="border-bottom: 1px solid #eee;">
                        <td style="padding: 12px; font-weight: bold;"><?php echo htmlspecialchars($pos); ?></td>
                        <td style="padding: 12px; text-align: center;">
                            <input type="checkbox" name="perms[<?php echo htmlspecialchars($pos); ?>][can_view_dashboard]" value="1" <?php echo !empty($p['can_view_dashboard']) ? 'checked' : ''; ?> style="width: 18px; height: 18px; cursor: pointer;">
                        </td>
                        <td style="padding: 12px; text-align: center;">
                            <input type="checkbox" name="perms[<?php echo htmlspecialchars($pos); ?>][can_adhoc_supervision]" value="1" <?php echo !empty($p['can_adhoc_supervision']) ? 'checked' : ''; ?> style="width: 18px; height: 18px; cursor: pointer;">
                        </td>
                        <td style="padding: 12px; text-align: center;">
                            <input type="checkbox" name="perms[<?php echo htmlspecialchars($pos); ?>][can_evaluate]" value="1" <?php echo !empty($p['can_evaluate']) ? 'checked' : ''; ?> style="width: 18px; height: 18px; cursor: pointer;">
                        </td>
                        <td style="padding: 12px; text-align: center;">
                            <input type="checkbox" name="perms[<?php echo htmlspecialchars($pos); ?>][can_review_plans]" value="1" <?php echo !empty($p['can_review_plans']) ? 'checked' : ''; ?> style="width: 18px; height: 18px; cursor: pointer;">
                        </td>
                        <td style="padding: 12px; text-align: center;">
                            <input type="checkbox" name="perms[<?php echo htmlspecialchars($pos); ?>][can_evaluate_supervisors]" value="1" <?php echo !empty($p['can_evaluate_supervisors']) ? 'checked' : ''; ?> style="width: 18px; height: 18px; cursor: pointer;">
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div style="text-align: right; margin-top: 15px;">
            <button type="submit" class="btn-gradient" style="padding: 8px 20px;"><i class="fas fa-save"></i> บันทึกสิทธิ์การเข้าใช้งาน</button>
        </div>
    </form>
</div>

<!-- Executive History Table -->
<div class="content-card">
    <div style="margin-bottom: 15px;">
        <h3 style="margin: 0;"><i class="fas fa-history"></i> ประวัติการตั้งค่าผู้บริหารและวันที่มีผลบังคับใช้</h3>
        <small class="text-muted">เอกสารที่สร้างหรือประเมินก่อน "วันที่มีผลบังคับใช้" จะยังคงแสดงชื่อผู้บริหารท่านเดิมตามช่วงเวลานั้นๆ อัตโนมัติ</small>
    </div>

    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; text-align: left;">
            <thead>
                <tr style="background-color: #f8f9fa; border-bottom: 2px solid #ddd;">
                    <th style="padding: 12px;">วันที่มีผลบังคับใช้</th>
                    <th style="padding: 12px;">ตำแหน่ง</th>
                    <th style="padding: 12px;">ชื่อ-สกุล (แสดงในเอกสาร)</th>
                    <th style="padding: 12px;">บัญชีผู้ใช้ที่ผูก</th>
                    <th style="padding: 12px;">หมายเหตุ</th>
                    <th style="padding: 12px; text-align: center;">สถานะ</th>
                    <th style="padding: 12px; text-align: center;">จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($history as $row): 
                    $is_future = ($row['effective_date'] > $today);
                    $is_current = isset($active_ids[$row['id']]);
                ?>
                <tr style="border-bottom: 1px solid #eee;">
                    <td style="padding: 12px; font-weight: bold; white-space: nowrap;">
                        <?php echo formatThaiDateShort($row['effective_date']); ?>
                    </td>
                    <td style="padding: 12px;">
                        <?php echo htmlspecialchars(formatExecutivePosition($row['position'], $row['is_acting'] ?? 0, $row['acting_title'] ?? '')); ?>
                        <?php if (!empty($row['is_acting']) || !empty($row['acting_title'])): ?>
                            <span style="display:inline-block; margin-left:4px; background:#fef3c7; color:#92400e; padding:2px 6px; border-radius:4px; font-size:11px;">รักษาการ/ปฏิบัติหน้าที่แทน</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding: 12px; font-weight: bold; color: #1f2937;"><?php echo htmlspecialchars($row['executive_name']); ?></td>
                    <td style="padding: 12px; font-size: 13px; color: #555;">
                        <?php echo $row['linked_user_name'] ? htmlspecialchars($row['linked_user_name'] . ' (' . $row['linked_username'] . ')') : '<span style="color:#aaa;">- ไม่ได้ผูกบัญชี -</span>'; ?>
                    </td>
                    <td style="padding: 12px; font-size: 13px; color: #666;"><?php echo htmlspecialchars($row['note'] ?: '-'); ?></td>
                    <td style="padding: 12px; text-align: center; white-space: nowrap;">
                        <?php if ($is_current): ?>
                            <span style="background: #198754; color: #fff; padding: 4px 10px; border-radius: 12px; font-size: 12px;">มีผลใช้งานปัจจุบัน</span>
                        <?php elseif ($is_future): ?>
                            <span style="background: #0d6efd; color: #fff; padding: 4px 10px; border-radius: 12px; font-size: 12px;">รอมีผลบังคับใช้</span>
                        <?php else: ?>
                            <span style="background: #e5e7eb; color: #4b5563; padding: 4px 10px; border-radius: 12px; font-size: 12px;">ข้อมูลเดิม (ประวัติ)</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding: 12px; text-align: center; white-space: nowrap;">
                        <button onclick='editExec(<?php echo json_encode($row); ?>)' style="background: none; border: none; color: #0d6efd; cursor: pointer; margin-right: 8px;" title="แก้ไข"><i class="fas fa-edit"></i></button>
                        <button onclick="deleteExec(<?php echo $row['id']; ?>)" style="background: none; border: none; color: #dc3545; cursor: pointer;" title="ลบ"><i class="fas fa-trash-alt"></i></button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($history)): ?>
                    <tr><td colspan="7" style="padding: 25px; text-align: center; color: #888;">ยังไม่มีข้อมูลการตั้งค่าผู้บริหาร</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Add/Edit Executive -->
<div id="execModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1050;">
    <div style="background: white; padding: 25px; border-radius: 10px; width: 100%; max-width: 520px; max-height: 90vh; overflow-y: auto;">
        <h3 id="execModalTitle" style="margin-top: 0; margin-bottom: 20px;">เพิ่ม / เปลี่ยนแปลงผู้บริหาร</h3>
        <form id="execForm">
            <input type="hidden" name="action" value="save_executive">
            <input type="hidden" id="exec_id" name="id" value="">

            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px; font-weight: bold;">ตำแหน่ง <span style="color:red">*</span></label>
                <select id="exec_position" name="position" class="form-control" style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;" onchange="toggleActingOption()" required>
                    <option value="">-- เลือกตำแหน่ง --</option>
                    <?php foreach ($positions as $pos): ?>
                        <option value="<?php echo htmlspecialchars($pos); ?>"><?php echo htmlspecialchars($pos); ?></option>
                    <?php endforeach; ?>
                </select>
                <div id="acting_wrapper" style="display: none; margin-top: 8px; padding: 10px 12px; background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px;">
                    <label for="exec_acting_title" style="display: block; font-size: 13px; color: #92400e; font-weight: bold; margin-bottom: 5px;">
                        กรณีครูทำหน้าที่รักษาการแทน (ระบุข้อความตำแหน่งที่จะแสดงในเอกสาร)
                    </label>
                    <input type="text" name="acting_title" id="exec_acting_title" class="form-control" style="width: 100%; padding: 8px; border: 1px solid #fcd34d; border-radius: 4px; box-sizing: border-box;" placeholder="เช่น ครูทำหน้าที่รองผู้อำนวยการฝ่ายวิชาการ (ปล่อยว่างไว้หากใช้ชื่อตำแหน่งปกติ)">
                </div>
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px; font-weight: bold;">เชื่อมโยงบัญชีผู้ใช้งานในระบบ (ถ้ามี)</label>
                <select id="exec_user_id" name="user_id" class="form-control" style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;" onchange="onUserSelectChange()">
                    <option value="">-- ไม่ผูกบัญชี (ระบุเฉพาะชื่อเพื่อแสดงในเอกสาร) --</option>
                    <?php foreach ($all_users as $u): ?>
                        <option value="<?php echo $u['id']; ?>" data-name="<?php echo htmlspecialchars($u['name']); ?>">
                            <?php echo htmlspecialchars($u['name'] . ' (' . $u['username'] . ') - ' . ($u['position'] ?: $u['role'])); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div style="margin-top: 6px;">
                    <label style="font-size: 13px; color: #555; cursor: pointer;">
                        <input type="checkbox" name="sync_user_position" id="sync_user_position" value="1" checked>
                        อัปเดตสิทธิ์ (Executive) และตำแหน่งในบัญชีผู้ใช้นี้ให้ตรงกัน (เมื่อถึงวันที่มีผล)
                    </label>
                </div>
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px; font-weight: bold;">ชื่อ-สกุล ผู้บริหาร (สำหรับใช้ในเอกสาร) <span style="color:red">*</span></label>
                <input type="text" id="exec_name" name="executive_name" class="form-control" style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;" placeholder="เช่น นายสมชาย ใจดี" required>
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px; font-weight: bold;">วันที่มีผลบังคับใช้ (ตั้งแต่เมื่อไร) <span style="color:red">*</span></label>
                <input type="date" id="exec_effective_date" name="effective_date" class="form-control" style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;" value="<?php echo $today; ?>" required>
                <small style="color: #666;">เอกสารที่ลงวันที่ตั้งแต่วันนี้เป็นต้นไปจะใช้ชื่อนี้ ส่วนเอกสารก่อนหน้านี้จะยังคงข้อมูลเดิมไว้</small>
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px; font-weight: bold;">หมายเหตุ / เลขที่คำสั่ง (ถ้ามี)</label>
                <input type="text" id="exec_note" name="note" class="form-control" style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;" placeholder="เช่น คำสั่งแต่งตั้งที่ .../2569">
            </div>

            <div style="text-align: right; margin-top: 20px;">
                <button type="button" onclick="closeExecModal()" style="padding: 10px 15px; border: 1px solid #ccc; background: #fff; border-radius: 5px; cursor: pointer; margin-right: 10px;">ยกเลิก</button>
                <button type="submit" class="btn-gradient" style="padding: 10px 20px;">บันทึก</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleActingOption() {
    const pos = document.getElementById('exec_position').value;
    const wrapper = document.getElementById('acting_wrapper');
    const input = document.getElementById('exec_acting_title');
    if (pos.indexOf('รองผู้อำนวยการ') !== -1) {
        wrapper.style.display = 'block';
    } else {
        wrapper.style.display = 'none';
        input.value = '';
    }
}

function openExecModal() {
    document.getElementById('execModalTitle').innerText = 'เพิ่ม / เปลี่ยนแปลงผู้บริหาร';
    document.getElementById('execForm').reset();
    document.getElementById('exec_id').value = '';
    document.getElementById('exec_acting_title').value = '';
    document.getElementById('exec_effective_date').value = '<?php echo $today; ?>';
    toggleActingOption();
    document.getElementById('execModal').style.display = 'flex';
}

function openExecModalForPosition(pos) {
    openExecModal();
    document.getElementById('exec_position').value = pos;
    toggleActingOption();
}

function editExec(row) {
    document.getElementById('execModalTitle').innerText = 'แก้ไขข้อมูลผู้บริหาร';
    document.getElementById('exec_id').value = row.id;
    document.getElementById('exec_position').value = row.position;
    document.getElementById('exec_user_id').value = row.user_id || '';
    document.getElementById('exec_name').value = row.executive_name;
    document.getElementById('exec_effective_date').value = row.effective_date;
    document.getElementById('exec_acting_title').value = row.acting_title || (parseInt(row.is_acting || 0, 10) === 1 ? 'ครูทำหน้าที่' + row.position : '');
    document.getElementById('exec_note').value = row.note || '';
    toggleActingOption();
    document.getElementById('execModal').style.display = 'flex';
}

function closeExecModal() {
    document.getElementById('execModal').style.display = 'none';
}

function onUserSelectChange() {
    const sel = document.getElementById('exec_user_id');
    const opt = sel.options[sel.selectedIndex];
    const nameInput = document.getElementById('exec_name');
    if (opt && opt.dataset.name && !nameInput.value.trim()) {
        nameInput.value = opt.dataset.name;
    } else if (opt && opt.dataset.name && sel.value !== '') {
        nameInput.value = opt.dataset.name;
    }
}

document.getElementById('execForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    fetch('executive_settings_action.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            Swal.fire('สำเร็จ', data.message, 'success').then(() => location.reload());
        } else {
            Swal.fire('ผิดพลาด', data.message, 'error');
        }
    })
    .catch(() => Swal.fire('ผิดพลาด', 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้', 'error'));
});

document.getElementById('permissionsForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    fetch('executive_settings_action.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            Swal.fire('สำเร็จ', data.message, 'success').then(() => location.reload());
        } else {
            Swal.fire('ผิดพลาด', data.message, 'error');
        }
    })
    .catch(() => Swal.fire('ผิดพลาด', 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้', 'error'));
});

function deleteExec(id) {
    Swal.fire({
        title: 'ยืนยันการลบ?',
        text: 'คุณต้องการลบประวัติผู้บริหารรายการนี้ใช่หรือไม่?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonText: 'ยกเลิก',
        confirmButtonText: 'ใช่, ลบเลย'
    }).then((result) => {
        if (result.isConfirmed) {
            const fd = new FormData();
            fd.append('action', 'delete_executive');
            fd.append('id', id);
            fetch('executive_settings_action.php', { method: 'POST', body: fd })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        Swal.fire('ลบแล้ว', data.message, 'success').then(() => location.reload());
                    } else {
                        Swal.fire('ผิดพลาด', data.message, 'error');
                    }
                });
        }
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
