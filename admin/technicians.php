<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('admin');
$baseUrl = rtrim((string)SCHOOL_CARE_BASE_URL, '/');
$keyword = trim((string)($_GET['q'] ?? ''));
$params = [];
$sql = <<<SQL
SELECT u.id,u.name,u.username,u.email,u.phone,u.is_active,u.last_login_at,u.created_at,
       COUNT(DISTINCT t.id) AS total_tickets,
       COUNT(DISTINCT CASE WHEN t.assigned_to=u.id AND s.name IN ('Assigned','In Progress') THEN t.id END) AS active_tickets,
       COUNT(DISTINCT CASE WHEN t.assigned_to=u.id AND s.name='Assigned' THEN t.id END) AS assigned_tickets,
       COUNT(DISTINCT CASE WHEN t.assigned_to=u.id AND s.name='In Progress' THEN t.id END) AS in_progress_tickets,
       COUNT(DISTINCT CASE WHEN s.name IN ('Resolved','Closed') THEN t.id END) AS completed_tickets,
       MAX(t.updated_at) AS last_ticket_activity,
       ROUND(AVG(CASE WHEN s.name IN ('Resolved','Closed') THEN TIMESTAMPDIFF(MINUTE,t.created_at,COALESCE(t.resolved_at,t.closed_at,t.updated_at)) END),1) AS avg_resolution_minutes
FROM users u
LEFT JOIN (
    SELECT ticket_id, technician_id FROM ticket_assignments
    UNION
    SELECT id AS ticket_id, assigned_to AS technician_id FROM tickets WHERE assigned_to IS NOT NULL
) assignment_scope ON assignment_scope.technician_id=u.id
LEFT JOIN tickets t ON t.id=assignment_scope.ticket_id AND t.deleted_at IS NULL
LEFT JOIN ticket_statuses s ON s.id=t.status_id
WHERE u.role='technician' AND u.deleted_at IS NULL
SQL;
if ($keyword !== '') {
    $sql .= ' AND (u.name LIKE :q_name OR u.username LIKE :q_user OR u.email LIKE :q_email)';
    $term = '%'.$keyword.'%';
    $params = ['q_name'=>$term,'q_user'=>$term,'q_email'=>$term];
}
$sql .= ' GROUP BY u.id ORDER BY active_tickets DESC, completed_tickets DESC, u.name ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$technicians = $stmt->fetchAll(PDO::FETCH_ASSOC);
$summary = $pdo->query("SELECT COUNT(*) AS active_techs FROM users WHERE role='technician' AND is_active=1 AND deleted_at IS NULL")->fetch(PDO::FETCH_ASSOC) ?: [];
$totalTechnicians = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='technician' AND deleted_at IS NULL")->fetchColumn();
$queue = $pdo->query("SELECT COUNT(*) FROM tickets t INNER JOIN ticket_statuses s ON s.id=t.status_id WHERE t.assigned_to IS NULL AND t.deleted_at IS NULL AND s.name='Open'")->fetchColumn();
$fmtMinutes = static function ($minutes): string {
    if ($minutes === null || $minutes === '') return 'Belum ada data';
    $n = (int)$minutes;
    if ($n < 60) return $n.' menit';
    $hours = intdiv($n,60); $remaining = $n%60;
    return $hours.' jam'.($remaining ? ' '.$remaining.' menit' : '');
};
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/management.css"><title>Monitoring Teknisi | School Care</title><style>
*{box-sizing:border-box}body{margin:0;background:#f4f7f9;color:#102c4c;font-family:Arial,sans-serif}.main{max-width:1280px;margin:30px auto;padding:0 20px}.top{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:22px}h1{font-size:27px;margin:0 0 6px}.muted{color:#64748b;font-size:13px;line-height:1.55}.btn{display:inline-block;padding:10px 14px;border-radius:9px;background:#102c4c;color:white;text-decoration:none;font-weight:700;font-size:13px}.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:18px}.stat,.panel{background:#fff;border:1px solid #e2e8f0;border-radius:13px;padding:19px}.stat span{display:block;color:#64748b;font-size:12px}.stat strong{display:block;font-size:26px;margin-top:7px}.panel{padding:0;overflow:hidden}.panel-head{padding:19px 21px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;gap:14px;align-items:center;flex-wrap:wrap}.panel-head h2{font-size:18px;margin:0 0 5px}.search{display:flex;gap:8px}.search input{padding:10px;border:1px solid #cbd5e1;border-radius:8px;min-width:240px}.search button{padding:10px 13px;border:0;border-radius:8px;background:#0f766e;color:white;font-weight:700}.table-wrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:900px}th,td{text-align:left;padding:13px 15px;border-bottom:1px solid #edf1f5;font-size:13px}th{color:#64748b;background:#f8fafc;font-size:11px;text-transform:uppercase;letter-spacing:.04em}tr:last-child td{border-bottom:0}.person{font-weight:700}.sub{display:block;color:#64748b;font-size:11px;margin-top:4px}.badge{display:inline-block;border-radius:20px;padding:5px 8px;background:#e0f2fe;color:#075985;font-size:11px;font-weight:700}.badge.off{background:#f1f5f9;color:#64748b}.progress{height:7px;background:#e2e8f0;border-radius:10px;overflow:hidden;margin-top:6px}.progress i{display:block;height:100%;background:#0f766e}.empty{padding:38px;text-align:center;color:#64748b}@media(max-width:650px){.stats{grid-template-columns:1fr}.main{padding:0 12px}.search{width:100%}.search input{min-width:0;flex:1}}
</style></head><body><?php require __DIR__.'/../includes/sidebar.php'; ?><main class="main">
<header class="top"><div><h1>Monitoring Teknisi</h1><div class="muted">Pantau distribusi tiket dan beban kerja setiap teknisi.</div></div><a class="btn" href="<?=e($baseUrl)?>/tickets/workflow.php">Buka Workflow Tiket</a></header>
<section class="stats"><article class="stat"><span>Teknisi Aktif</span><strong><?=number_format((int)($summary['active_techs']??0))?></strong></article><article class="stat"><span>Tiket Belum Ditugaskan</span><strong><?=number_format((int)$queue)?></strong></article><article class="stat"><span>Teknisi Terdaftar</span><strong><?=number_format($totalTechnicians)?></strong></article></section>
<section class="panel"><div class="panel-head"><div><h2>Ringkasan Beban Kerja</h2><div class="muted">Total mencakup riwayat penugasan; tiket aktif dihitung dari penugasan yang sedang berlaku.</div></div><form class="search" method="get"><input type="search" name="q" value="<?=e($keyword)?>" placeholder="Cari teknisi..."><button type="submit">Cari</button></form></div>
<div class="table-wrap"><table><thead><tr><th>Teknisi</th><th>Status Akun</th><th>Pernah Ditugaskan</th><th>Aktif</th><th>Selesai</th><th>Rata-rata Penyelesaian</th><th>Aktivitas Terakhir</th></tr></thead><tbody>
<?php if (!$technicians): ?><tr><td colspan="7" class="empty">Belum ada teknisi yang cocok dengan pencarian.</td></tr><?php else: foreach($technicians as $tech): $active=(int)$tech['active_tickets']; $total=(int)$tech['total_tickets']; $percent=$total>0?min(100,(int)round($active/$total*100)):0; ?>
<tr><td><span class="person"><?=e($tech['name'])?></span><span class="sub">@<?=e($tech['username'])?> · <?=e($tech['email'])?></span></td><td><span class="badge <?=((int)$tech['is_active']===1?'':'off')?>"><?=((int)$tech['is_active']===1?'Aktif':'Nonaktif')?></span></td><td><?=number_format($total)?></td><td><?=number_format($active)?><div class="progress"><i style="width:<?=$percent?>%"></i></div><span class="sub"><?= (int)$tech['assigned_tickets'] ?> Assigned · <?= (int)$tech['in_progress_tickets'] ?> In Progress</span></td><td><?=number_format((int)$tech['completed_tickets'])?></td><td><?=e($fmtMinutes($tech['avg_resolution_minutes']))?></td><td><?=e($tech['last_ticket_activity'] ?: 'Belum ada aktivitas')?></td></tr>
<?php endforeach; endif; ?></tbody></table></div></section>
</main></body></html>
