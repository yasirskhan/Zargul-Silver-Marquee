<?php

namespace Tests\Feature;

use App\Filament\Pages\ApprovalCenter;
use App\Filament\Pages\BookingProposals;
use App\Filament\Pages\FinanceDesk;
use App\Filament\Pages\HallCalendar;
use App\Filament\Pages\HallInventory;
use App\Filament\Pages\InternalQuickSearch;
use App\Filament\Pages\StaffManagement;
use App\Filament\Pages\SupportInbox;
use App\Filament\Pages\TelegramSettings;
use App\Filament\Pages\VenueOverview;
use App\Filament\Pages\VenueReservations;
use App\Filament\Pages\WebsiteWorkspace;
use Filament\Facades\Filament;
use Tests\TestCase;

class ApprovedGuiNavigationTest extends TestCase
{
    public function test_mock_navigation_groups_use_real_filament_pages(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        foreach ([
            VenueOverview::class => 'Daily work',
            HallCalendar::class => 'Daily work',
            BookingProposals::class => 'Daily work',
            VenueReservations::class => 'Daily work',
            FinanceDesk::class => 'Daily work',
            HallInventory::class => 'Daily work',
            ApprovalCenter::class => 'Daily work',
            InternalQuickSearch::class => 'More booking tools',
            StaffManagement::class => 'Manage your business',
            WebsiteWorkspace::class => 'Manage your business',
            SupportInbox::class => 'Settings & support',
            TelegramSettings::class => 'Settings & support',
        ] as $page => $group) {
            $this->assertSame($group, $page::getNavigationGroup(), $page);
        }

        $groups = Filament::getCurrentPanel()->getNavigationGroups();
        $this->assertSame(
            ['Daily work', 'More booking tools', 'Manage your business', 'Settings & support'],
            array_map(fn ($group) => $group->getLabel(), $groups)
        );
    }
}
