<?php
$user = current_user();
$flashes = consume_flashes();
$pageTitle = $pageTitle ?? 'Dashboard';
$currentPath = str_replace('\\','/', $_SERVER['SCRIPT_NAME'] ?? '');
$notificationCount = 0;
if ($user) {
    $st = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
    $st->execute([(int)$user['id']]);
    $notificationCount = (int)$st->fetchColumn();
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e($pageTitle) ?> — <?= e(setting('school_name','GS Nyarusange')) ?></title><link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>"></head><body>
<div class="app-shell">
<?php include APP_ROOT . '/includes/sidebar.php'; ?>
<div class="main-wrap">
<header class="topbar"><div style="display:flex;align-items:center;gap:12px"><button class="icon-btn mobile-menu" data-menu-toggle aria-label="Menu"><?= icon('layers') ?></button><h2><?= e($pageTitle) ?></h2></div><div class="top-actions"><a class="icon-btn" href="<?= e(url('shared/notifications.php')) ?>" title="Notifications" style="position:relative"><?= icon('bell') ?><?php if($notificationCount): ?><span style="position:absolute;right:3px;top:3px;background:#d94b4b;color:#fff;width:17px;height:17px;border-radius:50%;font-size:10px;display:grid;place-items:center"><?= $notificationCount>9?'9+':$notificationCount ?></span><?php endif; ?></a><span class="top-pill"><?= icon('school',17) ?><span><?= e(ucfirst($user['role'] ?? 'User')) ?></span></span></div></header>
<main class="content">
<?php foreach($flashes as $f): ?><div class="alert alert-<?= e($f['type']) ?> auto-hide"><?= e($f['message']) ?></div><?php endforeach; ?>
