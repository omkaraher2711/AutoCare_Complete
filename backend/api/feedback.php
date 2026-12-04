<?php
require_once __DIR__ . '/../config/db.php'; require_once __DIR__ . '/_common.php';
$u=api_user(); $role=strtolower((string)$u['role']); $method=$_SERVER['REQUEST_METHOD']??'GET';
if($method==='POST'){
 if($role!=='owner') api_json(403,['success'=>false,'error'=>'Only vehicle owners can submit feedback.']);
 $d=api_body();$booking=(int)($d['booking_id']??0);$rating=(int)($d['rating']??0);$comments=trim((string)($d['comments']??''));
 if($booking<1||$rating<1||$rating>5)api_json(400,['success'=>false,'error'=>'Select a completed booking and a rating from 1 to 5.']);
 $owner=(int)$u['id'];$q=$conn->prepare("SELECT id,garage_id FROM bookings WHERE id=? AND owner_id=? AND status='completed'");$q->bind_param('ii',$booking,$owner);$q->execute();$b=$q->get_result()->fetch_assoc();if(!$b)api_json(404,['success'=>false,'error'=>'Completed booking not found for this account.']);
 $q=$conn->prepare('INSERT INTO service_feedback(booking_id,owner_id,garage_id,rating,comments) VALUES(?,?,?,?,?)');$q->bind_param('iiiis',$booking,$owner,$b['garage_id'],$rating,$comments);if(!$q->execute())api_json(409,['success'=>false,'error'=>'Feedback has already been submitted or could not be saved.']);
 api_json(201,['success'=>true,'feedback_id'=>(int)$q->insert_id]);
}
if($method==='GET'){
 if(!in_array($role,['owner','garage','garage_staff','admin'],true))api_json(403,['success'=>false,'error'=>'Not authorized.']);
 if($role==='owner'){$id=(int)$u['id'];$q=$conn->prepare('SELECT f.* FROM service_feedback f WHERE f.owner_id=? ORDER BY f.created_at DESC');$q->bind_param('i',$id);}
 elseif($role==='admin')$q=$conn->prepare('SELECT f.* FROM service_feedback f ORDER BY f.created_at DESC');
 else{$id=api_garage_id($u);$q=$conn->prepare('SELECT f.* FROM service_feedback f WHERE f.garage_id=? ORDER BY f.created_at DESC');$q->bind_param('i',$id);}
 if(!$q||!$q->execute())api_json(500,['success'=>false,'error'=>'Could not load feedback.']);api_json(200,['success'=>true,'feedback'=>$q->get_result()->fetch_all(MYSQLI_ASSOC)]);
}
api_json(405,['success'=>false,'error'=>'Method not allowed']);
?>
