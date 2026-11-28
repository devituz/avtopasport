<?php

declare(strict_types=1);

use App\Actions\Ownership\AcceptTransfer;
use App\Actions\Ownership\InitiateTransfer;
use App\Actions\Services\ConfirmVisit;
use App\Actions\Services\CreateVisit;
use App\Actions\Services\SubmitVisit;
use App\Actions\Sharing\CreateShareLink;
use App\Exceptions\DomainException;
use App\Models\AuditLog;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

/**
 * Bir nechta Action orqali audit yozuvlarini hosil qiladi.
 */
function produceAuditTrail(): void
{
    Notification::fake();
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
    ['workshop' => $workshop, 'admin' => $admin, 'mechanic' => $mechanic] = makeWorkshop();

    $visit = app(CreateVisit::class)->handle($mechanic, $workshop, $vehicle, [
        'visit_date' => now()->toDateString(),
        'odometer_km' => 10_000,
        'items' => visitItems(2),
    ]);
    app(SubmitVisit::class)->handle($mechanic, $visit);
    app(ConfirmVisit::class)->handle($admin, $visit);
    app(CreateShareLink::class)->handle($owner, $vehicle, 7, 'test');

    $buyer = User::factory()->create(['phone' => '+998935550011']);
    $transfer = app(InitiateTransfer::class)->handle($owner, $vehicle, '+998935550011');
    app(AcceptTransfer::class)->handle($buyer, $transfer);
}

it('bo\'sh jurnal — OK', function (): void {
    $this->artisan('audit:verify')
        ->expectsOutputToContain('OK: 0')
        ->assertSuccessful();
});

it('Action\'lar audit yozadi: actor, entity, action', function (): void {
    produceAuditTrail();

    $actions = AuditLog::query()->orderBy('id')->pluck('action')->all();

    expect($actions)->toContain(
        'visit.created',
        'visit.submitted',
        'visit.confirmed',
        'share_link.created',
        'transfer.initiated',
        'ownership.ended',
        'ownership.started',
        'transfer.accepted',
    );

    $confirmed = AuditLog::query()->where('action', 'visit.confirmed')->firstOrFail();

    expect($confirmed->entity_type)->toBe((new ServiceVisit)->getMorphClass())
        ->and($confirmed->actor_user_id)->not->toBeNull()
        ->and($confirmed->new_values)->toMatchArray(['status' => 'confirmed'])
        ->and($confirmed->entity)->toBeInstanceOf(ServiceVisit::class);
});

it('hash zanjiri butun: prev_hash oldingi yozuv hash\'iga teng', function (): void {
    produceAuditTrail();

    $logs = AuditLog::query()->orderBy('id')->get();
    $prev = null;

    expect($logs->count())->toBeGreaterThan(5);

    foreach ($logs as $log) {
        expect($log->prev_hash)->toBe($prev)
            ->and($log->hash)->toMatch('/^[0-9a-f]{64}$/');
        $prev = $log->hash;
    }

    expect(AuditLogger::verify())->toBeNull();

    $this->artisan('audit:verify')
        ->expectsOutputToContain('OK: '.$logs->count())
        ->assertSuccessful();
});

it('yozuv mazmuni SQL orqali o\'zgartirilsa audit:verify aynan shu yozuvni topadi', function (string $column, mixed $value): void {
    produceAuditTrail();
    $target = AuditLog::query()->orderBy('id')->skip(3)->firstOrFail();

    tamperAuditLogs(fn () => DB::table('audit_logs')->where('id', $target->id)->update([$column => $value]));

    expect(AuditLogger::verify())->toMatchArray(['id' => $target->id]);

    $this->artisan('audit:verify')
        ->expectsOutputToContain('#'.$target->id)
        ->assertFailed();
})->with([
    'new_values' => ['new_values', '{"status":"draft"}'],
    'action' => ['action', 'visit.deleted'],
    'actor' => ['actor_user_id', null],
    'created_at' => ['created_at', '2020-01-01 00:00:00'],
]);

it('o\'rtadagi yozuv o\'chirilsa zanjir uziladi', function (): void {
    produceAuditTrail();
    $ids = AuditLog::query()->orderBy('id')->pluck('id');
    $deleted = $ids[2];

    tamperAuditLogs(fn () => DB::table('audit_logs')->where('id', $deleted)->delete());

    expect(AuditLogger::verify())->toMatchArray(['id' => $ids[3]]);

    $this->artisan('audit:verify')->assertFailed();
});

it('hash qayta hisoblansa ham keyingi yozuv prev_hash orqali buzilishni ko\'rsatadi', function (): void {
    produceAuditTrail();
    $target = AuditLog::query()->orderBy('id')->skip(2)->firstOrFail();
    $next = AuditLog::query()->where('id', '>', $target->id)->orderBy('id')->firstOrFail();

    $forged = AuditLogger::computeHash($target->prev_hash, [
        'actor_user_id' => $target->actor_user_id,
        'entity_type' => $target->entity_type,
        'entity_id' => $target->entity_id,
        'action' => 'forged',
        'old_values' => $target->old_values,
        'new_values' => $target->new_values,
        'ip' => $target->ip,
        'user_agent' => $target->user_agent,
        'created_at' => $target->created_at,
    ]);
    tamperAuditLogs(fn () => DB::table('audit_logs')->where('id', $target->id)->update(['action' => 'forged', 'hash' => $forged]));

    expect(AuditLogger::verify())->toMatchArray(['id' => $next->id]);
});

it('audit yozuvini model orqali o\'zgartirib yoki o\'chirib bo\'lmaydi', function (): void {
    produceAuditTrail();
    $log = AuditLog::query()->firstOrFail();

    expect(fn () => $log->update(['action' => 'x']))->toThrow(DomainException::class)
        ->and(fn () => $log->delete())->toThrow(DomainException::class);

    $this->artisan('audit:verify')->assertSuccessful();
});

it('Postgres trigger: audit_logs ga to\'g\'ridan-to\'g\'ri SQL UPDATE va DELETE rad etiladi', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Append-only trigger faqat PostgreSQL da (SQLite testlarida himoya model darajasida).');
    }

    produceAuditTrail();
    $log = AuditLog::query()->orderBy('id')->firstOrFail();
    $count = AuditLog::query()->count();

    expect(inSavepoint(fn () => DB::table('audit_logs')->where('id', $log->id)->update(['action' => 'x'])))
        ->toThrow(QueryException::class, 'append-only')
        ->and(inSavepoint(fn () => DB::table('audit_logs')->where('id', $log->id)->delete()))
        ->toThrow(QueryException::class, 'append-only');

    expect(AuditLog::query()->count())->toBe($count)
        ->and(DB::table('audit_logs')->where('id', $log->id)->value('action'))->toBe($log->action)
        ->and(AuditLogger::verify())->toBeNull();
});

it('audit jurnalini faqat moderator ko\'radi, hech kim yarata/o\'zgartira olmaydi', function (): void {
    $log = AuditLog::factory()->create();
    $super = User::factory()->superAdmin()->create();
    $moderator = User::factory()->moderator()->create();
    $user = User::factory()->create();

    expect(Gate::forUser($moderator)->allows('viewAny', AuditLog::class))->toBeTrue()
        ->and(Gate::forUser($user)->allows('viewAny', AuditLog::class))->toBeFalse()
        ->and(Gate::forUser($super)->allows('create', AuditLog::class))->toBeFalse()
        ->and(Gate::forUser($super)->allows('update', $log))->toBeFalse()
        ->and(Gate::forUser($super)->allows('delete', $log))->toBeFalse();
});
