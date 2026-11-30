<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_role('director');

$me = current_user();
$id = (int)($_GET['id'] ?? $_POST['student_id'] ?? 0);

/**
 * Same A-Level recognition used on the registration page.
 * It works even when the level code was entered as AL, A'LEVEL, A LEVEL, etc.
 */
function edit_student_class_requires_combination(array $class): bool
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

$st = db()->prepare(
    'SELECT u.id AS user_id,u.full_name,u.phone,u.status,sp.*
     FROM users u
     JOIN student_profiles sp ON sp.user_id=u.id
     WHERE u.id=? AND u.role="student"'
);
$st->execute([$id]);
$student = $st->fetch();

if (!$student) {
    http_response_code(404);
    die('Student not found.');
}

$year = active_academic_year();
$enrollment = $year ? student_current_enrollment($id, (int)$year['id']) : null;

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

$currentNeedsCombination = $enrollment ? edit_student_class_requires_combination($enrollment) : false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $classId = (int)($_POST['class_id'] ?? 0);
    $comboId = !empty($_POST['combination_id']) ? (int)$_POST['combination_id'] : null;

    if ($year && $classId) {
        $cs = db()->prepare(
            'SELECT c.*,el.code AS level_code,el.name AS level_name
             FROM classes c
             JOIN education_levels el ON el.id=c.education_level_id
             WHERE c.id=? AND c.status="active" AND el.status="active"'
        );
        $cs->execute([$classId]);
        $class = $cs->fetch();

        if (!$class) {
            flash('danger', 'Invalid class.');
            redirect('director/edit_student.php?id='.$id);
        }

        $needsCombination = edit_student_class_requires_combination($class);

        if ($needsCombination) {
            if (!$comboId) {
                flash('danger', 'Please choose an A-Level combination for this student.');
                redirect('director/edit_student.php?id='.$id);
            }

            $comboCheck = db()->prepare('SELECT COUNT(*) FROM combinations WHERE id=? AND status="active"');
            $comboCheck->execute([$comboId]);
            if (!(int)$comboCheck->fetchColumn()) {
                flash('danger', 'Please choose a valid active A-Level combination.');
                redirect('director/edit_student.php?id='.$id);
            }

            $assignmentCount = db()->prepare('SELECT COUNT(*) FROM class_combinations WHERE class_id=?');
            $assignmentCount->execute([$classId]);
            if ((int)$assignmentCount->fetchColumn() > 0) {
                $assigned = db()->prepare('SELECT COUNT(*) FROM class_combinations WHERE class_id=? AND combination_id=?');
                $assigned->execute([$classId, $comboId]);
                if (!(int)$assigned->fetchColumn()) {
                    flash('danger', 'The selected combination is not assigned to this A-Level class.');
                    redirect('director/edit_student.php?id='.$id);
                }
            }
        } else {
            $comboId = null;
        }
    }

    try {
        $pdo = db();
        $pdo->beginTransaction();

        $pdo->prepare('UPDATE users SET full_name=?,phone=?,updated_at=NOW() WHERE id=?')->execute([
            trim($_POST['full_name'] ?? ''),
            trim($_POST['guardian_phone'] ?? ''),
            $id
        ]);

        $pdo->prepare(
            'UPDATE student_profiles
             SET reg_number=?,sex=?,father_name=?,mother_name=?,guardian_phone=?,district=?,sector=?,cell=?,village=?,sponsorship_type=?
             WHERE user_id=?'
        )->execute([
            strtoupper(trim($_POST['reg_number'] ?? '')),
            ($_POST['sex'] ?? '') ?: null,
            trim($_POST['father_name'] ?? ''),
            trim($_POST['mother_name'] ?? ''),
            trim($_POST['guardian_phone'] ?? ''),
            trim($_POST['district'] ?? ''),
            trim($_POST['sector'] ?? ''),
            trim($_POST['cell'] ?? ''),
            trim($_POST['village'] ?? ''),
            $_POST['sponsorship_type'] ?? 'self',
            $id
        ]);

        if ($year && $classId) {
            $exists = $pdo->prepare('SELECT id FROM student_enrollments WHERE student_user_id=? AND academic_year_id=?');
            $exists->execute([$id, $year['id']]);
            $eid = $exists->fetchColumn();

            if ($eid) {
                $pdo->prepare('UPDATE student_enrollments SET class_id=?,combination_id=?,status="active" WHERE id=?')
                    ->execute([$classId, $comboId, $eid]);
            } else {
                $pdo->prepare(
                    'INSERT INTO student_enrollments(student_user_id,academic_year_id,class_id,combination_id,status,created_at)
                     VALUES(?,?,?,?,"active",NOW())'
                )->execute([$id, $year['id'], $classId, $comboId]);
            }
        }

        $pdo->commit();
        audit((int)$me['id'], 'Student updated', $student['reg_number'].' / '.$student['full_name']);
        flash('success', 'Student information updated.');
        redirect('shared/student_ledger.php?id='.$id);
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        flash('danger', 'Could not update student. Registration number may already be used.');
        redirect('director/edit_student.php?id='.$id);
    }
}

$pageTitle = 'Edit Student';
include APP_ROOT.'/includes/header.php';
?>

<div class="page-head">
    <div>
        <h1><?=icon('student',30)?> Edit Student</h1>
        <div class="page-subtitle"><?=e($student['reg_number'])?> — <?=e($student['full_name'])?></div>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?=e(url('shared/student_ledger.php?id='.$id))?>">Back to Ledger</a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form method="post">
            <?=csrf_field()?>
            <input type="hidden" name="student_id" value="<?=$id?>">

            <div class="form-grid-3">
                <div class="form-group">
                    <label class="form-label">Registration Number</label>
                    <input class="form-control" name="reg_number" value="<?=e($student['reg_number'])?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Full Names</label>
                    <input class="form-control" name="full_name" value="<?=e($student['full_name'])?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Sex</label>
                    <select class="form-select" name="sex">
                        <option value="">Select</option>
                        <option <?=$student['sex'] === 'Male' ? 'selected' : ''?>>Male</option>
                        <option <?=$student['sex'] === 'Female' ? 'selected' : ''?>>Female</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Father's Name</label>
                    <input class="form-control" name="father_name" value="<?=e($student['father_name'])?>">
                </div>

                <div class="form-group">
                    <label class="form-label">Mother's Name</label>
                    <input class="form-control" name="mother_name" value="<?=e($student['mother_name'])?>">
                </div>

                <div class="form-group">
                    <label class="form-label">Parent/Guardian Telephone</label>
                    <input class="form-control" name="guardian_phone" value="<?=e($student['guardian_phone'])?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Sponsorship</label>
                    <select class="form-select" name="sponsorship_type">
                        <option value="self" <?=$student['sponsorship_type'] === 'self' ? 'selected' : ''?>>Parent / Self Sponsored</option>
                        <option value="government" <?=$student['sponsorship_type'] === 'government' ? 'selected' : ''?>>Government Sponsored</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">District</label>
                    <input class="form-control" name="district" value="<?=e($student['district'])?>">
                </div>

                <div class="form-group">
                    <label class="form-label">Sector</label>
                    <input class="form-control" name="sector" value="<?=e($student['sector'])?>">
                </div>

                <div class="form-group">
                    <label class="form-label">Cell</label>
                    <input class="form-control" name="cell" value="<?=e($student['cell'])?>">
                </div>

                <div class="form-group">
                    <label class="form-label">Village</label>
                    <input class="form-control" name="village" value="<?=e($student['village'])?>">
                </div>

                <?php if ($year): ?>
                    <div class="form-group">
                        <label class="form-label">Class — <?=e($year['name'])?></label>
                        <select class="form-select" name="class_id" data-class-select required>
                            <option value="">Select class</option>
                            <?php foreach ($classes as $c): ?>
                                <?php $requiresCombo = edit_student_class_requires_combination($c); ?>
                                <option
                                    value="<?=$c['id']?>"
                                    data-level="<?=e($c['level_code'])?>"
                                    data-class-code="<?=e($c['code'])?>"
                                    data-requires-combination="<?=$requiresCombo ? '1' : '0'?>"
                                    <?=$enrollment && (int)$enrollment['class_id'] === (int)$c['id'] ? 'selected' : ''?>
                                ><?=e($c['level_name'].' — '.$c['code'])?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group <?=$currentNeedsCombination ? '' : 'hidden'?>" data-combination-wrap>
                        <label class="form-label">A-Level Combination</label>
                        <select
                            class="form-select"
                            name="combination_id"
                            data-combination-select
                            <?=$currentNeedsCombination ? 'required' : 'disabled'?>
                        >
                            <option value="">Select combination</option>
                            <?php foreach ($combos as $co): ?>
                                <option
                                    value="<?=$co['id']?>"
                                    data-classes="<?=e(implode(',', $comboMap[$co['id']] ?? []))?>"
                                    <?=$enrollment && (int)$enrollment['combination_id'] === (int)$co['id'] ? 'selected' : ''?>
                                ><?=e($co['code'].' — '.$co['name'])?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="small text-muted" style="margin-top:6px">Required for S4, S5 and S6 students.</div>
                    </div>
                <?php endif; ?>
            </div>

            <button class="btn btn-primary">Save Changes</button>
        </form>
    </div>
</div>

<?php include APP_ROOT.'/includes/footer.php';
