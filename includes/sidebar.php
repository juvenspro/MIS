<?php
$role = $user['role'] ?? '';
$menus = [
'director' => [
 ['section'=>'MAIN'],['href'=>'director/dashboard.php','icon'=>'dashboard','label'=>'Dashboard'],
 ['section'=>'SCHOOL SETUP'],['href'=>'director/academic_years.php','icon'=>'calendar','label'=>'Academic Years & Terms'],['href'=>'director/academic_structure.php','icon'=>'layers','label'=>'Academic Structure'],
 ['section'=>'USERS'],['href'=>'director/accountants.php','icon'=>'users','label'=>'Accountants'],['href'=>'director/students.php','icon'=>'student','label'=>'Students'],['href'=>'director/promotions.php','icon'=>'layers','label'=>'Student Promotion'],['href'=>'director/users.php','icon'=>'users','label'=>'Manage Users'],
 ['section'=>'FINANCE'],['href'=>'director/reports.php','icon'=>'report','label'=>'Payment Reports'],
 ['section'=>'SYSTEM'],['href'=>'shared/notifications.php','icon'=>'bell','label'=>'Notifications'],['href'=>'director/settings.php','icon'=>'settings','label'=>'School Settings'],['href'=>'director/audit.php','icon'=>'report','label'=>'Audit Trail'],
],
'accountant' => [
 ['section'=>'MAIN'],['href'=>'accountant/dashboard.php','icon'=>'dashboard','label'=>'Dashboard'],
 ['section'=>'FINANCE'],['href'=>'accountant/fees.php','icon'=>'money','label'=>'Fee Configuration'],['href'=>'accountant/payments.php','icon'=>'receipt','label'=>'Payments'],['href'=>'accountant/partial_requests.php','icon'=>'clock','label'=>'Payment Arrangements'],['href'=>'accountant/reports.php','icon'=>'report','label'=>'Reports'],
 ['section'=>'SYSTEM'],['href'=>'shared/notifications.php','icon'=>'bell','label'=>'Notifications'],
],
'student' => [
 ['section'=>'MAIN'],['href'=>'student/dashboard.php','icon'=>'dashboard','label'=>'Dashboard'],
 ['section'=>'PAYMENTS'],['href'=>'student/pay.php','icon'=>'money','label'=>'Pay Now'],['href'=>'student/history.php','icon'=>'receipt','label'=>'Payment History'],['href'=>'student/arrangements.php','icon'=>'clock','label'=>'My Arrangements'],
 ['section'=>'ACCOUNT'],['href'=>'shared/notifications.php','icon'=>'bell','label'=>'Notifications'],['href'=>'student/profile.php','icon'=>'student','label'=>'My Profile'],
]
];
$items = $menus[$role] ?? [];
$initials = implode('', array_map(fn($x)=>strtoupper(substr($x,0,1)), array_slice(preg_split('/\s+/', trim($user['full_name'] ?? 'U')),0,2)));
?>
<aside class="sidebar"><div class="sidebar-brand"><div class="sidebar-logo"><?= icon('school',25) ?></div><div><strong><?= e(setting('system_short_name','SchoolPay')) ?></strong><small><?= e(setting('school_name','GS Nyarusange')) ?></small></div></div><nav class="nav-scroll">
<?php foreach($items as $item): if(isset($item['section'])): ?><div class="nav-section"><?= e($item['section']) ?></div><?php else: $active=str_ends_with($currentPath,'/'.$item['href']); ?><a class="nav-link <?= $active?'active':'' ?>" href="<?= e(url($item['href'])) ?>"><?= icon($item['icon']) ?><span><?= e($item['label']) ?></span></a><?php endif; endforeach; ?>
</nav><div class="sidebar-user"><div class="avatar"><?= e($initials) ?></div><div class="grow"><div class="name"><?= e($user['full_name'] ?? '') ?></div><div class="role"><?= e($role) ?></div></div><a href="<?= e(url('auth/logout.php')) ?>" title="Logout"><?= icon('logout') ?></a></div></aside>
