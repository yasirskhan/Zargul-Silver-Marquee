<x-filament-panels::page>
    <div class="space-y-6">
        <x-venuedesk.header eyebrow="VenueDesk · Settings" title="Payment settings" />
        <section class="vd-panel">
            <div class="vd-panel-head"><h2>Payment settings</h2><p>Owner-controlled manual payment instructions. Provider API activation and live settlement remain disabled.</p></div>
            <label class="block space-y-1"><span class="text-sm font-medium">Operating company</span>
                <select wire:model.live="companyId" class="w-full rounded-lg border p-2 text-gray-900">
                    @foreach($this->companyOptions() as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </label>
            <p class="mt-2 text-xs text-gray-500">Revision {{ $revision }} · changes are audited and saved against this revision.</p>
        </section>

        <section class="vd-panel">
            <div class="vd-panel-head"><h2>Accepted methods</h2><p>Only enabled methods appear as venue payment instructions.</p></div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" role="group" aria-label="Accepted payment methods">
                @foreach([
                    'bank_transfer'=>['label'=>'Bank transfer','icon'=>'BANK','detail'=>'Manual transfer using a masked account reference.'],
                    'cash'=>['label'=>'Cash','icon'=>'CASH','detail'=>'Accept in person and record through authorized Finance.'],
                    'qr'=>['label'=>'QR instructions','icon'=>'QR','detail'=>'Share your venue QR instructions. No automatic charge.'],
                    'easypaisa'=>['label'=>'Easypaisa','icon'=>'EASY','detail'=>'Manual wallet payment instructions only.'],
                    'jazzcash'=>['label'=>'JazzCash','icon'=>'JAZZ','detail'=>'Manual wallet payment instructions only.'],
                    'raast'=>['label'=>'Raast','icon'=>'RAAST','detail'=>'Manual Raast transfer instructions only.']
                ] as $value=>$method)
                    <label wire:key="payment-method-{{ $value }}" class="group flex min-h-28 cursor-pointer items-start gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm transition hover:border-emerald-600 focus-within:ring-2 focus-within:ring-emerald-600 dark:border-gray-700 dark:bg-gray-900">
                        <input type="checkbox" wire:model.live="methods" value="{{ $value }}" aria-label="Enable {{ $method['label'] }}" class="mt-2 h-4 w-4 shrink-0 accent-emerald-800">
                        <span class="flex min-w-0 flex-1 flex-col gap-1">
                            <span class="flex items-center gap-2">
                                <span aria-hidden="true" class="inline-flex min-h-9 min-w-10 items-center justify-center rounded-lg bg-emerald-50 px-2 text-xs font-bold text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100">{{ $method['icon'] }}</span>
                                <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ $method['label'] }}</span>
                            </span>
                            <span class="text-xs leading-relaxed text-gray-600 dark:text-gray-300">{{ $method['detail'] }}</span>
                            <span class="mt-1 text-xs font-semibold text-emerald-800 dark:text-emerald-300">{{ in_array($value, $methods, true) ? 'Enabled' : 'Disabled' }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            <p class="mt-3 text-xs text-gray-600 dark:text-gray-300">Wallet and Raast details belong in the manual instructions below. Provider API connections and automatic settlement remain disabled.</p>
        </section>

        <section class="vd-panel">
            <div class="vd-panel-head"><h2>Venue bank accounts</h2><p>Masked account references only. Never enter full account numbers, IBANs or credentials.</p></div>
            @foreach($banks as $index=>$bank)
                <div class="mb-4 grid gap-3 rounded-lg border p-3 md:grid-cols-3" wire:key="bank-{{ $index }}">
                    <label class="block space-y-1"><span>Bank name</span><input wire:model="banks.{{ $index }}.bankName" maxlength="120" class="w-full rounded-lg border p-2"></label>
                    <label class="block space-y-1"><span>Branch</span><input wire:model="banks.{{ $index }}.branch" maxlength="160" class="w-full rounded-lg border p-2"></label>
                    <label class="block space-y-1"><span>Masked account</span><input wire:model="banks.{{ $index }}.accountMasked" maxlength="8" placeholder="****1234" class="w-full rounded-lg border p-2"></label>
                    <div><button type="button" class="rounded-lg border px-3 py-2" wire:click="removeBank({{ $index }})">Remove account</button></div>
                </div>
            @endforeach
            <button type="button" class="rounded-lg border px-3 py-2" wire:click="addBank">Add bank account</button>
        </section>

        <section class="vd-panel" aria-label="Payment instructions preview">
            <div class="vd-panel-head"><h2>Staff-facing preview</h2><p>This is the guidance staff will see for manual deposits. No provider is charged.</p></div>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <h3 class="font-semibold">Accepted methods</h3>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @forelse($methods as $method)
                            <span class="vd-status confirmed">{{ str_replace('_',' ', ucfirst($method)) }}</span>
                        @empty
                            <p class="text-sm">No manual method enabled.</p>
                        @endforelse
                    </div>
                    <p class="mt-3 text-sm">{{ $instructions !== '' ? $instructions : 'No bank or wallet instructions entered.' }}</p>
                </div>
                <div>
                    <h3 class="font-semibold">Venue accounts</h3>
                    @forelse($banks as $bank)
                        @if(trim((string)($bank['bankName'] ?? '')) !== '')
                            <p class="text-sm">{{ $bank['bankName'] }} · {{ $bank['branch'] }} · {{ $bank['accountMasked'] }}</p>
                        @endif
                    @empty
                        <p class="text-sm">No bank accounts configured.</p>
                    @endforelse
                    <p class="mt-3 text-sm">{{ $qrInstructions !== '' ? $qrInstructions : 'No QR / Raast instructions entered.' }}</p>
                    <p class="mt-2 text-xs">Default deposit: {{ $depositPercent }}%</p>
                </div>
            </div>
        </section>

        <section class="vd-panel">
            <div class="vd-panel-head"><h2>Payment instructions</h2><p>Displayed to staff when recording a manual payment.</p></div>
            <div class="grid gap-4 md:grid-cols-2">
                <label class="block space-y-1"><span>Bank / wallet instructions</span><textarea wire:model="instructions" rows="4" maxlength="1000" class="w-full rounded-lg border p-2"></textarea></label>
                <label class="block space-y-1"><span>QR / Raast instructions</span><textarea wire:model="qrInstructions" rows="4" maxlength="1000" class="w-full rounded-lg border p-2"></textarea></label>
                <label class="block space-y-1"><span>Default deposit percentage</span><input type="number" min="0" max="100" wire:model="depositPercent" class="w-full rounded-lg border p-2"></label>
            </div>
            <div class="mt-4"><button type="button" wire:click="save" class="vd-btn-primary rounded-lg bg-emerald-900 px-4 py-2 font-semibold text-white">Save payment settings</button></div>
        </section>
    </div>
</x-filament-panels::page>
