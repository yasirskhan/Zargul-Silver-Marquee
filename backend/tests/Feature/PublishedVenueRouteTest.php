<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Hall;
use App\Models\User;
use App\Services\SiteBrandingService;
use App\Services\SitePagePublishingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublishedVenueRouteTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $company = Company::create(['name' => 'Test Public Venue', 'slug' => 'test-public-venue']);
        $owner = User::create(['name' => 'Owner', 'email' => 'published-route@example.test',
            'password' => 'synthetic-only']);
        $owner->markEmailAsVerified();
        CompanyMembership::create(['company_id' => $company->id,
            'user_id' => $owner->id, 'role' => 'owner']);
        $site = (string) Str::uuid();
        $page = (string) Str::uuid();
        DB::table('websites')->insert(['id' => $site, 'company_id' => $company->id,
            'name' => 'Private unpublished venue']);
        DB::table('site_pages')->insert(['id' => $page, 'company_id' => $company->id,
            'website_id' => $site, 'slug' => '/', 'title' => 'Approved venue home']);
        $this->be($owner);
        return [$company, $owner, $site, $page];
    }

    private function enable(string $companyId, string $websiteId): void
    {
        config()->set('public_site.enabled', true);
        config()->set('public_site.host', 'venue.example.test');
        config()->set('public_site.company_id', $companyId);
        config()->set('public_site.website_id', $websiteId);
    }

    private function publish(Company $company, User $owner, string $site, string $page): void
    {
        $branding = app(SiteBrandingService::class);
        $branding->saveDraft($owner, $company->id, $site, [
            'siteName' => 'Zargul Approved Site', 'tagline' => 'Real venue pending launch review',
            'themePreset' => 'ivory', 'fontPreset' => 'modern',
            'logoMediaId' => null, 'faviconMediaId' => null,
        ], 0, 'Synthetic owner content');
        $branding->publish($owner, $company->id, $site, 1, 'Approve synthetic brand');
        $pages = app(SitePagePublishingService::class);
        $pages->saveDraft($owner, $company->id, $page, ['sections' => [[
            'id' => 'intro', 'type' => 'text',
            'data' => ['title' => 'Approved Hall Opening', 'body' => 'Only approved content'],
        ]]], 0, 'Draft synthetic website');
        $pages->publish($owner, $company->id, $page, 1, 'Publish synthetic landing');
    }


    public function test_all_eight_approved_public_pages_publish_and_render(): void
    {
        [$company, $owner, $site, $home] = $this->fixture();
        $this->enable($company->id, $site);
        $this->publish($company, $owner, $site, $home);
        $workspace = app(\App\Services\SiteWorkspaceService::class);
        $publisher = app(SitePagePublishingService::class);
        $approved = [
            '/halls' => 'Our halls', '/packages' => 'Packages', '/services' => 'Services',
            '/gallery' => 'Gallery', '/about' => 'About the venue',
            '/contact' => 'Contact the venue', '/privacy' => 'Privacy', '/terms' => 'Terms',
        ];
        $this->get('http://venue.example.test/')->assertOk()
            ->assertSee('class="hero"', false)
            ->assertSee('data-page-slug="/"', false);
        foreach ($approved as $slug => $heading) {
            $pageId = (string) Str::uuid();
            $workspace->createPage($owner, $company->id, $site, $pageId, $slug,
                trim($heading, '/').' page', 'Create approved public page');
            $draft = (int) DB::table('site_pages')->where('id', $pageId)->value('draft_revision');
            $publisher->saveDraft($owner, $company->id, $pageId, ['sections' => [[
                'id' => 'section_'.Str::lower(Str::random(12)), 'type' => 'text',
                'data' => ['title' => $heading, 'body' => 'Approved public content for '.$heading.'.'],
            ]]], $draft, 'Save approved public page');
            $publisher->publish($owner, $company->id, $pageId, $draft + 1, 'Publish approved public page');
            $response = $this->get('http://venue.example.test'.$slug)->assertOk()
                ->assertSee($heading)->assertSee('Approved public content for '.$heading.'.')
                ->assertSee('data-page-slug="'.$slug.'"', false)
                ->assertSee('class="section public-subpage-hero"', false);
            $visibleHeading = [
                '/halls' => 'Explore our halls', '/packages' => 'Celebrations for every occasion',
                '/services' => 'Everything your event needs',
                '/gallery' => 'Moments made beautiful', '/about' => 'About our venue',
                '/contact' => 'Let us plan your celebration', '/privacy' => 'Privacy',
                '/terms' => 'Terms',
            ][$slug];
            $response->assertSee('<h1>'.$visibleHeading.'</h1>', false);
            $this->assertStringContainsString(
                'body:not([data-page-slug="/"]) .hero',
                $response->getContent()
            );
        }
    }

    public function test_disabled_public_route_preserves_existing_foundation_response(): void
    {
        $this->get('http://venue.example.test/')->assertOk()
            ->assertJsonPath('application', 'VenueDesk')
            ->assertJsonPath('state', 'foundation')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_only_approved_host_and_both_published_revisions_can_serve_safe_html(): void
    {
        [$company, $owner, $site, $page] = $this->fixture();
        $this->enable($company->id, $site);
        $this->get('http://wrong.example.test/')->assertNotFound();
        $this->get('http://venue.example.test/')->assertNotFound();
        $this->publish($company, $owner, $site, $page);
        $response = $this->get('http://venue.example.test/')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $response->assertSee('Approved Hall Opening');
        $response->assertSee('class="skip-link" href="#main-content"', false)
            ->assertSee('<main id="main-content" tabindex="-1">', false);
        $response->assertSee('https://venue.example.test/');
        $response->assertSee('property="og:title" content="Approved venue home | Zargul Approved Site"', false)
            ->assertSee('property="og:description" content="Real venue pending launch review"', false)
            ->assertSee('property="og:url" content="https://venue.example.test/"', false)
            ->assertSee('property="og:type" content="website"', false);
        $response->assertSee('content="noindex, nofollow"', false);
        $response->assertSee('Zargul Approved Site');
        $response->assertDontSee('Preview rendering only.');
        $response->assertDontSee('site-media/private/');
        $response->assertDontSee('<script', false);
        $this->assertStringContainsString("script-src 'none'",
            $response->headers->get('Content-Security-Policy'));
        app(SitePagePublishingService::class)->saveDraft($owner, $company->id,
            $page, ['sections' => [[
                'id' => 'draft', 'type' => 'text',
                'data' => ['title' => 'UNPUBLISHED PRIVATE DRAFT'],
            ]]], 1, 'Keep draft unpublished');
        $this->get('http://venue.example.test/')->assertOk()
            ->assertDontSee('UNPUBLISHED PRIVATE DRAFT')
            ->assertSee('Approved Hall Opening');
    }

    public function test_owner_dns_revocation_closes_previously_published_pages_and_crawler_endpoints(): void
    {
        [$company, $owner, $site, $page] = $this->fixture();
        $this->publish($company, $owner, $site, $page);
        $this->enable($company->id, $site);
        config([
            'public_site.host' => 'venue.example.org',
            'public_site.require_verified_domain' => true,
            'public_site.indexing_enabled' => true,
        ]);
        DB::table('site_domain_claims')->insert([
            'id' => (string) Str::uuid(), 'company_id' => $company->id,
            'website_id' => $site, 'domain' => 'venue.example.org',
            'token_hash' => str_repeat('a', 64), 'status' => 'verified',
            'requested_by' => $owner->id, 'verified_by' => $owner->id,
            'verified_at' => now(), 'expires_at' => now()->addDays(7),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $public = 'https://venue.example.org';
        $this->get($public.'/')->assertOk()->assertSee('Approved Hall Opening');
        $this->get($public.'/robots.txt')->assertOk()->assertSee('Allow: /');
        $this->get($public.'/sitemap.xml')->assertOk()
            ->assertSee('https://venue.example.org/');

        app(\App\Services\SiteDomainOwnershipService::class)->revoke(
            $owner, $company->id, $site, 'venue.example.org',
            'Owner emergency domain disconnect'
        );

        foreach (['/', '/robots.txt', '/sitemap.xml',
            '/_venue-media/home/'.Str::uuid().'.webp'] as $path) {
            $this->get($public.$path)->assertStatus(503);
        }
        $this->assertNotNull(DB::table('site_pages')->where('id', $page)
            ->value('published_revision_id'));
        $this->assertSame('pending', DB::table('site_domain_claims')->value('status'));
        $this->assertSame(1, DB::table('audit_events')
            ->where('action', 'website.domain_ownership_revoked')->count());
        $this->assertTrue((bool) config('public_site.enabled'));
        $this->assertTrue((bool) config('public_site.indexing_enabled'));
    }

    public function test_secondary_page_and_media_cannot_be_indexed_if_home_is_offline(): void
    {
        [$company, $owner, $site, $home] = $this->fixture();
        $this->publish($company, $owner, $site, $home);
        $halls = (string) Str::uuid();
        DB::table('site_pages')->insert([
            'id' => $halls, 'company_id' => $company->id,
            'website_id' => $site, 'slug' => '/halls',
            'title' => 'Public hall overview',
        ]);
        $pages = app(SitePagePublishingService::class);
        $pages->saveDraft($owner, $company->id, $halls,
            ['sections' => []], 0, 'Prepare synthetic hall information');
        $pages->publish($owner, $company->id, $halls, 1, 'Publish synthetic hall information');
        $this->enable($company->id, $site);
        config()->set('public_site.indexing_enabled', true);
        $this->get('http://venue.example.test/halls')->assertOk()
            ->assertHeader('X-Robots-Tag', 'index, follow')
            ->assertSee('content="index, follow"', false);

        $revision = DB::table('site_pages')->where('id', $home)->value('published_revision_id');
        $pages->unpublish($owner, $company->id, $home, (string) Str::uuid(),
            $revision, 'Take synthetic homepage offline');
        $this->get('http://venue.example.test/halls')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('content="noindex, nofollow"', false);
        $this->get('http://venue.example.test/robots.txt')->assertOk()->assertSee('Disallow: /');
        $this->get('http://venue.example.test/sitemap.xml')->assertNotFound();
        $pages->restorePublishedRevision($owner, $company->id, $home,
            $revision, null, 'Restore synthetic homepage');
        $this->get('http://venue.example.test/halls')->assertOk()
            ->assertHeader('X-Robots-Tag', 'index, follow');
    }

    public function test_robots_and_indexing_require_separate_opt_in_and_approved_home(): void
    {
        [$company, $owner, $site, $page] = $this->fixture();
        $this->enable($company->id, $site);
        config()->set('public_site.indexing_enabled', true);
        $this->get('http://venue.example.test/robots.txt')->assertOk()
            ->assertSee('Disallow: /');
        $this->get('http://venue.example.test/')->assertNotFound();
        $this->publish($company, $owner, $site, $page);
        $this->get('http://venue.example.test/robots.txt')->assertOk()
            ->assertSee('Allow: /');
        $this->get('http://venue.example.test/')->assertOk()
            ->assertHeader('X-Robots-Tag', 'index, follow')
            ->assertSee('content="index, follow"', false);
        config()->set('public_site.indexing_enabled', false);
        $this->get('http://venue.example.test/robots.txt')->assertOk()
            ->assertSee('Disallow: /');
        $this->get('http://venue.example.test/')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('content="noindex, nofollow"', false);
        $this->get('http://wrong.example.test/robots.txt')->assertNotFound();
        config()->set('public_site.enabled', false);
        $this->get('http://venue.example.test/robots.txt')->assertNotFound();
    }

    public function test_owner_unpublish_immediately_hides_website_and_sitemap_then_restores(): void
    {
        [$company, $owner, $site, $page] = $this->fixture();
        $this->publish($company, $owner, $site, $page);
        $this->enable($company->id, $site);
        config()->set('public_site.indexing_enabled', true);
        $this->get('http://venue.example.test/')->assertOk();
        $this->get('http://venue.example.test/sitemap.xml')->assertOk();
        $first = DB::table('site_pages')->where('id', $page)->value('published_revision_id');
        $service = app(SitePagePublishingService::class);
        $service->unpublish($owner, $company->id, $page, (string) Str::uuid(),
            $first, 'Temporarily take page offline');
        $this->get('http://venue.example.test/')->assertNotFound();
        $this->get('http://venue.example.test/sitemap.xml')->assertNotFound();
        $this->get('http://venue.example.test/robots.txt')->assertOk()->assertSee('Disallow: /');
        $service->restorePublishedRevision($owner, $company->id, $page,
            $first, null, 'Return approved page online');
        $this->get('http://venue.example.test/')->assertOk()
            ->assertSee('Approved Hall Opening');
        $this->get('http://venue.example.test/sitemap.xml')->assertOk();
    }

    public function test_sitemap_lists_only_valid_published_allowlisted_pages_after_indexing_signoff(): void
    {
        [$company, $owner, $site, $home] = $this->fixture();
        $this->enable($company->id, $site);
        config()->set('public_site.indexing_enabled', true);
        $this->get('http://venue.example.test/sitemap.xml')->assertNotFound();
        $this->publish($company, $owner, $site, $home);
        $this->get('http://venue.example.test/robots.txt')->assertOk()
            ->assertSee('Sitemap: https://venue.example.test/sitemap.xml');
        $this->get('http://venue.example.test/sitemap.xml')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee('<urlset', false)
            ->assertSee('https://venue.example.test/')
            ->assertDontSee('https://venue.example.test/halls');
        $hallPage = (string) Str::uuid();
        DB::table('site_pages')->insert([
            'id' => $hallPage, 'company_id' => $company->id,
            'website_id' => $site, 'slug' => '/halls', 'title' => 'Owners hall page',
        ]);
        $pages = app(SitePagePublishingService::class);
        $pages->saveDraft($owner, $company->id, $hallPage,
            ['sections' => []], 0, 'Draft-only sitemap page');
        $this->get('http://venue.example.test/sitemap.xml')->assertOk()
            ->assertDontSee('https://venue.example.test/halls');
        $pages->publish($owner, $company->id, $hallPage, 1, 'Approve hall page for public website');
        $this->get('http://venue.example.test/sitemap.xml')->assertOk()
            ->assertSee('https://venue.example.test/halls')
            ->assertDontSee('site-media/private/');
        $this->get('http://wrong.example.test/sitemap.xml')->assertNotFound();
        config()->set('public_site.indexing_enabled', false);
        $this->get('http://venue.example.test/sitemap.xml')->assertNotFound();
        $this->get('http://venue.example.test/robots.txt')->assertOk()
            ->assertSee('Disallow: /')->assertDontSee('Sitemap:');
    }

    public function test_only_published_allowlisted_secondary_page_uses_same_approved_hostname(): void
    {
        [$company, $owner, $site, $home] = $this->fixture();
        $this->publish($company, $owner, $site, $home);
        $hallsPage = (string) Str::uuid();
        DB::table('site_pages')->insert([
            'id' => $hallsPage, 'company_id' => $company->id,
            'website_id' => $site, 'slug' => '/halls',
            'title' => 'Official Hall Details',
        ]);
        $pages = app(SitePagePublishingService::class);
        $pages->saveDraft($owner, $company->id, $hallsPage, ['sections' => [[
            'id' => 'halls', 'type' => 'text',
            'data' => ['title' => 'Approved hall catalogue'],
        ]]], 0, 'Create hall information page');
        $this->enable($company->id, $site);
        $this->get('http://venue.example.test/halls')->assertNotFound();
        $this->get('http://venue.example.test/')->assertOk()
            ->assertDontSee('Published venue pages')
            ->assertDontSee('href="/halls"', false);
        $pages->publish($owner, $company->id, $hallsPage, 1, 'Approve hall page');
        $this->get('http://venue.example.test/')->assertOk()
            ->assertSee('Published venue pages')
            ->assertSee('href="/halls"', false)
            ->assertSee('Official Hall Details');
        $this->get('http://venue.example.test/halls')->assertOk()
            ->assertSee('aria-current="page"', false)
            ->assertSee('Approved hall catalogue')
            ->assertSee('https://venue.example.test/halls')
            ->assertDontSee('site-media/private/');
        $this->get('http://wrong.example.test/halls')->assertNotFound();
        $this->get('http://venue.example.test/contact')->assertNotFound();
        $this->get('http://venue.example.test/secret-private')->assertNotFound();
        config()->set('public_site.enabled', false);
        $this->get('http://venue.example.test/halls')->assertNotFound();
    }

    public function test_tenant_or_site_mismatch_and_missing_operator_configuration_fail_closed(): void
    {
        [$company, $owner, $site, $page] = $this->fixture();
        $this->publish($company, $owner, $site, $page);
        $this->enable((string) Str::uuid(), $site);
        $this->get('http://venue.example.test/')->assertNotFound();
        $this->enable($company->id, (string) Str::uuid());
        $this->get('http://venue.example.test/')->assertNotFound();
        $this->enable($company->id, $site);
        config()->set('public_site.host', 'venue.example.test.evil.test');
        $this->get('http://venue.example.test/')->assertNotFound();
        config()->set('public_site.host', '*');
        $this->get('http://venue.example.test/')->assertStatus(503);
        config()->set('public_site.host', 'venue.example.test');
        config()->set('public_site.website_id', '');
        $this->get('http://venue.example.test/')->assertStatus(503);
    }

    public function test_public_enquiry_form_persists_consented_enquiry_without_booking(): void
    {
        [$company, $owner, $site, $page] = $this->fixture();
        $hall = Hall::create([
            'company_id' => $company->id, 'name' => 'Public Grand Hall',
            'slug' => 'public-grand-hall', 'capacity' => 220,
        ]);
        $this->enable($company->id, $site);
        $this->publish($company, $owner, $site, $page);

        $this->get('http://venue.example.test/')->assertOk()
            ->assertSee('Enquire about your event')
            ->assertSee('aria-label="Venue enquiry form"', false)
            ->assertSee('Public Grand Hall')
            ->assertSee('Check availability for Public Grand Hall')
            ->assertDontSee('VENUEDESK PUBLISHED SITE');
        $response = $this->post('http://venue.example.test/enquiry', [
            'request_key' => (string) Str::uuid(),
            'customer_name' => 'Synthetic Public Enquirer',
            'email' => 'public-enquirer@example.test',
            'phone' => '',
            'hall_id' => $hall->id,
            'event_date' => now()->addDays(14)->toDateString(),
            'program' => 'evening',
            'guests' => 100,
            'message' => 'Synthetic public enquiry without a booking',
            'consent' => '1',
        ]);
        $response->assertRedirect('/');
        $this->assertSame(1, DB::table('venue_enquiries')->count());
        $this->assertSame('Synthetic Public Enquirer',
            DB::table('venue_enquiries')->value('customer_name'));
        $this->assertSame(1, DB::table('audit_events')
            ->where('action', 'public.enquiry_received')->count());
        $this->assertSame(0, DB::table('hall_slot_claims')->count());
        $this->assertSame(0, DB::table('venue_reservations')->count());
    }
}
