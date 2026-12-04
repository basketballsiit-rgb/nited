<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireRole('admin');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/executive_helper.php';

header('Content-Type: application/json');
ensureExecutiveTables($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
    exit;
}

$action = $_POST['action'] ?? '';
$valid_positions = getExecutivePositions();

try {
    if ($action === 'save_executive') {
        $id = !empty($_POST['id']) ? intval($_POST['id']) : 0;
        $position = trim($_POST['position'] ?? '');
        $executive_name = trim($_POST['executive_name'] ?? '');
        $user_id = !empty($_POST['user_id']) ? intval($_POST['user_id']) : null;
        $effective_date = trim($_POST['effective_date'] ?? '');
        $acting_title = (strpos($position, 'รองผู้อำนวยการ') !== false) ? trim($_POST['acting_title'] ?? '') : '';
        $is_acting = ($acting_title !== '') ? 1 : 0;
        $note = trim($_POST['note'] ?? '');
        $sync_user = isset($_POST['sync_user_position']) && $_POST['sync_user_position'] == '1';

        if (!in_array($position, $valid_positions)) {
            echo json_encode(['status' => 'error', 'message' => 'กรุณาเลือกตำแหน่งผู้บริหารให้ถูกต้อง']);
            exit;
        }
        if (empty($executive_name)) {
            echo json_encode(['status' => 'error', 'message' => 'กรุณาระบุชื่อ-สกุลผู้บริหาร']);
            exit;
        }
        if (empty($effective_date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $effective_date)) {
            echo json_encode(['status' => 'error', 'message' => 'กรุณาระบุวันที่มีผลบังคับใช้ให้ถูกต้อง']);
            exit;
        }

        if ($id > 0) {
            $stmt = $pdo->prepare("
                UPDATE executive_settings 
                SET position = ?, executive_name = ?, user_id = ?, effective_date = ?, is_acting = ?, acting_title = ?, note = ?
                WHERE id = ?
            ");
            $stmt->execute([$position, $executive_name, $user_id, $effective_date, $is_acting, $acting_title ?: null, $note, $id]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO executive_settings (position, executive_name, user_id, effective_date, is_acting, acting_title, note)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$position, $executive_name, $user_id, $effective_date, $is_acting, $acting_title ?: null, $note]);
        }

        // Sync linked user's role & position if requested and effective_date <= today
        if ($sync_user && $user_id && $effective_date <= date('Y-m-d')) {
            $stmt = $pdo->prepare("UPDATE users SET role = 'executive', position = ? WHERE id = ?");
            $stmt->execute([$position, $user_id]);
        }

        echo json_encode(['status' => 'success', 'message' => 'บันทึกข้อมูลผู้บริหารเรียบร้อยแล้ว']);
    } elseif ($action === 'delete_executive') {
        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'ไม่พบรหัสข้อมูล']);
            exit;
        }
        $stmt = $pdo->prepare("DELETE FROM executive_settings WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['status' => 'success', 'message' => 'ลบข้อมูลเรียบร้อยแล้ว']);
    } elseif ($action === 'save_permissions') {
        $perms = $_POST['perms'] ?? [];
        $stmt = $pdo->prepare("
            INSERT INTO executive_position_permissions 
                (position, can_view_dashboard, can_adhoc_supervision, can_evaluate, can_review_plans, can_evaluate_supervisors)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                can_view_dashboard = VALUES(can_view_dashboard),
                can_adhoc_supervision = VALUES(can_adhoc_supervision),
                can_evaluate = VALUES(can_evaluate),
                can_review_plans = VALUES(can_review_plans),
                can_evaluate_supervisors = VALUES(can_evaluate_supervisors)
        ");

        foreach ($valid_positions as $pos) {
            $p = $perms[$pos] ?? [];
            $can_view_dashboard = isset($p['can_view_dashboard']) ? 1 : 0;
            $can_adhoc_supervision = isset($p['can_adhoc_supervision']) ? 1 : 0;
            $can_evaluate = isset($p['can_evaluate']) ? 1 : 0;
            $can_review_plans = isset($p['can_review_plans']) ? 1 : 0;
            $can_evaluate_supervisors = isset($p['can_evaluate_supervisors']) ? 1 : 0;
            $stmt->execute([$pos, $can_view_dashboard, $can_adhoc_supervision, $can_evaluate, $can_review_plans, $can_evaluate_supervisors]);
        }

        echo json_encode(['status' => 'success', 'message' => 'บันทึกสิทธิ์การใช้งานตามตำแหน่งเรียบร้อยแล้ว']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Action ไม่ถูกต้อง']);
    }
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
}
?>
