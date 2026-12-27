<?php
// includes/executive_helper.php

function getExecutivePositions() {
    return [
        'ผู้อำนวยการ',
        'รองผู้อำนวยการฝ่ายวิชาการ',
        'รองผู้อำนวยการฝ่ายยุทธศาสตร์และแผนงาน',
        'รองผู้อำนวยการฝ่ายกิจการนักเรียน นักศึกษา'
    ];
}

function ensureExecutiveTables($pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS executive_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            position VARCHAR(150) NOT NULL,
            executive_name VARCHAR(200) NOT NULL,
            user_id INT NULL,
            effective_date DATE NOT NULL,
            is_acting TINYINT(1) NOT NULL DEFAULT 0,
            acting_title VARCHAR(255) NULL,
            note VARCHAR(255) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_pos_date (position, effective_date),
            INDEX idx_user_date (user_id, effective_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Ensure is_acting and acting_title columns exist for existing installations
    $col_acting = $pdo->query("SHOW COLUMNS FROM executive_settings LIKE 'is_acting'")->fetch();
    if (!$col_acting) {
        $pdo->exec("ALTER TABLE executive_settings ADD COLUMN is_acting TINYINT(1) NOT NULL DEFAULT 0 AFTER effective_date");
    }
    $col_acting_title = $pdo->query("SHOW COLUMNS FROM executive_settings LIKE 'acting_title'")->fetch();
    if (!$col_acting_title) {
        $pdo->exec("ALTER TABLE executive_settings ADD COLUMN acting_title VARCHAR(255) NULL AFTER is_acting");
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS executive_position_permissions (
            position VARCHAR(150) PRIMARY KEY,
            can_view_dashboard TINYINT(1) NOT NULL DEFAULT 1,
            can_adhoc_supervision TINYINT(1) NOT NULL DEFAULT 1,
            can_evaluate TINYINT(1) NOT NULL DEFAULT 1,
            can_review_plans TINYINT(1) NOT NULL DEFAULT 1,
            can_evaluate_supervisors TINYINT(1) NOT NULL DEFAULT 1,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Ensure can_evaluate_supervisors column exists for existing installations
    $col_check = $pdo->query("SHOW COLUMNS FROM executive_position_permissions LIKE 'can_evaluate_supervisors'")->fetch();
    if (!$col_check) {
        $pdo->exec("ALTER TABLE executive_position_permissions ADD COLUMN can_evaluate_supervisors TINYINT(1) NOT NULL DEFAULT 1 AFTER can_review_plans");
    }

    // Ensure acting_title & prefix for exact known executive record if missing prefix
    $pdo->exec("UPDATE executive_settings SET executive_name = 'นายพิพัฒน์ สีมา' WHERE executive_name = 'พิพัฒน์ สีมา'");

    // Seed default permissions for the 4 executive positions if not already present
    $defaults = [
        ['ผู้อำนวยการ', 1, 0, 1, 1, 1],
        ['รองผู้อำนวยการฝ่ายวิชาการ', 1, 1, 1, 1, 1],
        ['รองผู้อำนวยการฝ่ายยุทธศาสตร์และแผนงาน', 1, 1, 1, 1, 1],
        ['รองผู้อำนวยการฝ่ายกิจการนักเรียน นักศึกษา', 1, 1, 1, 1, 1],
    ];

    $stmt = $pdo->prepare("
        INSERT IGNORE INTO executive_position_permissions 
        (position, can_view_dashboard, can_adhoc_supervision, can_evaluate, can_review_plans, can_evaluate_supervisors) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    foreach ($defaults as $row) {
        $stmt->execute($row);
    }
}

/**
 * Format position title, using custom acting_title if provided (appending position if not already included),
 * or 'ครูทำหน้าที่' prefix when is_acting = 1.
 */
function formatExecutivePosition($position, $is_acting = 0, $acting_title = '') {
    $acting_title = trim((string)$acting_title);
    if ($acting_title !== '') {
        if ($position !== '' && mb_strpos($acting_title, $position, 0, 'UTF-8') === false) {
            return $acting_title . ' ' . $position;
        }
        return $acting_title;
    }
    if (!empty($is_acting) && strpos($position, 'รองผู้อำนวยการ') !== false) {
        return 'ครูทำหน้าที่ ' . $position;
    }
    return $position;
}

/**
 * Get the executive configured for a specific position on a given document date (Y-m-d).
 * Documents dated before any effective_date will not receive newer executives.
 */
function getExecutiveForDate($pdo, $position, $docDate) {
    ensureExecutiveTables($pdo);
    if (empty($docDate)) {
        $docDate = date('Y-m-d');
    } else {
        $docDate = date('Y-m-d', strtotime($docDate));
    }

    $stmt = $pdo->prepare("
        SELECT * FROM executive_settings
        WHERE position = ? AND effective_date <= ?
        ORDER BY effective_date DESC, id DESC
        LIMIT 1
    ");
    $stmt->execute([$position, $docDate]);
    $row = $stmt->fetch();
    if ($row) {
        $row['display_position'] = formatExecutivePosition($row['position'], $row['is_acting'] ?? 0, $row['acting_title'] ?? '');
    }
    return $row;
}

/**
 * Get executive record by linked user_id on a given document date.
 */
function getExecutiveByUserIdForDate($pdo, $userId, $docDate) {
    ensureExecutiveTables($pdo);
    if (empty($userId)) return null;
    $docDate = empty($docDate) ? date('Y-m-d') : date('Y-m-d', strtotime($docDate));
    $stmt = $pdo->prepare("
        SELECT * FROM executive_settings
        WHERE user_id = ? AND effective_date <= ?
        ORDER BY effective_date DESC, id DESC
        LIMIT 1
    ");
    $stmt->execute([$userId, $docDate]);
    $row = $stmt->fetch();
    if ($row) {
        $row['display_position'] = formatExecutivePosition($row['position'], $row['is_acting'] ?? 0, $row['acting_title'] ?? '');
    }
    return $row;
}

/**
 * Get the evaluator display name for a given user_id and document date.
 * If the user is linked in executive_settings, returns the name active on $docDate.
 * Otherwise falls back to $fallbackName.
 */
function getEvaluatorNameForDate($pdo, $userId, $fallbackName, $docDate) {
    ensureExecutiveTables($pdo);
    if (empty($userId) || empty($docDate)) {
        return $fallbackName;
    }
    $docDate = date('Y-m-d', strtotime($docDate));
    $stmt = $pdo->prepare("
        SELECT executive_name FROM executive_settings
        WHERE user_id = ? AND effective_date <= ?
        ORDER BY effective_date DESC, id DESC
        LIMIT 1
    ");
    $stmt->execute([$userId, $docDate]);
    $row = $stmt->fetch();
    if ($row && !empty($row['executive_name'])) {
        return $row['executive_name'];
    }
    return $fallbackName;
}

/**
 * Get permissions for an executive position.
 */
function getExecutivePositionPermissions($pdo, $position) {
    ensureExecutiveTables($pdo);
    if (empty($position)) {
        return [
            'can_view_dashboard' => 1,
            'can_adhoc_supervision' => 0,
            'can_evaluate' => 1,
            'can_review_plans' => 1,
        ];
    }

    $stmt = $pdo->prepare("SELECT * FROM executive_position_permissions WHERE position = ? LIMIT 1");
    $stmt->execute([$position]);
    $perm = $stmt->fetch();

    if ($perm) {
        return $perm;
    }

    // Fallback for generic 'ผู้บริหาร' or deputy director string
    return [
        'can_view_dashboard' => 1,
        'can_adhoc_supervision' => (strpos($position, 'รองผู้อำนวยการ') !== false) ? 1 : 0,
        'can_evaluate' => 1,
        'can_review_plans' => 1,
        'can_evaluate_supervisors' => 1,
    ];
}
?>
