<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if ($_SESSION['role'] !== 'teacher' && $_SESSION['role'] !== 'supervisor' && $_SESSION['role'] !== 'executive') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/executive_helper.php';
ensureExecutiveTables($pdo);
require_once __DIR__ . '/../includes/qa_report_helper.php';
ensureQa221Tables($pdo);
require_once __DIR__ . '/../includes/notification_helper.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check if POST data is empty but Content-Length is set (indicates post_max_size exceeded)
    if (empty($_POST) && empty($_FILES) && isset($_SERVER['CONTENT_LENGTH']) && $_SERVER['CONTENT_LENGTH'] > 0) {
        $postMax = ini_get('post_max_size');
        echo json_encode(['status' => 'error', 'message' => "ขนาดไฟล์ใหญ่เกินไป (เซิร์ฟเวอร์รองรับสูงสุด $postMax)"]);
        exit;
    }

    $action = $_POST['action'] ?? '';
    
    if ($action === 'submit_plan') {
        $teacher_id = $_SESSION['user_id'];
        $year_id = intval($_POST['academic_year_id'] ?? 0);
        $subject_code = trim($_POST['subject_code'] ?? '');
        $subject_name = trim($_POST['subject_name'] ?? '');
        $level = trim($_POST['level'] ?? '');

        if (empty($subject_name) || empty($subject_code) || empty($level)) {
            echo json_encode(['status' => 'error', 'message' => 'กรุณากรอกข้อมูลให้ครบถ้วน']);
            exit;
        }

        // Check for duplicates (1 subject per semester per teacher)
        $stmt = $pdo->prepare("SELECT id FROM lesson_plans WHERE teacher_id = ? AND academic_year_id = ? AND subject_code = ?");
        $stmt->execute([$teacher_id, $year_id, $subject_code]);
        if ($stmt->fetch()) {
            echo json_encode(['status' => 'error', 'message' => 'คุณได้ส่งแผนการจัดการเรียนรู้วิชานี้ในภาคเรียนนี้ไปแล้ว ไม่สามารถส่งซ้ำได้ (หากต้องการส่งใหม่ กรุณาลบของเดิมก่อน)']);
            exit;
        }

        // --- RANDOM ASSIGNMENT LOGIC (Load Balancing Document Reviews) ---
        $eligible_evaluators = [];

        if ($_SESSION['role'] === 'supervisor' || $_SESSION['role'] === 'executive') {
            // Supervisors / teaching executives evaluated by other executives with permission (never self)
            $stmt = $pdo->prepare("
                SELECT u.id, u.name FROM users u
                LEFT JOIN executive_position_permissions epp ON u.position = epp.position
                WHERE u.role = 'executive'
                  AND u.id != ?
                  AND COALESCE(epp.can_review_plans, 1) = 1
                  AND COALESCE(epp.can_evaluate_supervisors, 1) = 1
            ");
            $stmt->execute([$teacher_id]);
            $eligible_evaluators = $stmt->fetchAll();
            
            if (empty($eligible_evaluators)) {
                echo json_encode(['status' => 'error', 'message' => 'ไม่มีผู้ใช้งานระดับ "ผู้บริหาร" ที่มีสิทธิ์ประเมินคณะกรรมการนิเทศในระบบ กรุณาติดต่อผู้ดูแลระบบ']);
                exit;
            }
        } else {
            // CHECK FOR SHORT COURSE
            $stmt = $pdo->prepare("SELECT department, position FROM users WHERE id = ?");
            $stmt->execute([$teacher_id]);
            $teacher_info = $stmt->fetch();
            $is_short_course = (strpos($teacher_info['department'] ?? '', 'รายวิชาระยะสั้น') !== false || strpos($teacher_info['position'] ?? '', 'รายวิชาระยะสั้น') !== false);
            
            if ($is_short_course) {
                // Must be รองผู้อำนวยการฝ่ายวิชาการ ONLY
                $stmt = $pdo->query("SELECT id, name FROM users WHERE position LIKE '%รองผู้อำนวยการฝ่ายวิชาการ%'");
                $eligible_evaluators = $stmt->fetchAll();
                
                if (empty($eligible_evaluators)) {
                    // Fallback to executive if none specifically found with that position name
                    $stmt = $pdo->query("SELECT id, name FROM users WHERE role = 'executive'");
                    $eligible_evaluators = $stmt->fetchAll();
                }
            } else {
                // Regular Teachers evaluated by Supervisors (prioritize specialized/heads) or permitted Executives
                $stmt = $pdo->query("
                    SELECT u.id, u.name FROM users u
                    LEFT JOIN executive_position_permissions epp ON u.position = epp.position
                    WHERE u.role IN ('supervisor', 'executive')
                    AND (u.role != 'executive' OR COALESCE(epp.can_review_plans, 1) = 1)
                    AND (
                        u.academic_standing LIKE '%ชำนาญการพิเศษ%' 
                        OR u.position LIKE '%หัวหน้าสาขาวิชา%'
                        OR u.academic_standing = 'ชำนาญการพิเศษ'
                        OR u.position = 'หัวหน้าสาขาวิชา'
                        OR u.role = 'executive'
                    )
                ");
                $eligible_evaluators = $stmt->fetchAll();

                // Fallback
                if (empty($eligible_evaluators)) {
                    $stmt = $pdo->query("
                        SELECT u.id, u.name FROM users u
                        LEFT JOIN executive_position_permissions epp ON u.position = epp.position
                        WHERE u.role IN ('supervisor', 'executive')
                        AND (u.role != 'executive' OR COALESCE(epp.can_review_plans, 1) = 1)
                    ");
                    $eligible_evaluators = $stmt->fetchAll();
                }
            }

            if (empty($eligible_evaluators)) {
                echo json_encode(['status' => 'error', 'message' => 'ไม่มีผู้ใช้งานระดับ "กรรมการนิเทศ" หรือ "ผู้บริหาร" ในระบบเลย กรุณาติดต่อผู้ดูแลระบบ']);
                exit;
            }
        }

        // Load Balancing logic based on `lesson_plans` table
        $load_counts = [];
        foreach ($eligible_evaluators as $sup) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM lesson_plans WHERE reviewer_id = ? AND academic_year_id = ?");
            $stmt->execute([$sup['id'], $year_id]);
            $load_counts[$sup['id']] = $stmt->fetchColumn();
        }

        $min_load = min($load_counts);
        $candidates = array_filter($load_counts, function ($load) use ($min_load) {
            return $load == $min_load;
        });

        $candidate_ids = array_keys($candidates);
        $selected_reviewer_id = $candidate_ids[array_rand($candidate_ids)];

        // Get Name
        $selected_name = '';
        foreach ($eligible_evaluators as $sup) {
            if ($sup['id'] == $selected_reviewer_id) {
                $selected_name = $sup['name'];
                break;
            }
        }

        // Handle File Upload
        $lesson_plan_path = '';
        if (isset($_FILES['lesson_plan_file'])) {
            $error_code = $_FILES['lesson_plan_file']['error'];
            
            if ($error_code === UPLOAD_ERR_OK) {
                $upload_dir = __DIR__ . '/../uploads/full_lesson_plans/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                $file_extension = strtolower(pathinfo($_FILES['lesson_plan_file']['name'], PATHINFO_EXTENSION));
                
                // Basic security check on extension
                $allowed = ['pdf', 'doc', 'docx'];
                if (!in_array($file_extension, $allowed)) {
                    echo json_encode(['status' => 'error', 'message' => 'ประเภทไฟล์ไม่รองรับ อนุญาตเฉพาะ PDF หรือ Word เท่านั้น']);
                    exit;
                }

                $new_filename = 'fullplan_' . time() . '_' . rand(1000, 9999) . '.' . $file_extension;
                $destination = $upload_dir . $new_filename;
                
                if (move_uploaded_file($_FILES['lesson_plan_file']['tmp_name'], $destination)) {
                    $lesson_plan_path = 'uploads/full_lesson_plans/' . $new_filename;
                } else {
                    $err = error_get_last();
                    echo json_encode(['status' => 'error', 'message' => 'ไม่สามารถบันทึกไฟล์ได้: ' . ($err['message'] ?? 'Unknown Error') . ' (Path: ' . $destination . ')']);
                    exit;
                }
            } elseif ($error_code === UPLOAD_ERR_INI_SIZE || $error_code === UPLOAD_ERR_FORM_SIZE) {
                $maxSize = ini_get('upload_max_filesize');
                echo json_encode(['status' => 'error', 'message' => "ไฟล์มีขนาดใหญ่เกินไป (เซิร์ฟเวอร์รองรับสูงสุด $maxSize)"]);
                exit;
            } elseif ($error_code === UPLOAD_ERR_NO_FILE) {
                echo json_encode(['status' => 'error', 'message' => 'กรุณาแนบไฟล์แผนการสอน']);
                exit;
            } else {
                echo json_encode(['status' => 'error', 'message' => 'เกิดข้อผิดพลาดในการอัปโหลดไฟล์ (Error Code: ' . $error_code . ')']);
                exit;
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'ไม่พบข้อมูลไฟล์ที่อัปโหลด']);
            exit;
        }

        // Insert into DB
        try {
            $stmt = $pdo->prepare("
                INSERT INTO lesson_plans (teacher_id, reviewer_id, academic_year_id, subject_code, subject_name, level, file_path, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
            ");
            $stmt->execute([$teacher_id, $selected_reviewer_id, $year_id, $subject_code, $subject_name, $level, $lesson_plan_path]);

            // Notify reviewer
            $teacher_name = $_SESSION['name'];
            $title = "มีแผนการสอนใหม่รอการตรวจ";
            $message = "คุณ {$teacher_name} ได้ส่งแผนการสอนเต็มเล่มวิชา {$subject_name} กรุณาตรวจสอบ";
            $link = "/nited/supervisor/lesson_plans_review.php";
            addNotification($pdo, $selected_reviewer_id, $title, $message, $link);

            echo json_encode([
                'status' => 'success',
                'assigned_reviewer' => $selected_name
            ]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => 'Database Error: ' . $e->getMessage()]);
        }
    } elseif ($action === 'save_teaching_load') {
        $teacher_id = $_SESSION['user_id'];
        $year_id = intval($_POST['academic_year_id'] ?? 0);
        $total_subjects = intval($_POST['total_subjects'] ?? 0);
        $has_other = array_key_exists('other_subjects', $_POST);
        $other_subjects = $has_other ? trim((string)$_POST['other_subjects']) : null;

        if ($year_id <= 0 || $total_subjects <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'กรุณาระบุจำนวนรายวิชาที่ทำการสอนให้ถูกต้อง (มากกว่า 0)']);
            exit;
        }

        try {
            if ($has_other) {
                $stmt = $pdo->prepare("
                    INSERT INTO teacher_teaching_loads (teacher_id, academic_year_id, total_subjects, other_subjects)
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE total_subjects = VALUES(total_subjects), other_subjects = VALUES(other_subjects)
                ");
                $stmt->execute([$teacher_id, $year_id, $total_subjects, $other_subjects]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO teacher_teaching_loads (teacher_id, academic_year_id, total_subjects)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE total_subjects = VALUES(total_subjects)
                ");
                $stmt->execute([$teacher_id, $year_id, $total_subjects]);
            }
            echo json_encode(['status' => 'success']);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => 'Database Error: ' . $e->getMessage()]);
        }
    } elseif ($action === 'delete_plan') {
        $id = intval($_POST['id'] ?? 0);
        $teacher_id = $_SESSION['user_id'];

        if (!$id) {
            echo json_encode(['status' => 'error', 'message' => 'ไม่พบข้อมูลที่ต้องการลบ']);
            exit;
        }

        try {
            // Check ownership and status
            $stmt = $pdo->prepare("SELECT file_path, status FROM lesson_plans WHERE id = ? AND teacher_id = ?");
            $stmt->execute([$id, $teacher_id]);
            $plan = $stmt->fetch();

            if (!$plan) {
                echo json_encode(['status' => 'error', 'message' => 'ไม่มีสิทธิ์ลบข้อมูลนี้ หรือไม่พบข้อมูล']);
                exit;
            }

            if ($plan['status'] === 'approved') {
                echo json_encode(['status' => 'error', 'message' => 'ไม่สามารถลบแผนการสอนที่ผ่านการประเมินแล้วได้']);
                exit;
            }

            // Delete file if exists
            if (!empty($plan['file_path'])) {
                $file_absolute_path = __DIR__ . '/../' . $plan['file_path'];
                if (file_exists($file_absolute_path)) {
                    unlink($file_absolute_path);
                }
            }

            // Delete record
            $stmt = $pdo->prepare("DELETE FROM lesson_plans WHERE id = ?");
            $stmt->execute([$id]);

            echo json_encode(['status' => 'success', 'message' => 'ลบข้อมูลสำเร็จ']);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => 'Database Error: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
}
?>
