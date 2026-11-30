<?php

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        die('Invalid or expired form token. Please go back, refresh the page, and try again.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function consume_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function setting(string $key, string $default = ''): string
{
    static $cache = [];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $stmt = db()->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    return $cache[$key] = ($row['setting_value'] ?? $default);
}

function active_academic_year(): ?array
{
    $row = db()->query('SELECT * FROM academic_years WHERE is_active = 1 ORDER BY id DESC LIMIT 1')->fetch();
    return $row ?: null;
}

function current_term(): ?array
{
    $row = db()->query('SELECT t.*, ay.name AS academic_year_name FROM terms t JOIN academic_years ay ON ay.id=t.academic_year_id WHERE t.is_current=1 ORDER BY t.id DESC LIMIT 1')->fetch();
    return $row ?: null;
}

function audit(?int $userId, string $action, string $details = ''): void
{
    $stmt = db()->prepare('INSERT INTO audit_logs (user_id, action, details, ip_address, created_at) VALUES (?, ?, ?, ?, NOW())');
    $stmt->execute([$userId, $action, $details, $_SERVER['REMOTE_ADDR'] ?? null]);
}

function create_notification(int $userId, string $title, string $message): void
{
    $stmt = db()->prepare('INSERT INTO notifications (user_id, title, message, created_at) VALUES (?, ?, ?, NOW())');
    $stmt->execute([$userId, $title, $message]);
}

function money(float|int|string $amount): string
{
    return number_format((float)$amount, 0) . ' RWF';
}

function payment_method_label(string $method): string
{
    return match ($method) {
        'mtn_momo' => 'MTN MoMo',
        'airtel_money' => 'Airtel Money',
        'ecash' => 'e-Cash',
        'bank' => 'Bank',
        default => ucfirst(str_replace('_', ' ', $method)),
    };
}

function student_current_enrollment(int $studentUserId, ?int $academicYearId = null): ?array
{
    if ($academicYearId === null) {
        $year = active_academic_year();
        if (!$year) return null;
        $academicYearId = (int)$year['id'];
    }

    $stmt = db()->prepare('SELECT se.*, c.name AS class_name, c.code AS class_code, el.id AS level_id, el.name AS level_name, el.code AS level_code, co.name AS combination_name, co.code AS combination_code, ay.name AS academic_year_name
        FROM student_enrollments se
        JOIN classes c ON c.id=se.class_id
        JOIN education_levels el ON el.id=c.education_level_id
        JOIN academic_years ay ON ay.id=se.academic_year_id
        LEFT JOIN combinations co ON co.id=se.combination_id
        WHERE se.student_user_id=? AND se.academic_year_id=? AND se.status="active" LIMIT 1');
    $stmt->execute([$studentUserId, $academicYearId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function student_payment_summary(int $studentUserId, int $termId): array
{
    $termStmt = db()->prepare('SELECT t.*, ay.id AS ay_id, ay.name AS ay_name FROM terms t JOIN academic_years ay ON ay.id=t.academic_year_id WHERE t.id=?');
    $termStmt->execute([$termId]);
    $term = $termStmt->fetch();
    if (!$term) {
        return ['required' => 0, 'paid' => 0, 'balance' => 0, 'status' => 'No term', 'items' => []];
    }

    $enrollment = student_current_enrollment($studentUserId, (int)$term['ay_id']);
    if (!$enrollment) {
        return ['required' => 0, 'paid' => 0, 'balance' => 0, 'status' => 'Not enrolled', 'items' => []];
    }

    $sponsorStmt = db()->prepare('SELECT sponsorship_type FROM student_profiles WHERE user_id=?');
    $sponsorStmt->execute([$studentUserId]);
    $sponsorship = $sponsorStmt->fetchColumn() ?: 'self';

    if ($sponsorship === 'government') {
        return ['required' => 0, 'paid' => 0, 'balance' => 0, 'status' => 'Government Sponsored', 'items' => [], 'enrollment' => $enrollment];
    }

    $feeStmt = db()->prepare('SELECT id, fee_name, amount FROM fee_structures WHERE academic_year_id=? AND term_id=? AND education_level_id=? AND is_active=1 ORDER BY fee_name');
    $feeStmt->execute([(int)$term['ay_id'], $termId, (int)$enrollment['level_id']]);
    $items = $feeStmt->fetchAll();
    $required = array_sum(array_map(fn($x) => (float)$x['amount'], $items));

    $payStmt = db()->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE student_user_id=? AND term_id=? AND status="successful"');
    $payStmt->execute([$studentUserId, $termId]);
    $paid = (float)$payStmt->fetchColumn();
    $balance = max(0, $required - $paid);

    if ($required <= 0) $status = 'Fees Not Configured';
    elseif ($paid <= 0) $status = 'Unpaid';
    elseif ($balance <= 0.00001) $status = 'Fully Paid';
    else $status = 'Partially Paid';

    return compact('required', 'paid', 'balance', 'status', 'items', 'enrollment');
}

function status_class(string $status): string
{
    $s = strtolower($status);
    if (str_contains($s, 'full') || str_contains($s, 'approved') || str_contains($s, 'sponsored') || str_contains($s, 'successful')) return 'success';
    if (str_contains($s, 'partial') || str_contains($s, 'pending')) return 'warning';
    if (str_contains($s, 'unpaid') || str_contains($s, 'rejected') || str_contains($s, 'inactive')) return 'danger';
    return 'neutral';
}

function payment_dashboard_stats(?int $termId = null): array
{
    if ($termId === null) {
        $term = current_term();
        if (!$term) return ['fully'=>0,'partial'=>0,'unpaid'=>0,'sponsored'=>0,'configured'=>0];
        $termId = (int)$term['id'];
    }
    $termStmt = db()->prepare('SELECT academic_year_id FROM terms WHERE id=?');
    $termStmt->execute([$termId]);
    $yearId = (int)$termStmt->fetchColumn();
    if (!$yearId) return ['fully'=>0,'partial'=>0,'unpaid'=>0,'sponsored'=>0,'configured'=>0];

    $stmt = db()->prepare('SELECT u.id, sp.sponsorship_type
        FROM users u
        JOIN student_profiles sp ON sp.user_id=u.id
        JOIN student_enrollments se ON se.student_user_id=u.id AND se.academic_year_id=? AND se.status="active"
        WHERE u.role="student" AND u.status="active"');
    $stmt->execute([$yearId]);
    $stats = ['fully'=>0,'partial'=>0,'unpaid'=>0,'sponsored'=>0,'configured'=>0];
    foreach ($stmt->fetchAll() as $row) {
        if ($row['sponsorship_type'] === 'government') {
            $stats['sponsored']++;
            continue;
        }
        $sum = student_payment_summary((int)$row['id'], $termId);
        if ($sum['required'] <= 0) continue;
        $stats['configured']++;
        if ($sum['status'] === 'Fully Paid') $stats['fully']++;
        elseif ($sum['status'] === 'Partially Paid') $stats['partial']++;
        else $stats['unpaid']++;
    }
    return $stats;
}

function generate_transaction_ref(): string
{
    $code=preg_replace('/[^A-Z0-9]/','',strtoupper(setting('school_code','SCH')));if($code==='')$code='SCH';return $code . '-' . date('ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));
}

function icon(string $name, int $size = 20): string
{
    $paths = [
        'dashboard' => '<path d="M3 13h8V3H3v10Zm0 8h8v-6H3v6Zm10 0h8V11h-8v10Zm0-18v6h8V3h-8Z"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'student' => '<path d="m3 10 9-5 9 5-9 5-9-5Z"/><path d="m7 12.2 5 2.8 5-2.8V17c0 1.7-2.2 3-5 3s-5-1.3-5-3v-4.8Z"/>',
        'book' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'money' => '<rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M6 9H4v6h2M18 9h2v6h-2"/>',
        'report' => '<path d="M4 19V9M10 19V5M16 19v-8M22 19V3"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.83 2.83-.06-.06A1.7 1.7 0 0 0 15 19.4a1.7 1.7 0 0 0-1 .6 1.7 1.7 0 0 0-.4 1.1V21h-4v-.1A1.7 1.7 0 0 0 8.6 19.4a1.7 1.7 0 0 0-1.88.34l-.06.06-2.83-2.83.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-.6-1 1.7 1.7 0 0 0-1.1-.4H3v-4h.1A1.7 1.7 0 0 0 4.6 8.6a1.7 1.7 0 0 0-.34-1.88l-.06-.06 2.83-2.83.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-.6 1.7 1.7 0 0 0 .4-1.1V3h4v.1A1.7 1.7 0 0 0 15.4 4.6a1.7 1.7 0 0 0 1.88-.34l.06-.06 2.83 2.83-.06.06A1.7 1.7 0 0 0 19.4 9c.2.37.55.7 1 .9.34.16.72.25 1.1.25h.1v4h-.1A1.7 1.7 0 0 0 19.4 15Z"/>',
        'bell' => '<path d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'check' => '<path d="m20 6-11 11-5-5"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'receipt' => '<path d="M6 2h12v20l-3-2-3 2-3-2-3 2V2Z"/><path d="M9 7h6M9 11h6M9 15h4"/>',
        'school' => '<path d="M3 10 12 4l9 6-9 6-9-6Z"/><path d="M5 12v6h14v-6M9 14v4M15 14v4"/>',
        'layers' => '<path d="m12 2 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 17l9 5 9-5"/>',
    ];
    $path = $paths[$name] ?? $paths['dashboard'];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}
