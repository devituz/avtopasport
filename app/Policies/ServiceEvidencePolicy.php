<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Models\ServiceEvidence;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Policies\Concerns\ResolvesAccess;

/**
 * Dalil fayli: ko'rish huquqi tashrifni ko'rish huquqidan kelib chiqadi (EvidenceController → signed URL).
 */
final class ServiceEvidencePolicy
{
    use ResolvesAccess;

    public function __construct(private readonly ServiceVisitPolicy $visits) {}

    public function view(User $user, ServiceEvidence $evidence): bool
    {
        $visit = $this->visitOf($evidence);

        return $visit !== null && $this->visits->view($user, $visit);
    }

    /**
     * Faqat draft tashrifda: yuklagan usta yoki ustaxona admini.
     */
    public function delete(User $user, ServiceEvidence $evidence): bool
    {
        $visit = $this->visitOf($evidence);

        if ($visit === null || $visit->status !== VisitStatus::Draft) {
            return false;
        }

        $role = $this->activeRoleIn($user, (int) $visit->workshop_id);

        if ($role === null) {
            return false;
        }

        return $role === WorkshopRole::Admin
            || (int) $evidence->getAttribute('uploaded_by_user_id') === (int) $user->getKey();
    }

    public function update(User $user, ServiceEvidence $evidence): bool
    {
        return false;
    }

    public function restore(User $user, ServiceEvidence $evidence): bool
    {
        return false;
    }

    public function forceDelete(User $user, ServiceEvidence $evidence): bool
    {
        return false;
    }

    private function visitOf(ServiceEvidence $evidence): ?ServiceVisit
    {
        if ($evidence->relationLoaded('visit')) {
            /** @var ServiceVisit|null */
            return $evidence->getRelation('visit');
        }

        return ServiceVisit::query()->find((int) $evidence->service_visit_id);
    }
}
