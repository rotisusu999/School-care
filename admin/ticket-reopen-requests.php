<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('admin');

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
$filter = strtolower(trim((string) ($_GET['status'] ?? 'pending')));
if (!in_array($filter, ['pending', 'approved', 'rejected', 'all'], true)) $filter = 'pending';

$where = $filter === 'all' ? '1 = 1' : 'r.status = :status';
$stmt = $pdo->prepare(<<<SQL
    SELECT r.id, r.ticket_id, r.reason, r.status, r.review_note, r.created_at,
           r.handled_at, requester.name AS requester_name,
           handler.name AS handler_name, t.ticket_number, t.subject,
           ts.name AS ticket_status
    FROM ticket_reopen_requests r
    INNER JOIN tickets t ON t.id = r.ticket_id
    INNER JOIN users requester ON requester.id = r.user_id
    INNER JOIN ticket_statuses ts ON ts.id = t.status_id
    LEFT JOIN users handler ON handler.id = r.handled_by
    WHERE {$where}
    ORDER BY (r.status = 'pending') DESC, r.created_at DESC, r.id DESC
    LIMIT 200
SQL);
$stmt->execute($filter === 'all' ? [] : ['status' => $filter]);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
$csrf = generate_csrf_token();
$success = (string) ($_SESSION['reopen_request_message'] ?? '');
$error = (string) ($_SESSION['reopen_request_error'] ?? '');
unset($_SESSION['reopen_request_message'], $_SESSION['reopen_request_error']);
?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/management.css">
<title>Permintaan Buka Kembali | School Care</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7f9;color:#102c4c;font-family:Arial,sans-serif}.main{max-width:1120px;margin:30px auto;padding:0 18px}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:20px}h1{margin:0 0 6px;font-size:27px}.muted{font-size:13px;color:#64748b;line-height:1.5}.btn{display:inline-block;padding:9px 12px;border:0;border-radius:8px;background:#102c4c;color:#fff;text-decoration:none;font-weight:700;cursor:pointer}.btn.secondary{background:#e7edf3;color:#102c4c}.btn.danger{background:#9f1239}.panel{background:#fff;border:1px solid #e2e8f0;border-radius:13px;padding:18px;margin-bottom:14px}.filters{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:15px}.request{border:1px solid #e2e8f0;border-radius:11px;padding:16px;margin-top:12px}.request h2{font-size:16px;margin:0 0 7px}.reason{white-space:pre-wrap;line-height:1.6;color:#334155;margin:12px 0}.meta{font-size:11px;color:#64748b}.status{display:inline-block;border-radius:20px;padding:4px 8px;background:#fef3c7;color:#92400e;font-size:11px;font-weight:700}.status.approved{background:#dcfce7;color:#166534}.status.rejected{background:#fee2e2;color:#991b1b}.actions{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:14px}.actions textarea{grid-column:1/-1;width:100%;min-height:65px;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font:inherit}.actions button{justify-self:start}.notice{padding:12px;border-radius:8px;background:#dcfce7;color:#166534;margin-bottom:12px}.notice.error{background:#fee2e2;color:#991b1b}.empty{text-align:center;padding:35px;color:#64748b}@media(max-width:640px){.main{padding:0 12px}.actions{grid-template-columns:1fr}}
</style></head><body><?php require __DIR__ . '/../includes/sidebar.php'; ?><main class="main">
<header class="top"><div><h1>Permintaan Buka Kembali</h1><div class="muted">Tinjau alasan pelapor yang meminta tiket Resolved atau Closed dibuka kembali.</div></div><a class="btn secondary" href="<?=e($baseUrl)?>/dashboard/index.php">Dashboard</a></header>
<?php if ($success !== ''): ?><div class="notice" role="status"><?=e($success)?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="notice error" role="alert"><?=e($error)?></div><?php endif; ?>
<nav class="filters"><a class="btn <?= $filter==='pending'?'':'secondary' ?>" href="?status=pending">Menunggu</a><a class="btn <?= $filter==='approved'?'':'secondary' ?>" href="?status=approved">Disetujui</a><a class="btn <?= $filter==='rejected'?'':'secondary' ?>" href="?status=rejected">Ditolak</a><a class="btn <?= $filter==='all'?'':'secondary' ?>" href="?status=all">Semua</a></nav>
<section class="panel"><div class="muted">Menampilkan maksimal 200 permintaan terbaru.</div>
<?php if (!$requests): ?><div class="empty">Tidak ada permintaan pada filter ini.</div><?php else: foreach ($requests as $item): ?>
<article class="request"><div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap"><div><h2><?=e($item['ticket_number'])?> · <?=e($item['subject'])?></h2><div class="meta">Pelapor: <?=e($item['requester_name'])?> · Dibuat: <?=e($item['created_at'])?> · Status tiket saat ini: <?=e($item['ticket_status'])?></div></div><span class="status <?=e($item['status'])?>"><?=e(strtoupper($item['status']))?></span></div>
<div class="reason"><?=e($item['reason'])?></div>
<?php if ($item['review_note']): ?><p class="meta">Catatan Admin: <?=e($item['review_note'])?> · Ditinjau oleh <?=e($item['handler_name'] ?? 'Admin')?></p><?php endif; ?>
<div><a class="btn secondary" href="<?=e($baseUrl)?>/tickets/detail.php?id=<?=(int)$item['ticket_id']?>">Lihat tiket</a></div>
<?php if ($item['status']==='pending'): ?><form class="actions" method="post" action="<?=e($baseUrl)?>/admin/ticket-reopen-request-action.php"><input type="hidden" name="csrf_token" value="<?=e($csrf)?>"><input type="hidden" name="request_id" value="<?=(int)$item['id']?>"><textarea name="review_note" maxlength="500" placeholder="Catatan keputusan (opsional)"></textarea><button class="btn" type="submit" name="decision" value="approve">Setujui & Buka Tiket</button><button class="btn danger" type="submit" name="decision" value="reject">Tolak Permintaan</button></form><?php endif; ?>
</article>
<?php endforeach; endif; ?></section></main></body></html>
