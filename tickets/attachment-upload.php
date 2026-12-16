<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/management.php';
require_once __DIR__.'/../config/database.php';
require_role(['admin','technician','user']);
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Method Not Allowed.');}
if(!verify_csrf_token($_POST['csrf_token']??null)){http_response_code(403);exit('Token keamanan tidak valid.');}
$ticketId=sc_positive_int($_POST['ticket_id']??null);$role=(string)current_user_role();$userId=(int)current_user_id();$baseUrl=rtrim((string)SCHOOL_CARE_BASE_URL,'/');
if(!$ticketId||!isset($_FILES['attachment'])||!is_array($_FILES['attachment'])){http_response_code(422);exit('Lampiran tidak ditemukan.');}
$file=$_FILES['attachment'];
if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK){http_response_code(422);exit('Upload gagal. Periksa ukuran file dan coba kembali.');}
if(!is_uploaded_file((string)$file['tmp_name'])||(int)$file['size']<1||(int)$file['size']>5*1024*1024){http_response_code(422);exit('File harus berukuran maksimal 5 MB.');}
$allowedMime=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'];
$finfo=new finfo(FILEINFO_MIME_TYPE);$mime=$finfo->file((string)$file['tmp_name']);
if(!is_string($mime)||!isset($allowedMime[$mime])){http_response_code(415);exit('Format yang diizinkan: JPG, PNG, WEBP, dan PDF.');}
$originalName=basename(str_replace('\\','/',(string)($file['name']??'lampiran')));$originalName=trim(preg_replace('/[\x00-\x1F\x7F]/u','',$originalName)??'');
if($originalName===''||strlen($originalName)>255)$originalName='lampiran.'.$allowedMime[$mime];
$visibility=($role!=='user'&&($_POST['visibility']??'public')==='internal')?'internal':'public';
try{$pdo->beginTransaction();$st=$pdo->prepare('SELECT t.id,t.user_id,t.assigned_to,t.ticket_number,t.subject,s.name AS status_name FROM tickets t INNER JOIN ticket_statuses s ON s.id=t.status_id WHERE t.id=:id AND t.deleted_at IS NULL FOR UPDATE');$st->execute(['id'=>$ticketId]);$ticket=$st->fetch(PDO::FETCH_ASSOC);if(!$ticket)throw new DomainException('Tiket tidak ditemukan.');
if($role==='user'&&(int)$ticket['user_id']!==$userId)throw new DomainException('Tidak memiliki akses ke tiket ini.');
if(in_array(strtolower((string)$ticket['status_name']),['resolved','closed','cancelled'],true))throw new DomainException('Lampiran baru hanya dapat ditambahkan selama tiket masih aktif (Open, Assigned, atau In Progress).');
if($role==='technician'&&(int)($ticket['assigned_to']??0)!==$userId)throw new DomainException('Tiket ini tidak ditugaskan kepadamu.');
$storageDir=__DIR__.'/../storage/ticket-attachments';if(!is_dir($storageDir)&&!mkdir($storageDir,0750,true)&&!is_dir($storageDir))throw new RuntimeException('Direktori penyimpanan tidak dapat dibuat.');
$storageName=bin2hex(random_bytes(20)).'.'.$allowedMime[$mime];$target=$storageDir.'/'.$storageName;
if(!move_uploaded_file((string)$file['tmp_name'],$target))throw new RuntimeException('File gagal dipindahkan ke penyimpanan.');
try{$ins=$pdo->prepare('INSERT INTO ticket_attachments(ticket_id,uploaded_by,original_name,storage_name,mime_type,file_size,visibility) VALUES(:ticket,:user,:original,:storage,:mime,:size,:visibility)');$ins->execute(['ticket'=>$ticketId,'user'=>$userId,'original_name'=>$originalName,'storage'=>$storageName,'mime'=>$mime,'size'=>(int)$file['size'],'visibility'=>$visibility]);$attachmentId=(int)$pdo->lastInsertId();sc_audit_log($pdo,'ticket.attachment_uploaded','ticket_attachment',$attachmentId,'Lampiran tiket diunggah.',['ticket_id'=>$ticketId,'visibility'=>$visibility,'mime_type'=>$mime,'file_size'=>(int)$file['size']]);$pdo->commit();}catch(Throwable $e){if(is_file($target))@unlink($target);throw $e;}
$redirect=$baseUrl.'/tickets/detail.php?id='.$ticketId.'&attachment=uploaded';if($role==='user')$redirect=$baseUrl.'/tickets/show.php?ticket='.rawurlencode($ticket['ticket_number']).'&attachment=uploaded';header('Location: '.$redirect,true,303);exit;
}catch(DomainException $e){if($pdo->inTransaction())$pdo->rollBack();http_response_code(403);exit($e->getMessage());}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[SchoolCare attachment upload] '.$e->getMessage());http_response_code(500);exit('Lampiran gagal disimpan. Periksa log server.');}
