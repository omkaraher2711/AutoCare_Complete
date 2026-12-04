<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ((PHP_SAPI === 'cli') ? ($argv[1] ?? '') : '');

// Run only from a trusted server scheduler: php backend/api/reminders.php generate
if ($action === 'generate') {
    if (PHP_SAPI !== 'cli') api_json(403, ['success'=>false, 'error'=>'Reminder generation is available only from the server scheduler.']);
    require_once __DIR__ . '/../lib/gmail_smtp.php';
    $sql = "SELECT v.id vehicle_id,
                   DATE_ADD(COALESCE(v.last_service_date, DATE(v.created_at)), INTERVAL COALESCE(NULLIF(v.service_interval_days,0),180) DAY) due_date
            FROM vehicles v
            WHERE DATE_ADD(COALESCE(v.last_service_date, DATE(v.created_at)), INTERVAL COALESCE(NULLIF(v.service_interval_days,0),180) DAY) <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
              AND NOT EXISTS (SELECT 1 FROM reminders r WHERE r.vehicle_id=v.id AND r.due_date=DATE_ADD(COALESCE(v.last_service_date, DATE(v.created_at)), INTERVAL COALESCE(NULLIF(v.service_interval_days,0),180) DAY))";
    $result = $conn->query($sql);
    if (!$result) api_json(500, ['success'=>false, 'error'=>'Could not find upcoming service reminders.']);
    $created=0; $sent=0; $failed=0;
    while ($row=$result->fetch_assoc()) {
        $ins=$conn->prepare("INSERT INTO reminders (vehicle_id,due_date,channel,sent) VALUES (?,?,'email',0)");
        $ins->bind_param('is',$row['vehicle_id'],$row['due_date']);
        if ($ins->execute()) $created++;
    }
    // Retry unsent reminders on each scheduled run; a temporary SMTP outage must not lose a reminder.
    $pending=$conn->query("SELECT r.id,r.due_date,u.email,u.name,v.make,v.model,v.reg_number
        FROM reminders r JOIN vehicles v ON v.id=r.vehicle_id JOIN users u ON u.id=v.owner_id
        WHERE r.sent=0 AND r.channel='email' AND r.due_date<=DATE_ADD(CURDATE(), INTERVAL 7 DAY)");
    if (!$pending) api_json(500, ['success'=>false, 'error'=>'Could not load pending reminder emails.']);
    while ($row=$pending->fetch_assoc()) {
        $vehicle=trim(($row['make']??'').' '.($row['model']??'').' '.($row['reg_number']??''));
        $mail=autocare_send_service_reminder_email((string)$row['email'],(string)$row['name'],$vehicle,(string)$row['due_date']);
        if (!empty($mail['success'])) {
            $rid=(int)$row['id']; $mark=$conn->prepare('UPDATE reminders SET sent=1 WHERE id=? AND sent=0');
            $mark->bind_param('i',$rid); $mark->execute(); $sent++;
        } else { $failed++; error_log('AutoCarePro reminder email failed for reminder '.(int)$row['id'].': '.($mail['error']??'unknown')); }
    }
    api_json(200,['success'=>true,'reminders_created'=>$created,'emails_sent'=>$sent,'emails_failed'=>$failed]);
}

$u=api_user(); $role=strtolower((string)$u['role']);
if ($method==='GET') {
    if ($role==='owner') {
        $owner=(int)$u['id'];
    } elseif ($role==='admin') {
        $owner=(int)($_GET['owner_id']??0);
    } else api_json(403,['success'=>false,'error'=>'You do not have permission to view these reminders.']);
    $sql="SELECT r.*,v.reg_number,v.make,v.model,u.name owner_name,u.email owner_email FROM reminders r JOIN vehicles v ON v.id=r.vehicle_id JOIN users u ON u.id=v.owner_id";
    if ($owner>0) { $q=$conn->prepare($sql.' WHERE v.owner_id=? ORDER BY r.due_date ASC'); $q->bind_param('i',$owner); }
    else { $q=$conn->prepare($sql.' ORDER BY r.due_date ASC'); }
    if (!$q || !$q->execute()) api_json(500,['success'=>false,'error'=>'Could not load reminders.']);
    api_json(200,['success'=>true,'reminders'=>$q->get_result()->fetch_all(MYSQLI_ASSOC)]);
}
if ($method==='PUT') {
    if ($role!=='owner' && $role!=='admin') api_json(403,['success'=>false,'error'=>'You do not have permission to update reminders.']);
    $id=(int)($_GET['id']??0); if($id<1) api_json(400,['success'=>false,'error'=>'Invalid reminder ID.']);
    if ($role==='owner') { $uid=(int)$u['id']; $q=$conn->prepare('UPDATE reminders r JOIN vehicles v ON v.id=r.vehicle_id SET r.sent=1 WHERE r.id=? AND v.owner_id=?'); $q->bind_param('ii',$id,$uid); }
    else { $q=$conn->prepare('UPDATE reminders SET sent=1 WHERE id=?'); $q->bind_param('i',$id); }
    $q->execute(); if($q->affected_rows<1) api_json(404,['success'=>false,'error'=>'Reminder not found or not accessible.']);
    api_json(200,['success'=>true]);
}
api_json(405,['success'=>false,'error'=>'Method not allowed']);
?>
