<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/auth.php';require_once __DIR__.'/../config/database.php';require_login();
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);if(!$id||$id<1){http_response_code(400);exit('ID lampiran tidak valid.');}
$userId=(int)current_user_id();$role=(string)current_user_role();
$sql='SELECT a.*,t.user_id,t.assigned_to,t.deleted_at FROM ticket_attachments a INNER JOIN tickets t ON t.id=a.ticket_id WHERE a.id=:id LIMIT 1';$st=$pdo->prepare($sql);$st->execute(['id'=>$id]);$a=$st->fetch(PDO::FETCH_ASSOC);
if(!$a||$a['deleted_at']!==null){http_response_code(404);exit('Lampiran tidak ditemukan.');}
if($role==='user'&&((int)$a['user_id']!==$userId||$a['visibility']!=='public')){http_response_code(403);exit('Tidak memiliki akses.');}
if($role==='technician'&&(int)($a['assigned_to']??0)!==$userId){http_response_code(403);exit('Tidak memiliki akses.');}
if(!preg_match('/\A[a-f0-9]{40}\.(jpg|png|webp|pdf)\z/',(string)$a['storage_name'])){http_response_code(404);exit('Lampiran tidak valid.');}
$dir=realpath(__DIR__.'/../storage/ticket-attachments');$path=realpath(__DIR__.'/../storage/ticket-attachments/'.(string)$a['storage_name']);
if($dir===false||$path===false||!str_starts_with($path,$dir.DIRECTORY_SEPARATOR)||!is_file($path)){http_response_code(404);exit('File tidak ditemukan.');}
$filename=(string)$a['original_name'];$fallback=preg_replace('/[^A-Za-z0-9._-]/','_', $filename) ?: 'attachment';
header('Content-Type: '.(string)$a['mime_type']);header('Content-Length: '.(string)filesize($path));header('Content-Disposition: attachment; filename="'.$fallback.'"; filename*=UTF-8\'\''.rawurlencode($filename));header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');readfile($path);exit;
