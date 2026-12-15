<?php

declare(strict_types=1);

use App\Enums\WorkshopStatus;
use App\Models\Workshop;
use App\Models\WorkshopContactClick;

it('records a contact click once per visitor within the dedup window', function (): void {
    $workshop = Workshop::factory()->create(['status' => WorkshopStatus::Verified]);

    $this->postJson(route('workshop.contact', $workshop), ['channel' => 'call', 'source' => 'share'])->assertNoContent();
    $this->postJson(route('workshop.contact', $workshop), ['channel' => 'call', 'source' => 'share'])->assertNoContent();
    $this->postJson(route('workshop.contact', $workshop), ['channel' => 'map', 'source' => 'share'])->assertNoContent();

    expect(WorkshopContactClick::query()->where('workshop_id', $workshop->id)->count())->toBe(2);
});

it('ignores clicks for blocked workshops and validates input', function (): void {
    $blocked = Workshop::factory()->create(['status' => WorkshopStatus::Blocked]);

    $this->postJson(route('workshop.contact', $blocked), ['channel' => 'call', 'source' => 'share'])->assertNoContent();
    expect(WorkshopContactClick::query()->count())->toBe(0);

    $ok = Workshop::factory()->create(['status' => WorkshopStatus::Verified]);
    $this->postJson(route('workshop.contact', $ok), ['channel' => 'sms', 'source' => 'share'])->assertUnprocessable();
});
