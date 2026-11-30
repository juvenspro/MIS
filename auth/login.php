<?php
require_once __DIR__ . '/../includes/bootstrap.php';
if (current_user()) redirect(role_home(current_user()['role']));
$error=''; $tab=$_POST['login_type'] ?? 'staff';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $tab=$_POST['login_type'] ?? 'staff';
    $password=$_POST['password'] ?? '';
    if ($tab==='student') {
        $identifier=trim($_POST['reg_number'] ?? '');
        $stmt=db()->prepare('SELECT u.* FROM users u JOIN student_profiles sp ON sp.user_id=u.id WHERE u.role="student" AND sp.reg_number=? LIMIT 1');
    } else {
        $identifier=strtolower(trim($_POST['email'] ?? ''));
        $stmt=db()->prepare('SELECT * FROM users WHERE role IN ("director","accountant") AND LOWER(email)=? LIMIT 1');
    }
    $stmt->execute([$identifier]); $user=$stmt->fetch();
    if ($user && $user['status']==='active' && password_verify($password,$user['password_hash'])) {
        session_regenerate_id(true); $_SESSION['user_id']=(int)$user['id'];
        audit((int)$user['id'],'Login','Successful login');
        redirect((int)$user['must_change_password']===1 ? 'auth/change_password.php' : role_home($user['role']));
    }
    $error='Invalid login credentials or inactive account.';
}
$school=setting('school_name','GS Nyarusange');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login — <?= e($school) ?></title><link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>"></head><body class="auth-page"><div class="auth-card">
<section class="auth-brand"><div class="brand-mark"><?=e(setting('school_code','GSN'))?></div><h1>School Fees & Feeding Payment System</h1><div class="sub"><?= e($school) ?><br>Digital payments, balances and school finance records</div><div class="feature-list"><div class="feature-item"><?= icon('school') ?><span><strong>Director</strong> — school setup, students, users and reports</span></div><div class="feature-item"><?= icon('money') ?><span><strong>Accountant</strong> — fees, payments and arrangements</span></div><div class="feature-item"><?= icon('student') ?><span><strong>Student</strong> — check balance, pay and keep digital evidence</span></div></div></section>
<section class="auth-form-wrap"><h2>Welcome back</h2><div class="text-muted">Sign in to access your dashboard</div><?php if($error): ?><div class="alert alert-danger" style="margin-top:20px"><?= e($error) ?></div><?php endif; ?>
<div class="auth-tabs"><button type="button" class="auth-tab <?= $tab==='staff'?'active':'' ?>" data-tab="staff"><?= icon('users',17) ?> Staff Login</button><button type="button" class="auth-tab <?= $tab==='student'?'active':'' ?>" data-tab="student"><?= icon('student',17) ?> Student Login</button></div>
<form method="post" id="loginForm"><?= csrf_field() ?><input type="hidden" name="login_type" id="loginType" value="<?= e($tab) ?>">
<div id="staffFields" class="<?= $tab==='student'?'hidden':'' ?>"><div class="form-group"><label class="form-label">Email Address</label><input class="form-control" type="email" name="email" placeholder="Enter your email address" value="<?= e($_POST['email'] ?? '') ?>"><div class="input-help">Director and accountants use their email address.</div></div></div>
<div id="studentFields" class="<?= $tab==='staff'?'hidden':'' ?>"><div class="form-group"><label class="form-label">Registration Number</label><input class="form-control" name="reg_number" placeholder="Enter your registration number" value="<?= e($_POST['reg_number'] ?? '') ?>"><div class="input-help">Students use their school registration number.</div></div></div>
<div class="form-group"><label class="form-label">Password</label><div style="position:relative"><input class="form-control" style="padding-right:48px" id="loginPassword" type="password" name="password" required placeholder="Enter your password"><button type="button" class="icon-btn" data-password-toggle="#loginPassword" style="position:absolute;right:5px;top:4px;background:transparent">◉</button></div></div>
<button class="btn btn-primary btn-block" type="submit" style="padding:14px"><?= icon('logout',18) ?> Sign In</button></form><div class="text-muted small" style="text-align:center;margin-top:34px">© <?= date('Y') ?> <?= e($school) ?> — SchoolPay</div></section></div>
<script>document.querySelectorAll('[data-tab]').forEach(b=>b.onclick=()=>{document.querySelectorAll('[data-tab]').forEach(x=>x.classList.remove('active'));b.classList.add('active');const s=b.dataset.tab==='student';document.getElementById('loginType').value=s?'student':'staff';document.getElementById('staffFields').classList.toggle('hidden',s);document.getElementById('studentFields').classList.toggle('hidden',!s)});</script><script src="<?= e(url('assets/js/app.js')) ?>"></script></body></html>
