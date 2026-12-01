<?php

namespace App\Providers\Filament;

use App\Filament\Pages\VenueOverview;
use App\Filament\Pages\PaymentSettings;
use App\Filament\Pages\EmailSettings;
use App\Filament\Pages\SecuritySettings;
use App\Filament\Pages\ApprovalSettings;
use App\Filament\Pages\TelegramSettings;
use App\Filament\Pages\Enquiries;
use App\Filament\Pages\ApprovalCenter;
use App\Filament\Pages\OperationsPlanning;
use App\Filament\Pages\InternalQuickSearch;
use App\Filament\Pages\FinanceDesk;
use App\Filament\Pages\AuditHistory;
use App\Filament\Pages\BookingProposals;
use App\Filament\Pages\VenueReservations;
use App\Filament\Pages\CustomerDirectory;
use App\Filament\Pages\EventOperations;
use App\Filament\Pages\HallCalendar;
use App\Filament\Pages\HallInventory;
use App\Filament\Pages\HallPrograms;
use App\Filament\Pages\PublicBookings;
use App\Filament\Pages\HallPhotos;
use App\Filament\Pages\HallPricingTiers;
use App\Filament\Pages\WebsiteWorkspace;
use App\Filament\Pages\Licensing;
use App\Filament\Pages\HistoricalInvoices;
use App\Filament\Pages\InstallationSetup;
use App\Filament\Pages\VenueSetupWizard;
use App\Filament\Pages\StaffManagement;
use App\Filament\Pages\SupportInbox;
use App\Filament\Auth\TrustedAppAuthentication;
use App\Filament\Auth\Login as VenueLogin;
use App\Http\Middleware\EnforceTwoFactorSetup;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\Navigation\NavigationGroup;
use Filament\View\PanelsRenderHook;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->passwordReset()
            ->emailVerification()
            ->profile()
            // Require app-based MFA for all staff, including owners and administrators.
            ->multiFactorAuthentication([
                TrustedAppAuthentication::make()->recoverable(),
            ], isRequired: false)
            ->login(VenueLogin::class)
            ->pages([VenueOverview::class, InternalQuickSearch::class, OperationsPlanning::class, ApprovalCenter::class, FinanceDesk::class, AuditHistory::class, BookingProposals::class, VenueReservations::class, CustomerDirectory::class, EventOperations::class, HallCalendar::class, HallInventory::class, HallPrograms::class, HallPricingTiers::class, PublicBookings::class, HallPhotos::class, WebsiteWorkspace::class, Licensing::class, HistoricalInvoices::class, InstallationSetup::class, VenueSetupWizard::class, StaffManagement::class, SupportInbox::class, Enquiries::class, PaymentSettings::class, EmailSettings::class, SecuritySettings::class, ApprovalSettings::class, TelegramSettings::class])
            ->navigationGroups([
                NavigationGroup::make()->label('Daily work'),
                NavigationGroup::make()->label('More booking tools')->collapsed(),
                NavigationGroup::make()->label('Manage your business')->collapsed(),
                NavigationGroup::make()->label('Settings & support')->collapsed(),
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): \Illuminate\Contracts\View\View => view('filament.hooks.venuedesk-theme'),
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_START,
                fn (): \Illuminate\Contracts\View\View => view('filament.hooks.venuedesk-topbar'),
            )
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): \Illuminate\Contracts\View\View => view('filament.hooks.owner-approval-attention'),
            )
            ->brandName('VenueDesk')
            ->colors(['primary' => Color::Emerald])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class, EnforceTwoFactorSetup::class]);
    }
}
