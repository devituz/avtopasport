<?php

declare(strict_types=1);

use App\Actions\Sharing\CreateShareLink;
use App\Enums\ReportRequestStatus;
use App\Models\ReportRequest;
use App\Models\ShareLink;
use App\Support\Pricing;
use App\Support\ShareAccess;

/**
 * @return array{token: string, link: ShareLink}
 */
function paidShareLink(): array
{
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
    $result = app(CreateShareLink::class)->handle($owner, $vehicle, 7, null);

    return ['token' => $result['token'], 'link' => $result['link']];
}

it('opens the share link for free while prices are zero (pilot)', function (): void {
    ['token' => $token] = paidShareLink();

    $this->get("/s/{$token}")->assertOk()->assertInertia(fn ($page) => $page->component('Public/Share'));
});

it('locks the share link when priced; person pays and sees history for N hours', function (): void {
    Pricing::save(['bank_report' => 50_000, 'premium' => 30_000, 'access_hours' => 24]);
    ['token' => $token] = paidShareLink();

    $this->get("/s/{$token}")->assertOk()->assertInertia(fn ($page) => $page->component('Public/SharePaywall')->where('prices.premium', 30_000)->where('hours', 24));

    $this->post("/s/{$token}/unlock", ['payer' => 'person', 'channel' => 'payme'])
        ->assertRedirect("/s/{$token}")
        ->assertCookie(ShareAccess::COOKIE);
    $report = ReportRequest::query()->sole();

    expect($report->type)->toBe(ReportRequest::TYPE_PREMIUM)
        ->and($report->amount)->toBe(30_000)
        ->and($report->status)->toBe(ReportRequestStatus::Paid)
        ->and($report->access_until->greaterThan(now()->addHours(23)))->toBeTrue();

    $cookie = (string) json_encode([$report->public_id]);
    $this->withCookie(ShareAccess::COOKIE, $cookie)->get("/s/{$token}")->assertInertia(fn ($page) => $page->component('Public/Share'));

    // Admin bekor qilsa — yana yopiladi.
    $report->update(['status' => ReportRequestStatus::Cancelled, 'access_until' => now()]);
    $this->withCookie(ShareAccess::COOKIE, $cookie)->get("/s/{$token}")->assertInertia(fn ($page) => $page->component('Public/SharePaywall'));
});

it('charges a bank its own price and requires organization name', function (): void {
    Pricing::save(['bank_report' => 50_000, 'premium' => 30_000, 'access_hours' => 48]);
    ['token' => $token] = paidShareLink();

    $this->post("/s/{$token}/unlock", ['payer' => 'bank', 'channel' => 'click'])->assertSessionHasErrors('organization');
    $this->post("/s/{$token}/unlock", ['payer' => 'bank', 'channel' => 'click', 'organization' => 'Agrobank'])->assertRedirect();

    $report = ReportRequest::query()->sole();
    expect($report->type)->toBe(ReportRequest::TYPE_BANK)->and($report->amount)->toBe(50_000)->and($report->organization)->toBe('Agrobank');
});

it('bank VIN request goes to the payment page and can be marked paid', function (): void {
    Pricing::save(['bank_report' => 50_000, 'premium' => 0, 'access_hours' => 24]);

    $this->post('/hisobot', [
        'vin' => 'JTDKN3DU5A0123456', 'organization' => 'Agrobank', 'contact_name' => 'Ali Valiyev', 'phone' => '+998901234567', 'purpose' => 'loan',
    ])->assertRedirect();

    $report = ReportRequest::query()->sole();
    expect($report->status)->toBe(ReportRequestStatus::AwaitingPayment);

    $this->get("/pay/{$report->public_id}")->assertOk()->assertInertia(fn ($page) => $page->component('Public/Payment')->where('request.amount', 50_000));
    $this->post("/pay/{$report->public_id}/paid", ['channel' => 'click'])->assertRedirect();
    expect($report->fresh()->status)->toBe(ReportRequestStatus::Paid);
});
