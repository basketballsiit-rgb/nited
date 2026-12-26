<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireRole('admin');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/qa_report_helper.php';
ensureQa221Tables($pdo);
require_once __DIR__ . '/../includes/header.php';

$qa_processes = getQa221Processes();
$process_counts = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
$process_badge_colors = [
    1 => ['bg' => '#e0f2fe', 'fg' => '#0369a1'],
    2 => ['bg' => '#fce7f3', 'fg' => '#be185d'],
    3 => ['bg' => '#dcfce7', 'fg' => '#15803d'],
    4 => ['bg' => '#fef3c7', 'fg' => '#b45309'],
    5 => ['bg' => '#ede9fe', 'fg' => '#6d28d9'],
];

// Ensure กรมพัฒนาฝีมือแรงงาน header has optional (มี/ไม่มี) toggle enabled
$pdo->exec("UPDATE lp_criteria_items SET is_optional = 1 WHERE description LIKE '%กรมพัฒนาฝีมือแรงงาน%' AND is_header = 1 AND is_optional = 0");

// Fetch Categories with their Items
$categories = [];
$stmt = $pdo->query("SELECT * FROM lp_criteria_categories ORDER BY order_idx ASC, id ASC");
while ($row = $stmt->fetch()) {
    $categories[$row['id']] = $row;
    $categories[$row['id']]['items'] = [];
}

$stmt = $pdo->query("SELECT * FROM lp_criteria_items ORDER BY order_idx ASC, id ASC");
while ($row = $stmt->fetch()) {
    if (isset($categories[$row['category_id']])) {
        $categories[$row['category_id']]['items'][] = $row;
    }
    if (empty($row['is_header']) && !empty($row['qa_process_no']) && isset($process_counts[(int)$row['qa_process_no']])) {
        $process_counts[(int)$row['qa_process_no']]++;
    }
}
?>

<div class="content-header" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
    <div>
        <h2><i class="fas fa-clipboard-check"></i> จัดการฟอร์มตรวจแผนการจัดการเรียนรู้เต็มเล่ม</h2>
        <p class="text-muted">กำหนดหัวข้อและเกณฑ์การให้คะแนนสำหรับ "การตรวจแผนการสอน" และผูกเข้ากับ 5 กระบวนการ ตามตัวชี้วัด 2.2.1</p>
    </div>
    <div style="display: flex; gap: 10px;">
        <a href="/nited/admin/qa_report_221.php" style="padding: 10px 16px; border: 1px solid #4f46e5; color: #4f46e5; border-radius: 6px; text-decoration: none; font-size: 14px; font-weight: bold;">
            <i class="fas fa-file-alt"></i> ดูรายงาน 2.2.1
        </a>
        <button onclick="openAddCatModal()" class="btn-gradient"><i class="fas fa-plus"></i> เพิ่มหมวดหมู่ใหม่</button>
    </div>
</div>

<!-- QA 2.2.1 5-Process Reference & Mapping Status -->
<div class="content-card" style="margin-bottom: 20px; background: #f8fafc; border-left: 4px solid #4f46e5;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap: 10px;">
        <div>
            <h4 style="margin: 0; color: #1e293b;"><i class="fas fa-project-diagram" style="color: #4f46e5;"></i> การเชื่อมโยงเกณฑ์ตรวจแผนเข้ากับ 5 กระบวนการ (ตัวชี้วัด 2.2.1 คู่มือฯ พ.ศ. 2569 หน้า 181)</h4>
            <span style="font-size: 12px; color: #64748b;">ระบบผูกเกณฑ์เดิมให้อัตโนมัติตามคำสำคัญ และท่านสามารถแก้ไขหรือเพิ่มข้อใหม่ในแต่ละกระบวนการได้อิสระ</span>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <button type="button" onclick="autoMapQaProcesses()" style="padding: 6px 12px; border: 1px solid #4f46e5; background: #fff; color: #4f46e5; border-radius: 6px; cursor: pointer; font-size: 12px; font-weight: bold;">
                <i class="fas fa-magic"></i> ผูกเกณฑ์อัตโนมัติ (เฉพาะข้อที่ยังไม่ผูก)
            </button>
            <button type="button" onclick="seedMissingQaProcesses()" style="padding: 6px 12px; border: 1px solid #16a34a; background: #dcfce7; color: #15803d; border-radius: 6px; cursor: pointer; font-size: 12px; font-weight: bold;">
                <i class="fas fa-plus-circle"></i> เพิ่มหัวข้อมาตรฐานสำหรับกระบวนการที่ยังไม่ผูก
            </button>
        </div>
    </div>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 10px;">
        <?php foreach ($qa_processes as $pno => $pinfo): ?>
            <?php
            $cnt = $process_counts[$pno];
            $clr = $process_badge_colors[$pno];
            ?>
            <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; display: flex; flex-direction: column; justify-content: space-between;">
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                        <span style="background: <?php echo $clr['bg']; ?>; color: <?php echo $clr['fg']; ?>; padding: 2px 8px; border-radius: 12px; font-size: 12px; font-weight: bold;">
                            <?php echo htmlspecialchars($pinfo['label']); ?>
                        </span>
                        <span style="font-size: 12px; font-weight: bold; color: <?php echo $cnt > 0 ? '#15803d' : '#dc2626'; ?>;">
                            <?php echo $cnt > 0 ? "ผูกแล้ว {$cnt} ข้อ" : 'ยังไม่ผูกเกณฑ์'; ?>
                        </span>
                    </div>
                    <div style="font-size: 12px; color: #475569; line-height: 1.45; margin-bottom: 8px;">
                        <?php echo htmlspecialchars($pinfo['full']); ?>
                    </div>
                </div>
                <?php if (!empty($categories)): ?>
                <div style="text-align: right;">
                    <button type="button" onclick="openAddItemForProcess(<?php echo $pno; ?>)" style="background: none; border: 1px dashed #94a3b8; color: #334155; padding: 3px 8px; border-radius: 5px; cursor: pointer; font-size: 11px;">
                        <i class="fas fa-plus"></i> เพิ่มข้อในกระบวนการนี้
                    </button>
                </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php foreach ($categories as $cat): ?>
    <div class="content-card" style="margin-bottom: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #eee; padding-bottom: 15px; margin-bottom: 15px;">
            <h3 style="margin: 0; color: #E94057;">
                <i class="fas fa-folder-open"></i> <?php echo htmlspecialchars($cat['title']); ?> 
                <span style="font-size: 14px; color: #888; font-weight: normal;">(ลำดับ: <?php echo $cat['order_idx']; ?>)</span>
            </h3>
            <div>
                <button onclick="openEditCatModal(<?php echo $cat['id']; ?>, '<?php echo htmlspecialchars(addslashes($cat['title'])); ?>', <?php echo $cat['order_idx']; ?>)" 
                        style="background: none; border: 1px solid #17a2b8; color: #17a2b8; padding: 5px 10px; border-radius: 4px; cursor: pointer; font-size: 13px; margin-right: 5px;">
                    <i class="fas fa-edit"></i> แก้ไขหมวด
                </button>
                <button onclick="deleteCategory(<?php echo $cat['id']; ?>)" 
                        style="background: none; border: 1px solid #dc3545; color: #dc3545; padding: 5px 10px; border-radius: 4px; cursor: pointer; font-size: 13px; margin-right: 15px;">
                    <i class="fas fa-trash"></i> ลบหมวด
                </button>
                <button onclick="openAddItemModal(<?php echo $cat['id']; ?>)" class="btn-gradient" style="padding: 5px 15px; font-size: 13px;">
                    <i class="fas fa-plus"></i> เพิ่มข้อย่อย
                </button>
            </div>
        </div>

        <table style="width: 100%; border-collapse: collapse; text-align: left;">
            <thead>
                <tr style="background-color: #f8f9fa;">
                    <th style="padding: 10px; border-bottom: 1px solid #ddd; width: 7%;">ลำดับ</th>
                    <th style="padding: 10px; border-bottom: 1px solid #ddd; width: 26%;">หัวข้อ</th>
                    <th style="padding: 10px; border-bottom: 1px solid #ddd; width: 25%;">ตัวชี้วัด/รายการที่ต้องมี</th>
                    <th style="padding: 10px; border-bottom: 1px solid #ddd; text-align: center; width: 18%;">กระบวนการ 2.2.1</th>
                    <th style="padding: 10px; border-bottom: 1px solid #ddd; text-align: center; width: 11%;">คะแนนเต็ม</th>
                    <th style="padding: 10px; border-bottom: 1px solid #ddd; text-align: center; width: 13%;">จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($cat['items'] as $idx => $item): ?>
                    <?php
                    $bg_color = $item['is_header'] ? '#e9ecef' : 'transparent';
                    $font_weight = $item['is_header'] ? 'bold' : 'normal';
                    $desc_text = htmlspecialchars($item['description']);
                    if ($item['is_optional']) {
                        $desc_text .= ' <span style="font-size: 12px; color: #dc3545; font-weight: normal;">(มีตัวเลือก มี/ไม่มี)</span>';
                    }
                    $pno = isset($item['qa_process_no']) ? (int)$item['qa_process_no'] : 0;
                    ?>
                    <tr style="border-bottom: 1px solid #eee; background-color: <?php echo $bg_color; ?>;">
                        <td style="padding: 10px; font-weight: <?php echo $font_weight; ?>;"><?php echo $item['order_idx']; ?></td>
                        <td style="padding: 10px; font-weight: <?php echo $font_weight; ?>;"><?php echo $desc_text; ?></td>
                        <td style="padding: 10px; color: #555;"><?php echo $item['is_header'] ? '' : htmlspecialchars($item['indicator'] ?? '-'); ?></td>
                        <td style="padding: 10px; text-align: center;">
                            <?php if (!$item['is_header'] && $pno >= 1 && $pno <= 5): ?>
                                <?php $pclr = $process_badge_colors[$pno]; ?>
                                <span title="<?php echo htmlspecialchars($qa_processes[$pno]['full']); ?>" style="display: inline-block; background: <?php echo $pclr['bg']; ?>; color: <?php echo $pclr['fg']; ?>; padding: 3px 9px; border-radius: 12px; font-size: 12px; font-weight: bold;">
                                    กระบวนการที่ <?php echo $pno; ?>
                                </span>
                            <?php else: ?>
                                <span style="color: #aaa;">-</span>
                            <?php endif; ?>
                        </td>
                        <td style="padding: 10px; text-align: center; font-weight: bold; color: #4f46e5;"><?php echo $item['is_header'] ? '-' : $item['max_score']; ?></td>
                        <td style="padding: 10px; text-align: center;">
                            <button onclick="openEditItemModal(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['description'])); ?>', '<?php echo htmlspecialchars(addslashes($item['indicator'] ?? '')); ?>', <?php echo $item['max_score']; ?>, <?php echo $item['order_idx']; ?>, <?php echo $item['is_header'] ? 'true' : 'false'; ?>, <?php echo $item['is_optional'] ? 'true' : 'false'; ?>, <?php echo $pno; ?>)" 
                                    style="background: none; border: none; color: #17a2b8; cursor: pointer; margin-right: 10px;"><i class="fas fa-edit"></i></button>
                            <button onclick="deleteItem(<?php echo $item['id']; ?>)" 
                                    style="background: none; border: none; color: #dc3545; cursor: pointer;"><i class="fas fa-trash"></i></button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($cat['items'])): ?>
                    <tr><td colspan="6" style="padding: 15px; text-align: center; color: #aaa;">ยังไม่มีข้อย่อยประเมินในหมวดหมู่นี้</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endforeach; ?>
<?php if (empty($categories)): ?>
    <div class="content-card" style="text-align: center; padding: 40px; color: #888;">
        ยังไม่มีข้อมูลฟอร์มการประเมิน กรุณากดปุ่ม "เพิ่มหมวดหมู่ใหม่"
    </div>
<?php endif; ?>

<!-- Modals -->
<!-- Add/Edit Category Modal -->
<div id="catModal" class="modal-overlay" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1050;">
    <div class="modal-content" style="background: white; padding: 25px; border-radius: 10px; width: 100%; max-width: 500px;">
        <h3 id="catModalTitle" style="margin-top: 0;">จัดการหมวดหมู่</h3>
        <form id="catForm">
            <input type="hidden" name="action" id="catAction" value="add_cat">
            <input type="hidden" name="id" id="catId" value="0">
            
            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px;">ชื่อหมวดหมู่</label>
                <input type="text" name="title" id="catTitle" class="form-control" required>
            </div>
            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px;">ลำดับการแสดงผล</label>
                <input type="number" name="order_idx" id="catOrder" class="form-control" value="0" required>
            </div>
            
            <div style="text-align: right;">
                <button type="button" onclick="closeModal('catModal')" style="padding: 10px 15px; border: 1px solid #ccc; background: #fff; border-radius: 5px; cursor: pointer; margin-right: 10px;">ยกเลิก</button>
                <button type="submit" class="btn-gradient" style="padding: 10px 20px;">บันทึก</button>
            </div>
        </form>
    </div>
</div>

<!-- Add/Edit Item Modal -->
<div id="itemModal" class="modal-overlay" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1050;">
    <div class="modal-content" style="background: white; padding: 25px; border-radius: 10px; width: 100%; max-width: 500px;">
        <h3 id="itemModalTitle" style="margin-top: 0;">จัดการข้อย่อยประเมิน</h3>
        <form id="itemForm">
            <input type="hidden" name="action" id="itemAction" value="add_item">
            <input type="hidden" name="id" id="itemId" value="0">
            <input type="hidden" name="category_id" id="itemCatId" value="0">
            <div id="itemCatSelectContainer" style="display: none; margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px; font-weight: bold;">เลือกหมวดหมู่ที่จะเพิ่มข้อนี้</label>
                <select id="itemCatSelect" class="form-control" onchange="document.getElementById('itemCatId').value = this.value;">
                    <?php foreach ($categories as $c_opt): ?>
                        <option value="<?php echo $c_opt['id']; ?>"><?php echo htmlspecialchars($c_opt['title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px;">
                    <input type="checkbox" name="is_header" id="itemIsHeader" value="1" onchange="toggleItemFields()"> 
                    ตั้งเป็น <strong>"หัวข้อย่อยแบบกลุ่ม" (Sub-header)</strong> (ไม่มีการให้คะแนนในข้อนี้)
                </label>
                <label id="itemOptionalContainer" style="display: none; margin-top: 10px; margin-left: 20px; color: #dc3545;">
                    <input type="checkbox" name="is_optional" id="itemIsOptional" value="1"> 
                    ให้เลือก <strong>มี / ไม่มี</strong> ได้ (หากเลือกไม่มี จะไม่นำคะแนนข้อย่อยไปคิดรวม)
                </label>
            </div>
            
            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px;" id="lblDescription">หัวข้อ</label>
                <input type="text" name="description" id="itemDesc" class="form-control" required>
            </div>
            
            <div id="itemDetailFields">
                <div style="margin-bottom: 15px;">
                    <label style="display: block; margin-bottom: 5px;">ตัวชี้วัด/รายการที่ต้องมี (ถ้ามี)</label>
                    <textarea name="indicator" id="itemIndicator" class="form-control" rows="2"></textarea>
                </div>
                <div style="margin-bottom: 15px;">
                    <label style="display: block; margin-bottom: 5px;">เชื่อมโยงกับ 5 กระบวนการ (รายงาน 2.2.1)</label>
                    <select name="qa_process_no" id="itemQaProcess" class="form-control">
                        <option value="">-- ไม่ระบุ (ข้อมูลทั่วไป) --</option>
                        <?php foreach ($qa_processes as $pno => $pinfo): ?>
                            <option value="<?php echo $pno; ?>"><?php echo htmlspecialchars($pinfo['label'] . ': ' . $pinfo['short']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="display: flex; gap: 10px; margin-bottom: 15px;">
                    <div style="flex: 1;">
                        <label style="display: block; margin-bottom: 5px;">คะแนนเต็ม</label>
                        <input type="number" name="max_score" id="itemMaxScore" class="form-control" value="5" min="1" max="100">
                    </div>
                    <div style="flex: 1;">
                        <label style="display: block; margin-bottom: 5px;">ลำดับ</label>
                        <input type="number" name="order_idx" id="itemOrder" class="form-control" value="0" required>
                    </div>
                </div>
            </div>
            <div id="itemOrderFieldOnly" style="display: none; margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px;">ลำดับ</label>
                <input type="number" id="itemOrderHeader" class="form-control" value="0">
            </div>
            
            <div style="text-align: right;">
                <button type="button" onclick="closeModal('itemModal')" style="padding: 10px 15px; border: 1px solid #ccc; background: #fff; border-radius: 5px; cursor: pointer; margin-right: 10px;">ยกเลิก</button>
                <button type="submit" class="btn-gradient" style="padding: 10px 20px;">บันทึก</button>
            </div>
        </form>
    </div>
</div>

<script>
function closeModal(id) { document.getElementById(id).style.display = 'none'; }

// Category Handlers
function openAddCatModal() {
    document.getElementById('catModalTitle').innerText = 'เพิ่มหมวดหมู่ใหม่';
    document.getElementById('catAction').value = 'add_cat';
    document.getElementById('catForm').reset();
    document.getElementById('catModal').style.display = 'flex';
}
function openEditCatModal(id, title, order) {
    document.getElementById('catModalTitle').innerText = 'แก้ไขหมวดหมู่';
    document.getElementById('catAction').value = 'edit_cat';
    document.getElementById('catId').value = id;
    document.getElementById('catTitle').value = title;
    document.getElementById('catOrder').value = order;
    document.getElementById('catModal').style.display = 'flex';
}
function deleteCategory(id) {
    Swal.fire({
        title: 'ยืนยันการลบ?', text: "ข้อย่อยทั้งหมดในหมวดหมู่นี้จะถูกลบไปด้วย!", icon: 'warning',
        showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'ลบเลย'
    }).then((result) => {
        if (result.isConfirmed) submitAction({action: 'delete_cat', id: id});
    });
}

// Item Handlers
function toggleItemFields() {
    const isHeader = document.getElementById('itemIsHeader').checked;
    document.getElementById('itemDetailFields').style.display = isHeader ? 'none' : 'block';
    document.getElementById('itemOrderFieldOnly').style.display = isHeader ? 'block' : 'none';
    document.getElementById('lblDescription').innerText = isHeader ? 'ชื่อกลุ่มหัวข้อย่อย' : 'หัวข้อ';
    document.getElementById('itemOptionalContainer').style.display = isHeader ? 'block' : 'none';
    if (!isHeader) document.getElementById('itemIsOptional').checked = false;
    
    // Manage required attributes
    if (isHeader) {
        document.getElementById('itemMaxScore').removeAttribute('required');
        document.getElementById('itemOrder').removeAttribute('required');
        document.getElementById('itemOrder').name = '';
        document.getElementById('itemOrderHeader').name = 'order_idx';
        document.getElementById('itemOrderHeader').setAttribute('required', 'required');
    } else {
        document.getElementById('itemMaxScore').setAttribute('required', 'required');
        document.getElementById('itemOrder').setAttribute('required', 'required');
        document.getElementById('itemOrder').name = 'order_idx';
        document.getElementById('itemOrderHeader').name = '';
        document.getElementById('itemOrderHeader').removeAttribute('required');
    }
}

function openAddItemModal(catId) {
    document.getElementById('itemModalTitle').innerText = 'เพิ่มข้อประเมินย่อย';
    document.getElementById('itemAction').value = 'add_item';
    document.getElementById('itemForm').reset();
    document.getElementById('itemIsHeader').checked = false;
    document.getElementById('itemIsOptional').checked = false;
    document.getElementById('itemQaProcess').value = '';
    document.getElementById('itemCatId').value = catId;
    document.getElementById('itemCatSelectContainer').style.display = 'none';
    toggleItemFields();
    document.getElementById('itemModal').style.display = 'flex';
}
function openAddItemForProcess(processNo) {
    document.getElementById('itemModalTitle').innerText = 'เพิ่มข้อประเมินใน กระบวนการที่ ' + processNo;
    document.getElementById('itemAction').value = 'add_item';
    document.getElementById('itemForm').reset();
    document.getElementById('itemIsHeader').checked = false;
    document.getElementById('itemIsOptional').checked = false;
    document.getElementById('itemQaProcess').value = String(processNo);
    const catSelect = document.getElementById('itemCatSelect');
    if (catSelect && catSelect.options.length > 0) {
        document.getElementById('itemCatId').value = catSelect.value;
    }
    document.getElementById('itemCatSelectContainer').style.display = 'block';
    toggleItemFields();
    document.getElementById('itemModal').style.display = 'flex';
}
function autoMapQaProcesses() {
    Swal.fire({
        title: 'ผูกเกณฑ์เข้า 5 กระบวนการอัตโนมัติ?',
        text: 'ระบบจะจับคู่เฉพาะข้อที่ยังไม่ได้ระบุกระบวนการ (ไม่ทับข้อที่ท่านกำหนดไว้แล้ว)',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'ดำเนินการ',
        cancelButtonText: 'ยกเลิก'
    }).then((result) => {
        if (result.isConfirmed) {
            submitAction({action: 'auto_map_qa'});
        }
    });
}
function seedMissingQaProcesses() {
    Swal.fire({
        title: 'เพิ่มหัวข้อมาตรฐานสำหรับกระบวนการที่ยังไม่ผูก?',
        text: 'ระบบจะสร้างหัวข้อประเมินมาตรฐาน (1 คะแนน/ข้อ) เพิ่มเติมเฉพาะกระบวนการที่ยังไม่มีเกณฑ์ผูกอยู่ เพื่อให้ครบทั้ง 5 กระบวนการตามงานประกันคุณภาพ',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#16a34a',
        confirmButtonText: 'เพิ่มหัวข้อเลย',
        cancelButtonText: 'ยกเลิก'
    }).then((result) => {
        if (result.isConfirmed) {
            submitAction({action: 'seed_missing_qa'});
        }
    });
}
function openEditItemModal(id, desc, indicator, maxScore, order, isHeader, isOptional, qaProcessNo) {
    document.getElementById('itemModalTitle').innerText = 'แก้ไขข้อประเมินย่อย';
    document.getElementById('itemAction').value = 'edit_item';
    document.getElementById('itemId').value = id;
    document.getElementById('itemCatSelectContainer').style.display = 'none';
    document.getElementById('itemIsHeader').checked = isHeader;
    document.getElementById('itemIsOptional').checked = isOptional;
    document.getElementById('itemDesc').value = desc;
    document.getElementById('itemIndicator').value = indicator;
    document.getElementById('itemQaProcess').value = (qaProcessNo && qaProcessNo >= 1 && qaProcessNo <= 5) ? String(qaProcessNo) : '';
    document.getElementById('itemMaxScore').value = maxScore;
    document.getElementById('itemOrder').value = order;
    document.getElementById('itemOrderHeader').value = order;
    toggleItemFields();
    document.getElementById('itemModal').style.display = 'flex';
}
function deleteItem(id) {
    Swal.fire({
        title: 'ยืนยันการลบข้อประเมินนี้?', icon: 'warning',
        showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'ลบ'
    }).then((result) => {
        if (result.isConfirmed) submitAction({action: 'delete_item', id: id});
    });
}

// Form Submission Hook
document.getElementById('catForm').addEventListener('submit', function(e) {
    e.preventDefault();
    submitAction(Object.fromEntries(new FormData(this)));
});
document.getElementById('itemForm').addEventListener('submit', function(e) {
    e.preventDefault();
    submitAction(Object.fromEntries(new FormData(this)));
});

// AJAX Sender
function submitAction(dataObj) {
    const formData = new FormData();
    for (const key in dataObj) { formData.append(key, dataObj[key]); }

    fetch('lp_criteria_action.php', { method: 'POST', body: formData })
    .then(r => r.json())
    .then(data => {
        if (data.status === 'success') {
            Swal.fire({ icon: 'success', title: 'บันทึกสำเร็จ', timer: 1000, showConfirmButton: false })
            .then(() => location.reload());
        } else {
            Swal.fire('ข้อผิดพลาด', data.message, 'error');
        }
    }).catch(e => Swal.fire('Error', 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้', 'error'));
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
