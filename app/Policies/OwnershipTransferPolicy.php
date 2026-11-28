<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\OwnershipTransfer;
use App\Models\User;

/**
 * Yaratish VehiclePolicy::manage orqali tekshiriladi.
 */
final class OwnershipTransferPolicy
{
    public function view(User $user, OwnershipTransfer $transfer): bool
    {
        return $user->isModerator()
            || $this->isSender($user, $transfer)
            || $this->isRecipient($user, $transfer);
    }

    public function accept(User $user, OwnershipTransfer $transfer): bool
    {
        return $transfer->isPending() && $this->isRecipient($user, $transfer);
    }

    public function decline(User $user, OwnershipTransfer $transfer): bool
    {
        return $this->accept($user, $transfer);
    }

    public function cancel(User $user, OwnershipTransfer $transfer): bool
    {
        return $transfer->isPending() && $this->isSender($user, $transfer);
    }

    public function update(User $user, OwnershipTransfer $transfer): bool
    {
        return false;
    }

    public function delete(User $user, OwnershipTransfer $transfer): bool
    {
        return false;
    }

    private function isSender(User $user, OwnershipTransfer $transfer): bool
    {
        return (int) $transfer->getAttribute('from_user_id') === (int) $user->getKey();
    }

    private function isRecipient(User $user, OwnershipTransfer $transfer): bool
    {
        $toUserId = $transfer->getAttribute('to_user_id');

        if ($toUserId !== null) {
            return (int) $toUserId === (int) $user->getKey();
        }

        return $transfer->to_phone === $user->phone && $transfer->recipientIsTrusted($user);
    }
}
