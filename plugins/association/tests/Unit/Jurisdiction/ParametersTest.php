<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Jurisdiction;

use PHPUnit\Framework\TestCase;
use Plugin\Association\Jurisdiction\InvitationChannel;
use Plugin\Association\Jurisdiction\Parameters;
use Plugin\Association\Jurisdiction\Representation;

class ParametersTest extends TestCase
{
    public function testAVersionStoredBeforeTheAssemblyRulesReadsTheDefaults(): void
    {
        // Arrange
        $defaults = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, 21, InvitationChannel::Written, false, true);
        $stored = new Parameters(3, true, 7, 1, Representation::Joint, 3, true)->toArray();
        unset($stored['assembly_notice_days'], $stored['invitation_channel'], $stored['hybrid_allowed'], $stored['virtual_allowed']);

        // Act
        $parameters = Parameters::fromArray($stored, $defaults);

        // Assert
        static::assertSame([21, InvitationChannel::Written, false, true, 3], [
            $parameters->assemblyNoticeDays,
            $parameters->invitationChannel,
            $parameters->hybridAllowed,
            $parameters->virtualAllowed,
            $parameters->noticeMonths,
        ]);
    }

    public function testANoticePeriodStoredAsUnsetStaysUnsetAgainstADefault(): void
    {
        // Arrange
        $defaults = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, 21);
        $stored = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, null)->toArray();

        // Act
        $parameters = Parameters::fromArray($stored, $defaults);

        // Assert
        static::assertNull($parameters->assemblyNoticeDays);
    }

    public function testANegativeAssemblyNoticePeriodIsRefused(): void
    {
        // Arrange
        $parameters = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, -1);

        // Act
        $violations = $parameters->violations();

        // Assert
        static::assertSame(
            ['association_admin_bylaws.violation_assembly_notice_negative'],
            array_map(static fn($violation): string => $violation->getMessage(), $violations),
        );
    }

    public function testAVersionStoredBeforeTheMotionRulesReadsTheDefaults(): void
    {
        // Arrange
        $defaults = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, motionDeadlineDays: 7, urgentMotionsAllowed: true);
        $stored = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, 14)->toArray();
        unset($stored['motion_deadline_days'], $stored['urgent_motions_allowed']);

        // Act
        $parameters = Parameters::fromArray($stored, $defaults);

        // Assert
        static::assertSame([7, true, 14], [$parameters->motionDeadlineDays, $parameters->urgentMotionsAllowed, $parameters->assemblyNoticeDays]);
    }

    public function testAMotionDeadlineStoredAsUnsetStaysUnsetAgainstADefault(): void
    {
        // Arrange
        $defaults = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, motionDeadlineDays: 7);
        $stored = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, motionDeadlineDays: null, urgentMotionsAllowed: true)->toArray();

        // Act
        $parameters = Parameters::fromArray($stored, $defaults);

        // Assert
        static::assertSame([null, true], [$parameters->motionDeadlineDays, $parameters->urgentMotionsAllowed]);
    }

    public function testANegativeMotionDeadlineIsRefused(): void
    {
        // Arrange
        $parameters = new Parameters(0, false, 1, 1, Representation::Majority, 2, false, motionDeadlineDays: -1);

        // Act
        $violations = $parameters->violations();

        // Assert
        static::assertSame(
            ['association_admin_bylaws.violation_motion_deadline_negative'],
            array_map(static fn($violation): string => $violation->getMessage(), $violations),
        );
    }
}
