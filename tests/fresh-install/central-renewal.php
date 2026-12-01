<?php
declare(strict_types=1);

// Synthetic renewal evidence is permitted only in the two disposable test DBs.
if (getenv('FRESH_ACCEPTANCE') !== '1' || getenv('APP_ENV') !== 'testing'
    || !str_contains((string)getenv('CENTRAL_DB_DSN'), 'fresh_acceptance_test')
    || !str_contains((string)getenv('VENUE_DB_DSN'), 'fresh_acceptance_test')) {
    throw new RuntimeException('Isolated fresh acceptance required.');
}
$projectRoot = dirname(__DIR__, 2);
foreach (['InstallationRegistry','PaidInvoiceEligibility','PaidLicensePreparation','CentralStaffAccess',
    'PreparedSignedGrantValidator','SignedGrantFinalization','StaffRolePermissions','LicenseTermCalendar',
    'DesignerCreditPolicy','CentralStaffDesignerCreditService'] as $class) {
    require_once $projectRoot.'/central/src/'.$class.'.php';
}
require_once $projectRoot.'/central/signing/Ed25519GrantCodec.php';
$db = new PDO(getenv('CENTRAL_DB_DSN'), getenv('CENTRAL_DB_USERNAME'), getenv('CENTRAL_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$source = $db->query("SELECT r.*,l.installation_id,l.customer_id,l.approved_domain,i.plan_version_id,
    i.receiving_account_id,i.currency,i.total_minor,i.encrypted_instructions_snapshot
    FROM central_paid_license_revisions r JOIN central_licenses l ON l.id=r.license_id
    JOIN central_vendor_invoices i ON i.id=r.invoice_id WHERE r.revision=1 AND r.state='signed'")->fetch(PDO::FETCH_ASSOC);
if (!$source) throw new RuntimeException('Original signed fresh license missing.');
$officer = $source['authorized_officer_id'];
$billing = $db->query("SELECT id FROM central_staff_users WHERE email='billing.venue@example.test'")->fetchColumn();
if (!$billing || $billing === $officer) throw new RuntimeException('Independent synthetic billing officer required.');
$uuid = static function(): string {
    $b=random_bytes(16); $b[6]=chr((ord($b[6])&15)|64); $b[8]=chr((ord($b[8])&63)|128);
    $h=bin2hex($b);
    return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
};
$invoice = $uuid();
$db->prepare("INSERT INTO central_vendor_invoices(id,customer_id,plan_version_id,invoice_number,currency,total_minor,
    receiving_account_id,encrypted_instructions_snapshot,status,issued_at)
    SELECT :new,customer_id,plan_version_id,'FRESH-RENEWAL-1',currency,total_minor,
    receiving_account_id,encrypted_instructions_snapshot,'issued',now()
    FROM central_vendor_invoices WHERE id=:old")
    ->execute(['new'=>$invoice,'old'=>$source['invoice_id']]);
$db->prepare("INSERT INTO central_vendor_verified_settlements(id,invoice_id,receiving_account_id,currency,amount_minor,
    external_settlement_reference,verified_by,verified_at)
    VALUES(:id,:invoice,:account,:currency,:amount,'SYNTHETIC-FRESH-RENEWAL-1',:billing,now())")
    ->execute(['id'=>$uuid(),'invoice'=>$invoice,'account'=>$source['receiving_account_id'],
        'currency'=>$source['currency'],'amount'=>$source['total_minor'],'billing'=>$billing]);
$access = new Hafzatech\Central\CentralStaffAccess($db);
$eligibility = new Hafzatech\Central\PaidInvoiceEligibility($db);
$service = new Hafzatech\Central\PaidLicensePreparation($db,$eligibility,$access);
$now = new DateTimeImmutable('now',new DateTimeZone('UTC'));
$prepared = $service->prepare($invoice,$source['installation_id'],$officer,true,$now);
if ($prepared['license_id'] !== $source['license_id'] || $prepared['revision'] !== 2
    || new DateTimeImmutable($prepared['from']) != new DateTimeImmutable($source['expires_at'])) {
    throw new RuntimeException('Renewal changed identity/revision or failed paid-term continuity.');
}
$private = base64_decode(strtr(trim(file_get_contents($projectRoot.'/backend/storage/app/browser-e2e-license-private.key')),'-_','+/'),true);
$public = trim(file_get_contents($projectRoot.'/backend/storage/app/browser-e2e-license-public.key'));
$claim = ['api_version'=>'v1','issuer'=>'HAFZATECH','product'=>'VenueDesk',
    'license_id'=>$prepared['license_id'],'installation_id'=>$source['installation_id'],
    'customer_id'=>$source['customer_id'],'revision'=>2,'term_months'=>12,'edition'=>'venue_acceptance',
    'approved_domains'=>[$source['approved_domain']],'not_before'=>$prepared['from'],'expires_at'=>$prepared['expiry'],
    'limits'=>['max_halls'=>2,'max_staff'=>10],'features'=>['booking'=>true]];
$envelope = Hafzatech\Signing\Ed25519GrantCodec::sign($claim,'browser-e2e-fixture',$private);
$validator = new Hafzatech\Central\PreparedSignedGrantValidator($db,$eligibility,$access,['browser-e2e-fixture'=>$public]);
$key = base64_decode(getenv('CENTRAL_SUPPORT_TEST_KEY'),true);
$seal = static function(string $plain) use($key): string {
    $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return $nonce.sodium_crypto_secretbox($plain,$nonce,$key);
};
putenv('CENTRAL_SIGNER_FINALIZATION_ENABLED=true');
$result=(new Hafzatech\Central\SignedGrantFinalization($db,$validator,$seal))
    ->finalize($prepared['revision_id'],$officer,true,true,$envelope);
$again=$service->prepare($invoice,$source['installation_id'],$officer,true,$now);
if ($again['revision_id'] !== $prepared['revision_id'] || $again['revision'] !== 2) {
    throw new RuntimeException('Renewal preparation retry duplicated a revision.');
}
echo json_encode(['state'=>$result['state'],'licenseId'=>$prepared['license_id'],'revision'=>2,
    'invoiceId'=>$invoice,'startsAt'=>$prepared['from'],'expiresAt'=>$prepared['expiry'],
    'retryDeduplicated'=>true],JSON_THROW_ON_ERROR)."\n";
