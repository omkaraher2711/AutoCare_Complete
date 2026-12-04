<?php
require_once __DIR__ . '/../config/db.php'; require_once __DIR__ . '/_common.php';
$u=api_user(); $role=strtolower((string)$u['role']);
if (!in_array($role,['owner','admin'],true)) api_json(403,['success'=>false,'error'=>'Not authorized.']);
$sql="SELECT v.id,v.owner_id,v.nickname,v.make,v.model,v.reg_number,v.mileage,v.last_service_date,v.next_service_date,v.service_interval_days FROM vehicles v";
if($role==='owner'){ $sql.=' WHERE v.owner_id=?'; $q=$conn->prepare($sql.' ORDER BY v.id DESC'); $id=(int)$u['id']; $q->bind_param('i',$id); }
else { $q=$conn->prepare($sql.' ORDER BY v.id DESC'); }
if(!$q||!$q->execute()) api_json(500,['success'=>false,'error'=>'Could not calculate maintenance insights.']);
$rows=[]; $today=new DateTimeImmutable('today');
foreach($q->get_result()->fetch_all(MYSQLI_ASSOC) as $v){
 $recommendations=[]; $due=$v['next_service_date']?:null;
 if($due){$days=(int)$today->diff(new DateTimeImmutable($due))->format('%r%a'); if($days<0)$recommendations[]=['priority'=>'high','title'=>'Service overdue','detail'=>'The scheduled service date has passed. Book a service inspection.']; elseif($days<=30)$recommendations[]=['priority'=>'medium','title'=>'Service approaching','detail'=>'The next service is due in '.$days.' day(s).'];}
 elseif(!empty($v['last_service_date'])){$interval=max(1,(int)($v['service_interval_days']?:180));$calc=(new DateTimeImmutable($v['last_service_date']))->modify('+'.$interval.' days');if($calc<=$today->modify('+30 days'))$recommendations[]=['priority'=>'medium','title'=>'Plan your next service','detail'=>'Based on the saved service interval, service is due around '.$calc->format('Y-m-d').'.'];}
 else $recommendations[]=['priority'=>'low','title'=>'Add service history','detail'=>'Add the last service date to calculate a more useful maintenance schedule.'];
 if((int)$v['mileage']>=10000)$recommendations[]=['priority'=>'medium','title'=>'Mileage-based inspection','detail'=>'Vehicle mileage is '.$v['mileage'].' km. Ask the garage to inspect tyres, brakes and fluids.'];
 $rows[]=['vehicle_id'=>(int)$v['id'],'vehicle'=>trim(($v['make']??'').' '.($v['model']??'').' '.($v['reg_number']??'')),'recommendations'=>$recommendations,'method'=>'Rule-based schedule and mileage checks'];
}
api_json(200,['success'=>true,'insights'=>$rows]);
?>
