<?php
// Common functions for Hospital Management System

// Sanitize input data
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    // Use ENT_QUOTES and specify encoding for safety
    return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
}

// Validate email format
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Hash password
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

// Verify password
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// Format date for display
function formatDate($date, $format = 'M d, Y') {
    return date($format, strtotime($date));
}

// Format time for display
function formatTime($time, $format = 'g:i A') {
    return date($format, strtotime($time));
}

// Format datetime for display
function formatDateTime($datetime, $format = 'M d, Y g:i A') {
    return date($format, strtotime($datetime));
}

// Automatically mark confirmed appointments that are already in the past as completed
function autoCompletePastAppointments(PDO $pdo): int {
    $stmt = $pdo->prepare("
        UPDATE appointments
           SET status = 'Completed',
               updated_at = NOW()
         WHERE LOWER(status) = 'confirmed'
           AND TIMESTAMP(appointment_date, appointment_time) <= NOW()
    ");
    $stmt->execute();
    return (int)$stmt->rowCount();
}

// Check if a doctor has at least one completed appointment with a patient
function doctorHasCompletedAppointment(PDO $pdo, $doctor_id, $patient_id) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
          FROM appointments
         WHERE doctor_id = ?
           AND patient_id = ?
           AND status = 'Completed'
    ");
    $stmt->execute([$doctor_id, $patient_id]);
    return (int)$stmt->fetchColumn() > 0;
}

// Get age from date of birth
function calculateAge($birthdate) {
    $today = new DateTime();
    $birth = new DateTime($birthdate);
    return $today->diff($birth)->y;
}

// Generate random appointment time slots
function generateTimeSlots($start_time = '09:00', $end_time = '17:00', $interval = 30) {
    $slots = [];
    $start = new DateTime($start_time);
    $end = new DateTime($end_time);
    $interval = new DateInterval('PT' . (int)$interval . 'M');

    while ($start < $end) {
        $slots[] = $start->format('H:i');
        $start->add($interval);
    }
    return $slots;
}

// Check if appointment slot is available
function isSlotAvailable(PDO $pdo, $doctor_id, $date, $time) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM appointments 
        WHERE doctor_id = ? AND appointment_date = ? AND appointment_time = ? 
          AND status != 'Cancelled'
    ");
    $stmt->execute([$doctor_id, $date, $time]);
    return $stmt->fetchColumn() == 0;
}

// Get appointment status badge class
function getStatusBadgeClass($status) {
    switch (strtolower($status)) {
        case 'pending':
            return 'badge-warning';
        case 'confirmed':
            return 'badge-success';
        case 'completed':
            return 'badge-info';
        case 'cancelled':
            return 'badge-danger';
        default:
            return 'badge-secondary';
    }
}

// Validate phone number (basic validation)
function isValidPhone($phone) {
    return preg_match('/^[\+]?[1-9][\d]{0,15}$/', $phone);
}

// Generate unique filename for uploads
function generateUniqueFilename($original_filename) {
    $extension = pathinfo($original_filename, PATHINFO_EXTENSION);
    return uniqid('', true) . '_' . time() . '.' . $extension;
}

// Get file extension
function getFileExtension($filename) {
    return strtolower(pathinfo($filename, PATHINFO_EXTENSION));
}

// Check if file is image
function isImageFile($filename) {
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    return in_array(getFileExtension($filename), $allowed_extensions, true);
}

// Truncate text
function truncateText($text, $length = 100, $suffix = '...') {
    if (strlen($text) <= $length) return $text;
    return substr($text, 0, $length) . $suffix;
}

// Get days of week array
function getDaysOfWeek() {
    return [
        'Monday', 'Tuesday', 'Wednesday', 'Thursday',
        'Friday', 'Saturday', 'Sunday'
    ];
}

// --- Working-days parsing utilities ---

function normalizeDayToken($token) {
    $token = strtolower(trim((string)$token));
    $token = rtrim($token, '.');
    if ($token === '') return null;

    $map = [
        'mon' => 'Monday', 'monday' => 'Monday',
        'tue' => 'Tuesday', 'tues' => 'Tuesday', 'tuesday' => 'Tuesday',
        'wed' => 'Wednesday', 'weds' => 'Wednesday', 'wednesday' => 'Wednesday',
        'thu' => 'Thursday', 'thur' => 'Thursday', 'thurs' => 'Thursday', 'thursday' => 'Thursday',
        'fri' => 'Friday', 'friday' => 'Friday',
        'sat' => 'Saturday', 'saturday' => 'Saturday',
        'sun' => 'Sunday', 'sunday' => 'Sunday',
    ];

    if (isset($map[$token])) return $map[$token];

    foreach (getDaysOfWeek() as $day) {
        if ($token === strtolower($day)) return $day;
    }
    return null;
}

function expandDayRange($startDay, $endDay) {
    $days = getDaysOfWeek();
    $startIndex = array_search($startDay, $days, true);
    $endIndex   = array_search($endDay, $days, true);

    if ($startIndex === false || $endIndex === false) return [];

    if ($startIndex <= $endIndex) {
        return array_slice($days, $startIndex, $endIndex - $startIndex + 1);
    }
    // Support wrapped ranges like "Friday-Monday"
    return array_merge(
        array_slice($days, $startIndex),
        array_slice($days, 0, $endIndex + 1)
    );
}

/**
 * Parse working days strings.
 * Supports examples:
 *   - "Monday-Friday", "Mon-Fri", "Fri-Mon" (wrap)
 *   - "Monday,Wednesday,Friday"
 *   - "weekdays", "weekends"
 *   - "Mon, Wed; Fri"
 */
function parseWorkingDays($working_days) {
    $working_days = trim((string)$working_days);
    if ($working_days === '') return [];

    $normalized_days = [];
    $segments = preg_split('/[,;]+/', $working_days);
    foreach ($segments as $segment) {
        $segment = trim($segment);
        if ($segment === '') continue;

        $segment_lower = strtolower($segment);

        // "weekdays"
        if (in_array($segment_lower, ['weekday', 'weekdays'], true)) {
            foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'] as $day) {
                if (!in_array($day, $normalized_days, true)) $normalized_days[] = $day;
            }
            continue;
        }

        // "weekends"
        if (in_array($segment_lower, ['weekend', 'weekends'], true)) {
            foreach (['Saturday', 'Sunday'] as $day) {
                if (!in_array($day, $normalized_days, true)) $normalized_days[] = $day;
            }
            continue;
        }

        // Ranges like "Mon-Fri"
        if (strpos($segment, '-') !== false) {
            [$startRaw, $endRaw] = array_pad(explode('-', $segment, 2), 2, '');
            $startDay = normalizeDayToken($startRaw);
            $endDay   = normalizeDayToken($endRaw);
            if ($startDay && $endDay) {
                foreach (expandDayRange($startDay, $endDay) as $day) {
                    if (!in_array($day, $normalized_days, true)) $normalized_days[] = $day;
                }
                continue;
            }
        }

        // Single token like "Tue"
        $day = normalizeDayToken($segment);
        if ($day && !in_array($day, $normalized_days, true)) {
            $normalized_days[] = $day;
        }
    }

    return $normalized_days;
}

// Check if doctor is available on specific day
function isDoctorAvailableOnDay($working_days, $day) {
    $available_days = parseWorkingDays($working_days);
    return in_array($day, $available_days, true);
}

// Get next available dates for a doctor
function getNextAvailableDates($working_days, $days_ahead = 30) {
    $available_dates = [];
    $available_days = parseWorkingDays($working_days);

    for ($i = 1; $i <= $days_ahead; $i++) {
        $date = date('Y-m-d', strtotime("+$i days"));
        $day_name = date('l', strtotime($date));
        if (in_array($day_name, $available_days, true)) {
            $available_dates[] = $date;
        }
    }
    return $available_dates;
}

// Record receptionist confirmation/rejection on an appointment
function processReceptionistAppointmentAction(PDO $pdo, int $appointmentId, int $receptionistId, string $action): array {
    $action = strtolower($action);
    $statusMap = [
        'confirm' => 'Confirmed',
        'reject'  => 'Rejected',
    ];
    if (!isset($statusMap[$action])) {
        throw new InvalidArgumentException('Unsupported appointment action.');
    }

    $stmt = $pdo->prepare("
        UPDATE appointments
           SET status = ?,
               handled_by_receptionist_id = ?,
               handled_at = NOW(),
               updated_at = NOW()
         WHERE id = ? AND LOWER(status) = 'pending'
    ");
    $stmt->execute([
        $statusMap[$action],
        $receptionistId,
        $appointmentId,
    ]);

    return [
        'success' => $stmt->rowCount() > 0,
        'status'  => $statusMap[$action],
    ];
}

// --- Schema helpers (cached) ---

if (!function_exists('tableExists')) {
    function tableExists(PDO $pdo, string $table): bool {
        static $cache = [];
        if (!array_key_exists($table, $cache)) {
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                  FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
            ");
            $stmt->execute([$table]);
            $cache[$table] = (bool)$stmt->fetchColumn();
        }
        return $cache[$table];
    }
}

if (!function_exists('columnExists')) {
    function columnExists(PDO $pdo, string $table, string $column): bool {
        static $cache = [];
        $key = $table . '.' . $column;

        if (!array_key_exists($key, $cache)) {
            if (!tableExists($pdo, $table)) {
                $cache[$key] = false;
            } else {
                $stmt = $pdo->prepare("
                    SELECT COUNT(*)
                      FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE()
                       AND TABLE_NAME = ?
                       AND COLUMN_NAME = ?
                ");
                $stmt->execute([$table, $column]);
                $cache[$key] = (bool)$stmt->fetchColumn();
            }
        }
        return $cache[$key];
    }
}
