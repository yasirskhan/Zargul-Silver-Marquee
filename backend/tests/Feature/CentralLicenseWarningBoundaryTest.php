<?php
namespace Tests\Feature;
use App\Services\CentralLicenseStatusPolicy;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class CentralLicenseWarningBoundaryTest extends TestCase
{
    private function state(string $now, string $expiry): array
    {
        return (new CentralLicenseStatusPolicy)->state([
            'active'=>true,
            'grant'=>['not_before'=>'2025-01-01T00:00:00Z','expires_at'=>$expiry],
        ], new DateTimeImmutable($now));
    }

    public function test_warning_starts_exactly_fifteen_days_before_expiry(): void
    {
        $before=$this->state('2027-06-11T12:00:00Z','2027-06-27T12:00:00Z');
        $this->assertFalse($before['expiry_warning']);
        $this->assertSame('open',$before['public']);
        $at=$this->state('2027-06-12T12:00:00Z','2027-06-27T12:00:00Z');
        $this->assertTrue($at['expiry_warning']);
        $this->assertSame('open',$at['public']);
        $this->assertSame('operational',$at['dashboard']);
    }

    public function test_grace_then_restricted_after_expiry(): void
    {
        $grace=$this->state('2027-06-28T00:00:00Z','2027-06-27T12:00:00Z');
        $this->assertSame('maintenance',$grace['public']);
        $this->assertSame('grace',$grace['dashboard']);
        $restricted=$this->state('2027-07-05T00:00:00Z','2027-06-27T12:00:00Z');
        $this->assertSame('restricted',$restricted['dashboard']);
        $this->assertFalse($restricted['expiry_warning']);
    }
}
