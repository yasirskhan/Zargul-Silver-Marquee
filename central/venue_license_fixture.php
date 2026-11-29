<?php
declare(strict_types=1);
use Hafzatech\Central\{InstallationRegistry,PaidInvoiceEligibility,PaidLicensePreparation,CentralStaffAccess,PreparedSignedGrantValidator,SignedGrantFinalization};
use Hafzatech\Signing\Ed25519GrantCodec;
if (getenv('CENTRAL_FIXTURE_ALLOWED') !== 'true') { fwrite(STDERR, "fixture disabled\n"); exit(2); }
$root=__DIR__;
foreach(['InstallationRegistry','PaidInvoiceEligibility','PaidLicensePreparation','CentralStaffAccess','PreparedSignedGrantValidator','SignedGrantFinalization','StaffRolePermissions','LicenseTermCalendar','DesignerCreditPolicy','CentralStaffDesignerCreditService'] as $c){$f=$root.'/src/'.$c.'.php';if(is_file($f))require_once $f;}
require_once $root.'/signing/Ed25519GrantCodec.php';
$venueDsn=(string)(getenv('VENUE_DB_DSN') ?: 'pgsql:host=127.0.0.1;port=5432;dbname=zargul_final_acceptance');
$venue=new PDO($venueDsn,(string)(getenv('VENUE_DB_USERNAME') ?: 'postgres'),(string)(getenv('VENUE_DB_PASSWORD') ?: 'postgres'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$identity=$venue->query('SELECT installation_id,ed25519_public_key FROM central_installation_identity WHERE singleton_id=1')->fetch(PDO::FETCH_ASSOC);
$activation=$venue->query('SELECT company_id,installation_id,customer_id,approved_domain FROM central_installation_activation WHERE singleton_id=1')->fetch(PDO::FETCH_ASSOC);
if(!$identity||!$activation||$identity['installation_id']!==$activation['installation_id']) { fwrite(STDERR,"venue installation missing\n"); exit(3); }
$customer=$activation['customer_id'];$install=$activation['installation_id'];$domain=$activation['approved_domain'];$publicVenue=$identity['ed25519_public_key'];
$db=new PDO((string)getenv('CENTRAL_DB_DSN'),(string)getenv('CENTRAL_DB_USERNAME'),(string)getenv('CENTRAL_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$enrollment='ee000000-0000-4000-8000-000000000001';
$db->prepare('INSERT INTO vendor_customers(id,legal_name) VALUES(:id,:name) ON CONFLICT (id) DO NOTHING')->execute(['id'=>$customer,'name'=>'Zargul Acceptance Venue']);
$db->prepare("INSERT INTO installation_enrollments(id,customer_id,token_sha256,approved_domain,domain_verified_at,expires_at,claimed_at) VALUES(:id,:customer,:hash,:domain,now(),now()+interval '1 day',now()) ON CONFLICT (id) DO NOTHING")->execute(['id'=>$enrollment,'customer'=>$customer,'hash'=>hash('sha256','acceptance'),'domain'=>$domain]);
$db->prepare("INSERT INTO registered_installations(id,customer_id,enrollment_id,approved_domain,ed25519_public_key) VALUES(:id,:customer,:enrollment,:domain,:pub) ON CONFLICT (id) DO NOTHING")->execute(['id'=>$install,'customer'=>$customer,'enrollment'=>$enrollment,'domain'=>$domain,'pub'=>$publicVenue]);
$billing='dd000000-0000-4000-8000-000000000001';$officer='dd000000-0000-4000-8000-000000000002';$provider='dd000000-0000-4000-8000-000000000003';$plan='dd000000-0000-4000-8000-000000000004';$invoice='dd000000-0000-4000-8000-000000000005';$settle='dd000000-0000-4000-8000-000000000006';
$now=new DateTimeImmutable('now',new DateTimeZone('UTC'));
$s=$db->prepare("INSERT INTO central_staff_users(id,email,display_name,password_hash,mfa_enrolled_at,status) VALUES(:id,:email,:name,:hash,now(),'active') ON CONFLICT (id) DO NOTHING");
$s->execute(['id'=>$billing,'email'=>'billing.venue@example.test','name'=>'Billing Reviewer','hash'=>password_hash('test-only-pass',PASSWORD_ARGON2ID)]);
$s->execute(['id'=>$officer,'email'=>'officer.venue@example.test','name'=>'License Officer','hash'=>password_hash('test-only-pass',PASSWORD_ARGON2ID)]);
$g=$db->prepare("INSERT INTO central_staff_role_grants(id,staff_id,role,reason) VALUES(:id,:staff,:role,'VenueDesk license acceptance') ON CONFLICT DO NOTHING");
$g->execute(['id'=>'dd000000-0000-4000-8000-000000000011','staff'=>$billing,'role'=>'billing_officer']);
$g->execute(['id'=>'dd000000-0000-4000-8000-000000000012','staff'=>$officer,'role'=>'license_officer']);
$db->prepare("INSERT INTO central_vendor_receiving_accounts(id,provider_kind,display_label,country_code,receiving_currency,encrypted_instructions,status,verified_at,verified_by) VALUES(:id,'domestic_bank','Venue acceptance bank','PK','PKR',decode(:secret,'hex'),'verified',now(),:billing) ON CONFLICT DO NOTHING")->execute(['id'=>$provider,'secret'=>bin2hex(random_bytes(32)),'billing'=>$billing]);
$db->prepare("INSERT INTO central_customer_provider_assignments(id,customer_id,receiving_account_id,enabled) VALUES('dd000000-0000-4000-8000-000000000013',:customer,:provider,true) ON CONFLICT DO NOTHING")->execute(['customer'=>$customer,'provider'=>$provider]);
$db->prepare("INSERT INTO central_vendor_plan_versions(id,plan_code,version,term_months,currency,price_minor,entitlements_snapshot) VALUES(:id,'venue_acceptance',1,12,'PKR',10000,:snap) ON CONFLICT DO NOTHING")->execute(['id'=>$plan,'snap'=>json_encode(['max_halls'=>2,'max_staff'=>10,'features'=>['booking'=>true]],JSON_THROW_ON_ERROR)]);
$db->prepare("INSERT INTO central_vendor_invoices(id,customer_id,plan_version_id,invoice_number,currency,total_minor,receiving_account_id,encrypted_instructions_snapshot,status,issued_at) VALUES(:id,:customer,:plan,'VENUE-LICENSE-ACC-1','PKR',10000,:provider,decode(:secret,'hex'),'issued',now()) ON CONFLICT DO NOTHING")->execute(['id'=>$invoice,'customer'=>$customer,'plan'=>$plan,'provider'=>$provider,'secret'=>bin2hex(random_bytes(32))]);
$db->prepare("INSERT INTO central_vendor_verified_settlements(id,invoice_id,receiving_account_id,currency,amount_minor,external_settlement_reference,verified_by,verified_at) VALUES(:id,:invoice,:provider,'PKR',10000,'VENUE-TEST-SETTLE-1',:billing,now()) ON CONFLICT DO NOTHING")->execute(['id'=>$settle,'invoice'=>$invoice,'provider'=>$provider,'billing'=>$billing]);
$svc=new PaidLicensePreparation($db,new PaidInvoiceEligibility($db),new CentralStaffAccess($db));
$r=$svc->prepare($invoice,$install,$officer,true,$now);
$priv=base64_decode(strtr(trim((string)file_get_contents(dirname(__DIR__).'/backend/storage/app/browser-e2e-license-private.key')),'-_','+/'),true);
$pub=trim((string)file_get_contents(dirname(__DIR__).'/backend/storage/app/browser-e2e-license-public.key'));
$claim=['api_version'=>'v1','issuer'=>'HAFZATECH','product'=>'VenueDesk','license_id'=>$r['license_id'],'installation_id'=>$install,'customer_id'=>$customer,'revision'=>$r['revision'],'term_months'=>12,'edition'=>'venue_acceptance','approved_domains'=>[$domain],'not_before'=>$r['from'],'expires_at'=>$r['expiry'],'limits'=>['max_halls'=>2,'max_staff'=>10],'features'=>['booking'=>true]];
$envelope=Ed25519GrantCodec::sign($claim,'browser-e2e-fixture',$priv);
$validator=new PreparedSignedGrantValidator($db,new PaidInvoiceEligibility($db),new CentralStaffAccess($db),['browser-e2e-fixture'=>$pub]);
$key=base64_decode((string)getenv('CENTRAL_SUPPORT_TEST_KEY'),true);
$seal=static function(string $plain)use($key):string{$n=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);return $n.sodium_crypto_secretbox($plain,$n,$key);};
putenv('CENTRAL_SIGNER_FINALIZATION_ENABLED=true');
$fin=new SignedGrantFinalization($db,$validator,$seal);
$out=$fin->finalize($r['revision_id'],$officer,true,true,$envelope);
echo json_encode(['license'=>$r['license_id'],'revision_id'=>$r['revision_id'],'revision'=>$r['revision'],'customer'=>$customer,'installation'=>$install,'domain'=>$domain,'state'=>$out['state']],JSON_THROW_ON_ERROR);
