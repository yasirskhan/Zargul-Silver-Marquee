<?php
declare(strict_types=1);
require __DIR__.'/src/StaffRolePermissions.php';
require __DIR__.'/src/CentralStaffAccess.php';
require __DIR__.'/src/SupportAgentReplyService.php';
use Hafzatech\Central\{CentralStaffAccess,SupportAgentReplyService};
$db=new PDO((string)getenv('CENTRAL_DB_DSN'),(string)getenv('CENTRAL_DB_USERNAME'),(string)getenv('CENTRAL_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$client=(string)getenv('CLIENT_TICKET_ID');
$q=$db->prepare('SELECT id,customer_id FROM vendor_support_tickets WHERE client_ticket_id=:client');
$q->execute(['client'=>$client]);$ticket=$q->fetch(PDO::FETCH_ASSOC);
if(!$ticket){fwrite(STDERR,"central ticket missing\n");exit(2);}
$staff='cc000000-0000-4000-8000-000000000001';
$db->prepare("INSERT INTO central_staff_users(id,email,display_name,password_hash,mfa_enrolled_at,status) VALUES(:id,'agent@central.test','Central Agent',:hash,now(),'active') ON CONFLICT (id) DO NOTHING")->execute(['id'=>$staff,'hash'=>password_hash('CentralAgent!Pass123',PASSWORD_ARGON2ID)]);
$db->prepare("INSERT INTO central_staff_role_grants(id,staff_id,role,customer_scope_id,reason) VALUES('cc000000-0000-4000-8000-000000000002',:staff,'support_agent',:customer,'acceptance support agent') ON CONFLICT DO NOTHING")->execute(['staff'=>$staff,'customer'=>$ticket['customer_id']]);
$key=base64_decode((string)getenv('CENTRAL_SUPPORT_TEST_KEY'),true);
$seal=static function(string $raw)use($key):string{$n=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);return $n.sodium_crypto_secretbox($raw,$n,$key);};
putenv('CENTRAL_SUPPORT_STAFF_REPLY_ENABLED=true');
$svc=new SupportAgentReplyService($db,new CentralStaffAccess($db),$seal);
$r=$svc->reply($ticket['id'],'dd000000-0000-4000-8000-000000000099',$staff,'HAFZATECH has verified the acceptance support ticket and is responding through the signed Support channel.',true);
echo json_encode($r,JSON_THROW_ON_ERROR);
