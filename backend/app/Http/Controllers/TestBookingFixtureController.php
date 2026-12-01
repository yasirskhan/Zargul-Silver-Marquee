<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Hall;
use App\Models\User;
use App\Services\PublicBookingFinanceBridge;
use App\Services\PublicBookingPaymentService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Isolated Phase 10 browser fixture; unavailable outside testing. */
final class TestBookingFixtureController
{
    public function hall()
    {
        $this->guard();
        $website = DB::table('websites')->where('name', 'Phase 10 Browser Fixture')->first();
        abort_if($website === null, 404);
        $owner = User::where('email', 'browser-e2e-inventory-owner-c@example.test')->firstOrFail();
        $hall = Hall::firstOrCreate(
            ['company_id' => $website->company_id, 'slug' => 'phase10-booking-hall'],
            ['name' => 'Phase 10 Booking Hall', 'capacity' => 200],
        );
        $hall->forceFill(['is_active' => true, 'is_bookable' => true, 'capacity' => 200])->save();
        if ((int) $hall->guest_pricing_revision === 0) {
            DB::table('hall_guest_pricing_revisions')->insert([
                'id' => (string) Str::uuid(), 'company_id' => $website->company_id,
                'hall_id' => $hall->id, 'revision_number' => 1,
                'tiers' => json_encode([
                    ['minGuests' => 1, 'maxGuests' => 100, 'priceMinor' => 100000],
                    ['minGuests' => 101, 'maxGuests' => 200, 'priceMinor' => 180000],
                ], JSON_THROW_ON_ERROR), 'currency_code' => 'PKR',
                'changed_by' => $owner->id, 'reason' => 'Phase 10 browser fixture tiers',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('halls')->where('id', $hall->id)->update(['guest_pricing_revision' => 1]);
        }
        if ((int) $hall->program_rules_revision === 0) {
            DB::table('hall_program_rule_revisions')->insert([
                'id' => (string) Str::uuid(), 'company_id' => $website->company_id,
                'hall_id' => $hall->id, 'revision_number' => 1, 'currency_code' => 'PKR',
                'rules' => json_encode([
                    'morning' => ['start' => '09:00', 'end' => '13:00', 'rentalRateMinor' => 20000],
                    'noon' => ['start' => '13:00', 'end' => '17:00', 'rentalRateMinor' => 20000],
                    'evening' => ['start' => '18:00', 'end' => '23:00', 'rentalRateMinor' => 30000],
                ], JSON_THROW_ON_ERROR), 'changed_by' => $owner->id,
                'reason' => 'Phase 10 browser fixture programs', 'created_at' => now(),
            ]);
            DB::table('halls')->where('id', $hall->id)->update(['program_rules_revision' => 1]);
        }

        return response()->json(['hallId' => $hall->id, 'companyId' => $website->company_id]);
    }

    public function reset()
    {
        $this->guard();
        $website = DB::table('websites')->where('name', 'Phase 10 Browser Fixture')->first();
        abort_if($website === null, 404);
        $hallId = DB::table('halls')->where('company_id', $website->company_id)
            ->where('slug', 'phase10-booking-hall')->value('id');
        if ($hallId) {
            $holdIds = DB::table('public_booking_holds')->where('hall_id', $hallId)
                ->pluck('id')->all();
            DB::table('public_booking_hold_events')->whereIn('hold_id', $holdIds)->delete();
            DB::table('public_booking_payment_evidence')->whereIn('hold_id', $holdIds)->delete();
            DB::table('public_booking_confirmations')->where('hall_id', $hallId)->delete();
            DB::table('public_booking_holds')->where('hall_id', $hallId)->delete();
        }

        return response()->json(['reset' => true]);
    }
    public function verify(Request $request, PublicBookingPaymentService $payments)
    {
        $this->guard();
        $data = $request->validate([
            'company_id' => ['required', 'uuid'], 'hold_id' => ['nullable', 'uuid'],
            'token' => ['nullable', 'string', 'size:64'],
            'reference' => ['required', 'string', 'max:120'],
        ]);
        $query = DB::table('public_booking_holds')->where('company_id', $data['company_id']);
        if (! empty($data['token'])) {
            $query->where('token_hash', hash('sha256', $data['token']));
        } else {
            $query->where('id', $data['hold_id']);
        }
        $hold = $query->firstOrFail();
        $data['hold_id'] = $hold->id;
        $secret = (string) config('public_booking.synthetic_verifier_secret');
        $canonical = implode('|', [$data['company_id'], $data['hold_id'], $data['reference'],
            (string) $hold->deposit_minor, $hold->currency_code, 'ci-verifier']);
        $verified = $payments->verifySynthetic($data['company_id'], $data['hold_id'],
            $data['reference'], (int) $hold->deposit_minor, $hold->currency_code,
            'ci-verifier', hash_hmac('sha256', $canonical, $secret));

        return response()->json($verified);
    }


    /** Complete catalog revisions BEFORE quoting in the isolated Finance test. */
    public function financeSetup()
    {
        $this->guard();
        $fixture = $this->hall()->getData(true);
        $owner = User::where('email', 'browser-e2e-inventory-owner-c@example.test')->firstOrFail();
        Auth::login($owner);
        $hall = Hall::where('company_id', $fixture['companyId'])->where('id', $fixture['hallId'])->firstOrFail();
        if ((int) $hall->seating_price_revision === 0) {
            app(\App\Services\HallSeatingPriceService::class)->configure(
                $owner, $hall->company_id, $hall->id, [
                    'capacity' => (int) $hall->capacity, 'includedChairs' => 0,
                    'includedTables' => 0, 'extraChairRateMinor' => 0,
                    'extraTableRateMinor' => 0,
                ], 'PKR', 0, 'Isolated Finance browser seating catalog',
            );
        }
        if ((int) $hall->addon_catalog_revision === 0) {
            app(\App\Services\HallAddonCatalogService::class)->configure(
                $owner, $hall->company_id, $hall->id, [], 'PKR', 0,
                'Isolated Finance browser empty add-on catalog',
            );
        }
        $hall->refresh();
        return response()->json($fixture + [
            'seatingRevision' => (int) $hall->seating_price_revision,
            'addonRevision' => (int) $hall->addon_catalog_revision,
        ]);
    }

    public function finance(PublicBookingFinanceBridge $bridge)
    {
        $this->guard();
        $confirmation=DB::table('public_booking_confirmations')->latest('confirmed_at')->firstOrFail();
        $owner=User::where('email','browser-e2e-inventory-owner-c@example.test')->firstOrFail();
        Auth::login($owner);
        config([
            'booking_controls.confirmation_enabled'=>true,
            'quote_controls.issuance_enabled'=>true,
            'invoice_controls.issuance_enabled'=>true,
            'invoice_controls.tax_rate_bps'=>0,
            'payment_controls.enabled'=>true,
            'finance_controls.posting_enabled'=>true,
        ]);
        return response()->json($bridge->connect($owner,$confirmation->company_id,$confirmation->id));
    }

    private function guard(): void
    {
        abort_unless(app()->environment('testing')
            && config('public_site.test_fallback') === true, 404);
    }
}