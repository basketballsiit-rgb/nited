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

    // 1b. Add checked_subitems to lesson_plan_results if missing (stores JSON array of checked sub-item indices)
    $col_sub = $pdo->query("SHOW COLUMNS FROM lesson_plan_results LIKE 'checked_subitems'")->fetch();
    if (!$col_sub) {
        $pdo->exec("ALTER TABLE lesson_plan_results ADD COLUMN checked_subitems TEXT NULL AFTER comment");
    }

    // 1c. Add QA 2.2.4 (teaching methods) & 2.2.5 (classroom management aspects) columns to supervisions if missing
    $col_tm = $pdo->query("SHOW COLUMNS FROM supervisions LIKE 'qa_teaching_methods'")->fetch();
    if (!$col_tm) {
        $pdo->exec("ALTER TABLE supervisions ADD COLUMN qa_teaching_methods TEXT NULL");
    }
    $col_cm = $pdo->query("SHOW COLUMNS FROM supervisions LIKE 'qa_classroom_aspects'")->fetch();
    if (!$col_cm) {
        $pdo->exec("ALTER TABLE supervisions ADD COLUMN qa_classroom_aspects TEXT NULL");
    }

    // 2. Teacher teaching load per academic year (total subjects taught)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS teacher_teaching_loads (
            id INT AUTO_INCREMENT PRIMARY KEY,
            teacher_id INT NOT NULL,
            academic_year_id INT NOT NULL,
            total_subjects INT NOT NULL DEFAULT 0,
            other_subjects TEXT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_teacher_year (teacher_id, academic_year_id),
            INDEX idx_year (academic_year_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Ensure other_subjects column exists for existing installations
    $col_other = $pdo->query("SHOW COLUMNS FROM teacher_teaching_loads LIKE 'other_subjects'")->fetch();
    if (!$col_other) {
        $pdo->exec("ALTER TABLE teacher_teaching_loads ADD COLUMN other_subjects TEXT NULL AFTER total_subjects");
    }

    // 3. Report settings (college name, curriculum head, school target %, policy mode)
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
        'policy_mode' => 'per_subject', // 'per_subject' or 'one_plan_covers_all'
        'policy_mode_222' => 'per_subject', // 'per_subject' or 'one_sup_covers_all'
        'policy_mode_224' => 'per_subject',
        'policy_mode_225' => 'per_subject',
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

    // 5. Install official 2567 (120-point, 5-level) rubric once if not installed yet
    $rubric_2567 = $pdo->query("SELECT setting_value FROM qa_report_settings WHERE setting_key = 'lp_rubric_2567_installed'")->fetchColumn();
    if ($rubric_2567 !== '1') {
        installRubric2567($pdo);
        $pdo->prepare("INSERT INTO qa_report_settings (setting_key, setting_value) VALUES ('lp_rubric_2567_installed', '1') ON DUPLICATE KEY UPDATE setting_value = '1'")->execute();
        $pdo->prepare("INSERT INTO qa_report_settings (setting_key, setting_value) VALUES ('qa_221_missing_seeded', '1') ON DUPLICATE KEY UPDATE setting_value = '1'")->execute();
    }

    // 6. One-time backfill for Term 1/2569 completed supervisions:
    //    2.2.4 teaching methods = [1,2,3,4], 2.2.5 classroom aspects = [1,2,3,4,5] (only where currently NULL/empty)
    $bf_flag = $pdo->query("SELECT setting_value FROM qa_report_settings WHERE setting_key = 'qa_phase3_backfill_1_2569'")->fetchColumn();
    if ($bf_flag !== '1') {
        $stmt_y = $pdo->query("SELECT id FROM academic_years WHERE CAST(term AS CHAR) = '1' AND CAST(year AS CHAR) = '2569'");
        $y_ids = $stmt_y->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($y_ids)) {
            $in = implode(',', array_map('intval', $y_ids));
            $pdo->exec("
                UPDATE supervisions
                SET qa_teaching_methods = '[1,2,3,4]'
                WHERE academic_year_id IN ($in)
                  AND status = 'completed'
                  AND (qa_teaching_methods IS NULL OR TRIM(qa_teaching_methods) = '')
            ");
            $pdo->exec("
                UPDATE supervisions
                SET qa_classroom_aspects = '[1,2,3,4,5]'
                WHERE academic_year_id IN ($in)
                  AND status = 'completed'
                  AND (qa_classroom_aspects IS NULL OR TRIM(qa_classroom_aspects) = '')
            ");
        }
        $pdo->prepare("INSERT INTO qa_report_settings (setting_key, setting_value) VALUES ('qa_phase3_backfill_1_2569', '1') ON DUPLICATE KEY UPDATE setting_value = '1'")->execute();
    }
}

/**
 * Quality level translation for 2567 Lesson Plan Rubric (120 points).
 */
function getQualityLevel2567($percent) {
    if ($percent >= 80) return 'ดีเยี่ยม';
    if ($percent >= 70) return 'ดีมาก';
    if ($percent >= 60) return 'ดี';
    if ($percent >= 50) return 'พอใช้';
    return 'ควรปรับปรุง';
}

/**
 * Replace lp_criteria_categories and lp_criteria_items with the official
 * ปวช./ปวส. พ.ศ. 2567 120-point (5-level) rubric, pre-mapped to QA 2.2.1 processes 1-5.
 */
function installRubric2567($pdo) {
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
    $pdo->exec("DELETE FROM lesson_plan_results");
    $pdo->exec("DELETE FROM lp_criteria_items");
    $pdo->exec("DELETE FROM lp_criteria_categories");
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

    $ins_cat = $pdo->prepare("INSERT INTO lp_criteria_categories (title, order_idx) VALUES (?, ?)");
    $ins_item = $pdo->prepare("
        INSERT INTO lp_criteria_items (category_id, is_header, is_optional, qa_process_no, description, indicator, max_score, order_idx)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    // ==================== ส่วนที่ 1: ส่วนหน้า (25 คะแนน) ====================
    $ins_cat->execute(['ส่วนที่ 1 ส่วนหน้า (25 คะแนน)', 1]);
    $cat1 = (int)$pdo->lastInsertId();
    $o = 1;

    $ins_item->execute([
        $cat1, 0, 0, 1,
        "1. ลักษณะรายวิชา (1.1 รหัสวิชา, 1.2 ชื่อวิชา, 1.3 ท.ป.น., 1.4 มาตรฐานอาชีพ (ถ้ามี), 1.5 ผลลัพธ์การเรียนรู้ฯ, 1.6 จุดประสงค์รายวิชา, 1.7 สมรรถนะรายวิชา, 1.8 คำอธิบายรายวิชา)",
        "ถูกต้องและตรงตามหลักสูตรกำหนด",
        5, $o++
    ]);

    $ins_item->execute([$cat1, 1, 1, null, "2. มาตรฐานอาชีพ (กรณีอ้างอิงมาตรฐานอาชีพ)", "", 0, $o++]);
    $ins_item->execute([
        $cat1, 0, 0, 1,
        "2.1 สถาบันคุณวุฒิวิชาชีพ (UoC, คำอธิบาย, EoC, เกณฑ์การปฏิบัติงาน PC, วิธีประเมิน) / 2.2 กรมพัฒนาฝีมือแรงงาน และอื่น ๆ",
        "- เชื่อมโยงหน่วยการเรียนรู้กับมาตรฐานอาชีพ ถูกต้องและตรงตามมาตรฐานกำหนด\n- รายละเอียดมาตรฐานอาชีพครบถ้วนตามหลักสูตร (รายวิชา/ความรู้/ทักษะ/เจตคติ/อื่นๆ)",
        5, $o++
    ]);

    $ins_item->execute([$cat1, 1, 0, null, "3. วิเคราะห์หน่วยการเรียนรู้", "", 0, $o++]);
    $ins_item->execute([
        $cat1, 0, 0, 1,
        "3.1 งานหลัก / 3.2 งานย่อย-หน่วยสมรรถนะ (UoC) / 3.3 สมรรถนะประจำหน่วย (ความรู้ ทักษะ คุณลักษณะฯ ประยุกต์ใช้) / 3.4 สมรรถนะย่อย",
        "1) กำหนดงานหลักสอดคล้องกับผลลัพธ์การเรียนรู้รายวิชา จุดประสงค์ สมรรถนะ และคำอธิบายรายวิชา\n2) กำหนดงานย่อย/หน่วยสมรรถนะ (UoC) สอดคล้องกับงานหลัก\n3) เขียนสมรรถนะประจำหน่วยถูกต้องและตรงตามหลักการ\n4) กำหนดด้านความรู้/ทักษะที่จำเป็นในงานสอดคล้องกับสมรรถนะย่อย",
        5, $o++
    ]);

    $ins_item->execute([$cat1, 1, 1, null, "4. ตารางวิเคราะห์พฤติกรรมการเรียนรู้ (แบบที่ 1) * [เลือกประเมินข้อ 4 หรือ 5 เพียงข้อเดียว]", "", 0, $o++]);
    $ins_item->execute([
        $cat1, 0, 0, 1,
        "4.1 กำหนดรายการความรู้ / 4.2 กำหนดรายการทักษะ / 4.3 กำหนดความสามารถที่คาดหวัง (พุทธิพิสัย ทักษะพิสัย จิตพิสัย ประยุกต์ใช้ ลำดับความสำคัญ)",
        "1) ถูกต้องและตรงตามหน่วยการเรียนรู้ (UoC) รายการความรู้และทักษะ\n2) กำหนดความสามารถที่คาดหวังของแต่ละหน่วยสอดคล้องกับจุดประสงค์เชิงพฤติกรรมรายหน่วย\n3) เรียงตามความสำคัญ (คะแนนมาก สำคัญมาก)",
        5, $o++
    ]);

    $ins_item->execute([$cat1, 1, 1, null, "5. ตารางวิเคราะห์พฤติกรรมการเรียนรู้ (แบบที่ 2) * [เลือกประเมินข้อ 4 หรือ 5 เพียงข้อเดียว]", "", 0, $o++]);
    $ins_item->execute([
        $cat1, 0, 0, 1,
        "5.1 กำหนดความสามารถที่คาดหวัง (พุทธิพิสัย ทักษะพิสัย จิตพิสัย ประยุกต์ใช้) / 5.2 จำนวนชั่วโมง ท/ป (รายหน่วย) / 5.3 รวมทั้งรายวิชา",
        "1) กำหนดความสามารถที่คาดหวังสอดคล้องครบทั้งด้านพุทธิพิสัย ทักษะพิสัย จิตพิสัย และการประยุกต์ใช้\n2) ผลรวมของ ท/ป ตรงตามสัปดาห์ที่จัดการเรียนและระดับความสำคัญ\n3) คะแนนรวมต้องได้ 100 คะแนน",
        5, $o++
    ]);

    $ins_item->execute([$cat1, 1, 0, null, "6. การกำหนดตารางหน่วยการเรียนรู้", "", 0, $o++]);
    $ins_item->execute([
        $cat1, 0, 0, 1,
        "6.1 หน่วยการเรียนรู้ / 6.2 เวลาเรียน (ชม.) / 6.3 ผลลัพธ์การเรียนรู้ / 6.4 เวลาเรียนรวม",
        "1) หน่วยการเรียนรู้เท่ากับตารางวิเคราะห์หลักสูตร\n2) เวลาเรียนตามสัปดาห์มีความสัมพันธ์กับชั่วโมง ท/ป ต่อสัปดาห์ที่กำหนดไว้ในหลักสูตร\n3) ผลรวมเวลาเรียนทั้งหมดสอดคล้องกับ ปวช. 18 สัปดาห์ / ปวส. 15 สัปดาห์",
        5, $o++
    ]);

    // ==================== ส่วนที่ 2: แผนการจัดการเรียนรู้ (80 คะแนน) ====================
    $ins_cat->execute(['ส่วนที่ 2 แผนการจัดการเรียนรู้ (80 คะแนน)', 2]);
    $cat2 = (int)$pdo->lastInsertId();
    $o = 1;

    $ins_item->execute([
        $cat2, 0, 0, 1,
        "1. ผลลัพธ์การเรียนรู้ระดับหน่วยการเรียน / 2. อ้างอิงมาตรฐานฯ (ถ้ามี)",
        "1) กำหนดรายละเอียดเรียนจบหน่วยนี้แล้วสามารถทำอะไรได้\n2) ถูกต้องและตรงตามหลักสูตรกำหนด",
        5, $o++
    ]);
    $ins_item->execute([
        $cat2, 0, 0, 1,
        "3. สมรรถนะประจำหน่วย (3.1 ด้านความรู้ / 3.2 ด้านการปฏิบัติงาน)",
        "1) รูปแบบการเขียน \"กริยา + กรรม + เงื่อนไข\"\n2) ปวช. แสดงความรู้ / ปวส. ประมวลความรู้\n3) ถูกต้องและครอบคลุม",
        5, $o++
    ]);
    $ins_item->execute([
        $cat2, 0, 0, 2,
        "4. จุดประสงค์เชิงพฤติกรรม (4.1 ด้านพุทธิพิสัย / 4.2 ด้านทักษะพิสัย / 4.3 ด้านจิตพิสัย-บูรณาการคุณธรรม จริยธรรม ค่านิยมฯ / 4.4 ด้านประยุกต์ใช้)",
        "1) รูปแบบการเขียน \"พฤติกรรม + เงื่อนไข/เนื้อหา + เกณฑ์\" ถูกต้องและครบตามตารางวิเคราะห์หลักสูตร\n2) มีการบูรณาการคุณธรรม จริยธรรม ค่านิยม และคุณลักษณะที่พึงประสงค์ (ด้านจิตพิสัย)",
        5, $o++
    ]);
    $ins_item->execute([
        $cat2, 0, 0, 1,
        "5. สาระการเรียนรู้",
        "เขียนเนื้อหาทั้งหมด หรือเขียนเฉพาะหัวข้อ ได้เนื้อหาครบถ้วนตามจุดประสงค์ สมรรถนะ และผลลัพธ์การเรียนรู้รายหน่วยการเรียนรู้",
        5, $o++
    ]);

    $ins_item->execute([$cat2, 1, 0, null, "6. กิจกรรมการเรียนรู้", "", 0, $o++]);
    $ins_item->execute([
        $cat2, 0, 0, 3,
        "6.1 ความเป็นระบบและขั้นตอนของกิจกรรมการเรียนรู้",
        "1) เขียนกิจกรรมการเรียนรู้อย่างเป็นระบบ มีขั้นตอนและรายละเอียดชัดเจน",
        5, $o++
    ]);
    $ins_item->execute([
        $cat2, 0, 0, 3,
        "6.2 กิจกรรมการเรียนรู้แบบเน้นผู้เรียนเป็นสำคัญและหลากหลาย",
        "2) จัดกิจกรรมการเรียนรู้แบบเน้นผู้เรียนเป็นสำคัญด้วยรูปแบบที่หลากหลาย (เช่น Active Learning, PjBL, STEM Education, Work Based Learning, Block Course) โดยผู้เรียนเป็นผู้กระทำและได้ปฏิบัติจริง",
        5, $o++
    ]);
    $ins_item->execute([
        $cat2, 0, 0, 3,
        "6.3 กิจกรรมการเรียนรู้ตอบสนองจุดประสงค์การเรียนรู้",
        "3) กิจกรรมการเรียนรู้สามารถตอบสนองจุดประสงค์การเรียนรู้ประจำหน่วยได้ครบถ้วน",
        5, $o++
    ]);
    $ins_item->execute([
        $cat2, 0, 0, 3,
        "6.4 กิจกรรมการเรียนรู้ตอบสนองผลลัพธ์การเรียนรู้",
        "4) กิจกรรมการเรียนรู้สามารถตอบสนองผลลัพธ์การเรียนรู้ประจำหน่วย",
        5, $o++
    ]);

    $ins_item->execute([
        $cat2, 0, 0, 4,
        "7. สื่อ เครื่องมือ อุปกรณ์ เทคโนโลยี และแหล่งเรียนรู้",
        "1) สัมพันธ์กับเนื้อหาและกำหนดการใช้สื่อ เครื่องมือ อุปกรณ์ และเทคโนโลยีที่เหมาะสม\n2) ผู้เรียนเข้าถึงได้ง่ายและมีส่วนสร้างเสริมความคิดสร้างสรรค์ของผู้เรียน",
        5, $o++
    ]);
    $ins_item->execute([
        $cat2, 0, 0, 5,
        "8. หลักฐานการเรียนรู้",
        "1) เขียนแสดงหลักฐานความรู้ที่เกิดจากกิจกรรมการเรียนรู้ได้ถูกต้องครบถ้วน\n2) เขียนแสดงหลักฐานการปฏิบัติงานสอดคล้องกับจุดประสงค์ สมรรถนะ และผลลัพธ์การเรียนรู้ประจำหน่วย",
        5, $o++
    ]);

    $ins_item->execute([$cat2, 1, 0, null, "9. การวัดและประเมินผลการเรียนรู้", "", 0, $o++]);
    $ins_item->execute([
        $cat2, 0, 0, 5,
        "9.1 การกำหนดเกณฑ์การปฏิบัติงาน",
        "1) กำหนดเกณฑ์การปฏิบัติงานที่ผู้เรียนบรรลุตามจุดประสงค์การเรียนรู้ สมรรถนะ ผลลัพธ์การเรียนรู้ประจำหน่วยที่ชัดเจน",
        5, $o++
    ]);
    $ins_item->execute([
        $cat2, 0, 0, 5,
        "9.2 การประเมินตามสภาพจริงด้วยวิธีการที่หลากหลาย",
        "2) กำหนดเครื่องมือประเมินโดยใช้การประเมินตามสภาพจริงด้วยวิธีการที่หลากหลาย มีเกณฑ์การให้คะแนนที่ชัดเจน",
        5, $o++
    ]);
    $ins_item->execute([
        $cat2, 0, 0, 5,
        "9.3 เครื่องมือประเมินบรรลุจุดประสงค์การเรียนรู้",
        "3) เครื่องมือการประเมินที่ใช้สามารถสรุปได้ว่าผู้เรียนมีพฤติกรรมการเรียนรู้บรรลุตามจุดประสงค์การเรียนรู้นั้นได้จริง",
        5, $o++
    ]);
    $ins_item->execute([
        $cat2, 0, 0, 5,
        "9.4 เครื่องมือประเมินบรรลุสมรรถนะประจำหน่วย",
        "4) เครื่องมือการประเมินที่ใช้สามารถสรุปได้ว่าผู้เรียนมีความสามารถในการปฏิบัติงานตามสมรรถนะประจำหน่วยนั้นได้จริง",
        5, $o++
    ]);
    $ins_item->execute([
        $cat2, 0, 0, 5,
        "9.5 เครื่องมือประเมินบรรลุผลลัพธ์การเรียนรู้ประจำหน่วย",
        "5) เครื่องมือการประเมินที่ใช้สามารถสรุปได้ว่าผู้เรียนมีความสามารถในการปฏิบัติงานตามผลลัพธ์การเรียนรู้ประจำหน่วยนั้นได้จริง",
        5, $o++
    ]);
    $ins_item->execute([
        $cat2, 0, 0, 5,
        "9.6 ความสอดคล้องของเครื่องมือกับหลักฐานและวิธีประเมิน",
        "6) เครื่องมือการประเมินที่นำมาใช้สอดคล้องกับหลักฐานการเรียนรู้และระบุวิธีการประเมินไว้ชัดเจน",
        5, $o++
    ]);

    // ==================== ส่วนที่ 3: ส่วนท้าย : ใบช่วยสอน (15 คะแนน) ====================
    $ins_cat->execute(['ส่วนที่ 3 ส่วนท้าย : ใบช่วยสอน (15 คะแนน)', 3]);
    $cat3 = (int)$pdo->lastInsertId();
    $o = 1;

    $ins_item->execute([
        $cat3, 0, 0, 4,
        "1. ใบความรู้ (Information Sheet) / 2. ใบงาน (Job Sheet)",
        "ถูกต้องครบถ้วนตรงตามที่กำหนด",
        5, $o++
    ]);
    $ins_item->execute([
        $cat3, 0, 0, 4,
        "3. ใบปฏิบัติงาน (Operation Sheet) / 4. ใบมอบหมายงาน (Assignment Sheet)",
        "ถูกต้องครบถ้วนตรงตามที่กำหนด",
        5, $o++
    ]);
    $ins_item->execute([
        $cat3, 0, 0, 4,
        "5. เอกสารอ้างอิง / 6. ภาคผนวก",
        "ครบถ้วน เหมาะสมตามหลักวิชาการ",
        5, $o++
    ]);
}

/**
 * Recommended standard criteria items for each of the 5 processes (QA 2.2.1).
 */
function getRecommendedQa221CriteriaTemplates() {
    return [
        1 => [
            'header' => 'กระบวนการที่ 1: การวิเคราะห์หลักสูตรรายวิชาเพื่อกำหนดหน่วยการเรียนรู้',
            'items' => [
                [
                    'description' => 'ตารางวิเคราะห์หลักสูตรและกำหนดหน่วยการเรียนรู้',
                    'indicator' => 'มีการวิเคราะห์คำอธิบายรายวิชา จุดประสงค์รายวิชา และสมรรถนะรายวิชา เพื่อกำหนดหน่วยการเรียนรู้และเวลาเรียนสอดคล้องกับหลักสูตร',
                    'max_score' => 1,
                ],
                [
                    'description' => 'โครงการสอน / กำหนดการสอนรายภาคเรียน',
                    'indicator' => 'ระบุสัปดาห์ที่ ชื่อหน่วยการเรียนรู้ หัวข้อเรื่อง และจำนวนชั่วโมงสอนครบตลอดภาคเรียน',
                    'max_score' => 1,
                ],
            ],
        ],
        2 => [
            'header' => 'กระบวนการที่ 2: การบูรณาการคุณธรรม จริยธรรม ค่านิยม คุณลักษณะที่พึงประสงค์',
            'items' => [
                [
                    'description' => 'การบูรณาการคุณธรรม จริยธรรม และค่านิยมที่พึงประสงค์',
                    'indicator' => 'มีการสอดแทรกคุณธรรม จริยธรรม ค่านิยม หรือคุณลักษณะอันพึงประสงค์ (เช่น ความมีวินัย ความรับผิดชอบ ความปลอดภัยในการทำงาน จิตอาสา) ในแผนการจัดการเรียนรู้',
                    'max_score' => 1,
                ],
                [
                    'description' => 'การบูรณาการหลักปรัชญาของเศรษฐกิจพอเพียง / จรรยาบรรณวิชาชีพ',
                    'indicator' => 'ระบุแนวทางการปลูกฝังหลักปรัชญาของเศรษฐกิจพอเพียงหรือจรรยาบรรณในวิชาชีพสอดคล้องกับเนื้อหารายวิชา',
                    'max_score' => 1,
                ],
            ],
        ],
        3 => [
            'header' => 'กระบวนการที่ 3: การกำหนดรูปแบบการเรียนรู้และกิจกรรมการจัดการเรียนรู้ที่หลากหลาย',
            'items' => [
                [
                    'description' => 'รูปแบบการจัดการเรียนรู้ที่เน้นผู้เรียนเป็นสำคัญ',
                    'indicator' => 'กำหนดรูปแบบการเรียนรู้ที่หลากหลายเหมาะสมกับรายวิชา เช่น Active Learning, PjBL, STEM Education, Work Based Learning, Block Course หรือ MIAP',
                    'max_score' => 1,
                ],
                [
                    'description' => 'ลำดับขั้นตอนการจัดกิจกรรมการเรียนรู้',
                    'indicator' => 'ออกแบบกิจกรรมการเรียนรู้ครบทุกขั้นตอน (ขั้นนำเข้าสู่บทเรียน ขั้นสอน/ฝึกปฏิบัติ ขั้นสรุป) เปิดโอกาสให้ผู้เรียนได้ลงมือปฏิบัติจริง',
                    'max_score' => 1,
                ],
            ],
        ],
        4 => [
            'header' => 'กระบวนการที่ 4: การกำหนดการใช้สื่อ เครื่องมือ อุปกรณ์ และเทคโนโลยีการจัดการเรียนรู้',
            'items' => [
                [
                    'description' => 'สื่อการเรียนรู้และเอกสารประกอบการสอน',
                    'indicator' => 'กำหนดสื่อการสอน ใบความรู้ ใบงาน ใบมอบหมายงาน หรือแหล่งเรียนรู้ที่เหมาะสมและสอดคล้องกับเนื้อหา',
                    'max_score' => 1,
                ],
                [
                    'description' => 'เครื่องมือ อุปกรณ์ และเทคโนโลยีการจัดการเรียนรู้',
                    'indicator' => 'ระบุเครื่องมือ อุปกรณ์ วัสดุฝึก หรือเทคโนโลยีดิจิทัล/ออนไลน์ที่เหมาะสม และนำมาใช้ในการจัดการเรียนการสอนจริง',
                    'max_score' => 1,
                ],
            ],
        ],
        5 => [
            'header' => 'กระบวนการที่ 5: การกำหนดแนวทางการวัดและประเมินผลตามสภาพจริงด้วยวิธีการที่หลากหลาย',
            'items' => [
                [
                    'description' => 'วิธีการวัดและประเมินผลตามสภาพจริงที่หลากหลาย',
                    'indicator' => 'กำหนดวิธีการวัดผลที่หลากหลายครอบคลุมด้านความรู้ (K) ทักษะปฏิบัติ (P) และคุณลักษณะอันพึงประสงค์ (A) เช่น การทดสอบ การสังเกต การตรวจชิ้นงาน/ปฏิบัติงาน',
                    'max_score' => 1,
                ],
                [
                    'description' => 'เครื่องมือวัดผลและเกณฑ์การประเมินผล',
                    'indicator' => 'มีแบบทดสอบ แบบประเมินผลการปฏิบัติงาน หรือเกณฑ์การให้คะแนน (Rubric/เกณฑ์ผ่าน) ที่ชัดเจนและสอดคล้องกับจุดประสงค์/สมรรถนะประจำหน่วย',
                    'max_score' => 1,
                ],
            ],
        ],
    ];
}

/**
 * Seed recommended standard criteria items for any of the 5 QA 2.2.1 processes
 * that currently have 0 mapped items.
 */
function seedMissingQa221Criteria($pdo) {
    // First try auto-mapping any unmapped existing items
    autoMapQa221Criteria($pdo, true);

    $counts = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
    $stmt = $pdo->query("SELECT qa_process_no, COUNT(*) AS cnt FROM lp_criteria_items WHERE is_header = 0 AND qa_process_no BETWEEN 1 AND 5 GROUP BY qa_process_no");
    while ($r = $stmt->fetch()) {
        $counts[(int)$r['qa_process_no']] = (int)$r['cnt'];
    }

    $missing = [];
    for ($p = 1; $p <= 5; $p++) {
        if ($counts[$p] === 0) {
            $missing[] = $p;
        }
    }
    if (empty($missing)) {
        return ['added_processes' => [], 'added_items' => 0];
    }

    // Find or create the dedicated QA 2.2.1 category
    $cat_title = 'ส่วนเพิ่มเติม: องค์ประกอบคุณภาพแผนการจัดการเรียนรู้ (5 กระบวนการ ตามตัวชี้วัด 2.2.1)';
    $stmt_cat = $pdo->prepare("SELECT id FROM lp_criteria_categories WHERE title = ? LIMIT 1");
    $stmt_cat->execute([$cat_title]);
    $cat_id = (int)$stmt_cat->fetchColumn();

    if ($cat_id === 0) {
        $max_cat_order = (int)$pdo->query("SELECT COALESCE(MAX(order_idx), 0) FROM lp_criteria_categories")->fetchColumn();
        $ins_cat = $pdo->prepare("INSERT INTO lp_criteria_categories (title, order_idx) VALUES (?, ?)");
        $ins_cat->execute([$cat_title, $max_cat_order + 1]);
        $cat_id = (int)$pdo->lastInsertId();
    }

    $stmt_max = $pdo->prepare("SELECT COALESCE(MAX(order_idx), 0) FROM lp_criteria_items WHERE category_id = ?");
    $stmt_max->execute([$cat_id]);
    $order_idx = (int)$stmt_max->fetchColumn();

    $templates = getRecommendedQa221CriteriaTemplates();
    $ins_item = $pdo->prepare("
        INSERT INTO lp_criteria_items (category_id, is_header, is_optional, qa_process_no, description, indicator, max_score, order_idx)
        VALUES (?, ?, 0, ?, ?, ?, ?, ?)
    ");

    $added_items = 0;
    foreach ($missing as $pno) {
        if (!isset($templates[$pno])) continue;
        $tpl = $templates[$pno];

        // Insert sub-header
        $order_idx++;
        $ins_item->execute([$cat_id, 1, null, $tpl['header'], '', 0, $order_idx]);

        // Insert recommended scored items
        foreach ($tpl['items'] as $it) {
            $order_idx++;
            $ins_item->execute([$cat_id, 0, $pno, $it['description'], $it['indicator'], $it['max_score'], $order_idx]);
            $added_items++;
        }
    }

    return ['added_processes' => $missing, 'added_items' => $added_items];
}

/**
 * Automatically map unmapped lesson plan criteria items to QA 2.2.1 processes (1-5)
 * based on Thai keywords in category title, item description, and indicator.
 * Returns number of updated items.
 */
function autoMapQa221Criteria($pdo, $only_unmapped = true) {
    $sql = "
        SELECT i.id, i.description, i.indicator, i.qa_process_no, c.title AS cat_title
        FROM lp_criteria_items i
        LEFT JOIN lp_criteria_categories c ON i.category_id = c.id
        WHERE i.is_header = 0
    ";
    if ($only_unmapped) {
        $sql .= " AND (i.qa_process_no IS NULL OR i.qa_process_no = 0)";
    }
    $rows = $pdo->query($sql)->fetchAll();
    if (empty($rows)) return 0;

    // Keyword rules ordered from most specific (5 -> 4 -> 2 -> 3 -> 1)
    $rules = [
        5 => ['วัดผล', 'ประเมินผล', 'วัดและประเมิน', 'การประเมิน', 'แบบทดสอบ', 'ข้อสอบ', 'เกณฑ์การประเมิน', 'รูบริค', 'rubric', 'สภาพจริง', 'แบบสังเกต', 'วิธีประเมิน', 'เกณฑ์การปฏิบัติงาน', '(pc)'],
        4 => ['สื่อ', 'อุปกรณ์', 'เครื่องมือ', 'เทคโนโลยี', 'แหล่งเรียนรู้', 'ใบความรู้', 'ใบงาน', 'ใบมอบหมาย', 'เอกสารประกอบ', 'นวัตกรรม', 'ดิจิทัล', 'ออนไลน์', 'ห้องปฏิบัติการ'],
        2 => ['คุณธรรม', 'จริยธรรม', 'ค่านิยม', 'คุณลักษณะ', 'จิตพิสัย', 'พอเพียง', '3d', 'จิตอาสา', 'ทักษะชีวิต', 'เจตคติ', 'บูรณาการ'],
        3 => ['กิจกรรม', 'กระบวนการเรียนรู้', 'รูปแบบการเรียนรู้', 'การจัดการเรียนรู้', 'วิธีสอน', 'เทคนิคการสอน', 'active learning', 'pjbl', 'stem', 'work based', 'block course', 'miap', 'ขั้นสอน', 'นำเข้าสู่บทเรียน', 'ขั้นสรุป', 'ฝึกปฏิบัติ', 'เน้นผู้เรียนเป็นสำคัญ', 'ผู้เรียนเป็นสำคัญ'],
        1 => ['วิเคราะห์หลักสูตร', 'หลักสูตร', 'หน่วยการเรียนรู้', 'กำหนดหน่วย', 'ตารางวิเคราะห์', 'คำอธิบายรายวิชา', 'จุดประสงค์รายวิชา', 'สมรรถนะรายวิชา', 'ผลลัพธ์การเรียนรู้', 'สาระสำคัญ', 'ความคิดรวบยอด', 'จุดประสงค์', 'มาตรฐานอาชีพ', 'โครงสร้าง', 'กำหนดการสอน', 'ลักษณะรายวิชา', 'ทปน', 'สมรรถนะ', 'uoc', 'eoc', 'รหัสวิชา', 'ชื่อวิชา', 'อ้างอิงมาตรฐาน'],
    ];

    $upd = $pdo->prepare("UPDATE lp_criteria_items SET qa_process_no = ? WHERE id = ?");
    $updated = 0;

    foreach ($rows as $row) {
        $text = mb_strtolower(trim(($row['description'] ?? '') . ' ' . ($row['indicator'] ?? '')), 'UTF-8');
        $cat_text = mb_strtolower(trim($row['cat_title'] ?? ''), 'UTF-8');
        $matched = null;

        // First match against item description + indicator
        foreach ($rules as $pno => $keywords) {
            foreach ($keywords as $kw) {
                if (mb_strpos($text, $kw, 0, 'UTF-8') !== false) {
                    $matched = $pno;
                    break 2;
                }
            }
        }
        // Fallback: match against category title
        if ($matched === null && $cat_text !== '') {
            foreach ($rules as $pno => $keywords) {
                foreach ($keywords as $kw) {
                    if (mb_strpos($cat_text, $kw, 0, 'UTF-8') !== false) {
                        $matched = $pno;
                        break 2;
                    }
                }
            }
        }

        if ($matched !== null) {
            $upd->execute([$matched, $row['id']]);
            $updated++;
        }
    }

    return $updated;
}

function getQaReportSettings($pdo) {
    ensureQa221Tables($pdo);
    $settings = [
        'college_name' => 'วิทยาลัยสารพัดช่างน่าน',
        'curriculum_head_name' => '',
        'school_target_percent' => '80',
        'policy_mode' => 'per_subject',
        'policy_mode_222' => 'per_subject',
        'policy_mode_224' => 'per_subject',
        'policy_mode_225' => 'per_subject',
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

    // 2. Load teachers, supervisors, and teaching executives (e.g. acting vice directors assigned to a department)
    $sql_users = "SELECT id, name, department, role FROM users WHERE (
        role IN ('teacher', 'supervisor')
        OR (
            role = 'executive'
            AND TRIM(COALESCE(department, '')) != ''
            AND department NOT LIKE '%บริหาร%'
            AND department NOT LIKE '%ผู้อำนวยการ%'
        )
    )";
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
    $other_subjects_map = [];
    $stmt_l = $pdo->prepare("SELECT teacher_id, total_subjects, other_subjects FROM teacher_teaching_loads WHERE academic_year_id = ?");
    $stmt_l->execute([$academic_year_id]);
    while ($row = $stmt_l->fetch()) {
        $loads[$row['teacher_id']] = (int)$row['total_subjects'];
        $other_subjects_map[$row['teacher_id']] = (string)($row['other_subjects'] ?? '');
    }

    $report_settings = getQaReportSettings($pdo);
    $policy_mode = $report_settings['policy_mode'] ?? 'per_subject';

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
        $opt_raw = (string)($plan['optional_sections'] ?? '');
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
                        if ($opt_parent !== null && strpos($opt_raw, '[' . $opt_parent . ']') !== false) {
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
                        // Pass threshold >= 60% (average >= 3.00 out of 5)
                        $proc_pass[$p] = (($sum_score / $sum_max) >= 0.60);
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
        $actual_approved_count = 0;
        $first_approved_plan = null;
        foreach ($t_plans as $tp) {
            if ($tp['is_approved']) {
                $actual_approved_count++;
                if ($first_approved_plan === null) {
                    $first_approved_plan = $tp;
                }
            }
        }

        $configured_subjects = $loads[$t['id']] ?? 0;
        $total_subjects = $configured_subjects > 0 ? $configured_subjects : $submitted_count;
        // If teacher submitted more plans than configured, use max so percent doesn't exceed 100%
        if ($actual_approved_count > $total_subjects) {
            $total_subjects = $actual_approved_count;
        }

        $display_plans = $t_plans;
        $approved_count = $actual_approved_count;
        $is_policy_applied = false;

        // College Policy Mode: 1 approved full lesson plan covers all total_subjects taught
        if ($policy_mode === 'one_plan_covers_all' && $first_approved_plan !== null && $total_subjects > $actual_approved_count) {
            $approved_count = $total_subjects;
            $is_policy_applied = true;

            $extra_lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $other_subjects_map[$t['id']] ?? ''))));
            $remaining_rows = max(0, $total_subjects - count($t_plans));
            for ($k = 0; $k < $remaining_rows; $k++) {
                $extra_label = isset($extra_lines[$k])
                    ? $extra_lines[$k]
                    : ('รายวิชาที่สอนเพิ่มเติม (วิชาที่ ' . (count($t_plans) + $k + 1) . ' - เทียบผลจากแผนฉบับเต็ม)');
                $display_plans[] = [
                    'id' => 0,
                    'subject_code' => '',
                    'subject_name' => $extra_label,
                    'is_approved' => true,
                    'is_policy_covered' => true,
                    'processes' => $first_approved_plan['processes'],
                ];
            }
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
            'actual_approved_count' => $actual_approved_count,
            'approved_count' => $approved_count,
            'is_policy_applied' => $is_policy_applied,
            'percent' => $percent,
            'is_qualified' => $is_qualified,
            'plans' => $display_plans,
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
 * Insert invisible micro-space break opportunities (<span style="font-size:0.1pt;"> </span>)
 * at Thai word boundaries so mPDF wraps Thai text cleanly inside table cells WITHOUT
 * shrinking table font sizes and WITHOUT rendering U+200B missing-glyph boxes in THSarabunNew.
 */
function thaiWrapForMpdf($text) {
    $text = (string)$text;
    if ($text === '') return '';

    $brk = '<span style="font-size:0.1pt;"> </span>';

    if (class_exists('IntlBreakIterator')) {
        $bi = IntlBreakIterator::createWordInstance('th_TH');
        $bi->setText($text);
        $out = '';
        foreach ($bi->getPartsIterator() as $part) {
            if ($out !== '' && preg_match('/^[\x{0E00}-\x{0E7F}]/u', $part) && !preg_match('/\s$/u', $out)) {
                $out .= $brk;
            }
            $out .= $part;
        }
        return $out;
    }

    // Fallback when PHP intl extension is not loaded:
    // Insert invisible break points around common Thai words/prefixes (never detaching vowels/tone marks)
    $keywords = [
        'กิจกรรมการเรียนรู้', 'แผนการจัดการเรียนรู้', 'การวัดและประเมินผล', 'จุดประสงค์เชิงพฤติกรรม',
        'จุดประสงค์การเรียนรู้', 'ผลลัพธ์การเรียนรู้', 'สมรรถนะประจำหน่วย', 'หลักฐานการเรียนรู้',
        'หน่วยการเรียนรู้', 'การจัดการเรียนรู้', 'การจัดการเรียนการสอน', 'การเรียนรู้', 'การปฏิบัติงาน',
        'มาตรฐานอาชีพ', 'ความสามารถที่คาดหวัง', 'คุณลักษณะอันพึงประสงค์', 'คุณลักษณะที่พึงประสงค์',
        'ตามสภาพจริง', 'ที่หลากหลาย', 'เป็นสำคัญ', 'อย่างเป็นระบบ', 'ประจำหน่วย', 'รายหน่วย',
        'ของแต่ละหน่วย', 'สอดคล้อง', 'บูรณาการ', 'คุณธรรม', 'จริยธรรม', 'ค่านิยม',
        'ผู้เรียน', 'พฤติกรรม', 'เครื่องมือ', 'เทคโนโลยี', 'แหล่งเรียนรู้', 'หลักสูตร',
        'ประเมินผล', 'สมรรถนะ', 'จุดประสงค์', 'ความสามารถ', 'ปฏิบัติงาน', 'คำอธิบาย',
        'ครบถ้วน', 'ถูกต้อง', 'ชัดเจน', 'เหมาะสม', 'กำหนด', 'สามารถ', 'ที่นำมาใช้',
        'ดำเนินการ', 'ติดตาม', 'รวบรวม', 'ตรวจสอบ', 'สรุปผล', 'ส่งเสริม', 'สนับสนุน',
        'ไปใช้', 'ในภาพรวม', 'ของสถานศึกษา', 'ของครูผู้สอน', 'ทุกรายวิชา', 'ที่ทำการสอน',
        'เรียบร้อยแล้ว', 'ดังรายละเอียด', 'ปรากฏตาม', 'สิ่งที่ส่งมาด้วย', 'ประจำ',
        'และระบุ', 'และมี', 'และตรง', 'และติดตาม', 'และสรุปผล', 'โดยผู้เรียน', 'ด้วยวิธีการ', 'ด้วยรูปแบบ', 'ตามหลัก',
    ];
    $out = $text;
    foreach ($keywords as $kw) {
        $out = str_replace($kw, $brk . $kw . $brk, $out);
    }
    // Keep Thai numbers attached to their labels so "2569" never orphans alone on a line
    $out = str_replace(['ปีการศึกษา ', 'ภาคเรียนที่ ', 'จำนวน ', 'ร้อยละ '], ['ปีการศึกษา&nbsp;', 'ภาคเรียนที่&nbsp;', 'จำนวน&nbsp;', 'ร้อยละ&nbsp;'], $out);
    return $out;
}

/**
 * Parse a rubric topic description into an optional main heading and an array of
 * numbered sub-items (when >= 2 sub-items exist) for interactive evaluator checklists.
 */
function parseRubricSubItems($text) {
    $text = trim((string)$text);
    if ($text === '') {
        return ['title' => '', 'sub_items' => []];
    }

    // Same splitting rules as formatRubricTopicHtml
    $expanded = preg_replace('/\s*\((\d+\.\d+\s[^()]+(?:\([^)]*\)[^()]*)*)\)\s*$/u', "\n$1", $text);
    $expanded = preg_replace('/\s*[,\/]\s*(?=\d+\.\d+\s)/u', "\n", $expanded);
    $expanded = preg_replace('/\s*\/\s*(?=\d+\.\s)/u', "\n", $expanded);

    $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $expanded)), fn($s) => $s !== ''));
    if (count($lines) <= 1) {
        return ['title' => $text, 'sub_items' => []];
    }

    // Check if the first line is a parent heading (e.g. "1. ลักษณะรายวิชา") followed by sub-numbered items ("1.1 ...")
    $title = '';
    $sub_items = [];
    if (preg_match('/^\d+\.\s/u', $lines[0]) && preg_match('/^\d+\.\d+\s/u', $lines[1])) {
        $title = $lines[0];
        $sub_items = array_slice($lines, 1);
    } else {
        $sub_items = $lines;
    }

    if (count($sub_items) < 2) {
        return ['title' => $text, 'sub_items' => []];
    }
    return ['title' => $title, 'sub_items' => $sub_items];
}

/**
 * Format rubric topic/heading text so numbered sub-items (e.g. 1.1, 1.2, 2.1, 2.2)
 * appear on clean separate lines matching the original 2567 official form.
 */
function formatRubricTopicHtml($text, $for_pdf = false) {
    $text = trim((string)$text);
    if ($text === '') return '';

    // 1. Unwrap outer parentheses when they contain numbered sub-items like "(1.1 ..., 1.2 ...)" or "(3.1 ... / 3.2 ...)"
    $text = preg_replace('/\s*\((\d+\.\d+\s[^()]+(?:\([^)]*\)[^()]*)*)\)\s*$/u', "\n$1", $text);

    // 2. Break before sub-items separated by ", " or " / "
    $text = preg_replace('/\s*[,\/]\s*(?=\d+\.\d+\s)/u', "\n", $text);
    $text = preg_replace('/\s*\/\s*(?=\d+\.\s)/u', "\n", $text);

    $lines = preg_split('/\r\n|\r|\n/', $text);
    $out = [];
    foreach ($lines as $ln) {
        $ln = trim($ln);
        if ($ln === '') continue;
        $esc = htmlspecialchars($ln);
        if ($for_pdf) {
            $esc = thaiWrapForMpdf($esc);
        }
        $out[] = $esc;
    }
    return implode('<br>', $out);
}

/**
 * Official 6 teaching methods for QA indicator 2.2.4 (2569 Manual, page 212).
 */
function getQa224Methods() {
    return [
        1 => 'บรรยาย',
        2 => 'สาธิต/ทดลอง',
        3 => 'ฝึกปฏิบัติงานจริง',
        4 => 'กิจกรรมกลุ่ม',
        5 => 'สืบค้นด้วยตนเอง',
        6 => 'อื่น ๆ',
    ];
}

/**
 * Official 5 classroom management aspects for QA indicator 2.2.5 (2569 Manual, page 222).
 */
function getQa225Aspects() {
    return [
        1 => [
            'no' => 1,
            'short' => 'ด้านที่ 1',
            'full' => 'ด้านการจัดทำข้อมูลผู้เรียนรายบุคคล',
        ],
        2 => [
            'no' => 2,
            'short' => 'ด้านที่ 2',
            'full' => 'ด้านการจัดทำข้อมูลสารสนเทศประจำชั้นเรียนและรายวิชาเป็นปัจจุบัน',
        ],
        3 => [
            'no' => 3,
            'short' => 'ด้านที่ 3',
            'full' => 'ด้านการใช้เทคนิควิธีการบริหารจัดการชั้นเรียนให้มีบรรยากาศที่เอื้อต่อการเรียนรู้',
        ],
        4 => [
            'no' => 4,
            'short' => 'ด้านที่ 4',
            'full' => 'ด้านการเสริมแรงให้ผู้เรียนมีความมุ่งมั่นตั้งใจในการเรียน',
        ],
        5 => [
            'no' => 5,
            'short' => 'ด้านที่ 5',
            'full' => 'ด้านการดูแลช่วยเหลือผู้เรียนเป็นรายบุคคล',
        ],
    ];
}

/**
 * Compute QA 2.2.2, 2.2.4, or 2.2.5 data from completed classroom supervisions.
 */
function computeQaSupervisionData($pdo, $academic_year_id, $indicator = '222', $department_filter = '') {
    ensureQa221Tables($pdo);

    $report_settings = getQaReportSettings($pdo);
    $policy_key = 'policy_mode_' . $indicator;
    $policy_mode = $report_settings[$policy_key] ?? 'per_subject';

    // 1. Load teachers, supervisors, and teaching executives (e.g. acting vice directors assigned to a department)
    $sql_users = "SELECT id, name, department, role FROM users WHERE (
        role IN ('teacher', 'supervisor')
        OR (
            role = 'executive'
            AND TRIM(COALESCE(department, '')) != ''
            AND department NOT LIKE '%บริหาร%'
            AND department NOT LIKE '%ผู้อำนวยการ%'
        )
    )";
    $params_users = [];
    if ($department_filter !== '') {
        $sql_users .= " AND department = ?";
        $params_users[] = $department_filter;
    }
    $sql_users .= " ORDER BY COALESCE(NULLIF(department, ''), 'ไม่ระบุสาขาวิชา') ASC, name ASC";
    $stmt_u = $pdo->prepare($sql_users);
    $stmt_u->execute($params_users);
    $teachers = $stmt_u->fetchAll();

    // 2. Load teaching loads (shared with 2.2.1)
    $loads = [];
    $other_subjects_map = [];
    $stmt_l = $pdo->prepare("SELECT teacher_id, total_subjects, other_subjects FROM teacher_teaching_loads WHERE academic_year_id = ?");
    $stmt_l->execute([$academic_year_id]);
    while ($row = $stmt_l->fetch()) {
        $loads[$row['teacher_id']] = (int)$row['total_subjects'];
        $other_subjects_map[$row['teacher_id']] = (string)($row['other_subjects'] ?? '');
    }

    // 3. Load completed supervisions for academic_year_id
    $stmt_s = $pdo->prepare("
        SELECT id, teacher_id, subject_code, subject_name, level, scheduled_date, qa_teaching_methods, qa_classroom_aspects
        FROM supervisions
        WHERE academic_year_id = ? AND status = 'completed'
        ORDER BY subject_code ASC, id ASC
    ");
    $stmt_s->execute([$academic_year_id]);
    $sups = $stmt_s->fetchAll();

    // Group completed supervisions by teacher_id and deduplicate by subject_code
    $sups_by_teacher = [];
    foreach ($sups as $s) {
        $tid = (int)$s['teacher_id'];
        $scode = trim((string)$s['subject_code']);
        $key = ($scode !== '') ? $scode : ('id_' . $s['id']);

        $methods = [];
        if (!empty($s['qa_teaching_methods'])) {
            $dec = json_decode($s['qa_teaching_methods'], true);
            if (is_array($dec)) $methods = array_values(array_unique(array_map('intval', $dec)));
        }
        $aspects = [];
        if (!empty($s['qa_classroom_aspects'])) {
            $dec = json_decode($s['qa_classroom_aspects'], true);
            if (is_array($dec)) $aspects = array_values(array_unique(array_map('intval', $dec)));
        }

        if (!isset($sups_by_teacher[$tid][$key])) {
            $sups_by_teacher[$tid][$key] = [
                'id' => (int)$s['id'],
                'subject_code' => $scode,
                'subject_name' => (string)$s['subject_name'],
                'methods' => $methods,
                'aspects' => $aspects,
                'is_policy_covered' => false,
            ];
        } else {
            // Merge methods/aspects if same subject was supervised multiple times
            $sups_by_teacher[$tid][$key]['methods'] = array_values(array_unique(array_merge($sups_by_teacher[$tid][$key]['methods'], $methods)));
            $sups_by_teacher[$tid][$key]['aspects'] = array_values(array_unique(array_merge($sups_by_teacher[$tid][$key]['aspects'], $aspects)));
        }
    }

    // 4. Assemble per-department & college stats
    $departments = [];
    $college_total_teachers = 0;
    $college_qualified_teachers = 0;

    foreach ($teachers as $t) {
        $dept_name = trim((string)($t['department'] ?? ''));
        if ($dept_name === '') $dept_name = 'ไม่ระบุสาขาวิชา';

        if (!isset($departments[$dept_name])) {
            $departments[$dept_name] = [
                'department' => $dept_name,
                'teachers' => [],
                'total_teachers' => 0,
                'qualified_teachers' => 0,
                'total_subjects_sum' => 0,
                'passed_subjects_sum' => 0,
                'percent_teachers' => 0.0,
                'percent_subjects' => 0.0,
            ];
        }

        $t_sups = isset($sups_by_teacher[$t['id']]) ? array_values($sups_by_teacher[$t['id']]) : [];
        $actual_passed_count = 0;
        $first_passed_sup = null;

        foreach ($t_sups as &$sp) {
            if ($indicator === '222') {
                // Any completed supervision means the lesson plan was used in actual teaching
                $sp['passed'] = true;
            } elseif ($indicator === '224') {
                // Diverse teaching methods: >= 2 distinct teaching methods used
                $sp['passed'] = (count($sp['methods']) >= 2);
            } else {
                // 225: Classroom management complete in all 5 aspects
                $sp['passed'] = (count(array_intersect([1, 2, 3, 4, 5], $sp['aspects'])) === 5);
            }
            if ($sp['passed']) {
                $actual_passed_count++;
                if ($first_passed_sup === null) {
                    $first_passed_sup = $sp;
                }
            }
        }
        unset($sp);

        $configured_subjects = $loads[$t['id']] ?? 0;
        $total_subjects = $configured_subjects > 0 ? $configured_subjects : count($t_sups);
        if ($actual_passed_count > $total_subjects) {
            $total_subjects = $actual_passed_count;
        }

        $display_sups = $t_sups;
        $passed_count = $actual_passed_count;
        $is_policy_applied = false;

        // Policy Mode: 1 passing supervised subject covers all total_subjects taught
        if ($policy_mode === 'one_sup_covers_all' && $first_passed_sup !== null && $total_subjects > $actual_passed_count) {
            $passed_count = $total_subjects;
            $is_policy_applied = true;

            $extra_lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $other_subjects_map[$t['id']] ?? ''))));
            $remaining_rows = max(0, $total_subjects - count($t_sups));
            for ($k = 0; $k < $remaining_rows; $k++) {
                $extra_label = isset($extra_lines[$k])
                    ? $extra_lines[$k]
                    : ('รายวิชาที่สอนเพิ่มเติม (วิชาที่ ' . (count($t_sups) + $k + 1) . ' - เทียบผลจากการนิเทศ)');
                $display_sups[] = [
                    'id' => 0,
                    'subject_code' => '',
                    'subject_name' => $extra_label,
                    'methods' => $first_passed_sup['methods'],
                    'aspects' => $first_passed_sup['aspects'],
                    'passed' => true,
                    'is_policy_covered' => true,
                ];
            }
        }

        $percent = $total_subjects > 0 ? round(($passed_count / $total_subjects) * 100, 2) : 0.0;
        $is_qualified = ($total_subjects > 0 && $passed_count >= $total_subjects);

        $departments[$dept_name]['teachers'][] = [
            'id' => $t['id'],
            'name' => $t['name'],
            'department' => $dept_name,
            'configured_subjects' => $configured_subjects,
            'total_subjects' => $total_subjects,
            'supervised_count' => count($t_sups),
            'actual_passed_count' => $actual_passed_count,
            'passed_count' => $passed_count,
            'is_policy_applied' => $is_policy_applied,
            'percent' => $percent,
            'is_qualified' => $is_qualified,
            'supervisions' => $display_sups,
        ];

        $departments[$dept_name]['total_teachers']++;
        if ($is_qualified) {
            $departments[$dept_name]['qualified_teachers']++;
            $college_qualified_teachers++;
        }
        $departments[$dept_name]['total_subjects_sum'] += $total_subjects;
        $departments[$dept_name]['passed_subjects_sum'] += $passed_count;
        $college_total_teachers++;
    }

    foreach ($departments as $dname => &$ddata) {
        $ddata['percent_teachers'] = $ddata['total_teachers'] > 0
            ? round(($ddata['qualified_teachers'] / $ddata['total_teachers']) * 100, 2)
            : 0.0;
        $ddata['percent_subjects'] = $ddata['total_subjects_sum'] > 0
            ? round(($ddata['passed_subjects_sum'] / $ddata['total_subjects_sum']) * 100, 2)
            : 0.0;
    }
    unset($ddata);

    $college_percent = $college_total_teachers > 0
        ? round(($college_qualified_teachers / $college_total_teachers) * 100, 2)
        : 0.0;

    return [
        'indicator' => $indicator,
        'policy_mode' => $policy_mode,
        'departments' => $departments,
        'college' => [
            'total_teachers' => $college_total_teachers,
            'qualified_teachers' => $college_qualified_teachers,
            'percent' => $college_percent,
        ],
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
