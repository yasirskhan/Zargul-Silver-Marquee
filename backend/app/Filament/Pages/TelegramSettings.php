<?php

namespace App\Filament\Pages;

use App\Models\CompanyMembership;
use App\Models\User;
use App\Services\TelegramApprovalAlertService;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

final class TelegramSettings extends Page
{
    protected string $view = 'filament.pages.telegram-settings';
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBell;
    protected static ?string $navigationLabel = 'Telegram alerts';
    protected static ?string $slug = 'telegram-settings';
    protected static string | \UnitEnum | null $navigationGroup = 'Settings & support';

    #[Url(as: 'company')]
    public ?string $companyId = null;
    public ?string $telegramUrl = null;

    public static function canAccess(): bool
    {
        $actor = Filament::auth()->user();
        return $actor instanceof User && $actor->is_active && $actor->hasVerifiedEmail()
            && CompanyMembership::query()->where('user_id', $actor->id)
                ->where('role', 'owner')->where('is_active', true)
                ->whereHas('company', fn ($q) => $q->where('is_active', true))->exists();
    }

    public function companyOptions(): array
    {
        $actor = Filament::auth()->user();
        if (! $actor instanceof User || ! static::canAccess()) return [];
        return CompanyMembership::query()->where('user_id', $actor->id)
            ->where('role', 'owner')->where('is_active', true)
            ->whereHas('company', fn ($q) => $q->where('is_active', true))
            ->with('company')->get()->mapWithKeys(
                fn ($membership) => [$membership->company_id => $membership->company->name]
            )->all();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->companyId = $this->companyId ?? array_key_first($this->companyOptions());
        $this->owner();
    }

    public function hydrate(): void
    {
        // A stale or forged Livewire company switch cannot become a bot link.
        $this->owner();
    }

    private function owner(): User
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User && static::canAccess()
            && $this->companyId !== null
            && array_key_exists($this->companyId, $this->companyOptions()), 403);
        return $actor;
    }

    public function telegramConfigured(): bool
    {
        return config('approval_alerts.enabled') === true;
    }

    public function telegramConnected(): bool
    {
        return app(TelegramApprovalAlertService::class)
            ->hasActiveLink($this->owner(), $this->companyId);
    }

    public function beginTelegram(): void
    {
        $owner = $this->owner();
        try {
            $pairing = app(TelegramApprovalAlertService::class)
                ->beginPairing($owner, $this->companyId);
            $this->telegramUrl = $pairing['url'];
            Notification::make()->title('Private Telegram pairing prepared')->success()->send();
        } catch (\Throwable) {
            Notification::make()->title('Telegram pairing is unavailable')->danger()->send();
        }
    }

    public function revokeTelegram(): void
    {
        $owner = $this->owner();
        try {
            app(TelegramApprovalAlertService::class)->revoke($owner, $this->companyId);
            $this->telegramUrl = null;
            Notification::make()->title('Telegram alerts revoked')->success()->send();
        } catch (\Throwable) {
            Notification::make()->title('Telegram revocation failed')->danger()->send();
        }
    }
}
