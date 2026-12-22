<?php declare(strict_types=1);

namespace Tests\Unit\Service\Member;

use App\Entity\User;
use App\Enum\UserRole;
use App\Service\Member\Restriction;
use App\Service\Member\RestrictionProviderInterface;
use App\Service\Member\Restrictions;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Stubs\UserStub;

final class RestrictionsTest extends TestCase
{
    public function testEveryProvidersRestrictionsAreListed(): void
    {
        // Arrange
        $subject = new Restrictions([$this->provider('a', false), $this->provider('b', true)]);

        // Act
        $restrictions = $subject->of($this->member(UserRole::User));

        // Assert
        self::assertSame(['a', 'b'], array_column($restrictions, 'id'));
        self::assertTrue($subject->areInForce($this->member(UserRole::User)));
    }

    public function testARestrictionElsewhereClosesNothingHere(): void
    {
        // Arrange
        $subject = new Restrictions([$this->provider('a', false)]);

        // Act + Assert
        self::assertFalse($subject->areInForce($this->member(UserRole::User)));
    }

    public function testAnAdminIsNeverRestricted(): void
    {
        // Arrange
        $subject = new Restrictions([$this->provider('a', true)]);

        // Act + Assert
        self::assertSame([], $subject->of($this->member(UserRole::Admin)));
        self::assertFalse($subject->areInForce($this->member(UserRole::Admin)));
    }

    private function member(UserRole $role): User
    {
        return new UserStub()
            ->setId(1)
            ->setRole($role);
    }

    private function provider(string $id, bool $isInForce): RestrictionProviderInterface
    {
        $provider = $this->createStub(RestrictionProviderInterface::class);
        $provider->method('getRestrictions')->willReturn([new Restriction($id, 'label', $isInForce)]);

        return $provider;
    }
}
