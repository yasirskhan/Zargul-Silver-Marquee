<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Server-only safe HTML from approved website and branding revisions.
 * No public route, untrusted Blade templates, staging URLs or commerce data.
 */
final class SitePublishedHtmlService
{
    public function __construct(private readonly SitePublishedSnapshotService $snapshots) {}

    public function render(
        string $companyId, string $websiteId, string $pageSlug,
        ?string $canonicalUrl = null, bool $canIndex = false,
    ): ?string
    {
        $snapshot = $this->snapshots->project($companyId, $websiteId, $pageSlug);
        $designerCredit = null;
        if ($snapshot !== null && config('central_control.activation_enabled') === true) {
            $boundCompany = DB::table('central_installation_activation')
                ->where('singleton_id', 1)->value('company_id');
            if ($boundCompany === $companyId) {
                try {
                    $designerCredit = app(CentralLicensingOverviewService::class)
                        ->snapshot(now()->toDateTimeImmutable())['designer_credit'] ?? null;
                } catch (\Throwable) {
                    $designerCredit = null;
                }
            }
        }

        // Presentation-only copy from the approved mock. No unapproved
        // page content or booking data is substituted for CMS snapshots.
        $intro = match ($pageSlug) {
            '/halls' => ['Our spaces', 'Explore our halls', 'Find the perfect setting for your event.'],
            '/packages' => ['Flexible event packages', 'Celebrations for every occasion', 'Choose a package for your special day.'],
            '/services' => ['A personal touch', 'Everything your event needs', 'Thoughtful services and flexible choices.'],
            '/gallery' => ['Our gallery', 'Moments made beautiful', 'Discover approved photographs of our venue.'],
            '/about' => ['Our story', 'About our venue', 'Get to know the people and spaces behind every celebration.'],
            '/contact' => ['Get in touch', 'Let us plan your celebration', 'Ask about dates, halls and event arrangements.'],
            '/privacy' => ['Your privacy', 'Privacy', 'Read the venue's approved privacy information.'],
            '/terms' => ['Booking information', 'Terms', 'Read the venue's approved booking terms.'],
            default => ['', (string) ($snapshot['page']['title'] ?? 'Venue'), ''],
        };

        return $snapshot === null ? null : view('site.published-page', [
            'snapshot' => $snapshot,
            'pageIntro' => $intro,
            'designerCredit' => $designerCredit,
            'canonicalUrl' => $canonicalUrl,
            'canIndex' => $canIndex,
        ])->render();
    }
}
