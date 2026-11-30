<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Service;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Emails\Invitation as InvitationMail;
use Plugin\Association\Entity\Invitation;
use Plugin\Association\Entity\Member;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Repository\ClaimRepository;
use Plugin\Association\Repository\InvitationRepository;
use Plugin\Association\Service\InvitationService;
use Plugin\Association\Service\OrganizationService;
use Plugin\Association\Service\RegisterService;
use ReflectionProperty;
use Symfony\Component\Clock\MockClock;

class InvitationServiceTest extends TestCase
{
    private const string NOW = '2026-11-30 12:00';

    private Organization $organization;

    protected function setUp(): void
    {
        $this->organization = new Organization('7', new DateTimeImmutable('2020-01-01'));
        new ReflectionProperty(Organization::class, 'id')->setValue($this->organization, 1);
    }

    public function testOnlyTheHashOfTheMailedTokenIsStored(): void
    {
        // Arrange
        $member = $this->member('erika@example.org');
        $stored = null;
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager
            ->method('persist')
            ->willReturnCallback(static function (object $entity) use (&$stored): void {
                $stored = $entity;
            });
        $mailed = null;
        $mail = $this->createStub(InvitationMail::class);
        $mail->method('send')->willReturnCallback(static function (array $context) use (&$mailed): int {
            $mailed = $context['token'];

            return 1;
        });
        $service = $this->service($this->createStub(InvitationRepository::class), $entityManager, $mail);

        // Act
        $sent = $service->send($member, null, 'de');

        // Assert
        static::assertTrue($sent);
        static::assertInstanceOf(Invitation::class, $stored);
        static::assertIsString($mailed);
        static::assertMatchesRegularExpression('/^' . InvitationService::TOKEN_PATTERN . '$/', $mailed);
        static::assertSame(hash('sha256', $mailed), $stored->getTokenHash());
        static::assertNotSame($mailed, $stored->getTokenHash());
    }

    public function testAMemberWithoutAnAddressOrWithAnAccountIsNotInvited(): void
    {
        // Arrange
        $service = $this->service($this->createStub(InvitationRepository::class));
        $linked = $this->member('kim@example.org');
        $linked->setUser(new User());

        // Act
        $mayInvite = [$service->mayInvite($this->member(null)), $service->mayInvite($this->member('  ')), $service->mayInvite($linked)];

        // Assert
        static::assertSame([false, false, false], $mayInvite);
    }

    public function testATokenResolvesOnlyWhileItsInvitationIsUsable(): void
    {
        // Arrange
        $valid = new Invitation($this->member('a@example.org'), 'hash', null, new DateTimeImmutable('2026-11-29'));
        $expired = new Invitation($this->member('b@example.org'), 'hash', null, new DateTimeImmutable('2026-10-01'));
        $elsewhere = new Invitation(
            $this->member('c@example.org', new Organization('8', new DateTimeImmutable('2020-01-01'))),
            'hash',
            null,
            new DateTimeImmutable('2026-11-29'),
        );
        $token = str_repeat('a', 64);

        // Act
        $resolved = [
            $this->resolving($valid)->resolve($token),
            $this->resolving($expired)->resolve($token),
            $this->resolving($elsewhere)->resolve($token),
            $this->resolving($valid)->resolve('not-a-token'),
        ];

        // Assert
        static::assertSame([$valid, null, null, null], $resolved);
    }

    private function resolving(Invitation $invitation): InvitationService
    {
        $invitations = $this->createStub(InvitationRepository::class);
        $invitations->method('findOneByTokenHash')->willReturn($invitation);

        return $this->service($invitations);
    }

    private function service(InvitationRepository $invitations, ?EntityManagerInterface $entityManager = null, ?InvitationMail $mail = null): InvitationService
    {
        $register = $this->createStub(RegisterService::class);
        $register->method('today')->willReturn(new DateTimeImmutable('2026-11-30'));
        $organizations = $this->createStub(OrganizationService::class);
        $organizations->method('current')->willReturn($this->organization);

        return new InvitationService(
            $invitations,
            $this->createStub(ClaimRepository::class),
            $register,
            $organizations,
            $mail ?? $this->createStub(InvitationMail::class),
            $entityManager ?? $this->createStub(EntityManagerInterface::class),
            new MockClock(self::NOW),
        );
    }

    private function member(?string $email, ?Organization $organization = null): Member
    {
        $member = new Member($organization ?? $this->organization, 3, new DateTimeImmutable('2024-01-01'));
        new ReflectionProperty(Member::class, 'id')->setValue($member, 11);
        $member->setEmail($email);

        return $member;
    }
}
