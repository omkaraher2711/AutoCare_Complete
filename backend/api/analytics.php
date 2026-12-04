<?php
require_once __DIR__ . '/../config/db.php'; require_once __DIR__ . '/_common.php';
$u=api_user(); $role=strtolower((string)$u['role']);
if(!in_array($role,['admin','garage','garage_staff'],true)) api_json(403,['success'=>false,'error'=>'Not authorized.']);
$garageId=in_array($role,['garage','garage_staff'],true)?api_garage_id($u):0;
$where=$garageId>0?' WHERE garage_id='.(int)$garageId:'';
$counts=['total'=>0,'pending'=>0,'in_progress'=>0,'completed'=>0,'cancelled'=>0];
$r=$conn->query('SELECT COUNT(*) total, SUM(status="pending") pending, SUM(status IN ("vehicle_received","in_progress")) in_progress, SUM(status="completed") completed, SUM(status="cancelled") cancelled FROM bookings'.$where);
if($r&&($row=$r->fetch_assoc())) foreach($counts as $k=>$v)$counts[$k]=(int)($row[$k]??0);
$revenueWhere=$garageId>0?' AND b.garage_id='.(int)$garageId:'';
$r=$conn->query("SELECT COALESCE(SUM(i.amount),0) revenue, COUNT(*) invoice_count FROM invoices i JOIN bookings b ON b.id=i.booking_id WHERE i.payment_status='paid'".$revenueWhere);
$revenue=$r?$r->fetch_assoc():['revenue'=>0,'invoice_count'=>0];
$monthly=$conn->query("SELECT DATE_FORMAT(b.slot_datetime,'%Y-%m') month, COUNT(*) bookings, SUM(b.status='completed') completed, COALESCE((SELECT SUM(i.amount) FROM invoices i JOIN bookings bi ON bi.id=i.booking_id WHERE i.payment_status='paid' AND DATE_FORMAT(bi.slot_datetime,'%Y-%m')=DATE_FORMAT(b.slot_datetime,'%Y-%m')".($garageId>0?' AND bi.garage_id='.(int)$garageId:'')."),0) month_revenue FROM bookings b".($garageId>0?' WHERE b.garage_id='.(int)$garageId:'')." GROUP BY DATE_FORMAT(b.slot_datetime,'%Y-%m') ORDER BY month DESC LIMIT 6");
$garageRows=[];
if($role==='admin'){
 $gr=$conn->query("SELECT g.id garage_id,COALESCE(NULLIF(g.garage_name,''),g.name) garage_name,COUNT(b.id) total_bookings,SUM(b.status='completed') completed_bookings,COALESCE(SUM(CASE WHEN i.payment_status='paid' THEN i.amount ELSE 0 END),0) paid_revenue FROM users g LEFT JOIN bookings b ON b.garage_id=g.id LEFT JOIN invoices i ON i.booking_id=b.id WHERE g.role='garage' GROUP BY g.id,g.garage_name,g.name ORDER BY completed_bookings DESC LIMIT 10");
 if($gr) $garageRows=$gr->fetch_all(MYSQLI_ASSOC);
}
api_json(200,['success'=>true,'summary'=>$counts,'paid_revenue'=>(float)$revenue['revenue'],'paid_invoice_count'=>(int)$revenue['invoice_count'],'monthly_trends'=>$monthly?$monthly->fetch_all(MYSQLI_ASSOC):[],'garage_performance'=>$garageRows]);
?>
