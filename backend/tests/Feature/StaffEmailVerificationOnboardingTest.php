<?php
namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffEmailVerificationOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_staff_can_reach_verification_prompt_and_privileged_access_still_requires_mfa(): void
    {
        config(['central_control.activation_enabled' => false]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $company = Company::create(['name' => 'Onboarding Venue', 'slug' => 'onboarding-venue']);
        $staff = User::create(['name' => 'Invited Admin', 'email' => 'onboarding-admin@example.test',
            'password' => 'onboarding-test-only-password']);
        CompanyMembership::create(['company_id' => $company->id, 'user_id' => $staff->id, 'role' => 'admin']);
        $this->be($staff);

        // Previously 302 to profile, followed by a redirect back to this page.
        $this->get('/admin/email-verification/prompt')->assertOk();
        $this->assertNull($staff->fresh()->email_verified_at);
        $this->assertNull($staff->fresh()->app_authentication_secret);
        $this->assertAuthenticatedAs($staff);
        $this->get('/admin/hall-calendar')->assertRedirect();

        $staff->markEmailAsVerified();
        $this->be($staff->fresh());
        // Email ownership alone cannot open the staff's operational screens.
        $this->get('/admin/hall-calendar')->assertRedirect(url('/admin/profile'));
        $this->assertNull($staff->fresh()->app_authentication_secret);
    }
}
