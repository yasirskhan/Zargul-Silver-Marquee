<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('venuedesk:status', function (): void {
    $this->components->info('VenueDesk: Phase 1 tenant foundation. No production bookings or money.');
})->purpose('Display non-production foundation status');

/**
 * Test-only synthetic browser fixture, CLI only. Never exposes an HTTP route,
 * uses live contacts, or allows production fixture writes.
 */
Artisan::command('venuedesk:seed-browser-e2e', function (): int {
    if (! app()->environment('testing') || getenv('BROWSER_E2E_SEED') !== '1') {
        $this->error('Browser fixtures are restricted to isolated testing mode.');

        return 1;
    }

    $owner = \App\Models\User::query()->firstOrCreate(
        ['email' => 'browser-e2e-owner@example.test'],
        [
            'name' => 'Synthetic Browser Owner',
            'password' => 'synthetic-browser-password-only',
            'is_active' => true,
        ],
    );
    $owner->markEmailAsVerified();
    // Reserved non-production RFC-compatible TOTP fixture. App model encrypts it.
    $owner->app_authentication_secret = 'JBSWY3DPEHPK3PXP';
    $owner->save();

    $company = \App\Models\Company::query()->firstOrCreate(
        ['slug' => 'browser-e2e-marquee'],
        ['name' => 'Synthetic Marquee Venue', 'is_active' => true],
    );
    \App\Models\CompanyMembership::query()->firstOrCreate(
        ['company_id' => $company->id, 'user_id' => $owner->id],
        ['role' => 'owner', 'is_active' => true],
    );
    $hall = \App\Models\Hall::query()->firstOrCreate(
        ['company_id' => $company->id, 'slug' => 'synthetic-hall'],
        ['name' => 'Synthetic Test Hall', 'capacity' => 300],
    );

    // Approved media fixture for the authenticated Hall Photos journey.
    $mediaId = (string) \Illuminate\Support\Str::uuid();
    \Illuminate\Support\Facades\DB::table('site_media')->updateOrInsert(
        ['id' => $mediaId],
        ['company_id' => $company->id,
         'object_key' => 'site-media/'.$company->id.'/'.$mediaId.'.webp',
         'mime_type' => 'image/webp', 'sha256' => hash('sha256', $mediaId),
         'alt_text' => 'Synthetic approved hall photograph',
         'metadata' => '{}', 'status' => 'approved', 'uploaded_by' => $owner->id,
         'created_at' => now(), 'updated_at' => now()],
    );


    if (getenv('VENUE_CENTRAL_ACTIVATION_ENABLED') === 'true') { 
        // Isolated signed-license fixture for the browser installation journey.
        // The public key is written before `artisan serve`; no production key
        // or external activation is used.
        $pair = sodium_crypto_sign_keypair();
        $b64 = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $publicKey = $b64(sodium_crypto_sign_publickey($pair));
        @mkdir(storage_path('app'), 0775, true);
        file_put_contents(storage_path('app/browser-e2e-license-public.key'), $publicKey);
        file_put_contents(storage_path('app/browser-e2e-license-private.key'),
            $b64(sodium_crypto_sign_secretkey($pair)));
        config()->set('central_control.trusted_signing_public_keys', [
            'browser-e2e-fixture' => $publicKey,
        ]);
        $identity = app(\App\Services\CentralInstallationIdentity::class)->initialize();
        $customer = (string) \Illuminate\Support\Str::uuid();
        $license = (string) \Illuminate\Support\Str::uuid();
        $domain = 'wizard.localhost';
        \Illuminate\Support\Facades\DB::table('central_installation_activation')->updateOrInsert(
            ['singleton_id' => 1],
            ['company_id' => $company->id, 'installation_id' => $identity['installation_id'],
             'customer_id' => $customer, 'approved_domain' => $domain,
             'status' => 'registered_pending_license', 'central_registered_at' => now(),
             'created_at' => now(), 'updated_at' => now()],
        );
        $grant = [
            'api_version' => 'v1', 'issuer' => 'HAFZATECH', 'product' => 'VenueDesk',
            'license_id' => $license, 'installation_id' => $identity['installation_id'],
            'customer_id' => $customer, 'revision' => 1, 'term_months' => 12,
            'edition' => 'standard', 'approved_domains' => [$domain],
            'not_before' => now()->subDay()->toIso8601ZuluString(),
            'expires_at' => now()->addYear()->toIso8601ZuluString(),
            'limits' => ['max_halls' => 5, 'max_staff' => 20],
            'features' => ['booking' => true, 'inventory' => true, 'finance' => true],
        ];
        $raw = json_encode($grant, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        app(\App\Services\CentralSignedLicenseCache::class)->accept([
            'key_id' => 'browser-e2e-fixture', 'payload' => $b64($raw),
            'signature' => $b64(sodium_crypto_sign_detached(
                "HAFZATECH-LICENSE-GRANT-V1\n".$raw,
                sodium_crypto_sign_secretkey($pair))),
        ], $customer, $domain, now()->toDateTimeImmutable());
    }
    // Dedicated licensing Owner: isolated from installation/staff/inventory
    // browser identities so login throttling or MFA state cannot contaminate
    // warning/grace licensing acceptance.
    $licenseOwner = \App\Models\User::query()->firstOrCreate(
        ['email' => 'browser-e2e-license-owner@example.test'],
        ['name' => 'Synthetic License Owner',
         'password' => 'synthetic-license-owner-only', 'is_active' => true],
    );
    $licenseOwner->markEmailAsVerified();
    $licenseOwner->app_authentication_secret = 'GEZDGNBVGY3TQOJQ';
    $licenseOwner->save();
    \App\Models\CompanyMembership::query()->firstOrCreate(
        ['company_id' => $company->id, 'user_id' => $licenseOwner->id],
        ['role' => 'owner', 'is_active' => true],
    );

    foreach ([
        ['grace', 'GEZDGNBVGY3TQOJQ', 'JBSWY3DPEHPK3PXP'],
        ['expired', 'JBSWY3DPEHPK3PXP', 'MFRGGZDFMZTWQ2LK'],
        ['valid', 'MFRGGZDFMZTWQ2LK', 'GEZDGNBVGY3TQOJQ'],
    ] as [$suffix, $passwordSecret, $totpSecret]) {
        $windowOwner = \App\Models\User::query()->firstOrCreate(
            ['email' => 'browser-e2e-license-'.$suffix.'@example.test'],
            ['name' => 'Synthetic License Owner '.strtoupper($suffix),
             'password' => 'synthetic-license-'.$suffix.'-only', 'is_active' => true],
        );
        $windowOwner->markEmailAsVerified();
        $windowOwner->app_authentication_secret = $totpSecret;
        $windowOwner->save();
        \App\Models\CompanyMembership::query()->firstOrCreate(
            ['company_id' => $company->id, 'user_id' => $windowOwner->id],
            ['role' => 'owner', 'is_active' => true],
        );
    }
    // Separate inventory Owner avoids MFA replay between parallel authenticated browser workers.
    $inventoryOwner = \App\Models\User::query()->firstOrCreate(
        ['email'=>'browser-e2e-inventory-owner@example.test'],
        ['name'=>'Synthetic Inventory Independent Owner',
         'password'=>'synthetic-inventory-owner-only','is_active'=>true],
    );
    $inventoryOwner->markEmailAsVerified();
    $inventoryOwner->app_authentication_secret='IFBEGRCFIZDUQSKK';
    $inventoryOwner->save();
    \App\Models\CompanyMembership::query()->firstOrCreate(
        ['company_id'=>$company->id,'user_id'=>$inventoryOwner->id],
        ['role'=>'owner','is_active'=>true],
    );

    // Distinct source reviewers for witnessed incident, physical finding,
    // provisional loss and settlement decisions. Testing fixture only.
    foreach ([
        ['b', 'MFRGGZDFMZTWQ2LK'],
        ['c', 'KRSXG5AUMVZWK4TT'],
        ['d', 'ORUGS4ZANFZSAYJA'],
    ] as [$suffix, $totpSecret]) {
        $reviewer = \App\Models\User::query()->firstOrCreate(
            ['email'=>'browser-e2e-inventory-owner-'.$suffix.'@example.test'],
            ['name'=>'Synthetic Independent Inventory Owner '.strtoupper($suffix),
             'password'=>'synthetic-inventory-owner-'.$suffix.'-only',
             'is_active'=>true],
        );
        $reviewer->markEmailAsVerified();
        $reviewer->app_authentication_secret=$totpSecret;
        $reviewer->save();
        \App\Models\CompanyMembership::query()->firstOrCreate(
            ['company_id'=>$company->id,'user_id'=>$reviewer->id],
            ['role'=>'owner','is_active'=>true],
        );
    }

    $secondHall = \App\Models\Hall::query()->firstOrCreate(
        ['company_id'=>$company->id,'slug'=>'synthetic-hall-b'],
        ['name'=>'Synthetic Test Hall B','capacity'=>300],
    );
    // These operational rehearsal halls are not part of the clean wizard
    // installation set; only halls explicitly made bookable count for setup.
    $hall->forceFill(['is_bookable' => false,
        'address' => '12 Synthetic Mall Road, Lahore',
        'phone' => '+92 300 1234567', 'whatsapp' => '+92 300 7654321'])->save();
    $secondHall->forceFill(['is_bookable' => false,
        'address' => '48 Synthetic Garden Avenue, Lahore',
        'phone' => '+92 300 1112223', 'whatsapp' => '+92 300 3334445'])->save();

    // Three original browser actors and the second hall exist ONLY in the
    // isolated test fixture. No production account or stock is created.
    foreach ([
        ['a',$hall,'JBSWY3DPEHPK3PXP','synthetic-inventory-manager-a-only'],
        ['b',$secondHall,'GEZDGNBVGY3TQOJQ','synthetic-inventory-manager-b-only'],
        // Independent second source-hall manager for external-owned return custody.
        ['c',$hall,'IFBEGRCFIZDUQSKL','synthetic-inventory-manager-c-only'],
    ] as [$suffix,$assignedHall,$secret,$password]) {
        $person=\App\Models\User::query()->firstOrCreate(
            ['email'=>'browser-e2e-inventory-manager-'.$suffix.'@example.test'],
            ['name'=>'Synthetic Inventory Manager '.strtoupper($suffix),
             'password'=>$password,'is_active'=>true],
        );
        $person->markEmailAsVerified();
        $person->app_authentication_secret=$secret;
        $person->save();
        $member=\App\Models\CompanyMembership::query()->firstOrCreate(
            ['company_id'=>$company->id,'user_id'=>$person->id],
            ['role'=>'manager','is_active'=>true],
        );
        \App\Models\HallAssignment::query()->firstOrCreate(
            ['company_id'=>$company->id,'hall_id'=>$assignedHall->id,
             'membership_id'=>$member->id],
        );
    }

    \Illuminate\Support\Facades\Auth::login($owner);
    $service = app(\App\Services\HallProgramRulesService::class);
    if ((int) $hall->program_rules_revision === 0) {
        $program = static fn (string $start, string $end): array => [
            'start' => $start, 'end' => $end,
            'setupMinutes' => 20, 'cleaningMinutes' => 20,
            'graceMinutes' => 15, 'overtimeIntervalMinutes' => 30,
            'overtimeRateMinor' => 0, 'rentalRateMinor' => 0,
        ];
        $service->configure(
            $owner, $company->id, $hall->id,
            [
                'morning' => $program('08:00', '11:00'),
                'noon' => $program('12:00', '15:00'),
                'evening' => $program('17:00', '22:00'),
            ],
            'PKR', 0, 'Synthetic browser fixture, no approved commercial prices',
        );
    }
    if (! \Illuminate\Support\Facades\DB::table('booking_drafts')
        ->where('company_id', $company->id)->exists()) {
        $customerId = (string) \Illuminate\Support\Str::uuid();
        app(\App\Services\CustomerProfileService::class)->create(
            $owner, $company->id, $customerId,
            'Synthetic Browser Customer', 'browser-e2e-private@example.test',
            null, 'Private synthetic test fixture only',
        );
        app(\App\Services\BookingDraftService::class)->create(
            $owner, $company->id, (string) \Illuminate\Support\Str::uuid(),
            $hall->id, $customerId, '2026-12-20', 'evening',
            120, 'Synthetic proposal for browser acceptance',
        );
    }
    // Isolated browser-only operations user: required MFA, assigned-hall
    // planning permission, and one genuine nonbinding task. No real event.
    $ops = \App\Models\User::query()->firstOrCreate(
        ['email' => 'browser-e2e-operations@example.test'],
        ['name' => 'Synthetic Operations Staff',
            'password' => 'synthetic-browser-operations-only', 'is_active' => true],
    );
    $ops->markEmailAsVerified();
    $ops->app_authentication_secret = 'MFRGGZDFMZTWQ2LK';
    $ops->save();
    $opsMembership = \App\Models\CompanyMembership::query()->firstOrCreate(
        ['company_id' => $company->id, 'user_id' => $ops->id],
        ['role' => 'operations', 'is_active' => true],
    );
    \App\Models\HallAssignment::query()->firstOrCreate([
        'company_id' => $company->id, 'hall_id' => $hall->id,
        'membership_id' => $opsMembership->id,
    ]);
    if (! \Illuminate\Support\Facades\DB::table('operations_plan_tasks')
        ->where('company_id', $company->id)->exists()) {
        $draftId = \Illuminate\Support\Facades\DB::table('booking_drafts')
            ->where('company_id', $company->id)->value('id');
        app(\App\Services\OperationsPlanningService::class)->create(
            $owner, $company->id, (string) \Illuminate\Support\Str::uuid(), $draftId,
            'Synthetic stage lighting checklist', 'Synthetic test-only staff planning',
        );
    }

    // Website acceptance fixture is private, synthetic and created only by
    // this testing-only CLI command, never through a production endpoint.
    $syntheticSiteId = \Illuminate\Support\Facades\DB::table('websites')
        ->where('company_id', $company->id)->value('id');
    if ($syntheticSiteId === null) {
        $syntheticSiteId = (string) \Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\DB::table('websites')->insert([
            'id' => $syntheticSiteId, 'company_id' => $company->id,
            'name' => 'Synthetic Website Browser Fixture',
        ]);
    }
    if (! \Illuminate\Support\Facades\DB::table('site_pages')
        ->where('company_id', $company->id)->where('website_id', $syntheticSiteId)
        ->where('slug', '/')->exists()) {
        \Illuminate\Support\Facades\DB::table('site_pages')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'company_id' => $company->id, 'website_id' => $syntheticSiteId,
            'slug' => '/', 'title' => 'Synthetic Home Page',
        ]);
    }

    // Independent Phase 10 published website fixture. It reuses the licensed
    // company/halls but a separate website and pages, so the CMS draft fixture
    // above is never published or otherwise altered.
    $phase10Site = \Illuminate\Support\Facades\DB::table('websites')
        ->where('company_id', $company->id)->where('name', 'Phase 10 Browser Fixture')->first();
    if ($phase10Site === null) {
        $phase10SiteId = (string) \Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\DB::table('websites')->insert([
            'id' => $phase10SiteId, 'company_id' => $company->id,
            'name' => 'Phase 10 Browser Fixture',
        ]);
    } else {
        $phase10SiteId = $phase10Site->id;
    }
    $phase10Home = \Illuminate\Support\Facades\DB::table('site_pages')
        ->where('company_id', $company->id)->where('website_id', $phase10SiteId)
        ->where('slug', '/')->first();
    if ($phase10Home === null) {
        $phase10HomeId = (string) \Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\DB::table('site_pages')->insert([
            'id' => $phase10HomeId, 'company_id' => $company->id,
            'website_id' => $phase10SiteId, 'slug' => '/',
            'title' => 'Zzz Phase 10 Home', 'created_at' => now(), 'updated_at' => now(),
        ]);
    } else {
        $phase10HomeId = $phase10Home->id;
    }
    if (\Illuminate\Support\Facades\DB::table('site_pages')->where('id', $phase10HomeId)
        ->value('published_revision_id') === null) {
        \Illuminate\Support\Facades\Auth::login($owner);
        $branding = app(\App\Services\SiteBrandingService::class);
        $draft = (int) \Illuminate\Support\Facades\DB::table('websites')
            ->where('id', $phase10SiteId)->value('branding_draft_revision');
        $saved = $branding->saveDraft($owner, $company->id, $phase10SiteId, [
            'siteName' => 'Phase 10 Browser Venue',
            'tagline' => 'Independent published website fixture',
            'themePreset' => 'sage', 'fontPreset' => 'modern',
            'layoutPreset' => 'editorial', 'logoMediaId' => null,
            'faviconMediaId' => null, 'footerText' => 'Phase 10 published footer',
        ], $draft, 'Synthetic Phase 10 fixture publication');
        $branding->publish($owner, $company->id, $phase10SiteId, $saved,
            'Synthetic Phase 10 fixture publication');
        $pages = app(\App\Services\SitePagePublishingService::class);
        $savedPage = $pages->saveDraft($owner, $company->id, $phase10HomeId, [
            'sections' => [
                ['id' => 'hero', 'type' => 'hero', 'data' => [
                    'title' => 'Phase 10 celebration venue',
                    'subtitle' => 'Published responsive browser fixture']],
                ['id' => 'halls', 'type' => 'halls', 'data' => ['title' => 'Our halls']],
            ],
        ], 0, 'Synthetic Phase 10 home page');
        $pages->publish($owner, $company->id, $phase10HomeId, $savedPage,
            'Synthetic Phase 10 home page');
        $hallsPage = \Illuminate\Support\Facades\DB::table('site_pages')
            ->where('company_id', $company->id)->where('website_id', $phase10SiteId)
            ->where('slug', '/halls')->first();
        if ($hallsPage === null) {
            $hallsId = (string) \Illuminate\Support\Str::uuid();
            \Illuminate\Support\Facades\DB::table('site_pages')->insert([
                'id' => $hallsId, 'company_id' => $company->id,
                'website_id' => $phase10SiteId, 'slug' => '/halls',
                'title' => 'Zzz Phase 10 Halls', 'created_at' => now(), 'updated_at' => now(),
            ]);
        } else {
            $hallsId = $hallsPage->id;
        }
        $savedHalls = $pages->saveDraft($owner, $company->id, $hallsId, [
            'sections' => [[
                'id' => 'halls', 'type' => 'halls', 'data' => ['title' => 'Our halls'],
            ]],
        ], 0, 'Synthetic Phase 10 halls page');
        $pages->publish($owner, $company->id, $hallsId, $savedHalls,
            'Synthetic Phase 10 halls page');
        \Illuminate\Support\Facades\Auth::logout();
    }
    // Synthetic cross-actor approval ensures an owner login shows a real
    // tenant-scoped pending notice, without any actual expense or payment.
    $admin = \App\Models\User::query()->firstOrCreate(
        ['email' => 'browser-e2e-admin@example.test'],
        ['name' => 'Synthetic Approval Administrator', 'password' => 'synthetic-browser-admin-only',
            'is_active' => true],
    );
    $admin->markEmailAsVerified();
    \App\Models\CompanyMembership::query()->firstOrCreate(
        ['company_id' => $company->id, 'user_id' => $admin->id],
        ['role' => 'admin', 'is_active' => true],
    );
    \Illuminate\Support\Facades\Auth::login($admin);
    app(\App\Services\ApprovalWorkflowService::class)->request(
        $admin, $company->id, '00000000-0000-4000-8000-000000000042',
        'expense', 1, 'PKR', null,
        'Synthetic nonapplying expense approval for owner browser review',
    );
    \Illuminate\Support\Facades\Auth::logout();
    $this->info('Synthetic owner MFA, private draft, and nonapplying approval fixture created.');

    return 0;
})->purpose('Seed synthetic authenticated browser fixtures in testing only');

/**
 * Opt-in operator scheduled command. No real sending unless all secrets,
 * private owner linking and HTTPS app URL have been configured.
 */
Artisan::command('venuedesk:deliver-approval-alerts', function (): int {
    $result = app(\App\Services\TelegramApprovalAlertService::class)->deliverPending(10);
    $this->info('Private approval delivery: '.json_encode($result));
    return 0;
})->purpose('Send bounded opt-in owner Telegram alerts; never act on decisions');


/**
 * This command may be invoked hourly by Laravel's scheduler but only sends an
 * HTTPS request when its independent operator gate is ON and the last
 * cryptographically verified central license check is at least 15 days old
 * (or a bounded retry is due). The command is inert on unprovisioned systems.
 */
Artisan::command('venuedesk:check-central-license', function (): int {
    $result=app(\App\Services\CentralScheduledLicenseCheckService::class)
        ->run(now()->toDateTimeImmutable());
    $this->info('HAFZATECH license check: '.$result['state']);
    return $result['state']==='error' ? 1 : 0;
})->purpose('Run gated, due-only signed central license verification');

\Illuminate\Support\Facades\Schedule::command('venuedesk:check-central-license')
    ->hourly()->withoutOverlapping(15);


/** Customer support sync runs independently of the 15-day license cadence.
 * Entirely inert until vendor HTTPS support API and dedicated operator gate
 * are ready. It does not post tenant bookings, payments or private records.
 */
Artisan::command('venuedesk:send-hafzatech-support', function (): int {
    $out=app(\App\Services\CentralSupportOutboundTransport::class)->sendOne();
    $this->info('HAFZATECH support outbox: '.$out['state']);
    return $out['state']==='error' ? 1 : 0;
})->purpose('Deliver one already owner-authorized queued support ticket if enabled');

\Illuminate\Support\Facades\Schedule::command('venuedesk:send-hafzatech-support')
    ->everyFiveMinutes()->withoutOverlapping(10);

/**
 * Replies have a separate five-minute opt-in schedule, not the license
 * 15-day check schedule. All work and HTTPS access are disabled by default.
 */
Artisan::command('venuedesk:pull-hafzatech-support-replies', function (): int {
    $result=app(\App\Services\CentralSupportReplyPullTransport::class)->poll();
    $this->info('HAFZATECH support reply sync: '.$result['state']);
    return $result['state']==='error' ? 1 : 0;
})->purpose('Pull vendor-signed support replies into the encrypted inbox when approved');

\Illuminate\Support\Facades\Schedule::command('venuedesk:pull-hafzatech-support-replies')
    ->everyFiveMinutes()->withoutOverlapping(10);

Artisan::command('venuedesk:issue-owner-bootstrap {--company=} {--name=} {--email=}', function (): int {
    $company = (string) $this->option('company');
    $name = (string) $this->option('name');
    $email = (string) $this->option('email');
    try {
        $issued = app(\App\Services\OwnerBootstrapService::class)->issue($company, $name, $email);
    } catch (\Throwable $exception) {
        $this->error($exception->getMessage());
        return 1;
    }
    $this->info('One-time Owner bootstrap URL (expires in 24 hours):');
    $this->line(rtrim((string) config('app.url'), '/').'/install/owner/'.$issued['token']);
    return 0;
})->purpose('Issue a one-time first-Owner bootstrap link');
Artisan::command('venuedesk:test-license-bootstrap {--domain=wizard.localhost}', function (): int {
    if (! app()->environment('testing') || ! filter_var(env('VENUE_SYNTHETIC_LICENSE_BOOTSTRAP'), FILTER_VALIDATE_BOOL)) {
        $this->error('synthetic license bootstrap is disabled');
        return 1;
    }
    $privateFile = storage_path('app/browser-e2e-license-private.key');
    $publicFile = storage_path('app/browser-e2e-license-public.key');
    if (! is_file($privateFile) || ! is_file($publicFile)) { $this->error('test signing keys missing'); return 1; }
    $company = \Illuminate\Support\Facades\DB::table('companies')->where('is_active', true)->orderBy('id')->first();
    if (! $company) { $this->error('no active company'); return 1; }
    $identity = \Illuminate\Support\Facades\DB::table('central_installation_identity')->where('singleton_id', 1)->first();
    $installationId = $identity?->installation_id;
    if (! $installationId) {
        $installationId = (string) \Illuminate\Support\Str::uuid();
        $keypair = sodium_crypto_sign_keypair();
        $public = rtrim(strtr(base64_encode(sodium_crypto_sign_publickey($keypair)), '+/', '-_'), '=');
        $secret = rtrim(strtr(base64_encode(sodium_crypto_sign_secretkey($keypair)), '+/', '-_'), '=');
        \Illuminate\Support\Facades\DB::table('central_installation_identity')->insert([
            'singleton_id' => 1, 'installation_id' => $installationId,
            'ed25519_public_key' => $public,
            'encrypted_private_key' => \Illuminate\Support\Facades\Crypt::encryptString($secret),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    $binding = \Illuminate\Support\Facades\DB::table('central_installation_activation')->where('singleton_id', 1)->first();
    if (! $binding) {
        $customerId = (string) \Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\DB::table('central_installation_activation')->insert([
            'singleton_id' => 1, 'installation_id' => $installationId,
            'customer_id' => $customerId, 'approved_domain' => (string) $this->option('domain'),
            'status' => 'registered_pending_license', 'central_registered_at' => now(),
            'company_id' => $company->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $binding = \Illuminate\Support\Facades\DB::table('central_installation_activation')->where('singleton_id', 1)->first();
    }
    if (\Illuminate\Support\Facades\DB::table('central_signed_license_cache')->where('singleton_id', 1)->exists()) {
        $this->info('license cache already present');
        return 0;
    }
    $private = base64_decode(strtr(trim(file_get_contents($privateFile)), '-_', '+/'), true);
    if ($private === false || strlen($private) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) { $this->error('invalid test private key'); return 1; }
    $b64 = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    $now = now()->toDateTimeImmutable();
    $licenseId = (string) \Illuminate\Support\Str::uuid();
    $grant = [
        'api_version' => 'v1', 'issuer' => 'HAFZATECH', 'product' => 'VenueDesk',
        'license_id' => $licenseId, 'installation_id' => $binding->installation_id,
        'customer_id' => $binding->customer_id, 'revision' => 1,
        'term_months' => 12, 'edition' => 'standard',
        'approved_domains' => [$binding->approved_domain],
        'not_before' => $now->sub(new \DateInterval('P2Y'))->format('Y-m-d\TH:i:s\Z'),
        'expires_at' => $now->add(new \DateInterval('P1Y'))->format('Y-m-d\TH:i:s\Z'),
        'limits' => ['max_halls' => 5, 'max_staff' => 20],
        'features' => ['booking' => true, 'inventory' => true, 'finance' => true],
    ];
    $raw = json_encode($grant, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    app(\App\Services\CentralSignedLicenseCache::class)->accept([
        'key_id' => 'browser-e2e-fixture', 'payload' => $b64($raw),
        'signature' => $b64(sodium_crypto_sign_detached(
            "HAFZATECH-LICENSE-GRANT-V1\n".$raw, $private)),
    ], $binding->customer_id, $binding->approved_domain, $now);
    $this->info('synthetic license accepted for '.$binding->approved_domain);
    return 0;
})->purpose('Create verified synthetic license binding for isolated acceptance');

Artisan::command('venuedesk:test-license-window {mode}', function (string $mode): int {
    if (! app()->environment('testing')) { $this->error('test only'); return 1; }
    $privateFile = storage_path('app/browser-e2e-license-private.key');
    if (! is_file($privateFile)) { $this->error('missing test key'); return 1; }
    $binding = \Illuminate\Support\Facades\DB::table('central_installation_activation')
        ->where('singleton_id', 1)->first();
    $cache = \Illuminate\Support\Facades\DB::table('central_signed_license_cache')
        ->where('singleton_id', 1)->first();
    if (! $binding || ! $cache) { $this->error('license fixture missing'); return 1; }
    $private = base64_decode(strtr(trim(file_get_contents($privateFile)), '-_', '+/'), true);
    $b64 = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    $now = now()->toDateTimeImmutable();
    $expires = match ($mode) {
        'grace' => $now->sub(new \DateInterval('P1D')),
        'expired' => $now->sub(new \DateInterval('P10D')),
        'warning' => $now->add(new \DateInterval('P10D')),
        'warning16' => $now->add(new \DateInterval('P16D')),
        'warning15' => $now->add(new \DateInterval('P15D')),
        default => $now->add(new \DateInterval('P1Y')),
    };
    $grant = [
        'api_version' => 'v1', 'issuer' => 'HAFZATECH', 'product' => 'VenueDesk',
        'license_id' => $cache->license_id, 'installation_id' => $binding->installation_id,
        'customer_id' => $binding->customer_id, 'revision' => (int) $cache->revision + 1,
        'term_months' => 12, 'edition' => 'standard',
        'approved_domains' => [$binding->approved_domain],
        'not_before' => $now->sub(new \DateInterval('P2Y'))->format('Y-m-d\TH:i:s\Z'),
        'expires_at' => $expires->format('Y-m-d\TH:i:s\Z'),
        'limits' => ['max_halls' => 5, 'max_staff' => 20],
        'features' => ['booking' => true, 'inventory' => true, 'finance' => true],
    ];
    $raw = json_encode($grant, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    app(\App\Services\CentralSignedLicenseCache::class)->accept([
        'key_id' => 'browser-e2e-fixture', 'payload' => $b64($raw),
        'signature' => $b64(sodium_crypto_sign_detached(
            "HAFZATECH-LICENSE-GRANT-V1\n".$raw, $private)),
    ], $binding->customer_id, $binding->approved_domain, $now);
    $this->info('test license window: '.$mode);
    return 0;
})->purpose('Set isolated test license warning/grace window');use App\Models\SitePage;
use App\Models\User;
use App\Services\SitePagePublishingService;
use App\Services\SiteWorkspaceService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

Artisan::command('venuedesk:publish-standard-pages {--owner=} {--website=}', function (): int {
    if (! app()->environment('testing')) { $this->error('test/acceptance only'); return 1; }
    $ownerQuery = User::query()->where('is_active', true)->whereNotNull('email_verified_at')
        ->whereIn('id', DB::table('company_memberships')->where('role', 'owner')->where('is_active', true)->pluck('user_id'));
    if (is_string($this->option('owner')) && $this->option('owner') !== '') {
        $ownerQuery->where('email', $this->option('owner'));
    }
    $owner = $ownerQuery->first();
    if (! $owner) { $this->error('owner missing'); return 1; }
    Auth::login($owner);
    $companyId = DB::table('company_memberships')->where('user_id', $owner->id)
        ->where('role', 'owner')->where('is_active', true)->value('company_id');
    $siteQuery = DB::table('websites')->where('company_id', $companyId)->where('is_active', true);
    if (is_string($this->option('website')) && $this->option('website') !== '') { $siteQuery->where('id', $this->option('website')); }
    $site = $siteQuery->first();
    $hall = DB::table('halls')->where('company_id', $companyId)->orderBy('created_at')->first();
    if (! $site || ! $hall) { $this->error('site or hall missing'); return 1; }
    $company = DB::table('companies')->where('id', $companyId)->first();
    $address = trim((string) ($hall->address ?? '')) ?: 'the venue';
    $phone = trim((string) ($hall->phone ?? '')) ?: 'the venue';
    $pages = [
        '/halls' => ['Halls', 'Our halls', "{$hall->name} accommodates up to {$hall->capacity} guests at {$address}. Call {$phone} to arrange a viewing."],
        '/packages' => ['Packages', 'Packages', 'Guest packages are quoted from the venue\'s approved pricing for your event date, guest count and selected program.'],
        '/services' => ['Services', 'Services', 'Music, lighting, stage and decoration services can be arranged for your celebration.'],
        '/gallery' => ['Gallery', 'Gallery', 'Approved venue photography is published here as it completes review.'],
        '/about' => ['About', 'About the venue', "{$company->name} hosts weddings and celebrations at {$address}."],
        '/contact' => ['Contact', 'Contact the venue', "Call {$phone} or submit the enquiry form on this website. The venue replies during operating hours."],
        '/privacy' => ['Privacy', 'Privacy', 'This venue\'s privacy policy is pending operator legal approval. Contact the venue for the current privacy terms.'],
        '/terms' => ['Terms', 'Terms', 'This venue\'s booking terms are pending operator legal approval. Contact the venue for the current terms.'],
    ];
    $workspace = app(SiteWorkspaceService::class);
    $publisher = app(SitePagePublishingService::class);
    foreach ($pages as $slug => [$title, $heading, $body]) {
        $page = DB::table('site_pages')->where('company_id', $companyId)
            ->where('website_id', $site->id)->where('slug', $slug)->first();
        if (! $page) {
            $pageId = (string) Str::uuid();
            $workspace->createPage($owner, $companyId, $site->id, $pageId, $slug, $title, 'Create approved public page');
            $page = DB::table('site_pages')->where('id', $pageId)->first();
        }
        if ($page->published_revision_id) { $this->line("{$slug} already published"); continue; }
        $content = ['sections' => [['id' => 'section_'.Str::lower(Str::random(16)), 'type' => 'text', 'data' => ['title' => $heading, 'body' => $body]]], 'seoTitle' => $title];
        $draft = (int) $page->draft_revision;
        $next = $publisher->saveDraft($owner, $companyId, $page->id, $content, $draft, 'Save approved page content');
        $publisher->publish($owner, $companyId, $page->id, $next, 'Publish approved public page');
        $this->line("{$slug} published");
    }
    return 0;
})->purpose('Publish the approved public CMS pages for isolated acceptance');
