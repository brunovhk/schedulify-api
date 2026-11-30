<?php

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\AppointmentStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AppointmentStatusTest extends TestCase
{
    /**
     * @return array<string, array{AppointmentStatus, AppointmentStatus}>
     */
    public static function allowedTransitionProvider(): array
    {
        return [
            'scheduled → confirmed' => [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed],
            'scheduled → cancelled' => [AppointmentStatus::Scheduled, AppointmentStatus::Cancelled],
            'confirmed → completed' => [AppointmentStatus::Confirmed, AppointmentStatus::Completed],
            'confirmed → cancelled' => [AppointmentStatus::Confirmed, AppointmentStatus::Cancelled],
            'confirmed → no_show' => [AppointmentStatus::Confirmed, AppointmentStatus::NoShow],
        ];
    }

    /**
     * @return array<string, array{AppointmentStatus, AppointmentStatus}>
     */
    public static function forbiddenTransitionProvider(): array
    {
        return [
            'scheduled → completed' => [AppointmentStatus::Scheduled, AppointmentStatus::Completed],
            'scheduled → no_show' => [AppointmentStatus::Scheduled, AppointmentStatus::NoShow],
            'scheduled → scheduled' => [AppointmentStatus::Scheduled, AppointmentStatus::Scheduled],
            'confirmed → scheduled' => [AppointmentStatus::Confirmed, AppointmentStatus::Scheduled],
            'completed → cancelled' => [AppointmentStatus::Completed, AppointmentStatus::Cancelled],
            'cancelled → scheduled' => [AppointmentStatus::Cancelled, AppointmentStatus::Scheduled],
            'no_show → completed' => [AppointmentStatus::NoShow, AppointmentStatus::Completed],
        ];
    }

    #[DataProvider('allowedTransitionProvider')]
    public function test_allows_valid_transitions(AppointmentStatus $from, AppointmentStatus $to): void
    {
        $this->assertTrue($from->canTransitionTo($to));
        $this->assertContains($to, $from->allowedTransitions());
    }

    #[DataProvider('forbiddenTransitionProvider')]
    public function test_rejects_invalid_transitions(AppointmentStatus $from, AppointmentStatus $to): void
    {
        $this->assertFalse($from->canTransitionTo($to));
        $this->assertNotContains($to, $from->allowedTransitions());
    }

    public function test_final_statuses_have_no_transitions(): void
    {
        $this->assertTrue(AppointmentStatus::Completed->isFinal());
        $this->assertTrue(AppointmentStatus::Cancelled->isFinal());
        $this->assertTrue(AppointmentStatus::NoShow->isFinal());
        $this->assertFalse(AppointmentStatus::Scheduled->isFinal());
        $this->assertFalse(AppointmentStatus::Confirmed->isFinal());
    }

    public function test_only_active_statuses_block_time_slots(): void
    {
        $this->assertTrue(AppointmentStatus::Scheduled->blocksTimeSlot());
        $this->assertTrue(AppointmentStatus::Confirmed->blocksTimeSlot());
        $this->assertFalse(AppointmentStatus::Completed->blocksTimeSlot());
        $this->assertFalse(AppointmentStatus::Cancelled->blocksTimeSlot());
        $this->assertFalse(AppointmentStatus::NoShow->blocksTimeSlot());
    }

    public function test_only_active_appointments_can_be_rescheduled(): void
    {
        $this->assertTrue(AppointmentStatus::Scheduled->canBeRescheduled());
        $this->assertTrue(AppointmentStatus::Confirmed->canBeRescheduled());
        $this->assertFalse(AppointmentStatus::Completed->canBeRescheduled());
        $this->assertFalse(AppointmentStatus::Cancelled->canBeRescheduled());
        $this->assertFalse(AppointmentStatus::NoShow->canBeRescheduled());
    }

    public function test_slot_blocking_returns_scheduled_and_confirmed(): void
    {
        $this->assertSame(
            [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed],
            AppointmentStatus::slotBlocking(),
        );
    }

    public function test_every_status_has_a_label(): void
    {
        $this->assertSame('Scheduled', AppointmentStatus::Scheduled->label());
        $this->assertSame('Confirmed', AppointmentStatus::Confirmed->label());
        $this->assertSame('Completed', AppointmentStatus::Completed->label());
        $this->assertSame('Cancelled', AppointmentStatus::Cancelled->label());
        $this->assertSame('No-show', AppointmentStatus::NoShow->label());
    }

    public function test_backing_values_are_stable(): void
    {
        $this->assertSame(
            ['scheduled', 'confirmed', 'completed', 'cancelled', 'no_show'],
            array_map(static fn (AppointmentStatus $status): string => $status->value, AppointmentStatus::cases()),
        );
    }
}
