<x-filament-panels::page>
    <div class="space-y-6">
        <x-venuedesk.header eyebrow="VenueDesk · Configuration" title="Telegram notifications" />
        <p class="text-sm text-gray-600">Private approval notifications for the venue owner. The actual approval decision still requires an authorized VenueDesk session.</p>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="vd-panel space-y-4" aria-label="Telegram notification configuration">
                <div class="vd-panel-head">
                    <h2>Telegram connection</h2>
                    <p>Connect or revoke a private owner notification channel.</p>
                </div>
                <label class="block space-y-1">
                    <span class="text-sm font-medium">Venue company</span>
                    <select wire:model.live="companyId" class="w-full rounded-lg border p-2">
                        @foreach($this->companyOptions() as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="vd-metric">
                        <b>{{ $this->telegramConfigured() ? 'Ready' : 'Disabled' }}</b>
                        <span>HAFZATECH bot availability</span>
                    </div>
                    <div class="vd-metric">
                        <b>{{ $this->telegramConnected() ? 'Connected' : 'Not linked' }}</b>
                        <span>Private owner pairing</span>
                    </div>
                </div>
                <div class="flex flex-wrap gap-3">
                    <button type="button" wire:click="beginTelegram" wire:loading.attr="disabled"
                        class="rounded-lg border px-4 py-2 font-semibold vd-btn-primary">
                        Connect Telegram
                    </button>
                    <button type="button" wire:click="revokeTelegram" wire:loading.attr="disabled"
                        wire:confirm="Revoke this venue's private Telegram approval notification link?"
                        class="rounded-lg border px-4 py-2 font-semibold vd-btn-danger">
                        Revoke Telegram
                    </button>
                </div>
                @if($telegramUrl)
                    <p role="status" class="break-all rounded-lg border p-3 text-sm">
                        Finish pairing in Telegram:
                        <a href="{{ $telegramUrl }}" class="underline" target="_blank" rel="noopener noreferrer">Open secure pairing link</a>
                    </p>
                @endif
            </section>

            <section class="vd-panel space-y-4" aria-label="Telegram approval alert rules">
                <div class="vd-panel-head">
                    <h2>Approval notification rules</h2>
                    <p>Alerts do not themselves approve discounts, refunds, or delegation decisions.</p>
                </div>
                <p class="text-sm">The venue owner receives alerts for configured approval requests through the existing HAFZATECH bot. This page does not reveal the bot secret or let staff approve a request through Telegram.</p>
                <p class="text-sm">Bot credentials and delivery configuration remain protected server settings. Pairing is private to the selected company and owner.</p>
                <a class="vd-action-card" href="{{ \App\Filament\Pages\ApprovalSettings::getUrl(['company' => $companyId]) }}">
                    <strong>Open approval settings</strong>
                    <span>Discount limits and delegated approvers</span>
                </a>
            </section>
        </div>
    </div>
</x-filament-panels::page>
