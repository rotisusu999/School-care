<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/management.php';
require_once __DIR__.'/../config/database.php';
require_role(['admin','technician','user']);
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Method Not Allowed.');}
if(!verify_csrf_token($_POST['csrf_token']??null)){http_response_code(403);exit('Token keamanan tidak valid.');}
$ticketId=sc_positive_int($_POST['ticket_id']??null);$comment=trim((string)($_POST['comment']??''));$role=(string)current_user_role();$userId=(int)current_user_id();$visibility=($role!=='user' && ($_POST['visibility']??'public')==='internal')?'internal':'public';$baseUrl=rtrim((string)SCHOOL_CARE_BASE_URL,'/');
if(!$ticketId||$comment===''||strlen($comment)>5000){http_response_code(422);exit('Komentar wajib diisi dan maksimal 5.000 karakter.');}
try{$pdo->beginTransaction();$st=$pdo->prepare('SELECT id,user_id,assigned_to,ticket_number,subject FROM tickets WHERE id=:id AND deleted_at IS NULL FOR UPDATE');$st->execute(['id'=>$ticketId]);$ticket=$st->fetch(PDO::FETCH_ASSOC);if(!$ticket)throw new DomainException('Tiket tidak ditemukan.');
if($role==='user'&&(int)$ticket['user_id']!==$userId)throw new DomainException('Tidak memiliki akses ke tiket ini.');
if($role==='technician'&&(int)($ticket['assigned_to']??0)!==$userId)throw new DomainException('Tiket ini tidak ditugaskan kepadamu.');
$ins=$pdo->prepare('INSERT INTO ticket_comments(ticket_id,user_id,comment,visibility) VALUES(:ticket,:user,:comment,:visibility)');$ins->execute(['ticket'=>$ticketId,'user'=>$userId,'comment'=>$comment,'visibility'=>$visibility]);$commentId=(int)$pdo->lastInsertId();
if ($role !== 'user' && $visibility === 'public') { $firstResponse=$pdo->prepare('UPDATE tickets SET first_response_at=COALESCE(first_response_at,NOW()) WHERE id=:id'); $firstResponse->execute(['id'=>$ticketId]); }
sc_audit_log($pdo,'ticket.comment_added','ticket_comment',$commentId,'Komentar ditambahkan pada tiket.',['ticket_id'=>$ticketId,'visibility'=>$visibility]);
if($visibility==='public'){
    $targets=[];
    if($role==='user'){
        if(!empty($ticket['assigned_to']))$targets[]=(int)$ticket['assigned_to'];
        $admins=$pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1 AND deleted_at IS NULL")->fetchAll(PDO::FETCH_COLUMN);foreach($admins as $adminId)$targets[]=(int)$adminId;
    } elseif($role==='technician') $targets[]=(int)$ticket['user_id'];
    else { $targets[]=(int)$ticket['user_id']; if(!empty($ticket['assigned_to']))$targets[]=(int)$ticket['assigned_to']; }
    foreach(array_unique($targets) as $target){if($target!==$userId)sc_notify_user($pdo,$target,'ticket_comment','Komentar tiket baru',$ticket['ticket_number'].' · '.$ticket['subject'], $ticketId);}
} else {
    $admins=$pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1 AND deleted_at IS NULL")->fetchAll(PDO::FETCH_COLUMN);foreach($admins as $adminId){if((int)$adminId!==$userId)sc_notify_user($pdo,(int)$adminId,'internal_note','Catatan internal baru',$ticket['ticket_number'].' · '.$ticket['subject'],$ticketId);}
    if(!empty($ticket['assigned_to'])&&(int)$ticket['assigned_to']!==$userId)sc_notify_user($pdo,(int)$ticket['assigned_to'],'internal_note','Catatan internal baru',$ticket['ticket_number'].' · '.$ticket['subject'],$ticketId);
}
$pdo->commit();$redirect=$baseUrl.'/tickets/detail.php?id='.$ticketId.'&comment=added';if($role==='user')$redirect=$baseUrl.'/tickets/show.php?ticket='.rawurlencode($ticket['ticket_number']).'&comment=added';header('Location: '.$redirect,true,303);exit;
}catch(DomainException $e){if($pdo->inTransaction())$pdo->rollBack();http_response_code(403);exit($e->getMessage());}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[SchoolCare comment] '.$e->getMessage());http_response_code(500);exit('Komentar gagal disimpan. Periksa log server.');}
