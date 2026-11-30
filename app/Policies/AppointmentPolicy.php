<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;

/**
 * Staff run the front desk: they book, confirm, cancel, and complete
 * appointments. Marking a no-show may trigger fees or penalties for the
 * client, so it is reserved for administrators.
 */
final class AppointmentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Appointment $appointment): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function reschedule(User $user, Appointment $appointment): bool
    {
        return true;
    }

    public function updateStatus(User $user, Appointment $appointment, AppointmentStatus $status): bool
    {
        return $status !== AppointmentStatus::NoShow || $user->isAdmin();
    }
}
