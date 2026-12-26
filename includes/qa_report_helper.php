<?php
// includes/qa_report_helper.php

/**
 * Official 5 processes for QA indicator 2.2.1 (2569 Manual, page 181).
 */
function getQa221Processes() {
    return [
        1 => [
            'no' => 1,
            'label' => 'กระบวนการที่ 1',
            'short' => 'วิเคราะห์หลักสูตรเพื่อกำหนดหน่วยการเรียนรู้',
            'full' => 'ครูผู้สอนวิเคราะห์หลักสูตรรายวิชาเพื่อกำหนดหน่วยการเรียนรู้',
        ],
        2 => [
            'no' => 2,
            'label' => 'กระบวนการที่ 2',
            'short' => 'บูรณาการคุณธรรม จริยธรรม ค่านิยมฯ',
            'full' => 'แผนการจัดการเรียนรู้มีการบูรณาการคุณธรรม จริยธรรม ค่านิยม คุณลักษณะที่พึงประสงค์',
        ],
        3 => [
            'no' => 3,
            'label' => 'กระบวนการที่ 3',
            'short' => 'รูปแบบและกิจกรรมการเรียนรู้ที่หลากหลาย',
            'full' => 'แผนการจัดการเรียนรู้มีการกำหนดรูปแบบการเรียนรู้และกิจกรรมการจัดการเรียนรู้ที่หลากหลาย เช่น PjBL, Active Learning, STEM Education, Work Based Learning, Block Course เป็นต้น',
        ],
        4 => [
            'no' => 4,
            'label' => 'กระบวนการที่ 4',
            'short' => 'สื่อ เครื่องมือ อุปกรณ์ และเทคโนโลยี',
            'full' => 'แผนการจัดการเรียนรู้กำหนดการใช้สื่อ เครื่องมือ อุปกรณ์ และเทคโนโลยีการจัดการเรียนรู้ที่เหมาะสม และนำมาใช้ในการจัดการเรียนการสอน',
        ],
        5 => [
            'no' => 5,
            'label' => 'กระบวนการที่ 5',
            'short' => 'วัดและประเมินผลตามสภาพจริงหลากหลาย',
            'full' => 'แผนการจัดการเรียนรู้กำหนดแนวทางการวัดและประเมินผลตามสภาพจริง ด้วยวิธีการที่หลากหลาย',
        ],
    ];
}

/**
 * Ensure DB tables/columns required for QA 2.2.1 exist.
 */
function ensureQa221Tables($pdo) {
    static $checked = false;
    if ($checked || !$pdo) return;
    $checked = true;

    // 1. Add qa_process_no to lp_criteria_items if missing
    $col = $pdo->query("SHOW COLUMNS FROM lp_criteria_items LIKE 'qa_process_no'")->fetch();
    if (!$col) {
        $pdo->exec("ALTER TABLE lp_criteria_items ADD COLUMN qa_process_no TINYINT NULL DEFAULT NULL AFTER is_optional");
    }

    // 2. Teacher teaching load per academic year (total subjects taught)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS teacher_teaching_loads (
            id INT AUTO_INCREMENT PRIMARY KEY,
            teacher_id INT NOT NULL,
            academic_year_id INT NOT NULL,
            total_subjects INT NOT NULL DEFAULT 0,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_teacher_year (teacher_id, academic_year_id),
            INDEX idx_year (academic_year_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 3. Report settings (college name, curriculum head, school target %)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS qa_report_settings (
            setting_key VARCHAR(100) PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Seed defaults if missing
    $defaults = [
        'college_name' => 'วิทยาลัยสารพัดช่างน่าน',
        'curriculum_head_name' => '',
        'school_target_percent' => '80',
    ];
    $stmt = $pdo->prepare("INSERT IGNORE INTO qa_report_settings (setting_key, setting_value) VALUES (?, ?)");
    foreach ($defaults as $k => $v) {
        $stmt->execute([$k, $v]);
    }

    // 4. Department heads table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS qa_department_heads (
            department VARCHAR(150) PRIMARY KEY,
            head_name VARCHAR(200) NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
}

function getQaReportSettings($pdo) {
    ensureQa221Tables($pdo);
    $settings = [
        'college_name' => 'วิทยาลัยสารพัดช่างน่าน',
        'curriculum_head_name' => '',
        'school_target_percent' => '80',
    ];
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM qa_report_settings");
    while ($row = $stmt->fetch()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    return $settings;
}

function getQaDepartmentHeads($pdo) {
    ensureQa221Tables($pdo);
    $heads = [];
    $stmt = $pdo->query("SELECT department, head_name FROM qa_department_heads");
    while ($row = $stmt->fetch()) {
        $heads[$row['department']] = $row['head_name'];
    }
    return $heads;
}

/**
 * Compute QA 2.2.1 data for an academic year (and optional department filter).
 */
function computeQa221Data($pdo, $academic_year_id, $department_filter = '') {
    ensureQa221Tables($pdo);

    // 1. Load criteria items & map to optional sections + qa_process_no
    $items = $pdo->query("SELECT * FROM lp_criteria_items ORDER BY category_id ASC, order_idx ASC, id ASC")->fetchAll();
    $process_items = [1 => [], 2 => [], 3 => [], 4 => [], 5 => []];
    $item_optional_parent = [];

    $current_opt_header_by_cat = [];
    foreach ($items as $it) {
        $cid = $it['category_id'];
        if (!empty($it['is_header'])) {
            if (!empty($it['is_optional'])) {
                $current_opt_header_by_cat[$cid] = (int)$it['id'];
            } else {
                $current_opt_header_by_cat[$cid] = null;
            }
            continue;
        }
        $opt_parent = $current_opt_header_by_cat[$cid] ?? null;
        $item_optional_parent[$it['id']] = $opt_parent;

        $pno = isset($it['qa_process_no']) ? (int)$it['qa_process_no'] : 0;
        if ($pno >= 1 && $pno <= 5) {
            $process_items[$pno][] = $it;
        }
    }

    $mapped_counts = [];
    $unmapped_processes = [];
    for ($p = 1; $p <= 5; $p++) {
        $mapped_counts[$p] = count($process_items[$p]);
        if ($mapped_counts[$p] === 0) {
            $unmapped_processes[] = $p;
        }
    }

    // 2. Load teachers & supervisors (all teaching staff)
    $sql_users = "SELECT id, name, department, role FROM users WHERE role IN ('teacher', 'supervisor')";
    $params_users = [];
    if ($department_filter !== '') {
        $sql_users .= " AND department = ?";
        $params_users[] = $department_filter;
    }
    $sql_users .= " ORDER BY COALESCE(NULLIF(department, ''), 'ไม่ระบุสาขาวิชา') ASC, name ASC";
    $stmt_u = $pdo->prepare($sql_users);
    $stmt_u->execute($params_users);
    $teachers = $stmt_u->fetchAll();

    // 3. Load teaching loads for academic_year_id
    $loads = [];
    $stmt_l = $pdo->prepare("SELECT teacher_id, total_subjects FROM teacher_teaching_loads WHERE academic_year_id = ?");
    $stmt_l->execute([$academic_year_id]);
    while ($row = $stmt_l->fetch()) {
        $loads[$row['teacher_id']] = (int)$row['total_subjects'];
    }

    // 4. Load lesson plans for academic_year_id
    $stmt_lp = $pdo->prepare("
        SELECT lp.*
        FROM lesson_plans lp
        WHERE lp.academic_year_id = ?
        ORDER BY lp.subject_code ASC, lp.id ASC
    ");
    $stmt_lp->execute([$academic_year_id]);
    $plans = $stmt_lp->fetchAll();

    $plan_ids = array_column($plans, 'id');
    $results_by_plan = [];
    if (!empty($plan_ids)) {
        $in = implode(',', array_fill(0, count($plan_ids), '?'));
        $stmt_r = $pdo->prepare("SELECT lesson_plan_id, criteria_item_id, score FROM lesson_plan_results WHERE lesson_plan_id IN ($in)");
        $stmt_r->execute($plan_ids);
        while ($r = $stmt_r->fetch()) {
            $results_by_plan[$r['lesson_plan_id']][$r['criteria_item_id']] = (float)$r['score'];
        }
    }

    // Index plans by teacher_id
    $plans_by_teacher = [];
    foreach ($plans as $plan) {
        $pid = $plan['id'];
        $opt_sections = [];
        if (!empty($plan['optional_sections'])) {
            $decoded = json_decode($plan['optional_sections'], true);
            if (is_array($decoded)) {
                $opt_sections = $decoded;
            }
        }
        $plan_scores = $results_by_plan[$pid] ?? [];
        $is_approved = ($plan['status'] === 'approved');

        $proc_pass = [1 => false, 2 => false, 3 => false, 4 => false, 5 => false];
        if ($is_approved) {
            for ($p = 1; $p <= 5; $p++) {
                if (empty($process_items[$p])) {
                    // Fallback when process is not yet mapped to any criteria item
                    $proc_pass[$p] = true;
                } else {
                    $sum_score = 0.0;
                    $sum_max = 0.0;
                    foreach ($process_items[$p] as $it) {
                        $opt_parent = $item_optional_parent[$it['id']] ?? null;
                        if ($opt_parent !== null && isset($opt_sections[$opt_parent]) && $opt_sections[$opt_parent] === 'no') {
                            continue;
                        }
                        $max_s = (float)$it['max_score'];
                        if ($max_s <= 0) continue;
                        $sum_max += $max_s;
                        $sum_score += isset($plan_scores[$it['id']]) ? (float)$plan_scores[$it['id']] : 0.0;
                    }
                    if ($sum_max <= 0) {
                        $proc_pass[$p] = true;
                    } else {
                        $proc_pass[$p] = (($sum_score / $sum_max) >= 0.5);
                    }
                }
            }
        }

        $plan['is_approved'] = $is_approved;
        $plan['processes'] = $proc_pass;
        $plans_by_teacher[$plan['teacher_id']][] = $plan;
    }

    // 5. Assemble per-department & college summary
    $departments = [];
    $college_total_teachers = 0;
    $college_qualified_teachers = 0;

    foreach ($teachers as $t) {
        $dept_name = trim((string)($t['department'] ?? ''));
        if ($dept_name === '') {
            $dept_name = 'ไม่ระบุสาขาวิชา';
        }
        if (!isset($departments[$dept_name])) {
            $departments[$dept_name] = [
                'department' => $dept_name,
                'teachers' => [],
                'total_teachers' => 0,
                'qualified_teachers' => 0,
                'total_subjects_sum' => 0,
                'approved_subjects_sum' => 0,
                'percent_teachers' => 0.0,
                'percent_subjects' => 0.0,
            ];
        }

        $t_plans = $plans_by_teacher[$t['id']] ?? [];
        $submitted_count = count($t_plans);
        $approved_count = 0;
        foreach ($t_plans as $tp) {
            if ($tp['is_approved']) {
                $approved_count++;
            }
        }

        $configured_subjects = $loads[$t['id']] ?? 0;
        $total_subjects = $configured_subjects > 0 ? $configured_subjects : $submitted_count;
        // If teacher submitted more plans than configured, use max so percent doesn't exceed 100%
        if ($approved_count > $total_subjects) {
            $total_subjects = $approved_count;
        }

        $percent = $total_subjects > 0 ? round(($approved_count / $total_subjects) * 100, 2) : 0.0;
        $is_qualified = ($total_subjects > 0 && $approved_count >= $total_subjects);

        $departments[$dept_name]['teachers'][] = [
            'id' => $t['id'],
            'name' => $t['name'],
            'department' => $dept_name,
            'configured_subjects' => $configured_subjects,
            'total_subjects' => $total_subjects,
            'submitted_count' => $submitted_count,
            'approved_count' => $approved_count,
            'percent' => $percent,
            'is_qualified' => $is_qualified,
            'plans' => $t_plans,
        ];

        $departments[$dept_name]['total_teachers']++;
        if ($is_qualified) {
            $departments[$dept_name]['qualified_teachers']++;
            $college_qualified_teachers++;
        }
        $departments[$dept_name]['total_subjects_sum'] += $total_subjects;
        $departments[$dept_name]['approved_subjects_sum'] += $approved_count;
        $college_total_teachers++;
    }

    foreach ($departments as $dname => &$ddata) {
        $ddata['percent_teachers'] = $ddata['total_teachers'] > 0
            ? round(($ddata['qualified_teachers'] / $ddata['total_teachers']) * 100, 2)
            : 0.0;
        $ddata['percent_subjects'] = $ddata['total_subjects_sum'] > 0
            ? round(($ddata['approved_subjects_sum'] / $ddata['total_subjects_sum']) * 100, 2)
            : 0.0;
    }
    unset($ddata);

    $college_percent = $college_total_teachers > 0
        ? round(($college_qualified_teachers / $college_total_teachers) * 100, 2)
        : 0.0;

    return [
        'departments' => $departments,
        'college' => [
            'total_teachers' => $college_total_teachers,
            'qualified_teachers' => $college_qualified_teachers,
            'percent' => $college_percent,
        ],
        'mapped_counts' => $mapped_counts,
        'unmapped_processes' => $unmapped_processes,
    ];
}

/**
 * Format Thai date (e.g., 26 ธันวาคม 2569)
 */
function formatThaiDateFull($dateStr = '') {
    $ts = empty($dateStr) ? time() : strtotime($dateStr);
    $months = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม'
    ];
    $d = (int)date('j', $ts);
    $m = $months[(int)date('n', $ts)] ?? '';
    $y = (int)date('Y', $ts) + 543;
    return "{$d} {$m} {$y}";
}
?>
