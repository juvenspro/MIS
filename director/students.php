<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_role('director');

$user = current_user();
$year = active_academic_year();

/**
 * A class needs a combination when it belongs to A-Level.
 * This deliberately does NOT depend only on the exact level code "ALEVEL".
 * It also recognises common names/codes such as A'LEVEL, A LEVEL, AL, S4, S5 and S6.
 */
function student_form_class_requires_combination(array $class): bool
{
    $levelCode = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string)($class['level_code'] ?? '')));
    $levelName = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string)($class['level_name'] ?? '')));
    $classCode = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string)($class['code'] ?? $class['class_code'] ?? '')));

    if (in_array($classCode, ['S4', 'S5', 'S6'], true)) {
        return true;
    }

    if (strpos($levelCode, 'ALEVEL') !== false || strpos($levelName, 'ALEVEL') !== false) {
        return true;
    }

    return in_array($levelCode, ['AL', 'ADVANCEDLEVEL'], true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'create';

    if ($action === 'create') {
        if (!$year) {
            flash('danger', 'Create and activate an academic year before registering students.');
            redirect('director/students.php');
        }

        $full = trim($_POST['full_name'] ?? '');
        $reg = strtoupper(trim($_POST['reg_number'] ?? ''));
        $phone = trim($_POST['guardian_phone'] ?? '');
        $classId = (int)($_POST['class_id'] ?? 0);
        $comboId = !empty($_POST['combination_id']) ? (int)$_POST['combination_id'] : null;

        $classSt = db()->prepare(
            'SELECT c.*, el.code AS level_code, el.name AS level_name
             FROM classes c
             JOIN education_levels el ON el.id=c.education_level_id
             WHERE c.id=? AND c.status="active" AND el.status="active"'
        );
        $classSt->execute([$classId]);
        $class = $classSt->fetch();

        if (!$class) {
            flash('danger', 'Please choose a valid active class.');
            redirect('director/students.php');
        }

        $needsCombination = student_form_class_requires_combination($class);

        if ($needsCombination) {
            if (!$comboId) {
                flash('danger', 'Please choose an A-Level combination for this student.');
                redirect('director/students.php');
            }

            // The selected combination itself must be active.
            $comboCheck = db()->prepare('SELECT COUNT(*) FROM combinations WHERE id=? AND status="active"');
            $comboCheck->execute([$comboId]);
            if (!(int)$comboCheck->fetchColumn()) {
                flash('danger', 'Please choose a valid active A-Level combination.');
                redirect('director/students.php');
            }

            // If the school has explicitly assigned combinations to this class,
            // enforce that assignment. If no assignments exist yet, all active
            // combinations remain available so registration is not blocked.
            $assignmentCount = db()->prepare('SELECT COUNT(*) FROM class_combinations WHERE class_id=?');
            $assignmentCount->execute([$classId]);
            if ((int)$assignmentCount->fetchColumn() > 0) {
                $assigned = db()->prepare('SELECT COUNT(*) FROM class_combinations WHERE class_id=? AND combination_id=?');
                $assigned->execute([$classId, $comboId]);
                if (!(int)$assigned->fetchColumn()) {
                    flash('danger', 'The selected combination is not assigned to this A-Level class.');
                    redirect('director/students.php');
                }
            }
        } else {
            $comboId = null;
        }

        try {
            $pdo = db();
            $pdo->beginTransaction();

            $st = $pdo->prepare(
                'INSERT INTO users(role,full_name,email,phone,password_hash,must_change_password,status,created_by,created_at)
                 VALUES("student",?,NULL,?,?,1,"active",?,NOW())'
            );
            $st->execute([
                $full,
                $phone,
                password_hash(STUDENT_DEFAULT_PASSWORD, PASSWORD_DEFAULT),
                $user['id']
            ]);
            $uid = (int)$pdo->lastInsertId();

            $st = $pdo->prepare(
                'INSERT INTO student_profiles
                 (user_id,reg_number,sex,father_name,mother_name,guardian_phone,district,sector,cell,village,sponsorship_type,created_at)
                 VALUES(?,?,?,?,?,?,?,?,?,?,?,NOW())'
            );
            $st->execute([
                $uid,
                $reg,
                ($_POST['sex'] ?? '') ?: null,
                trim($_POST['father_name'] ?? ''),
                trim($_POST['mother_name'] ?? ''),
                $phone,
                trim($_POST['district'] ?? ''),
                trim($_POST['sector'] ?? ''),
                trim($_POST['cell'] ?? ''),
                trim($_POST['village'] ?? ''),
                $_POST['sponsorship_type'] ?? 'self'
            ]);

            $st = $pdo->prepare(
                'INSERT INTO student_enrollments(student_user_id,academic_year_id,class_id,combination_id,status,created_at)
                 VALUES(?,?,?,?,"active",NOW())'
            );
            $st->execute([$uid, $year['id'], $classId, $comboId]);

            $pdo->commit();
            audit((int)$user['id'], 'Student registered', $reg.' - '.$full);
            flash('success', 'Student registered. Default password: '.STUDENT_DEFAULT_PASSWORD);
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            flash('danger', 'Could not register student. Registration number may already exist.');
        }

        redirect('director/students.php');
    }
}

$q = trim($_GET['q'] ?? '');
$classFilter = (int)($_GET['class_id'] ?? 0);
$params = [];
$where = 'WHERE u.role="student"';

if ($q !== '') {
    $where .= ' AND (u.full_name LIKE ? OR sp.reg_number LIKE ?)';
    $params[] = '%'.$q.'%';
    $params[] = '%'.$q.'%';
}

if ($classFilter) {
    $where .= ' AND se.class_id=?';
    $params[] = $classFilter;
}

$sql = 'SELECT u.id AS user_id,u.full_name,u.phone,u.status,u.created_at,
               sp.*,c.name AS class_name,c.code AS class_code,
               el.code AS level_code,co.code AS combination_code,
               ay.name AS academic_year_name
        FROM users u
        JOIN student_profiles sp ON sp.user_id=u.id
        LEFT JOIN student_enrollments se ON se.student_user_id=u.id AND se.status="active"
        LEFT JOIN classes c ON c.id=se.class_id
        LEFT JOIN education_levels el ON el.id=c.education_level_id
        LEFT JOIN combinations co ON co.id=se.combination_id
        LEFT JOIN academic_years ay ON ay.id=se.academic_year_id
        '.$where.'
        ORDER BY u.id DESC LIMIT 250';

$st = db()->prepare($sql);
$st->execute($params);
$students = $st->fetchAll();

$classes = db()->query(
    'SELECT c.*,el.name AS level_name,el.code AS level_code
     FROM classes c
     JOIN education_levels el ON el.id=c.education_level_id
     WHERE c.status="active" AND el.status="active"
     ORDER BY el.sort_order,c.sort_order,c.id'
)->fetchAll();

$combos = db()->query('SELECT * FROM combinations WHERE status="active" ORDER BY code')->fetchAll();

$comboMap = [];
foreach (db()->query('SELECT class_id,combination_id FROM class_combinations')->fetchAll() as $m) {
    $comboMap[$m['combination_id']][] = $m['class_id'];
}

$pageTitle = 'Students';
include APP_ROOT.'/includes/header.php';
?>

<div class="page-head">
    <div>
        <h1><?=icon('student',30)?> Students</h1>
        <div class="page-subtitle">Register, search and view learners in the active academic year.</div>
    </div>
</div>

<?php if (!$year): ?>
    <div class="alert alert-warning">
        No active academic year.
        <a class="strong" href="<?=e(url('director/academic_years.php'))?>">Set one here</a>
        before registering students.
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3>Register Student</h3>
        <span class="badge badge-neutral">Default password: <?=e(STUDENT_DEFAULT_PASSWORD)?></span>
    </div>

    <div class="card-body">
        <form method="post">
            <?=csrf_field()?>
            <input type="hidden" name="action" value="create">

            <div class="form-grid-3">
                <div class="form-group">
                    <label class="form-label">Class</label>
                    <select class="form-select" name="class_id" data-class-select required>
                        <option value="">Select class</option>
                        <?php foreach ($classes as $c): ?>
                            <?php $requiresCombo = student_form_class_requires_combination($c); ?>
                            <option
                                value="<?=$c['id']?>"
                                data-level="<?=e($c['level_code'])?>"
                                data-class-code="<?=e($c['code'])?>"
                                data-requires-combination="<?=$requiresCombo ? '1' : '0'?>"
                            ><?=e($c['level_name'].' — '.$c['code'])?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group hidden" data-combination-wrap>
                    <label class="form-label">A-Level Combination</label>
                    <select class="form-select" name="combination_id" data-combination-select disabled>
                        <option value="">Select combination</option>
                        <?php foreach ($combos as $co): ?>
                            <option
                                value="<?=$co['id']?>"
                                data-classes="<?=e(implode(',', $comboMap[$co['id']] ?? []))?>"
                            ><?=e($co['code'].' — '.$co['name'])?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="small text-muted" style="margin-top:6px">Required for S4, S5 and S6 students.</div>
                </div>

                <div class="form-group">
                    <label class="form-label">Registration Number</label>
                    <input class="form-control" name="reg_number" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Full Names</label>
                    <input class="form-control" name="full_name" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Sex</label>
                    <select class="form-select" name="sex">
                        <option value="">Select</option>
                        <option>Male</option>
                        <option>Female</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Father's Name</label>
                    <input class="form-control" name="father_name">
                </div>

                <div class="form-group">
                    <label class="form-label">Mother's Name</label>
                    <input class="form-control" name="mother_name">
                </div>

                <div class="form-group">
                    <label class="form-label">Parent/Guardian Telephone</label>
                    <input class="form-control" name="guardian_phone" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Sponsorship</label>
                    <select class="form-select" name="sponsorship_type" required>
                        <option value="self">Parent / Self Sponsored</option>
                        <option value="government">Government Sponsored</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">District</label>
                    <input class="form-control" name="district" placeholder="District">
                </div>

                <div class="form-group">
                    <label class="form-label">Sector</label>
                    <input class="form-control" name="sector" placeholder="Sector">
                </div>

                <div class="form-group">
                    <label class="form-label">Cell</label>
                    <input class="form-control" name="cell" placeholder="Cell">
                </div>

                <div class="form-group">
                    <label class="form-label">Village</label>
                    <input class="form-control" name="village" placeholder="Village">
                </div>
            </div>

            <button class="btn btn-primary" <?=$year ? '' : 'disabled'?>>
                <?=icon('plus',18)?> Register Student
            </button>
        </form>
    </div>
</div>

<div class="card" style="margin-top:20px">
    <div class="card-header"><h3>Student Directory</h3></div>

    <div class="filters">
        <form method="get" class="toolbar">
            <div class="form-group search-box">
                <?=icon('search',18)?>
                <input class="form-control" name="q" value="<?=e($q)?>" placeholder="Search name or registration number">
            </div>

            <div class="form-group">
                <select class="form-select" name="class_id">
                    <option value="">All classes</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?=$c['id']?>" <?=$classFilter === (int)$c['id'] ? 'selected' : ''?>><?=e($c['code'])?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button class="btn btn-secondary">Search</button>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Reg No.</th>
                    <th>Student</th>
                    <th>Class</th>
                    <th>Guardian</th>
                    <th>Sponsorship</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $s): ?>
                    <tr>
                        <td><strong><?=e($s['reg_number'])?></strong></td>
                        <td>
                            <?=e($s['full_name'])?>
                            <div class="small text-muted"><?=e(trim(($s['district'] ?? '').' '.($s['sector'] ?? '')))?></div>
                        </td>
                        <td>
                            <?=e(trim(($s['class_code'] ?? '').' '.($s['combination_code'] ?? '')))?><div class="small text-muted"><?=e($s['academic_year_name'] ?? '')?></div>
                        </td>
                        <td><?=e($s['guardian_phone'])?></td>
                        <td>
                            <span class="badge <?=$s['sponsorship_type'] === 'government' ? 'badge-success' : 'badge-neutral'?>">
                                <?=e($s['sponsorship_type'] === 'government' ? 'Government Sponsored' : 'Parent/Self')?>
                            </span>
                        </td>
                        <td><span class="badge badge-<?=e(status_class($s['status']))?>"><?=e(ucfirst($s['status']))?></span></td>
                        <td><a class="btn btn-outline btn-sm" href="<?=e(url('shared/student_ledger.php?id='.$s['user_id']))?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if (!$students): ?>
            <div class="empty">No matching students found.</div>
        <?php endif; ?>
    </div>
</div>

<?php include APP_ROOT.'/includes/footer.php';
