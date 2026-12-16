<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('admin');
$baseUrl = rtrim((string)SCHOOL_CARE_BASE_URL, '/');
$start = (string)($_GET['start'] ?? date('Y-m-01'));
$end = (string)($_GET['end'] ?? date('Y-m-d'));
$status = trim((string)($_GET['status'] ?? ''));
$dateValid = static function (string $v): bool {
    if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $v, $m) !== 1) return false;
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
};
if (!$dateValid($start) || !$dateValid($end) || $start > $end) { http_response_code(400); exit('Rentang tanggal tidak valid.'); }
$validStatuses = $pdo->query('SELECT name FROM ticket_statuses')->fetchAll(PDO::FETCH_COLUMN);
if ($status !== '' && !in_array($status, $validStatuses, true)) $status = '';
$where = ['t.deleted_at IS NULL',"t.created_at >= CONCAT(:start_date, ' 00:00:00') AND t.created_at < DATE_ADD(CONCAT(:end_date, ' 00:00:00'), INTERVAL 1 DAY)"];
$params = ['start_date'=>$start,'end_date'=>$end];
if ($status !== '') { $where[]='s.name=:status'; $params['status']=$status; }
$filter = 'WHERE '.implode(' AND ',$where);
$sql = "SELECT t.ticket_number,t.subject,t.created_at,t.updated_at,t.resolved_at,t.closed_at,c.name AS category_name,p.name AS priority_name,s.name AS status_name,reporter.name AS reporter_name,tech.name AS technician_name, t.resolution, tf.rating AS feedback_rating, tf.comment AS feedback_comment FROM tickets t INNER JOIN categories c ON c.id=t.category_id INNER JOIN ticket_priorities p ON p.id=t.priority_id INNER JOIN ticket_statuses s ON s.id=t.status_id INNER JOIN users reporter ON reporter.id=t.user_id LEFT JOIN users tech ON tech.id=t.assigned_to LEFT JOIN ticket_feedback tf ON tf.ticket_id=t.id {$filter} ORDER BY t.created_at DESC,t.id DESC";
$stmt = $pdo->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (($_GET['export'] ?? '') === 'csv') {
    sc_audit_log($pdo,'report.exported','ticket',null,'Admin mengekspor laporan tiket.', ['start'=>$start,'end'=>$end,'status'=>$status]);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="schoolcare-ticket-report-'.$start.'-'.$end.'.csv"');
    $out = fopen('php://output','wb'); fwrite($out,"\xEF\xBB\xBF");
    fputcsv($out,['Nomor Tiket','Subjek','Pelapor','Teknisi','Kategori','Prioritas','Status','Dibuat','Diperbarui','Selesai','Ditutup','Resolusi','Rating User','Komentar Rating']);
    foreach($rows as $r){ $safe=[]; foreach(['ticket_number','subject','reporter_name','technician_name','category_name','priority_name','status_name','created_at','updated_at','resolved_at','closed_at','resolution','feedback_rating','feedback_comment'] as $key){ $value=(string)($r[$key]??''); if($value!=='' && preg_match('/^[=+\-@\t\r]/',$value)) $value="'".$value; $safe[]=$value; } fputcsv($out,$safe); }
    fclose($out); exit;
}
$summary = ['total'=>count($rows),'open'=>0,'assigned'=>0,'progress'=>0,'resolved'=>0,'closed'=>0,'cancelled'=>0,'rating_sum'=>0,'rating_count'=>0];
foreach($rows as $r){ $key=strtolower((string)$r['status_name']); if($key==='open')$summary['open']++; elseif($key==='assigned')$summary['assigned']++; elseif($key==='in progress')$summary['progress']++; elseif($key==='resolved')$summary['resolved']++; elseif($key==='closed')$summary['closed']++; elseif($key==='cancelled')$summary['cancelled']++; if($r['feedback_rating']!==null){$summary['rating_sum']+=(int)$r['feedback_rating'];$summary['rating_count']++;} }
$averageRating = $summary['rating_count'] > 0 ? round($summary['rating_sum'] / $summary['rating_count'], 2) : null;
$query = http_build_query(['start'=>$start,'end'=>$end,'status'=>$status]);
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/management.css"><title>Laporan Helpdesk | School Care</title><style>
*{box-sizing:border-box}body{margin:0;background:#f4f7f9;color:#102c4c;font-family:Arial,sans-serif}.main{max-width:1260px;margin:30px auto;padding:0 20px}.top{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:20px}h1{font-size:27px;margin:0 0 6px}.muted{font-size:13px;color:#64748b}.btn{display:inline-block;padding:10px 14px;border-radius:8px;background:#102c4c;color:#fff;text-decoration:none;border:0;font-weight:700;cursor:pointer}.filters,.panel{background:#fff;border:1px solid #e2e8f0;border-radius:13px;padding:18px;margin-bottom:16px}.filters{display:flex;gap:12px;flex-wrap:wrap;align-items:end}.field{display:flex;flex-direction:column;gap:6px}.field label{font-size:12px;font-weight:700}.field input,.field select{padding:10px;border:1px solid #cbd5e1;border-radius:8px;color:#102c4c}.stats{display:grid;grid-template-columns:repeat(7,1fr);gap:10px;margin-bottom:16px}.stat{background:white;border:1px solid #e2e8f0;border-radius:11px;padding:15px}.stat span{display:block;font-size:11px;color:#64748b}.stat strong{display:block;font-size:24px;margin-top:7px}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:1000px}th,td{text-align:left;padding:12px;border-bottom:1px solid #edf1f5;font-size:12px;vertical-align:top}th{color:#64748b;background:#f8fafc;text-transform:uppercase;font-size:10px}.empty{text-align:center;padding:36px;color:#64748b}@media(max-width:1000px){.stats{grid-template-columns:repeat(4,1fr)}}@media(max-width:850px){.stats{grid-template-columns:repeat(3,1fr)}}@media(max-width:560px){.stats{grid-template-columns:repeat(2,1fr)}.main{padding:0 12px}}
</style></head><body><?php require __DIR__.'/../includes/sidebar.php'; ?><main class="main"><header class="top"><div><h1>Laporan Helpdesk</h1><div class="muted">Rekap tiket berdasarkan tanggal pembuatan dan status.</div></div><a class="btn" href="<?=e($baseUrl)?>/dashboard/index.php">Kembali ke Dashboard</a></header>
<form class="filters" method="get"><div class="field"><label for="start">Dari tanggal</label><input type="date" id="start" name="start" value="<?=e($start)?>" required></div><div class="field"><label for="end">Sampai tanggal</label><input type="date" id="end" name="end" value="<?=e($end)?>" required></div><div class="field"><label for="status">Status</label><select id="status" name="status"><option value="">Semua Status</option><?php foreach($validStatuses as $item): ?><option value="<?=e($item)?>" <?=$status===$item?'selected':''?>><?=e($item)?></option><?php endforeach; ?></select></div><button class="btn" type="submit">Terapkan Filter</button><a class="btn" href="<?=e($baseUrl)?>/admin/reports.php?<?=$query?>&export=csv">Export CSV</a></form>
<section class="stats"><?php foreach(['total'=>'Total','open'=>'Open','assigned'=>'Assigned','progress'=>'In Progress','resolved'=>'Resolved','closed'=>'Closed','cancelled'=>'Cancelled'] as $key=>$label): ?><article class="stat"><span><?=e($label)?></span><strong><?=number_format($summary[$key])?></strong></article><?php endforeach; ?></section>
<section class="panel"><h2 style="margin:0 0 5px;font-size:18px">Kepuasan Pengguna</h2><p class="muted">Rata-rata rating: <strong><?= $averageRating !== null ? e(number_format($averageRating, 2)) . ' / 5' : 'Belum ada penilaian' ?></strong> · <?=number_format($summary['rating_count'])?> tiket dinilai.</p></section>
<section class="panel"><h2 style="margin:0 0 5px;font-size:18px">Rincian Tiket</h2><p class="muted">Rentang <?=e($start)?> sampai <?=e($end)?> · <?=count($rows)?> data</p><div class="table-wrap"><table><thead><tr><th>Nomor / Subjek</th><th>Pelapor</th><th>Teknisi</th><th>Kategori</th><th>Prioritas</th><th>Status</th><th>Rating User</th><th>Dibuat</th><th>Diperbarui</th></tr></thead><tbody><?php if(!$rows): ?><tr><td class="empty" colspan="9">Tidak ada tiket pada rentang tersebut.</td></tr><?php else: foreach($rows as $r): ?><tr><td><strong><?=e($r['ticket_number'])?></strong><br><?=e($r['subject'])?></td><td><?=e($r['reporter_name'])?></td><td><?=e($r['technician_name']??'Belum ditugaskan')?></td><td><?=e($r['category_name'])?></td><td><?=e($r['priority_name'])?></td><td><?=e($r['status_name'])?></td><td><?= $r['feedback_rating'] !== null ? (int)$r['feedback_rating'] . '/5' : 'Belum dinilai' ?><?php if(!empty($r['feedback_comment'])): ?><br><span class="muted"><?=e($r['feedback_comment'])?></span><?php endif; ?></td><td><?=e($r['created_at'])?></td><td><?=e($r['updated_at'])?></td></tr><?php endforeach; endif; ?></tbody></table></div></section>
</main></body></html>
