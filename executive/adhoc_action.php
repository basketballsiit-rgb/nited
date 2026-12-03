<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if ($_SESSION['role'] !== 'executive') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/executive_helper.php';

header('Content-Type: application/json');

$stmt_pos = $pdo->prepare("SELECT position FROM users WHERE id = ?");
$stmt_pos->execute([$_SESSION['user_id']]);
$user_pos = $stmt_pos->fetchColumn() ?: ($_SESSION['position'] ?? '');
$exec_perms = getExecutivePositionPermissions($pdo, $user_pos);
if (empty($exec_perms['can_adhoc_supervision'])) {
    echo json_encode(['status' => 'error', 'message' => 'ตำแหน่งของท่านไม่ได้รับสิทธิ์ในการนิเทศแบบเร่งด่วน']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $executive_id = $_SESSION['user_id'];
    $year_id = intval($_POST['academic_year_id'] ?? 0);
    $teacher_id = intval($_POST['teacher_id'] ?? 0);
    $subject_code = trim($_POST['subject_code'] ?? '');
    $subject_name = trim($_POST['subject_name'] ?? '');
    $level = trim($_POST['level'] ?? '');

    if ($year_id == 0 || $teacher_id == 0 || empty($subject_code) || empty($subject_name) || empty($level)) {
        echo json_encode(['status' => 'error', 'message' => 'กรุณากรอกข้อมูลให้ครบถ้วน']);
        exit;
    }

    // Check if target is a supervisor when executive lacks can_evaluate_supervisors permission
    if (empty($exec_perms['can_evaluate_supervisors'])) {
        $stmt_role = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $stmt_role->execute([$teacher_id]);
        if ($stmt_role->fetchColumn() === 'supervisor') {
            echo json_encode(['status' => 'error', 'message' => 'ตำแหน่งของท่านไม่มีสิทธิ์ประเมินคณะกรรมการนิเทศ สามารถประเมินได้เฉพาะครูผู้สอนเท่านั้น']);
            exit;
        }
    }

    try {
        // Set scheduled_date to current time, and end_time to +1 hour
        $current_datetime = date('Y-m-d H:i:s');
        $end_datetime = date('Y-m-d H:i:s', strtotime('+1 hour'));

        $stmt = $pdo->prepare("
            INSERT INTO supervisions 
            (teacher_id, supervisor_id, academic_year_id, subject_code, subject_name, level, scheduled_date, end_time, status, is_urgent)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved', 1)
        ");
        $stmt->execute([
            $teacher_id, 
            $executive_id, 
            $year_id, 
            $subject_code, 
            $subject_name, 
            $level, 
            $current_datetime, 
            $end_datetime
        ]);

        $new_id = $pdo->lastInsertId();

        echo json_encode([
            'status' => 'success',
            'supervision_id' => $new_id
        ]);
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Database Error: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
}
?>
