<?php
declare(strict_types=1);

// Test harness, never loaded by an application route or a production command.
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = dirname(__DIR__, 2);
$operation = $argv[1] ?? '';
if (getenv('FRESH_ACCEPTANCE') !== '1' || getenv('APP_ENV') !== 'testing') {
    fwrite(STDERR, "Fresh acceptance requires its isolated testing process.\n");
    exit(2);
}
$evidenceFile = $root.'/test-results/fresh-install/journey.json';
function ensure(bool $ok, string $message): void {
    if (! $ok) { throw new RuntimeException($message); }
}
function database(string $prefix): PDO {
    $dsn = (string) getenv($prefix.'_DB_DSN');
    ensure(str_contains($dsn, 'fresh_acceptance_test'), 'Only disposable fresh acceptance databases are permitted.');
    return new PDO($dsn, (string) getenv($prefix.'_DB_USERNAME'), (string) getenv($prefix.'_DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
function mark(string $stage, array $facts): array {
    global $evidenceFile;
    $proof = is_file($evidenceFile) ? json_decode(file_get_contents($evidenceFile), true, 512, JSON_THROW_ON_ERROR) : [
        'sourceSha' => getenv('FRESH_ACCEPTANCE_SHA'), 'syntheticOnly' => true, 'stages' => [],
    ];
    $proof['stages'][$stage] = $facts;
    file_put_contents($evidenceFile, json_encode($proof, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
    echo json_encode(['stage' => $stage] + $facts, JSON_THROW_ON_ERROR)."\n";
    return $facts;
}
function proof(): array {
    global $evidenceFile;
    return json_decode(file_get_contents($evidenceFile), true, 512, JSON_THROW_ON_ERROR)['stages'];
}
function owner(): User {
    $user = User::where('email', 'fresh-owner@example.test')->firstOrFail();
    ensure($user->is_active && $user->hasVerifiedEmail(), 'Fresh Owner must be active and verified.');
    Auth::login($user);
    return $user;
}
function company(): string {
    return (string) DB::table('company_memberships')->where('user_id', owner()->id)->where('role', 'owner')->sole()->company_id;
}
try {
    if ($operation === 'empty') {
        ensure(! is_file($evidenceFile), 'Evidence already exists; this must be a new run.');
        $facts = [];
        foreach (['VENUE', 'CENTRAL'] as $prefix) {
            $db = database($prefix);
            $tables = (int) $db->query("SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='public' AND c.relkind IN ('r','p')")->fetchColumn();
            ensure($tables === 0, $prefix.' must contain zero tables before migration.');
            $facts[$prefix] = $db->query('SELECT current_database() AS name, oid FROM pg_database WHERE datname=current_database()')->fetch(PDO::FETCH_ASSOC);
            $facts[$prefix]['tablesBefore'] = $tables;
        }
        mark('empty', $facts);
        exit(0);
    }
    if ($operation === 'keys') {
        $pair = sodium_crypto_sign_keypair();
        $b64 = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $directory = $root.'/backend/storage/app';
        ensure(is_dir($directory) || mkdir($directory, 0700, true), 'Cannot create isolated signer directory.');
        foreach (['private' => sodium_crypto_sign_secretkey($pair), 'public' => sodium_crypto_sign_publickey($pair)] as $kind => $key) {
            $filename = $directory.'/browser-e2e-license-'.$kind.'.key';
            ensure(file_put_contents($filename, $b64($key)) !== false, 'Cannot write isolated '.$kind.' signer key.');
            chmod($filename, 0600);
        }
        exit(0);
    }
    require $root.'/backend/vendor/autoload.php';
    $app = require $root.'/backend/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if ($operation === 'migrated') {
        ensure(DB::table('users')->count() === 0 && DB::table('companies')->count() === 0, 'Migration must not seed users or companies.');
        ensure((int) database('CENTRAL')->query('SELECT count(*) FROM vendor_customers')->fetchColumn() === 0, 'Central must not have seeded customers.');
        mark('migrated', ['users' => 0, 'companies' => 0, 'centralCustomers' => 0, 'venueMigrations' => DB::table('migrations')->count()]);
    } elseif ($operation === 'owner') {
        $user = owner();
        ensure(DB::table('users')->count() === 1 && DB::table('companies')->count() === 1, 'Only the bootstrapped Owner and company may exist.');
        ensure($user->app_authentication_secret !== null, 'Owner must enroll MFA through the browser.');
        mark('owner', ['ownerId' => $user->id, 'companyId' => company(), 'mfaEnrolled' => true]);
    } elseif ($operation === 'enroll') {
        $user = owner(); $company = company();
        $identity = app(App\Services\CentralInstallationIdentity::class)->initialize();
        $db = database('CENTRAL');
        require_once $root.'/central/src/InstallationRegistry.php';
        $customer = (string) Str::uuid(); $enrollment = (string) Str::uuid();
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $db->prepare('INSERT INTO vendor_customers(id,legal_name) VALUES(:id,:name)')
            ->execute(['id' => $customer, 'name' => 'Fresh Acceptance Venue']);
        $db->prepare("INSERT INTO installation_enrollments(id,customer_id,token_sha256,approved_domain,domain_verified_at,expires_at) VALUES(:id,:customer,:hash,'wizard.localhost',now(),now()+interval '1 day')")
            ->execute(['id' => $enrollment, 'customer' => $customer, 'hash' => hash('sha256', $token)]);
        // Exercise the actual Central registry and client signature codec.
        // The registry's production HTTPS origin remains unchanged.
        $registry = new Hafzatech\Central\InstallationRegistry($db);
        $challenge = $registry->challenge($enrollment, $token);
        $request = app(App\Services\CentralInstallationIdentity::class)->signRegistration(
            $enrollment, $token, $customer, 'wizard.localhost', $challenge['nonce']);
        $ack = $registry->register($request);
        ensure($ack['installation_id'] === $identity['installation_id'] && $ack['customer_id'] === $customer, 'Central registration identity mismatch.');
        DB::table('central_installation_activation')->insert([
            'singleton_id' => 1, 'installation_id' => $ack['installation_id'],
            'customer_id' => $ack['customer_id'], 'approved_domain' => 'wizard.localhost',
            'status' => $ack['status'], 'central_registered_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        app(App\Services\CentralInstallationCompanyScope::class)->bind($user, $company);
        mark('enrollment', ['companyId' => $company, 'installationId' => $ack['installation_id'], 'customerId' => $customer, 'registryTransport' => 'in-process Central registry']);
    } elseif ($operation === 'license') {
        $result = app(App\Services\CentralInstallationStatusTransport::class)->check(now()->toDateTimeImmutable());
        ensure(($result['licensed'] ?? false) === true && ($result['vendor_signed'] ?? false) === true, 'Signed Central HTTP license delivery failed.');
        $binding = DB::table('central_installation_activation')->sole();
        $license = DB::table('central_signed_license_cache')->sole();
        ensure($binding->installation_id === proof()['enrollment']['installationId'], 'License changed installation identity.');
        mark('license', ['companyId' => $binding->company_id, 'installationId' => $binding->installation_id,
            'customerId' => $binding->customer_id, 'licenseId' => $license->license_id, 'revision' => (int) $license->revision,
            'vendorSigned' => true, 'httpDelivery' => true]);
    } elseif ($operation === 'publish') {
        $user = owner(); $company = company();
        $wizard = DB::table('installation_wizard_states')->where('company_id', $company)->sole();
        ensure($wizard->status === 'completed', 'The browser must complete installation before publication.');
        $halls = DB::table('halls')->where('company_id', $company)->orderBy('id')->pluck('id')->all();
        ensure(count($halls) === 2, 'Exactly the two wizard-created halls must exist.');
        $site = DB::table('websites')->where('company_id', $company)->sole();
        app(App\Services\SiteBrandingService::class)->publish($user, $company, $site->id, (int) $site->branding_draft_revision, 'Publish fresh acceptance branding');
        $pages = [];
        foreach (App\Services\SiteWorkspaceService::NEW_PAGE_PATHS as $slug => $title) {
            $pageId = (string) Str::uuid();
            app(App\Services\SiteWorkspaceService::class)->createPage($user, $company, $site->id, $pageId, $slug, $title, 'Create fresh acceptance page');
            $revision = app(App\Services\SitePagePublishingService::class)->saveDraft($user, $company, $pageId, [
                'sections' => [['id' => 'section_'.Str::lower(Str::random(16)), 'type' => 'text',
                    'data' => ['title' => 'Fresh '.$title, 'body' => 'Fresh installation acceptance content.']]],
                'seoTitle' => 'Fresh '.$title,
            ], 0, 'Save fresh acceptance content');
            app(App\Services\SitePagePublishingService::class)->publish($user, $company, $pageId, $revision, 'Publish fresh acceptance page');
            $pages[$slug] = $pageId;
        }
        file_put_contents($root.'/backend/.env', "\nVENUE_PUBLIC_SITE_COMPANY_ID=".$company."\nVENUE_PUBLIC_SITE_WEBSITE_ID=".$site->id."\n", FILE_APPEND);
        mark('installation', ['companyId' => $company, 'wizardId' => $wizard->id, 'revision' => (int) $wizard->revision,
            'completedAt' => $wizard->completed_at, 'hallIds' => $halls, 'websiteId' => $site->id]);
        mark('publication', ['websiteId' => $site->id, 'pages' => $pages]);
    } elseif ($operation === 'payment') {
        $company = company();
        $hold = DB::table('public_booking_holds')->where('company_id', $company)->where('token_hash', hash('sha256', $argv[2] ?? ''))->sole();
        ensure(in_array($hold->hall_id, proof()['installation']['hallIds'], true), 'Booking used a hall outside this installation.');
        $reference = 'FRESH-'.$hold->id;
        $canonical = implode('|', [$company, $hold->id, $reference, (string) $hold->deposit_minor, $hold->currency_code, 'fresh-verifier']);
        app(App\Services\PublicBookingPaymentService::class)->verifySynthetic($company, $hold->id, $reference,
            (int) $hold->deposit_minor, $hold->currency_code, 'fresh-verifier',
            hash_hmac('sha256', $canonical, (string) config('public_booking.synthetic_verifier_secret')));
        mark('bookingHold', ['companyId' => $company, 'hallId' => $hold->hall_id, 'holdId' => $hold->id,
            'totalMinor' => (int) $hold->total_minor, 'depositMinor' => (int) $hold->deposit_minor]);
    } elseif ($operation === 'finance') {
        $user = owner(); $company = company();
        $confirmation = DB::table('public_booking_confirmations')->where('hold_id', proof()['bookingHold']['holdId'])->sole();
        $invoiceId = App\Services\PublicBookingFinanceBridge::invoiceIdFor($confirmation->id);
        $invoice = DB::table('venue_invoices')->where('company_id', $company)->where('id', $invoiceId)->sole();
        $reservation = DB::table('venue_reservations')->where('company_id', $company)->where('id', $invoice->reservation_id)->sole();
        ensure($reservation->hall_id === proof()['bookingHold']['hallId'], 'Finance reservation has a different hall.');
        $history = app(App\Services\VenueInvoicePaymentService::class)->history($user, $company, $invoiceId);
        ensure(count($history['payments']) === 1 && $history['paidMinor'] === proof()['bookingHold']['depositMinor'], 'Confirmed deposit and invoice payment differ.');
        ensure($history['totalMinor'] === proof()['bookingHold']['totalMinor'] && $history['dueMinor'] === $history['totalMinor'] - $history['paidMinor'], 'Invoice does not reconcile.');
        $payment = $history['payments'][0];
        $lines = DB::table('finance_journal_lines')->where('journal_id', $payment['journalId'])->get();
        ensure($lines->count() === 2 && (int) $lines->where('side', 'debit')->sum('amount_minor') === $history['paidMinor']
            && (int) $lines->where('side', 'credit')->sum('amount_minor') === $history['paidMinor'], 'Deposit journal does not balance.');
        $retry = app(App\Services\PublicBookingFinanceBridge::class)->connect($user, $company, $confirmation->id);
        ensure($retry['created'] === false && DB::table('venue_invoice_payments')->where('invoice_id', $invoiceId)->count() === 1, 'Finance retry duplicated the deposit.');
        mark('finance', ['companyId' => $company, 'confirmationId' => $confirmation->id, 'reservationId' => $reservation->id,
            'invoiceId' => $invoiceId, 'invoiceNumber' => $invoice->invoice_number, 'paymentId' => $payment['id'],
            'receiptNumber' => $payment['receiptNumber'], 'journalId' => $payment['journalId'],
            'totalMinor' => $history['totalMinor'], 'paidMinor' => $history['paidMinor'], 'dueMinor' => $history['dueMinor'], 'balanced' => true, 'retryDeduplicated' => true]);
    } elseif ($operation === 'staff') {
        $company = company();
        $staff = User::where('email', 'fresh-staff@example.test')->sole();
        ensure($staff->hasVerifiedEmail() && $staff->app_authentication_secret !== null, 'Invited staff must verify email and enroll MFA in the browser.');
        $membership = DB::table('company_memberships')->where('company_id', $company)->where('user_id', $staff->id)->where('is_active', true)->sole();
        ensure($membership->role === 'admin', 'Staff invitation role was not persisted.');
        mark('staff', ['companyId' => $company, 'staffId' => $staff->id, 'membershipId' => $membership->id, 'mfaEnrolled' => true, 'emailVerified' => true]);
    } elseif ($operation === 'inventory') {
        $user = owner(); $company = company(); $hall = proof()['bookingHold']['hallId'];
        $item = (string) Str::uuid(); $count = (string) Str::uuid(); $request = (string) Str::uuid();
        app(App\Services\HallInventoryCatalogService::class)->create($user, $company, $hall, $item, 'Fresh Acceptance Chairs', 'Furniture', 'piece', 10, 'Fresh installation opening catalog');
        app(App\Services\HallInventoryStocktakeService::class)->submit($user, $company, $hall, $count, 'opening',
            [['itemId' => $item, 'ownership' => 'owned', 'usableCount' => 20, 'damagedCount' => 0]], 'Fresh installation witnessed count');
        $opening = app(App\Services\HallInventoryOpeningStockService::class);
        $opening->request($user, $company, $hall, $item, $count, $request, 20, 'Fresh installation physical opening');
        $denied = false;
        try { $opening->accept($user, $company, $hall, $request); }
        catch (Illuminate\Auth\Access\AuthorizationException) { $denied = true; }
        ensure($denied, 'Inventory requester must not accept their own opening.');
        $staff = User::findOrFail(proof()['staff']['staffId']); Auth::login($staff);
        $movement = $opening->accept($staff, $company, $hall, $request);
        ensure($opening->accept($staff, $company, $hall, $request) === $movement, 'Opening retry did not reuse its movement.');
        $position = DB::table('hall_inventory_positions')->where('item_id', $item)->sole();
        ensure((int) $position->owned_usable === 20 && (int) $position->revision === 1, 'Opening stock did not conserve the counted quantity.');
        ensure(DB::table('hall_inventory_movement_events')->where('item_id', $item)->count() === 1, 'Opening retry created another movement.');
        mark('inventory', ['companyId' => $company, 'hallId' => $hall, 'itemId' => $item, 'stocktakeId' => $count,
            'requestId' => $request, 'movementId' => $movement, 'requestedBy' => $user->id, 'acceptedBy' => $staff->id,
            'ownedUsable' => 20, 'selfApprovalDenied' => true, 'retryDeduplicated' => true]);
    } elseif ($operation === 'support-queue') {
        $user = owner(); $company = company();
        $ticket = app(App\Services\CentralSupportOutboxService::class)->queue($user, $company, (string) Str::uuid(),
            'Fresh installation support acceptance', 'Fresh installation support message using the same registered installation.');
        mark('supportQueued', ['companyId' => $company, 'ticketId' => $ticket['ticket_id']]);
    } elseif ($operation === 'support-check') {
        $ticketId = proof()['supportQueued']['ticketId'];
        $ticket = DB::table('central_support_outbox')->where('id', $ticketId)->sole();
        $reply = DB::table('central_support_reply_inbox')->where('client_ticket_id', $ticketId)->sole();
        ensure($ticket->delivery_state === 'sent' && $ticket->installation_id === proof()['enrollment']['installationId'], 'Support delivery lost its installation binding.');
        ensure(str_contains(Crypt::decryptString($reply->encrypted_body), 'acceptance support ticket'), 'The signed Central reply body did not arrive.');
        $db = database('CENTRAL');
        $query = $db->prepare('SELECT count(*) FROM vendor_support_tickets WHERE client_ticket_id=:id AND customer_id=:customer');
        $query->execute(['id' => $ticketId, 'customer' => proof()['enrollment']['customerId']]);
        ensure((int) $query->fetchColumn() === 1, 'Support retry duplicated or misbound the Central ticket.');
        mark('support', ['companyId' => $ticket->company_id, 'installationId' => $ticket->installation_id,
            'ticketId' => $ticketId, 'replyId' => $reply->id, 'ticketNumber' => $reply->vendor_ticket_number, 'signedReplyReceived' => true]);
    } elseif ($operation === 'final') {
        $p = proof();
        foreach (['empty', 'migrated', 'owner', 'enrollment', 'license', 'installation', 'publication', 'bookingHold', 'finance', 'staff', 'inventory', 'support'] as $required) {
            ensure(isset($p[$required]), 'Missing completed acceptance stage: '.$required);
        }
        foreach (['VENUE', 'CENTRAL'] as $prefix) {
            $db = database($prefix);
            $oid = $db->query('SELECT oid FROM pg_database WHERE datname=current_database()')->fetchColumn();
            ensure((string) $oid === (string) $p['empty'][$prefix]['oid'], $prefix.' database was replaced during the journey.');
        }
        ensure(DB::table('companies')->count() === 1 && DB::table('users')->count() === 2, 'Journey introduced unrelated seeded companies or users.');
        ensure(company() === $p['owner']['companyId'] && company() === $p['installation']['companyId'], 'Owner/company identity changed during acceptance.');
        ensure(DB::table('installation_wizard_states')->where('id', $p['installation']['wizardId'])->value('status') === 'completed', 'Installation completion was lost.');
        ensure(DB::table('venue_invoices')->where('id', $p['finance']['invoiceId'])->exists(), 'Original finance record was reset.');
        ensure(DB::table('hall_inventory_movement_events')->where('id', $p['inventory']['movementId'])->exists(), 'Original inventory record was reset.');
        mark('complete', ['passed' => true, 'sameDatabases' => true, 'sameCompany' => true, 'sameInstallation' => true, 'noGeneralSeeder' => true]);
    } else {
        throw new InvalidArgumentException('Unknown fresh acceptance operation: '.$operation);
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL operation='.$operation.' '.get_class($error).': '.$error->getMessage()."\n");
    exit(1);
}
