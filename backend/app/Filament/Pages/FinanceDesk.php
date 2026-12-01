<?php

namespace App\Filament\Pages;

use App\Models\CompanyMembership;
use App\Models\User;
use App\Services\FinanceControlService;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class FinanceDesk extends Page
{
    protected static string | \UnitEnum | null $navigationGroup = 'Daily work';
    protected string $view = 'filament.pages.finance-desk';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Payments & invoices';

    protected static ?string $slug = 'finance-review';

    #[Url(as: 'company')]
    public ?string $companyId = null;

    /** Exact private frozen-preview deep link from authorized internal search. */
    #[Url(as: 'preview')]
    public string $previewId = '';

    #[Locked]
    public ?string $loadedCompanyId = null;

    #[Locked]
    public array $previews = [];

    #[Locked]
    public array $journals = [];

    #[Locked]
    public array $closeouts = [];

    /** Read-only, per-currency daily customer deposit and refund reconciliation. */
    #[Locked]
    public array $dailyReconciliation = [];

    public string $reconciliationDate = '';

    public string $reportFrom = '';

    public string $reportTo = '';

    #[Locked]
    public ?array $lastCloseResult = null;

    #[Locked]
    public string $previewRequestKey = '';

    #[Locked]
    public string $openingRequestKey = '';

    #[Locked]
    public string $reversalRequestKey = '';

    #[Locked]
    public string $closeoutRequestKey = '';

    private function initializeKeys(): void
    {
        $this->previewRequestKey = (string) Str::uuid();
        $this->openingRequestKey = (string) Str::uuid();
        $this->reversalRequestKey = (string) Str::uuid();
        $this->closeoutRequestKey = (string) Str::uuid();
    }

    /** Optional exact owner/admin internal booking proposal to preview; never auto-post. */
    #[Url(as: 'proposal')]
    public string $draftBookingId = '';

    public string $previewReason = '';

    public string $currency = '';

    public string $openingMinor = '';

    public string $journalReason = '';

    public string $closeDate = '';

    public string $countedMinor = '';

    public string $closeReason = '';

    public string $reversalReason = '';

    private static function currentAccountAllowed(User $actor): bool
    {
        // A cached authenticated model is not proof the persisted account
        // is still active and email verified for private finance access.
        return DB::table('users')->where('id', $actor->getKey())
            ->where('is_active', true)->whereNotNull('email_verified_at')->exists();
    }

    public static function canAccess(): bool
    {
        $actor = Filament::auth()->user();
        return $actor instanceof User && self::currentAccountAllowed($actor)
            && self::companiesFor($actor) !== [];
    }

    private static function companiesFor(User $actor): array
    {
        return CompanyMembership::query()->with('company')
            ->where('user_id', $actor->getKey())->where('is_active', true)
            ->whereIn('role', ['owner', 'admin'])
            ->whereHas('company', fn ($q) => $q->where('is_active', true))
            ->orderBy('company_id')->get()
            ->mapWithKeys(fn ($row) => [$row->company_id => $row->company->name])->all();
    }

    public function companyOptions(): array
    {
        $actor = Filament::auth()->user();
        return $actor instanceof User && self::currentAccountAllowed($actor)
            ? self::companiesFor($actor) : [];
    }

    public function role(): string
    {
        $actor = Filament::auth()->user();
        if (! $actor instanceof User || ! self::currentAccountAllowed($actor)
            || $this->companyId === null) {
            return '';
        }
        return (string) CompanyMembership::query()->where('company_id', $this->companyId)
            ->where('user_id', $actor->getKey())->where('is_active', true)->value('role');
    }

    public function postingEnabled(): bool
    {
        return config('finance_controls.posting_enabled') === true;
    }

    public function proposalOptions(): array
    {
        if (! $this->companyId || ! array_key_exists($this->companyId, $this->companyOptions())) {
            return [];
        }
        $options = DB::table('booking_drafts')->where('company_id', $this->companyId)
            ->where('status', 'under_review')->orderBy('event_date')->limit(50)
            ->get(['id', 'event_date', 'program', 'revision'])
            ->mapWithKeys(fn ($row) => [$row->id => $row->event_date.' '.$row->program
                .' revision '.$row->revision])->all();

        // An exact authorized deep link may refer to a legitimate older proposal
        // outside the latest 50 selector options. Recheck tenant and review state.
        if ($this->draftBookingId !== '' && Str::isUuid($this->draftBookingId)
            && ! array_key_exists($this->draftBookingId, $options)) {
            $selected = DB::table('booking_drafts')->where('company_id', $this->companyId)
                ->where('id', $this->draftBookingId)->where('status', 'under_review')
                ->first(['id', 'event_date', 'program', 'revision']);
            if ($selected) {
                $options[$selected->id] = $selected->event_date.' '.$selected->program
                    .' revision '.$selected->revision;
            }
        }
        return $options;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $options = $this->companyOptions();
        $requested = $this->companyId ?? request()->query('company');
        // Server-authorized company selection for private search navigation.
        abort_unless($requested === null || (is_string($requested)
            && array_key_exists($requested, $options)), 403);
        $this->companyId = $requested ?? array_key_first($options);
        $this->closeDate = now('UTC')->toDateString();
        $this->reconciliationDate = now('UTC')->toDateString();
        $this->reportFrom = now('UTC')->startOfMonth()->toDateString();
        $this->reportTo = now('UTC')->toDateString();
        $this->initializeKeys();
        $this->refresh();
        if ($this->draftBookingId !== '') {
            abort_unless(Str::isUuid($this->draftBookingId)
                && array_key_exists($this->draftBookingId, $this->proposalOptions()), 403);
        }
    }

    public function hydrate(): void
    {
        $this->authorizeCompany();
    }

    private function authorizeCompany(): User
    {
        abort_unless(static::canAccess() && $this->companyId !== null
            && array_key_exists($this->companyId, $this->companyOptions()), 403);
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User, 403);
        return $actor;
    }

    private function authorizeLoaded(): User
    {
        $actor = $this->authorizeCompany();
        abort_unless($this->loadedCompanyId === $this->companyId, 403);
        return $actor;
    }

    public function updatedCompanyId(): void
    {
        // Never carry private preview instructions, cash values or audit
        // justifications from a different authorized operating company.
        $this->previewId = '';
        $this->draftBookingId = '';
        $this->previewReason = '';
        $this->currency = '';
        $this->openingMinor = '';
        $this->journalReason = '';
        $this->closeDate = now('UTC')->toDateString();
        $this->reconciliationDate = now('UTC')->toDateString();
        $this->reportFrom = now('UTC')->startOfMonth()->toDateString();
        $this->reportTo = now('UTC')->toDateString();
        $this->dailyReconciliation = [];
        $this->countedMinor = '';
        $this->closeReason = '';
        $this->reversalReason = '';
        $this->lastCloseResult = null;
        $this->initializeKeys();
        $this->refresh();
    }

    public function refresh(): void
    {
        $actor = $this->authorizeCompany();
        $this->validate(['previewId' => ['nullable', 'uuid']]);
        $this->previews = app(FinanceControlService::class)->previews(
            $actor, $this->companyId, 30, $this->previewId !== '' ? $this->previewId : null
        );
        abort_unless($this->previewId === '' || count($this->previews) === 1, 403);
        $this->journals = app(FinanceControlService::class)->journals($actor, $this->companyId);
        $this->closeouts = app(FinanceControlService::class)->closeouts($actor, $this->companyId);
        $this->refreshReconciliation();
        $this->loadedCompanyId = $this->companyId;
    }

    public function showAllPreviews(): void
    {
        $this->authorizeLoaded();
        $this->previewId = '';
        $this->refresh();
    }

    public function refreshReconciliation(): void
    {
        $actor = $this->authorizeCompany();
        $this->validate(['reconciliationDate' => ['required', 'date_format:Y-m-d']]);
        $this->dailyReconciliation = app(\App\Services\VenueDailyReconciliationService::class)
            ->forDate($actor, $this->companyId, $this->reconciliationDate);
    }

    public function exportJournalsCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $actor = $this->authorizeLoaded();
        $companyId = $this->companyId;
        return response()->streamDownload(function () use ($actor, $companyId): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['journal_id', 'created_at', 'entry_type', 'currency', 'amount_minor', 'reversal_of', 'reason', 'account_code', 'side', 'line_amount_minor']);
            foreach (app(FinanceControlService::class)->journalExportBatches($actor, $companyId) as $batch) {
                foreach ($batch as $row) {
                    if ($row['lines'] === []) {
                        fputcsv($out, [$row['id'], $row['createdAt'], $row['entryType'], $row['currency'],
                            $row['amountMinor'], $row['reversalOf'] ?? '', $row['reason'], '', '', '']);
                    }
                    foreach ($row['lines'] as $line) {
                        fputcsv($out, [$row['id'], $row['createdAt'], $row['entryType'], $row['currency'],
                            $row['amountMinor'], $row['reversalOf'] ?? '', $row['reason'],
                            $line['account'], $line['side'], $line['amountMinor']]);
                    }
                }
            }
            fclose($out);
        }, 'finance-ledger-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function exportReconciliationCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeLoaded();
        $buckets = $this->dailyReconciliation['currencies'] ?? [];
        $date = (string) ($this->dailyReconciliation['utcDate'] ?? $this->reconciliationDate);
        return response()->streamDownload(function () use ($buckets, $date): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['utc_date', 'currency', 'cash_received_minor', 'bank_received_minor',
                'cash_refunded_minor', 'bank_refunded_minor', 'net_cash_minor', 'net_bank_minor',
                'receipt_count', 'refund_count', 'ledger_matched']);
            foreach ($buckets as $b) {
                fputcsv($out, [$date, $b['currency'] ?? '', $b['cashReceivedMinor'] ?? 0,
                    $b['bankReceivedMinor'] ?? 0, $b['cashRefundedMinor'] ?? 0,
                    $b['bankRefundedMinor'] ?? 0, $b['netCashMinor'] ?? 0, $b['netBankMinor'] ?? 0,
                    $b['receiptCount'] ?? 0, $b['refundCount'] ?? 0,
                    ($b['ledgerMatched'] ?? false) ? 'yes' : 'no']);
            }
            fclose($out);
        }, 'reconciliation-'.$date.'.csv', ['Content-Type' => 'text/csv']);
    }
    private static function validCalendarDate(string $value): bool
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    public function refreshReport(): void
    {
        $this->authorizeLoaded();
        $this->validate([
            'reportFrom' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! self::validCalendarDate((string) $value)) $fail('Enter a real calendar date.');
            }],
            'reportTo' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! self::validCalendarDate((string) $value)) $fail('Enter a real calendar date.');
            }, 'after_or_equal:reportFrom'],
        ]);
    }

    /** Company-scoped period financial summary grouped by every active currency. */
    public function financialSummary(): array
    {
        if ($this->loadedCompanyId === null
            || ! self::validCalendarDate($this->reportFrom)
            || ! self::validCalendarDate($this->reportTo)) {
            return [];
        }
        $from = \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $this->reportFrom, 'UTC');
        $to = \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $this->reportTo, 'UTC');
        if ($from === false || $to === false || $to->lt($from)) {
            return [];
        }
        $start = $from->startOfDay()->toIso8601String();
        $end = $to->addDay()->startOfDay()->toIso8601String();
        $companyId = $this->companyId;
        $invoices = DB::table('venue_invoices')->where('company_id', $companyId)
            ->where('issued_at', '>=', $start)->where('issued_at', '<', $end)
            ->get(['id', 'currency_code', 'total_minor']);
        $currencies = collect($invoices->pluck('currency_code'))
            ->merge(DB::table('venue_invoice_payments')->where('company_id', $companyId)
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->pluck('currency_code'))
            ->merge(DB::table('venue_invoice_refunds')->where('company_id', $companyId)
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->pluck('currency_code'))
            ->merge(DB::table('finance_journals')->where('company_id', $companyId)
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->whereIn('entry_type', ['expense', 'cash_expense', 'inventory_partner_payment'])->pluck('currency_code'))
            ->filter()->unique()->sort()->values();
        $result = [];
        foreach ($currencies as $currency) {
            $rows = $invoices->where('currency_code', $currency);
            $ids = $rows->pluck('id');
            $invoiced = (int) $rows->sum('total_minor');
            $paid = $ids->isEmpty() ? 0 : (int) DB::table('venue_invoice_payments')
                ->where('company_id', $companyId)->whereIn('invoice_id', $ids)
                ->sum('amount_minor');
            $refunded = $ids->isEmpty() ? 0 : (int) DB::table('venue_invoice_refunds')
                ->where('company_id', $companyId)->whereIn('invoice_id', $ids)
                ->sum('amount_minor');
            $periodPayments = (int) DB::table('venue_invoice_payments')
                ->where('company_id', $companyId)->where('currency_code', $currency)
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->sum('amount_minor');
            $periodRefunds = (int) DB::table('venue_invoice_refunds')
                ->where('company_id', $companyId)->where('currency_code', $currency)
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->sum('amount_minor');
            $periodOnPeriodInvoices = $ids->isEmpty() ? 0 : (int) DB::table('venue_invoice_payments')
                ->where('company_id', $companyId)->whereIn('invoice_id', $ids)
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->sum('amount_minor');
            $cash = (int) DB::table('venue_invoice_payments')
                ->where('company_id', $companyId)->where('currency_code', $currency)
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->where('method', 'cash')->sum('amount_minor');
            $expenses = (int) DB::table('finance_journals')
                ->where('company_id', $companyId)->where('currency_code', $currency)
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->whereIn('entry_type', ['expense', 'cash_expense', 'inventory_partner_payment'])->sum('amount_minor');
            $result[] = [
                'currency' => $currency, 'invoiceCount' => $ids->count(),
                'invoicedMinor' => $invoiced, 'paidMinor' => $paid,
                'refundedMinor' => $refunded,
                'outstandingMinor' => max(0, $invoiced - $paid + $refunded),
                'periodPaymentsMinor' => $periodPayments,
                'priorInvoicePaymentsMinor' => max(0, $periodPayments - $periodOnPeriodInvoices),
                'periodRefundsMinor' => $periodRefunds,
                'netCollectedMinor' => $periodPayments - $periodRefunds,
                'cashMinor' => $cash, 'bankMinor' => $periodPayments - $cash,
                'expensesMinor' => $expenses,
            ];
        }
        return $result;
    }

    public function createPreview(): void
    {
        $actor = $this->authorizeLoaded();
        $this->validate([
            'draftBookingId' => ['required', 'uuid'],
            'previewReason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        abort_unless(array_key_exists($this->draftBookingId, $this->proposalOptions()), 403);
        $booking = DB::table('booking_drafts')->where('company_id', $this->companyId)
            ->where('id', $this->draftBookingId)->first();
        abort_unless($booking !== null, 404);
        try {
            app(FinanceControlService::class)->preview(
                $actor, $this->companyId, $this->previewRequestKey, $this->draftBookingId,
                (int) $booking->revision, $this->previewReason
            );
        } catch (InvalidArgumentException | ConflictHttpException $error) {
            throw ValidationException::withMessages(['previewReason' => $error->getMessage()]);
        }
        $this->previewId = '';
        $this->previewReason = '';
        $this->previewRequestKey = (string) Str::uuid();
        $this->refresh();
    }

    public function openCash(): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->role() === 'owner', 403);
        $this->validate([
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'openingMinor' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'journalReason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        try {
            app(FinanceControlService::class)->openCash(
                $actor, $this->companyId, $this->openingRequestKey, $this->currency,
                (int) $this->openingMinor, $this->journalReason
            );
        } catch (InvalidArgumentException | ConflictHttpException $error) {
            throw ValidationException::withMessages(['journalReason' => $error->getMessage()]);
        }
        $this->openingMinor = '';
        $this->journalReason = '';
        $this->openingRequestKey = (string) Str::uuid();
        $this->refresh();
    }

    public function reverseOpening(string $journalId): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->role() === 'owner' && Str::isUuid($journalId), 403);
        $this->validate(['reversalReason' => ['required', 'string', 'min:3', 'max:500']]);
        try {
            app(FinanceControlService::class)->reverseOpening(
                $actor, $this->companyId, $this->reversalRequestKey,
                $journalId, $this->reversalReason
            );
        } catch (InvalidArgumentException | ConflictHttpException $error) {
            throw ValidationException::withMessages(['reversalReason' => $error->getMessage()]);
        }
        $this->reversalReason = '';
        $this->reversalRequestKey = (string) Str::uuid();
        $this->refresh();
    }

    public function closeCash(): void
    {
        $actor = $this->authorizeLoaded();
        abort_unless($this->role() === 'owner', 403);
        $this->validate([
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'closeDate' => ['required', 'date_format:Y-m-d'],
            'countedMinor' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'closeReason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        try {
            $this->lastCloseResult = app(FinanceControlService::class)->closeCash(
                $actor, $this->companyId, $this->closeoutRequestKey, $this->currency,
                $this->closeDate, (int) $this->countedMinor, $this->closeReason
            );
        } catch (InvalidArgumentException | ConflictHttpException $error) {
            throw ValidationException::withMessages(['closeReason' => $error->getMessage()]);
        }
        $this->closeReason = '';
        $this->closeoutRequestKey = (string) Str::uuid();
        $this->refresh();
    }
}
