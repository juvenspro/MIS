<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_role('director');
$user=current_user();

$years=db()->query('SELECT * FROM academic_years ORDER BY id DESC')->fetchAll();
$classes=db()->query('SELECT c.*,el.name level_name,el.code level_code FROM classes c JOIN education_levels el ON el.id=c.education_level_id WHERE c.status="active" AND el.status="active" ORDER BY el.sort_order,c.sort_order')->fetchAll();
$combos=db()->query('SELECT * FROM combinations WHERE status="active" ORDER BY code')->fetchAll();

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $sourceYear=(int)($_POST['source_year_id']??0);
    $sourceClass=(int)($_POST['source_class_id']??0);
    $sourceCombo=(int)($_POST['source_combination_id']??0);
    $targetYear=(int)($_POST['target_year_id']??0);
    $targetClass=(int)($_POST['target_class_id']??0);
    $targetCombo=!empty($_POST['target_combination_id'])?(int)$_POST['target_combination_id']:null;
    $studentIds=array_values(array_unique(array_map('intval',$_POST['student_ids']??[])));

    if(!$sourceYear||!$sourceClass||!$targetYear||$sourceYear===$targetYear||!$targetClass||!$studentIds){
        flash('danger','Choose source year, a different target year, target class and at least one student.');
        redirect('director/promotions.php');
    }

    $classSt=db()->prepare('SELECT c.*,el.code level_code FROM classes c JOIN education_levels el ON el.id=c.education_level_id WHERE c.id=? AND c.status="active"');
    $classSt->execute([$targetClass]);$class=$classSt->fetch();
    if(!$class){flash('danger','Invalid target class.');redirect('director/promotions.php');}
    if($class['level_code']==='ALEVEL'){
        if(!$targetCombo){flash('danger','Choose the target A-Level combination.');redirect('director/promotions.php');}
        $cc=db()->prepare('SELECT COUNT(*) FROM class_combinations WHERE class_id=? AND combination_id=?');$cc->execute([$targetClass,$targetCombo]);
        if(!(int)$cc->fetchColumn()){flash('danger','The target combination is not assigned to that class.');redirect('director/promotions.php');}
    } else {$targetCombo=null;}

    $pdo=db();$pdo->beginTransaction();
    try{
        $check=$pdo->prepare('SELECT COUNT(*) FROM student_enrollments WHERE student_user_id=? AND academic_year_id=?');
        $insert=$pdo->prepare('INSERT INTO student_enrollments(student_user_id,academic_year_id,class_id,combination_id,status,created_at) VALUES(?,?,?,?,"active",NOW())');
        $update=$pdo->prepare('UPDATE student_enrollments SET class_id=?,combination_id=?,status="active" WHERE student_user_id=? AND academic_year_id=?');
        $done=0;
        foreach($studentIds as $sid){
            $srcSql='SELECT COUNT(*) FROM student_enrollments WHERE student_user_id=? AND academic_year_id=? AND class_id=? AND status="active"';$srcParams=[$sid,$sourceYear,$sourceClass];if($sourceCombo){$srcSql.=' AND combination_id=?';$srcParams[]=$sourceCombo;}$src=$pdo->prepare($srcSql);$src->execute($srcParams);
            if(!(int)$src->fetchColumn())continue;
            $check->execute([$sid,$targetYear]);
            if((int)$check->fetchColumn())$update->execute([$targetClass,$targetCombo,$sid,$targetYear]);
            else $insert->execute([$sid,$targetYear,$targetClass,$targetCombo]);
            $done++;
        }
        $pdo->commit();
        audit((int)$user['id'],'Students promoted',$done.' students moved/enrolled into target year ID '.$targetYear);
        flash('success',$done.' student(s) promoted/enrolled into the target academic year.');
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('danger','Promotion could not be completed.');}
    redirect('director/promotions.php');
}

$sourceYear=(int)($_GET['source_year_id']??0);
$sourceClass=(int)($_GET['source_class_id']??0);
$sourceCombo=(int)($_GET['source_combination_id']??0);
$rows=[];
if($sourceYear&&$sourceClass){
    $params=[$sourceYear,$sourceClass];
    $where='se.academic_year_id=? AND se.class_id=? AND se.status="active" AND u.status="active"';
    if($sourceCombo){$where.=' AND se.combination_id=?';$params[]=$sourceCombo;}
    $st=db()->prepare('SELECT u.id,u.full_name,sp.reg_number,c.code class_code,co.code combination_code FROM student_enrollments se JOIN users u ON u.id=se.student_user_id JOIN student_profiles sp ON sp.user_id=u.id JOIN classes c ON c.id=se.class_id LEFT JOIN combinations co ON co.id=se.combination_id WHERE '.$where.' ORDER BY u.full_name');
    $st->execute($params);$rows=$st->fetchAll();
}
$pageTitle='Student Promotion';
include APP_ROOT.'/includes/header.php';
?>
<div class="page-head"><div><h1><?=icon('layers',30)?> Student Promotion</h1><div class="page-subtitle">Move continuing learners into a new academic year without re-registering their personal details.</div></div></div>
<div class="card"><div class="card-header"><h3>1. Find Students to Promote</h3></div><div class="card-body"><form method="get" class="form-grid-3"><div class="form-group"><label class="form-label">Source Academic Year</label><select class="form-select" name="source_year_id" required><option value="">Select year</option><?php foreach($years as $y):?><option value="<?=$y['id']?>" <?=$sourceYear===$y['id']?'selected':''?>><?=e($y['name'])?></option><?php endforeach?></select></div><div class="form-group"><label class="form-label">Source Class</label><select class="form-select" name="source_class_id" required><option value="">Select class</option><?php foreach($classes as $c):?><option value="<?=$c['id']?>" <?=$sourceClass===$c['id']?'selected':''?>><?=e($c['code'].' — '.$c['level_name'])?></option><?php endforeach?></select></div><div class="form-group"><label class="form-label">Source Combination (optional)</label><select class="form-select" name="source_combination_id"><option value="">All combinations</option><?php foreach($combos as $co):?><option value="<?=$co['id']?>" <?=$sourceCombo===$co['id']?'selected':''?>><?=e($co['code'])?></option><?php endforeach?></select></div><div><button class="btn btn-primary">Load Students</button></div></form></div></div>

<?php if($sourceYear&&$sourceClass):?>
<form method="post" style="margin-top:20px"><?=csrf_field()?><input type="hidden" name="source_year_id" value="<?=$sourceYear?>"><input type="hidden" name="source_class_id" value="<?=$sourceClass?>"><input type="hidden" name="source_combination_id" value="<?=$sourceCombo?>">
<div class="card"><div class="card-header"><h3>2. Select Students</h3><span class="badge badge-neutral"><?=count($rows)?> found</span></div><div class="table-wrap"><table class="table"><thead><tr><th><input type="checkbox" id="selectAll"></th><th>Reg No.</th><th>Student</th><th>Current Class</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><input type="checkbox" name="student_ids[]" value="<?=$r['id']?>"></td><td><strong><?=e($r['reg_number'])?></strong></td><td><?=e($r['full_name'])?></td><td><?=e(trim($r['class_code'].' '.($r['combination_code']??'')))?></td></tr><?php endforeach?></tbody></table><?php if(!$rows):?><div class="empty">No students found in the selected source class.</div><?php endif?></div></div>
<div class="card" style="margin-top:20px"><div class="card-header"><h3>3. Choose Destination</h3></div><div class="card-body"><div class="form-grid-3"><div class="form-group"><label class="form-label">Target Academic Year</label><select class="form-select" name="target_year_id" required><option value="">Select target year</option><?php foreach($years as $y):if($y['id']!=$sourceYear):?><option value="<?=$y['id']?>"><?=e($y['name'])?></option><?php endif;endforeach?></select></div><div class="form-group"><label class="form-label">Target Class</label><select class="form-select" name="target_class_id" data-class-select required><option value="">Select target class</option><?php foreach($classes as $c):?><option value="<?=$c['id']?>" data-level="<?=e($c['level_code'])?>"><?=e($c['code'].' — '.$c['level_name'])?></option><?php endforeach?></select></div><div class="form-group hidden" data-combination-wrap><label class="form-label">Target Combination</label><select class="form-select" name="target_combination_id"><option value="">Select combination</option><?php $map=[];foreach(db()->query('SELECT class_id,combination_id FROM class_combinations')->fetchAll() as $m){$map[$m['combination_id']][]=$m['class_id'];}foreach($combos as $co):?><option value="<?=$co['id']?>" data-classes="<?=e(implode(',',$map[$co['id']]??[]))?>"><?=e($co['code'].' — '.$co['name'])?></option><?php endforeach?></select></div></div><div class="alert alert-info">Promotion creates or updates the learner's enrollment for the target academic year. Historical enrollments and payment records are kept.</div><button class="btn btn-primary" <?=$rows?'':'disabled'?> data-confirm="Promote the selected students to this target class?">Promote Selected Students</button></div></div>
</form><script>document.getElementById('selectAll')?.addEventListener('change',e=>document.querySelectorAll('input[name="student_ids[]"]').forEach(x=>x.checked=e.target.checked));</script>
<?php endif?>
<?php include APP_ROOT.'/includes/footer.php';
