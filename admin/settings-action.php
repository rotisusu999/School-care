<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('admin');
if (($_SERVER['REQUEST_METHOD']??'GET')!=='POST') { http_response_code(405); header('Allow: POST'); exit('Method Not Allowed.'); }
if (!verify_csrf_token($_POST['csrf_token']??null)) { http_response_code(403); exit('Token keamanan tidak valid.'); }
$baseUrl=rtrim((string)SCHOOL_CARE_BASE_URL,'/');
$action=(string)($_POST['action']??'');
try {
    if($action==='create_category'){
        $name=trim((string)($_POST['name']??'')); $description=trim((string)($_POST['description']??''));
        if($name===''||strlen($name)>100||strlen($description)>500) throw new DomainException('Nama kategori atau deskripsi tidak valid.');
        $st=$pdo->prepare('INSERT INTO categories(name,description) VALUES(:name,:description)'); $st->execute(['name'=>$name,'description'=>$description?:null]);
        sc_audit_log($pdo,'category.created','category',(int)$pdo->lastInsertId(),'Admin menambahkan kategori.',['name'=>$name]);
    } elseif($action==='rename_category'){
        $id=sc_positive_int($_POST['id']??null); $name=trim((string)($_POST['name']??''));
        if(!$id||$name===''||strlen($name)>100) throw new DomainException('Data kategori tidak valid.');
        $st=$pdo->prepare('UPDATE categories SET name=:name WHERE id=:id'); $st->execute(['name'=>$name,'id'=>$id]);
        sc_audit_log($pdo,'category.renamed','category',$id,'Admin mengubah nama kategori.',['name'=>$name]);
    } elseif($action==='save_sla'){
        $priorityId=sc_positive_int($_POST['priority_id']??null); $response=sc_positive_int($_POST['response_target_minutes']??null); $resolution=sc_positive_int($_POST['resolution_target_minutes']??null); $active=isset($_POST['is_active'])?1:0;
        if(!$priorityId||!$response||!$resolution||$response>525600||$resolution>525600) throw new DomainException('Target SLA harus berupa angka 1–525.600 menit.');
        $check=$pdo->prepare('SELECT id FROM ticket_priorities WHERE id=:id');$check->execute(['id'=>$priorityId]);if(!$check->fetchColumn())throw new DomainException('Prioritas tidak ditemukan.');
        $sla=$pdo->prepare('INSERT INTO sla_policies(priority_id,response_target_minutes,resolution_target_minutes,is_active,updated_by) VALUES(:priority,:response,:resolution,:active,:admin) ON DUPLICATE KEY UPDATE response_target_minutes=VALUES(response_target_minutes),resolution_target_minutes=VALUES(resolution_target_minutes),is_active=VALUES(is_active),updated_by=VALUES(updated_by),updated_at=NOW()');
        $sla->execute(['priority'=>$priorityId,'response'=>$response,'resolution'=>$resolution,'active'=>$active,'admin'=>current_user_id()]);
        sc_audit_log($pdo,'sla.updated','sla_policy',$priorityId,'Admin memperbarui target SLA.',['response_minutes'=>$response,'resolution_minutes'=>$resolution,'active'=>$active]);
    } elseif($action==='save_priority_sla'){
        $name=trim((string)($_POST['name']??'')); $level=sc_positive_int($_POST['priority_level']??null); $response=sc_positive_int($_POST['response_target_minutes']??null); $resolution=sc_positive_int($_POST['resolution_target_minutes']??null); $description=trim((string)($_POST['description']??''));
        if($name===''||strlen($name)>50||!$level||$level>9||!$response||!$resolution||$response>525600||$resolution>525600||strlen($description)>255) throw new DomainException('Data prioritas/SLA tidak valid.');
        $pdo->beginTransaction();
        $st=$pdo->prepare('INSERT INTO ticket_priorities(name,priority_level,description) VALUES(:name,:level,:description)'); $st->execute(['name'=>$name,'level'=>$level,'description'=>$description?:null]);
        $priorityId=(int)$pdo->lastInsertId();
        $sla=$pdo->prepare('INSERT INTO sla_policies(priority_id,response_target_minutes,resolution_target_minutes,is_active,updated_by) VALUES(:priority,:response,:resolution,1,:admin)');
        $sla->execute(['priority'=>$priorityId,'response'=>$response,'resolution'=>$resolution,'admin'=>current_user_id()]);
        sc_audit_log($pdo,'priority.sla_created','ticket_priority',$priorityId,'Admin menambahkan prioritas dan kebijakan SLA.',['name'=>$name,'response_minutes'=>$response,'resolution_minutes'=>$resolution]);
        $pdo->commit();
    } else { throw new DomainException('Aksi konfigurasi tidak dikenal.'); }
    $_SESSION['admin_settings_flash']='Perubahan konfigurasi berhasil disimpan.';
} catch(DomainException $e){ if($pdo->inTransaction())$pdo->rollBack(); $_SESSION['admin_settings_flash']=$e->getMessage(); }
catch(PDOException $e){ if($pdo->inTransaction())$pdo->rollBack(); error_log('[SchoolCare settings] '.$e->getMessage()); $_SESSION['admin_settings_flash']='Penyimpanan gagal. Nama, level, atau kategori mungkin sudah digunakan atau masih terhubung ke tiket.'; }
catch(Throwable $e){ if($pdo->inTransaction())$pdo->rollBack(); error_log('[SchoolCare settings] '.$e->getMessage()); $_SESSION['admin_settings_flash']='Terjadi kesalahan. Periksa migrasi dan log server.'; }
header('Location: '.$baseUrl.'/admin/settings.php',true,303); exit;
