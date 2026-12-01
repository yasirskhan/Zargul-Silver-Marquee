<?php

namespace Tests\Feature;

use App\Filament\Pages\TelegramSettings;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TelegramSettingsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_a_verified_owner_can_open_the_dedicated_settings_page(): void
    {
        $company = Company::create(['name' => 'Telegram Venue', 'slug' => 'telegram-venue']);
        $owner = User::create(['name' => 'Venue Owner', 'email' => 'telegram-owner@example.test',
            'password' => 'synthetic-telegram-password']);
        $owner->markEmailAsVerified();
        CompanyMembership::create(['company_id' => $company->id, 'user_id' => $owner->id, 'role' => 'owner']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->assertSame('/admin/telegram-settings', parse_url(TelegramSettings::getUrl(), PHP_URL_PATH));
        $this->be($owner);

        Livewire::test(TelegramSettings::class)
            ->assertSet('companyId', $company->id)
            ->assertSee('Telegram notifications')
            ->assertSee('Connect Telegram')
            ->assertSee('Revoke Telegram')
            ->assertSee('Open approval settings');

        $manager = User::create(['name' => 'Venue Manager', 'email' => 'telegram-manager@example.test',
            'password' => 'synthetic-telegram-password']);
        $manager->markEmailAsVerified();
        CompanyMembership::create(['company_id' => $company->id, 'user_id' => $manager->id, 'role' => 'manager']);
        $this->be($manager);
        Livewire::test(TelegramSettings::class)->assertForbidden();
    }

    public function test_owner_cannot_switch_telegram_to_foreign_company(): void
    {
        $mine = Company::create(['name' => 'Owner Venue', 'slug' => 'owner-venue']);
        $foreign = Company::create(['name' => 'Foreign Venue', 'slug' => 'foreign-venue']);
        $owner = User::create(['name' => 'Owner', 'email' => 'owner-foreign-telegram@example.test',
            'password' => 'synthetic-telegram-password']);
        $owner->markEmailAsVerified();
        CompanyMembership::create(['company_id' => $mine->id, 'user_id' => $owner->id, 'role' => 'owner']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->be($owner);
        // Inaccessible tenant links are intentionally concealed as 404 by
        // the Filament page boundary. The operation must never reach the bot.
        Livewire::test(TelegramSettings::class)->set('companyId', $foreign->id)
            ->call('beginTelegram')->assertNotFound();
    }
}
