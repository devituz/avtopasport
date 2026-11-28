<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\DisputeStatus;
use App\Enums\TrustLevel;
use App\Enums\WorkshopStatus;
use App\Models\Dispute;
use App\Models\ServiceVisit;
use App\Models\Workshop;

/**
 * Ishonch bali (TZ FR-8).
 *
 * Bayroqlar (flags): workshop_unverified, workshop_blocked, self_confirmed, not_confirmed, no_owner_ack,
 * no_evidence, entered_late, odometer_anomaly, open_dispute, dispute_rejected, dispute_upheld, corrected.
 */
final class TrustScore
{
    public const POINTS_WORKSHOP_VERIFIED = 30;

    public const POINTS_ADMIN_CONFIRMED = 20;

    public const POINTS_OWNER_ACK = 20;

    public const POINTS_EVIDENCE = 15;

    public const POINTS_ON_TIME = 15;

    public const HIGH_THRESHOLD = 70;

    public const MEDIUM_THRESHOLD = 40;

    public static function for(ServiceVisit $v): TrustResult
    {
        $score = 0;
        $flags = [];
        $forceLow = false;

        /** @var Workshop|null $workshop */
        $workshop = $v->workshop;

        if ($workshop?->status === WorkshopStatus::Verified) {
            $score += self::POINTS_WORKSHOP_VERIFIED;
        } else {
            $flags[] = 'workshop_unverified';
        }

        if ($workshop?->status === WorkshopStatus::Blocked) {
            $flags[] = 'workshop_blocked';
            $forceLow = true;
        }

        if ($v->confirmed_at === null) {
            $flags[] = 'not_confirmed';
        } elseif ($v->self_confirmed) {
            $flags[] = 'self_confirmed';
        } else {
            $score += self::POINTS_ADMIN_CONFIRMED;
        }

        if ($v->owner_ack_at !== null) {
            $score += self::POINTS_OWNER_ACK;
        } else {
            $flags[] = 'no_owner_ack';
        }

        $hasEvidence = $v->relationLoaded('evidence') ? $v->evidence->isNotEmpty() : $v->evidence()->exists();

        if ($hasEvidence) {
            $score += self::POINTS_EVIDENCE;
        } else {
            $flags[] = 'no_evidence';
        }

        if (! $v->entered_late) {
            $score += self::POINTS_ON_TIME;
        } else {
            $flags[] = 'entered_late';
        }

        if ($v->odometer_anomaly) {
            $flags[] = 'odometer_anomaly';
            $forceLow = true;
        }

        $disputes = $v->relationLoaded('disputes') ? $v->disputes : $v->disputes()->get();

        if ($disputes->contains(static fn (Dispute $d): bool => $d->isOpen())) {
            $flags[] = 'open_dispute';
            $forceLow = true;
        }

        if ($disputes->contains(static fn (Dispute $d): bool => $d->status === DisputeStatus::Rejected)) {
            $flags[] = 'dispute_rejected';
        }

        if ($disputes->contains(static fn (Dispute $d): bool => $d->status === DisputeStatus::Upheld)) {
            $flags[] = 'dispute_upheld';
        }

        $hasCorrection = $v->relationLoaded('correction') ? $v->correction !== null : $v->correction()->exists();

        if ($hasCorrection) {
            $flags[] = 'corrected';
        }

        $score = max(0, min(100, $score));

        if ($forceLow) {
            // Majburiy qizil: ball ham qizil oraliqdan chiqmasin.
            $score = min($score, self::MEDIUM_THRESHOLD - 1);
        }

        return new TrustResult($score, self::levelFor($score, $forceLow), $flags);
    }

    public static function levelFor(int $score, bool $forceLow = false): TrustLevel
    {
        return match (true) {
            $forceLow => TrustLevel::Low,
            $score >= self::HIGH_THRESHOLD => TrustLevel::High,
            $score >= self::MEDIUM_THRESHOLD => TrustLevel::Medium,
            default => TrustLevel::Low,
        };
    }
}
