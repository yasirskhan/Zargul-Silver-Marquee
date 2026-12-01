<?php

namespace App\Filament\Pages;

use App\Models\CompanyMembership;
use App\Models\Hall;
use App\Models\User;
use App\Services\TenantAccess;
use App\Services\VenueReservationService;
use App\Services\HallSlotHoldService;
use App\Services\CustomerProfileService;
use App\Services\BookingDraftService;
use App\Services\HallOccupancyCalendarService;
use App\Services\VenueQuoteService;
use App\Services\VenueQuoteIssueService;
use App\Services\VenueInvoiceService;
use App\Services\VenueInvoicePaymentService;
use App\Services\VenueInvoiceRefundService;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class VenueReservations extends Page
{
    protected static string | \UnitEnum | null $navigationGroup = 'Daily work';
    protected string $view = 'filament.pages.venue-reservations';
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCalendarDays;
    protected static ?string $navigationLabel = 'Bookings';
    protected static ?string $slug = 'reservations';

    #[Url(as: 'company')]
    public ?string $companyId = null;

    #[Url(as: 'proposal')]
    public string $draftId = '';

    #[Locked]
    public ?string $loadedCompanyId = null;

    #[Locked]
    public array $reservations = [];

    #[Locked]
    public array $customerReservations = [];

    #[Locked]
    public array $quoteSnapshots = [];

    #[Locked]
    public array $quoteIssues = [];

    #[Locked]
    public array $issuedInvoices = [];

    #[Locked]
    public array $paymentBalances = [];

    #[Locked]
    public string $paymentRequestKey = '';

    public string $paymentAmountMinor = '';
    public string $paymentMethod = 'cash';
    public string $paymentReference = '';
    public string $paymentReason = '';

    #[Locked]
    public string $refundRequestKey = '';
    public string $refundApprovalId = '';
    public string $refundReason = '';

    #[Locked]
    public string $invoiceRequestKey = '';

    public string $invoiceIssueReason = '';

    public string $invoiceDiscountMinor = '0';

    public string $invoiceDiscountApprovalId = '';

    #[Locked]
    public string $quoteIssueRequestKey = '';

    public string $quoteIssuePurpose = '';

    #[Locked]
    public string $quoteRequestKey = '';

    public string $quoteExtraChairs = '0';
    public string $quoteExtraTables = '0';
    public array $quoteAddonQuantities = [];
    public string $quoteReason = '';

    #[Locked]
    public string $selectedCustomerId = '';

    #[Locked]
    public ?string $selectedReservationId = null;

    #[Locked]
    public int $selectedRevision = 0;

    #[Locked]
    public string $reservationRequestKey = '';

    #[Locked]
    public string $claimRequestKey = '';

    /** Exact pre-existing company customer UUID, never a contact search. */
    public string $intakeExistingCustomerId = '';
    public string $intakeName = '';
    public string $intakeEmail = '';
    public string $intakePhone = '';
    public string $intakeHallId = '';
    public string $intakeDate = '';
    public string $intakeProgram = 'evening';
    public string $intakeGuests = '';
    public string $intakeReason = '';

    #[Locked]
    public string $intakeCustomerKey = '';

    #[Locked]
    public string $intakeDraftKey = '';

    #[Locked]
    public string $lastIntakeDraftId = '';

    private function resetStaffIntake(): void
    {
        $this->intakeExistingCustomerId = '';
        $this->intakeName = '';
        $this->intakeEmail = '';
        $this->intakePhone = '';
        $this->intakeHallId = '';
        $this->intakeDate = '';
        $this->intakeProgram = 'evening';
        $this->intakeGuests = '';
        $this->intakeReason = '';
        $this->lastIntakeDraftId = '';
        $this->intakeCustomerKey = (string) Str::uuid();
        $this->intakeDraftKey = (string) Str::uuid();
    }

    public string $holdDuration = '20';

    #[Locked]
    public ?array $currentHold = null;

    public string $reason = '';
    public string $newDate = '';
    public string $newProgram = 'evening';
    public string $newHallId = '';

    private static function currentUserAllowed(User $user): bool
    {
        return DB::table('users')->where('id', $user->getKey())
            ->where('is_active', true)->whereNotNull('email_verified_at')->exists();
    }

    public static function canAccess(): bool
    {
        $actor = Filament::auth()->user();
        if (! $actor instanceof User || ! self::currentUserAllowed($actor)) {
            return false;
        }
        return static::companiesFor($actor) !== [];
    }

    private static function companiesFor(User $user): array
    {
        $access = app(TenantAccess::class);
        $companies = [];
        foreach (CompanyMembership::query()->with('company')->where('user_id', $user->getKey())
            ->where('is_active', true)->whereIn('role', ['owner', 'admin', 'manager', 'reception'])
            ->whereHas('company', fn ($q) => $q->where('is_active', true))
            ->orderBy('company_id')->get() as $member) {
            $hasHall = Hall::query()->where('company_id', $member->company_id)
                ->where('is_active', true)->get()
                ->contains(fn (Hall $hall) => $access->canManageBookings($user, $hall));
            if ($hasHall) {
                $companies[$member->company_id] = $member->company->name;
            }
        }
        return $companies;
    }

    public function companyOptions(): array
    {
        $actor = Filament::auth()->user();
        return $actor instanceof User && self::currentUserAllowed($actor)
            ? self::companiesFor($actor) : [];
    }

    public function mayRequestRefundApproval(): bool
    {
        $actor = $this->authorizeCompany();
        return CompanyMembership::query()->where('company_id', $this->companyId)
            ->where('user_id', $actor->getKey())->where('is_active', true)
            ->whereIn('role', ['owner', 'admin', 'manager'])->exists();
    }

    public function mayViewCustomerHistory(): bool
    {
        $actor = $this->authorizeCompany();
        return app(TenantAccess::class)->canManageCustomerProfiles($actor, $this->companyId);
    }

    public function hallOptions(): array
    {
        $actor = $this->authorizeCompany();
        $options = [];
        foreach (Hall::query()->where('company_id', $this->companyId)
            ->where('is_active', true)->orderBy('name')->get() as $hall) {
            if (app(TenantAccess::class)->canManageBookings($actor, $hall)) {
                $options[$hall->id] = $hall->name;
            }
        }
        return $options;
    }

    public function proposalOptions(): array
    {
        $this->authorizeCompany();
        $halls = array_keys($this->hallOptions());
        $query = DB::table('booking_drafts')->where('company_id', $this->companyId)
            ->where('status', 'under_review')->whereIn('hall_id', $halls);
        $rows = (clone $query)->orderByDesc('event_date')->limit(50)
            ->get(['id', 'hall_id', 'event_date', 'program', 'requested_guests']);
        $names = $this->hallOptions();
        $options = $rows->mapWithKeys(fn ($row) => [$row->id =>
            ($names[$row->hall_id] ?? 'Hall').' | '.$row->event_date.' '.ucfirst($row->program)
            .' | '.$row->requested_guests.' guests'])->all();
        if ($this->draftId !== '' && Str::isUuid($this->draftId)
            && ! array_key_exists($this->draftId, $options)) {
            $row = (clone $query)->where('id', $this->draftId)
                ->first(['id', 'hall_id', 'event_date', 'program', 'requested_guests']);
            if ($row) {
                $options[$row->id] = ($names[$row->hall_id] ?? 'Hall').' | '
                    .$row->event_date.' '.ucfirst($row->program)
                    .' | '.$row->requested_guests.' guests';
            }
        }
        return $options;
    }

    private function authorizeCompany(): User
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User && static::canAccess()
            && $this->companyId !== null
            && array_key_exists($this->companyId, $this->companyOptions()), 403);
        return $actor;
    }

    private function authorizeLoaded(): User
    {
        $actor = $this->authorizeCompany();
        abort_unless($this->loadedCompanyId === $this->companyId, 403);
        return $actor;
    }

    private function newKeys(): void
    {
        $this->reservationRequestKey = (string) Str::uuid();
        $this->claimRequestKey = (string) Str::uuid();
        $this->quoteRequestKey = (string) Str::uuid();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $companies = $this->companyOptions();
        $requested = $this->companyId ?? request()->query('company');
        abort_unless($requested === null || (is_string($requested)
            && array_key_exists($requested, $companies)), 403);
        $this->companyId = $requested ?? array_key_first($companies);
        $this->newKeys();
        $this->resetStaffIntake();
        $this->refresh();
        if ($this->draftId !== '') {
            abort_unless(Str::isUuid($this->draftId)
                && array_key_exists($this->draftId, $this->proposalOptions()), 403);
        }
    }

    public function hydrate(): void
    {
        $this->authorizeLoaded();
    }

    public function enabled(): bool
    {
        return config('booking_controls.confirmation_enabled') === true;
    }

    public function updatedCompanyId(): void
    {
        $this->authorizeCompany();
        $this->resetStaffIntake();
        $this->draftId = '';
        $this->currentHold = null;
        $this->holdDuration = '20';
        $this->selectedReservationId = null;
        $this->selectedRevision = 0;
        $this->selectedCustomerId = '';
        $this->customerReservations = [];
        $this->resetQuoteForm();
        $this->reason = '';
        $this->newDate = '';
        $this->newProgram = 'evening';
        $this->newHallId = '';
        $this->newKeys();
        $this->refresh();
    }

    public function refresh(): void
    {
        $actor = $this->authorizeCompany();
        $this->reservations = app(VenueReservationService::class)
            ->list($actor, $this->companyId, 30);
        $this->loadedCompanyId = $this->companyId;
    }

    /** Staff creates encrypted contact and draft atomically; review is owner-only. */
    /** Read-only availability glance, never a promise to reserve availability. */
    public function intakeAvailability(): ?string
    {
        $actor = $this->authorizeLoaded();
        if ($this->intakeHallId === '' || $this->intakeDate === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $this->intakeDate);
        if (! $date || $date->format('Y-m-d') !== $this->intakeDate
            || ! in_array($this->intakeProgram, ['morning', 'noon', 'evening'], true)) {
            return null;
        }
        abort_unless(array_key_exists($this->intakeHallId, $this->hallOptions()), 403);
        $projection = app(HallOccupancyCalendarService::class)->forHall(
            $actor, $this->companyId, $this->intakeHallId,
            $this->intakeDate, $this->intakeDate
        );
        return $projection['days'][0]['programs'][$this->intakeProgram]['status'];
    }

    public function createStaffDraft(): void
    {
        $actor = $this->authorizeLoaded();
        $this->validate([
            'intakeExistingCustomerId' => ['nullable', 'uuid'],
            'intakeName' => [\Illuminate\Validation\Rule::requiredIf(
                $this->intakeExistingCustomerId === ''), 'nullable', 'string', 'min:2', 'max:120'],
            'intakeEmail' => ['nullable', 'email', 'max:254'],
            'intakePhone' => ['nullable', 'string', 'max:32'],
            'intakeHallId' => ['required', 'uuid'],
            'intakeDate' => ['required', 'date_format:Y-m-d'],
            'intakeProgram' => ['required', 'in:morning,noon,evening'],
            'intakeGuests' => ['required', 'integer', 'min:1', 'max:200000'],
            'intakeReason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        abort_unless(array_key_exists($this->intakeHallId, $this->hallOptions()), 403);
        $customerId = $this->intakeExistingCustomerId !== ''
            ? $this->intakeExistingCustomerId : $this->intakeCustomerKey;
        if ($this->intakeExistingCustomerId !== '') {
            // Staff can link a known opaque customer ID, never enumerate or
            // decrypt another customer's personal information.
            abort_unless(DB::table('customer_profiles')->where('company_id', $this->companyId)
                ->where('id', $customerId)->where('is_active', true)->exists(), 403);
            abort_unless($this->intakeName === '' && $this->intakeEmail === ''
                && $this->intakePhone === '', 422);
        }
        try {
            DB::transaction(function () use ($actor, $customerId): void {
                if ($this->intakeExistingCustomerId === '') {
                    app(CustomerProfileService::class)->create(
                        $actor, $this->companyId, $customerId,
                        $this->intakeName,
                        $this->intakeEmail !== '' ? $this->intakeEmail : null,
                        $this->intakePhone !== '' ? $this->intakePhone : null,
                        $this->intakeReason, $this->intakeHallId
                    );
                }
                app(BookingDraftService::class)->create(
                    $actor, $this->companyId, $this->intakeDraftKey,
                    $this->intakeHallId, $customerId,
                    $this->intakeDate, $this->intakeProgram,
                    (int) $this->intakeGuests, $this->intakeReason
                );
            }, 3);
        } catch (ConflictHttpException | InvalidArgumentException $e) {
            throw ValidationException::withMessages(['intakeReason' => $e->getMessage()]);
        }
        $created = $this->intakeDraftKey;
        $this->resetStaffIntake();
        $this->lastIntakeDraftId = $created;
        $this->refresh();
    }

    public function showCustomerHistory(string $customerId): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->mayViewCustomerHistory() && Str::isUuid($customerId), 403);
        $this->customerReservations = app(VenueReservationService::class)
            ->customerHistory($actor, $this->companyId, $customerId);
        $this->selectedCustomerId = $customerId;
    }

    public function clearCustomerHistory(): void
    {
        $this->authorizeLoaded();
        $this->selectedCustomerId = '';
        $this->customerReservations = [];
    }

    private function resetQuoteForm(): void
    {
        $this->quoteSnapshots = [];
        $this->quoteIssues = [];
        $this->issuedInvoices = [];
        $this->paymentBalances = [];
        $this->paymentAmountMinor = '';
        $this->paymentMethod = 'cash';
        $this->paymentReference = '';
        $this->paymentReason = '';
        $this->paymentRequestKey = (string) Str::uuid();
        $this->refundApprovalId = '';
        $this->refundReason = '';
        $this->refundRequestKey = (string) Str::uuid();
        $this->invoiceIssueReason = '';
        $this->invoiceDiscountMinor = '0';
        $this->invoiceDiscountApprovalId = '';
        $this->invoiceRequestKey = (string) Str::uuid();
        $this->quoteIssuePurpose = '';
        $this->quoteIssueRequestKey = (string) Str::uuid();
        $this->quoteExtraChairs = '0';
        $this->quoteExtraTables = '0';
        $this->quoteAddonQuantities = [];
        $this->quoteReason = '';
        $this->quoteRequestKey = (string) Str::uuid();
    }

    /** Only the current owner/admin may price a confirmed private reservation. */
    public function quoteAddons(): array
    {
        $actor = $this->authorizeLoaded();
        if (! $this->mayViewCustomerHistory() || $this->selectedReservationId === null) {
            return [];
        }
        $selected = collect($this->reservations)->firstWhere('id', $this->selectedReservationId);
        abort_unless(is_array($selected), 403);
        $hall = Hall::query()->where('company_id', $this->companyId)
            ->where('id', $selected['hallId'])->where('is_active', true)->firstOrFail();
        abort_unless(app(TenantAccess::class)->canManageBookings($actor, $hall), 403);
        if ((int) $hall->addon_catalog_revision < 1) {
            return [];
        }
        $catalog = DB::table('hall_addon_catalog_revisions')->where('company_id', $this->companyId)
            ->where('hall_id', $hall->id)
            ->where('revision_number', $hall->addon_catalog_revision)->first();
        abort_unless($catalog !== null, 409);
        return array_values(array_filter(json_decode($catalog->items, true, 512, JSON_THROW_ON_ERROR),
            fn (array $item): bool => $item['enabled'] === true));
    }

    public function refundPostingEnabled(): bool
    {
        return config('refund_controls.enabled') === true
            && $this->paymentPostingEnabled();
    }

    public function applyApprovedRefund(string $paymentId): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->refundPostingEnabled() && $this->mayViewCustomerHistory()
            && $this->selectedReservationId !== null && Str::isUuid($paymentId), 403);
        abort_unless(collect($this->paymentBalances)->contains(
            fn (array $balance) => collect($balance['payments'])->contains('id', $paymentId)
        ), 403);
        $this->validate([
            'refundApprovalId' => ['required','uuid'],
            'refundReason' => ['required','string','min:3','max:500'],
        ]);
        try {
            app(VenueInvoiceRefundService::class)->record($actor, $this->companyId,
                $paymentId, $this->refundRequestKey, $this->refundApprovalId, $this->refundReason);
        } catch (ConflictHttpException | InvalidArgumentException $e) {
            throw ValidationException::withMessages(['refundReason' => $e->getMessage()]);
        }
        $this->refundRequestKey = (string) Str::uuid();
        $this->refundApprovalId = '';
        $this->refundReason = '';
        $this->refreshPaymentBalances($actor);
    }

    public function paymentPostingEnabled(): bool
    {
        return config('payment_controls.enabled') === true
            && config('finance_controls.posting_enabled') === true;
    }

    private function refreshPaymentBalances(User $actor): void
    {
        $this->paymentBalances = [];
        foreach ($this->issuedInvoices as $invoice) {
            $this->paymentBalances[$invoice['id']] =
                app(VenueInvoicePaymentService::class)->history(
                    $actor, $this->companyId, $invoice['id']);
        }
    }

    /** Explicit authorized receipt/deposit; never simulate external settlement. */
    public function recordInvoicePayment(string $invoiceId): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->paymentPostingEnabled() && $this->mayViewCustomerHistory()
            && $this->selectedReservationId !== null && Str::isUuid($invoiceId), 403);
        abort_unless(collect($this->issuedInvoices)->contains('id', $invoiceId), 403);
        $this->validate([
            'paymentAmountMinor' => ['required','integer','min:1','max:100000000000'],
            'paymentMethod' => ['required','in:cash,bank,easypaisa,jazzcash'],
            'paymentReference' => ['nullable','string','max:120'],
            'paymentReason' => ['required','string','min:3','max:500'],
        ]);
        try {
            app(VenueInvoicePaymentService::class)->record(
                $actor, $this->companyId, $invoiceId,
                $this->paymentRequestKey, $this->paymentMethod,
                (int) $this->paymentAmountMinor,
                $this->paymentMethod === 'cash' ? null : $this->paymentReference,
                $this->paymentReason);
        } catch (InvalidArgumentException | ConflictHttpException $e) {
            throw ValidationException::withMessages(['paymentReason' => $e->getMessage()]);
        }
        $this->paymentRequestKey = (string) Str::uuid();
        $this->paymentAmountMinor = '';
        $this->paymentReference = '';
        $this->paymentReason = '';
        $this->refreshPaymentBalances($actor);
    }

    public function invoiceIssuanceEnabled(): bool
    {
        return config('invoice_controls.issuance_enabled') === true
            && is_int(config('invoice_controls.tax_rate_bps'))
            && config('invoice_controls.tax_rate_bps') >= 0
            && config('invoice_controls.tax_rate_bps') <= 10000;
    }

    /** Create an audited numbered invoice ONLY from a currently listed immutable quote. */
    public function approvedDiscounts(): array
    {
        if($this->selectedReservationId===null||$this->companyId===null)return [];
        $draft=DB::table('venue_reservations')->where('company_id',$this->companyId)
            ->where('id',$this->selectedReservationId)->value('source_draft_id');
        if(!$draft)return [];
        return DB::table('approval_requests')->where('company_id',$this->companyId)
            ->where('booking_id',$draft)->where('category','discount')->where('status','approved')
            ->orderByDesc('created_at')->get(['id','amount_minor','reason'])
            ->map(fn($r)=>['id'=>$r->id,'amountMinor'=>(int)$r->amount_minor,'reason'=>$r->reason])->all();
    }
    public function issueInvoice(string $numberedQuoteId): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->invoiceIssuanceEnabled() && $this->mayViewCustomerHistory()
            && $this->selectedReservationId !== null && Str::isUuid($numberedQuoteId), 403);
        abort_unless(collect($this->quoteIssues)->contains('id', $numberedQuoteId), 403);
        $this->validate(['invoiceIssueReason' => ['required', 'string', 'min:3', 'max:500'],
            'invoiceDiscountMinor' => ['required','integer','min:0','max:100000000000']]);
        try {
            app(VenueInvoiceService::class)->issue($actor, $this->companyId,
                $numberedQuoteId, $this->invoiceRequestKey, $this->invoiceIssueReason,
                (int) $this->invoiceDiscountMinor,
                $this->invoiceDiscountApprovalId !== '' ? $this->invoiceDiscountApprovalId : null);
        } catch (ConflictHttpException | InvalidArgumentException $e) {
            throw ValidationException::withMessages(['invoiceIssueReason' => $e->getMessage()]);
        }
        $this->invoiceIssueReason = '';
        $this->invoiceDiscountMinor = '0';
        $this->invoiceDiscountApprovalId = '';
        $this->invoiceRequestKey = (string) Str::uuid();
        $this->issuedInvoices = app(VenueInvoiceService::class)->list(
            $actor, $this->companyId, $this->selectedReservationId);
        $this->refreshPaymentBalances($actor);
    }

    public function quoteIssuanceEnabled(): bool
    {
        return config('quote_controls.issuance_enabled') === true;
    }

    public function issueInternalQuote(string $snapshotId): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->quoteIssuanceEnabled() && $this->mayViewCustomerHistory()
            && $this->selectedReservationId !== null && Str::isUuid($snapshotId), 403);
        $this->validate(['quoteIssuePurpose' => ['required', 'string', 'min:3', 'max:500']]);
        abort_unless(collect($this->quoteSnapshots)->contains('id', $snapshotId), 403);
        try {
            app(VenueQuoteIssueService::class)->issue(
                $actor, $this->companyId, $snapshotId,
                $this->quoteIssueRequestKey, $this->quoteIssuePurpose,
            );
        } catch (ConflictHttpException | InvalidArgumentException $e) {
            throw ValidationException::withMessages(['quoteIssuePurpose' => $e->getMessage()]);
        }
        $this->quoteIssuePurpose = '';
        $this->quoteIssueRequestKey = (string) Str::uuid();
        $this->quoteIssues = app(VenueQuoteIssueService::class)->list(
            $actor, $this->companyId, $this->selectedReservationId,
        );
    }

    public function freezeQuote(): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->mayViewCustomerHistory() && $this->selectedReservationId !== null, 403);
        $this->validate([
            'quoteExtraChairs' => ['required', 'integer', 'min:0', 'max:100000'],
            'quoteExtraTables' => ['required', 'integer', 'min:0', 'max:100000'],
            'quoteReason' => ['required', 'string', 'min:3', 'max:500'],
            'quoteAddonQuantities' => ['array', 'max:100'],
            'quoteAddonQuantities.*' => ['integer', 'min:0', 'max:100000'],
        ]);
        $selected = collect($this->reservations)->firstWhere('id', $this->selectedReservationId);
        abort_unless(is_array($selected) && $selected['status'] === 'confirmed', 403);
        $allowed = array_column($this->quoteAddons(), 'code');
        $requested = [];
        foreach ($this->quoteAddonQuantities as $code => $quantity) {
            abort_unless(in_array($code, $allowed, true), 403);
            if ((int) $quantity > 0) {
                $requested[] = ['code' => $code, 'quantity' => (int) $quantity];
            }
        }
        try {
            app(VenueQuoteService::class)->create(
                $actor, $this->companyId, $this->selectedReservationId,
                $this->quoteRequestKey, $this->selectedRevision,
                (int) $this->quoteExtraChairs, (int) $this->quoteExtraTables,
                $requested, $this->quoteReason,
            );
        } catch (ConflictHttpException | InvalidArgumentException $e) {
            throw ValidationException::withMessages(['quoteReason' => $e->getMessage()]);
        }
        $this->quoteRequestKey = (string) Str::uuid();
        $this->quoteReason = '';
        $this->quoteSnapshots = app(VenueQuoteService::class)->list(
            $actor, $this->companyId, $this->selectedReservationId,
        );
    }

    /** Reserve a temporary company-scoped slot for a reviewed proposal. */
    public function holdSelected(): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->enabled(), 403);
        $this->validate([
            'draftId' => ['required', 'uuid'],
            'holdDuration' => ['required', 'integer', 'min:1', 'max:120'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        abort_unless(array_key_exists($this->draftId, $this->proposalOptions()), 403);
        if ($this->currentHold !== null
            && $this->currentHold['proposalId'] !== $this->draftId) {
            throw ValidationException::withMessages([
                'draftId' => 'Release your existing temporary hold before selecting another proposal.',
            ]);
        }
        $draft = DB::table('booking_drafts')->where('company_id', $this->companyId)
            ->where('id', $this->draftId)->where('status', 'under_review')->first();
        abort_unless($draft !== null, 403);
        try {
            $saved = app(HallSlotHoldService::class)->placeHold(
                $actor, $this->companyId, $draft->hall_id,
                $draft->event_date, $draft->program, $this->claimRequestKey,
                (int) $this->holdDuration, $this->reason
            );
            $this->currentHold = array_merge($saved, [
                'proposalId' => $draft->id, 'hallId' => $draft->hall_id,
            ]);
        } catch (ConflictHttpException | InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }
        $this->reason = '';
    }

    /** Only the staff member who created the temporary hold can release it. */
    public function releaseSelectedHold(): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->enabled() && $this->currentHold !== null, 403);
        abort_unless($this->currentHold['claimId'] === $this->claimRequestKey
            && Str::isUuid($this->currentHold['hallId'])
            && Str::isUuid($this->currentHold['proposalId']), 403);
        $this->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        // The proposal may have been withdrawn while a timed hold remained.
        // Hold ownership and exact hall are stored in LOCKED Livewire state;
        // release against the hold itself, not mutable proposal status.
        try {
            app(HallSlotHoldService::class)->releaseOwnHold(
                $actor, $this->companyId, $this->currentHold['hallId'],
                $this->claimRequestKey, $this->reason
            );
        } catch (ConflictHttpException | InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }
        $this->reason = '';
        $this->currentHold = null;
        $this->claimRequestKey = (string) Str::uuid();
        $this->refresh();
    }

    public function confirmSelected(): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->currentHold === null
            || $this->currentHold['proposalId'] === $this->draftId, 403);
        abort_unless($this->enabled(), 403);
        $this->validate(['draftId' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:3', 'max:500']]);
        abort_unless(array_key_exists($this->draftId, $this->proposalOptions()), 403);
        $draft = DB::table('booking_drafts')->where('company_id', $this->companyId)
            ->where('id', $this->draftId)->first();
        abort_unless($draft !== null, 403);
        try {
            $result = app(VenueReservationService::class)->confirm(
                $actor, $this->companyId, $this->draftId,
                $this->reservationRequestKey, $this->claimRequestKey,
                (int) $draft->revision, $this->reason
            );
        } catch (ConflictHttpException | InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }
        $this->draftId = '';
        $this->currentHold = null;
        $this->reason = '';
        $this->newKeys();
        $this->refresh();
        $this->selectReservation($result['id']);
    }

    /** Filament-authenticated download; never expose an anonymous document URL. */
    public function downloadInvoicePdf(string $invoiceId): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->mayViewCustomerHistory() && Str::isUuid($invoiceId)
            && collect($this->issuedInvoices)->contains('id', $invoiceId), 403);
        $bytes = app(\App\Services\VenueDocumentPdfService::class)
            ->invoice($actor, $this->companyId, $invoiceId);
        return response()->streamDownload(static function () use ($bytes): void {
            echo $bytes;
        }, 'internal-invoice-'.$invoiceId.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function downloadReceiptPdf(string $invoiceId, string $receiptId): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->mayViewCustomerHistory() && Str::isUuid($invoiceId)
            && Str::isUuid($receiptId)
            && collect($this->issuedInvoices)->contains('id', $invoiceId)
            && isset($this->paymentBalances[$invoiceId])
            && collect($this->paymentBalances[$invoiceId]['payments'])->contains('id', $receiptId), 403);
        $bytes = app(\App\Services\VenueDocumentPdfService::class)
            ->receipt($actor, $this->companyId, $invoiceId, $receiptId);
        return response()->streamDownload(static function () use ($bytes): void {
            echo $bytes;
        }, 'internal-receipt-'.$receiptId.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function downloadRefundPdf(string $invoiceId, string $refundId): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->mayViewCustomerHistory() && Str::isUuid($invoiceId)
            && Str::isUuid($refundId)
            && collect($this->issuedInvoices)->contains('id', $invoiceId)
            && isset($this->paymentBalances[$invoiceId])
            && collect($this->paymentBalances[$invoiceId]['refunds'])->contains('id', $refundId), 403);
        $bytes = app(\App\Services\VenueDocumentPdfService::class)
            ->refund($actor, $this->companyId, $invoiceId, $refundId);
        return response()->streamDownload(static function () use ($bytes): void {
            echo $bytes;
        }, 'internal-refund-'.$refundId.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function selectReservation(string $reservationId): void
    {
        $this->authorizeLoaded();
        abort_unless(Str::isUuid($reservationId), 403);
        $selected = collect($this->reservations)
            ->first(fn (array $row) => $row['id'] === $reservationId);
        abort_unless(is_array($selected), 403);
        $this->selectedReservationId = $reservationId;
        $this->selectedRevision = $selected['revision'];
        $this->newDate = $selected['date'];
        $this->newProgram = $selected['program'];
        $this->newHallId = $selected['hallId'];
        $this->reason = '';
        $this->claimRequestKey = (string) Str::uuid();
        $this->resetQuoteForm();
        if ($this->mayViewCustomerHistory()) {
            $this->quoteSnapshots = app(VenueQuoteService::class)->list(
                $this->authorizeLoaded(), $this->companyId, $reservationId,
            );
            $this->quoteIssues = app(VenueQuoteIssueService::class)->list(
                $this->authorizeLoaded(), $this->companyId, $reservationId,
            );
            $this->issuedInvoices = app(VenueInvoiceService::class)->list(
                $this->authorizeLoaded(), $this->companyId, $reservationId,
            );
            $this->refreshPaymentBalances($this->authorizeLoaded());
        }
    }

    public function rescheduleSelected(): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->enabled() && $this->selectedReservationId !== null, 403);
        $this->validate([
            'newDate' => ['required', 'date_format:Y-m-d'],
            'newProgram' => ['required', 'in:morning,noon,evening'],
            'newHallId' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        abort_unless(array_key_exists($this->newHallId, $this->hallOptions()), 403);
        try {
            app(VenueReservationService::class)->reschedule(
                $actor, $this->companyId, $this->selectedReservationId,
                $this->newDate, $this->newProgram,
                $this->claimRequestKey, $this->selectedRevision,
                $this->reason, $this->newHallId
            );
        } catch (ConflictHttpException | InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }
        $id = $this->selectedReservationId;
        $this->refresh();
        $this->selectReservation($id);
    }

    public function cancelSelected(): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->enabled() && $this->selectedReservationId !== null, 403);
        $this->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        try {
            app(VenueReservationService::class)->cancel(
                $actor, $this->companyId, $this->selectedReservationId,
                $this->selectedRevision, $this->reason
            );
        } catch (ConflictHttpException | InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }
        $this->selectedReservationId = null;
        $this->selectedRevision = 0;
        $this->reason = '';
        $this->resetQuoteForm();
        $this->refresh();
    }
}
