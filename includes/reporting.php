<?php

function payment_report_rows(int $yearId, int $termId, int $classId = 0, string $statusFilter = '', string $q = ''): array
{
    $params = [$yearId];
    $where = 'WHERE se.academic_year_id=? AND se.status="active" AND u.role="student" AND u.status="active"';
    if ($classId > 0) { $where .= ' AND se.class_id=?'; $params[] = $classId; }
    if ($q !== '') { $where .= ' AND (u.full_name LIKE ? OR sp.reg_number LIKE ?)'; $params[] = '%'.$q.'%'; $params[] = '%'.$q.'%'; }
    $sql = 'SELECT u.id,u.full_name,sp.reg_number,sp.sponsorship_type,sp.guardian_phone,c.id class_id,c.code class_code,c.name class_name,el.name level_name,co.code combination_code
      FROM student_enrollments se
      JOIN users u ON u.id=se.student_user_id
      JOIN student_profiles sp ON sp.user_id=u.id
      JOIN classes c ON c.id=se.class_id
      JOIN education_levels el ON el.id=c.education_level_id
      LEFT JOIN combinations co ON co.id=se.combination_id
      '.$where.' ORDER BY c.sort_order,u.full_name';
    $st = db()->prepare($sql); $st->execute($params); $rows=[];
    foreach ($st->fetchAll() as $r) {
        $sum = student_payment_summary((int)$r['id'], $termId);
        $r['required'] = $sum['required']; $r['paid'] = $sum['paid']; $r['balance'] = $sum['balance']; $r['payment_status'] = $sum['status'];
        if ($statusFilter !== '' && strtolower(str_replace(' ','_',$sum['status'])) !== $statusFilter) continue;
        $rows[] = $r;
    }
    return $rows;
}

function report_totals(array $rows): array
{
    $out=['students'=>count($rows),'required'=>0,'paid'=>0,'balance'=>0,'fully'=>0,'partial'=>0,'unpaid'=>0,'sponsored'=>0];
    foreach($rows as $r){$out['required']+=(float)$r['required'];$out['paid']+=(float)$r['paid'];$out['balance']+=(float)$r['balance'];$s=$r['payment_status'];if($s==='Fully Paid')$out['fully']++;elseif($s==='Partially Paid')$out['partial']++;elseif($s==='Unpaid')$out['unpaid']++;elseif($s==='Government Sponsored')$out['sponsored']++;}
    return $out;
}
