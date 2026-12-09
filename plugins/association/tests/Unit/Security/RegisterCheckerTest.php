<?php declare(strict_types=1);

namespace Plugin\Association\Tests\Unit\Security;

use App\Entity\User;
use App\Publisher\PluginSettings\Resolver;
use App\Security\Permission\Context;
use App\Service\Config\PluginService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plugin\Association\Entity\OfficeAccess;
use Plugin\Association\Entity\Organization;
use Plugin\Association\Kernel;
use Plugin\Association\Security\RegisterChecker;
use Plugin\Association\Service\OfficeService;
use Plugin\Association\Service\OrganizationService;
use Symfony\Bundle\SecurityBundle\Security;

class RegisterCheckerTest extends TestCase
{
    /** @return iterable<string, array{bool, ?OfficeAccess, ?OfficeAccess, bool, array{bool, bool, bool, bool}}> */
    public static function matrixProvider(): iterable
    {
        yield 'admin' => [true, null, null, false, [true, true, true, true]];
        yield 'treasurer' => [false, OfficeAccess::Manage, OfficeAccess::Manage, false, [true, true, true, true]];
        yield 'auditor' => [false, OfficeAccess::Read, OfficeAccess::Read, false, [false, true, false, true]];
        yield 'register-only manager' => [false, OfficeAccess::Manage, OfficeAccess::None, false, [true, true, false, false]];
        yield 'organiser without an office' => [false, null, null, true, [true, true, false, false]];
    }

    /**
     * @param array{bool, bool, bool, bool} $expected register, register read, finance, finance read
     */
    #[DataProvider('matrixProvider')]
    public function testFinanceAccessComesOnlyFromAnOffice(bool $admin, ?OfficeAccess $register, ?OfficeAccess $finance, bool $organiser, array $expected): void
    {
        // Arrange
        $checker = $this->checker($register, $finance, $organiser);
        $context = new Context(new User(), null, $admin);

        // Act
        $votes = array_map(static fn(string $attribute): ?bool => $checker->vote($attribute, $context), [
            RegisterChecker::ATTRIBUTE,
            RegisterChecker::READ_ATTRIBUTE,
            RegisterChecker::FINANCE_ATTRIBUTE,
            RegisterChecker::FINANCE_READ_ATTRIBUTE,
        ]);

        // Assert
        static::assertSame($expected, $votes);
    }

    public function testNothingIsGrantedWhileThePluginIsOff(): void
    {
        // Arrange
        $plugins = $this->createStub(PluginService::class);
        $plugins->method('getActiveList')->willReturn([]);
        $checker = new RegisterChecker(
            $this->createStub(Security::class),
            $this->createStub(Resolver::class),
            $plugins,
            $this->createStub(OrganizationService::class),
            $this->createStub(OfficeService::class),
        );

        // Act
        $vote = $checker->vote(RegisterChecker::FINANCE_READ_ATTRIBUTE, new Context(new User(), null, true));

        // Assert
        static::assertFalse($vote);
    }

    private function checker(?OfficeAccess $register, ?OfficeAccess $finance, bool $organiser): RegisterChecker
    {
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn($organiser);
        $resolver = $this->createStub(Resolver::class);
        $resolver->method('resolveScopeId')->willReturn('7');
        $plugins = $this->createStub(PluginService::class);
        $plugins->method('getActiveList')->willReturn([Kernel::KEY]);
        $organizations = $this->createStub(OrganizationService::class);
        $organizations->method('current')->willReturn(new Organization('7', new DateTimeImmutable('2020-01-01')));
        $offices = $this->createStub(OfficeService::class);
        $offices->method('accessOf')->willReturn($register);
        $offices->method('financeAccessOf')->willReturn($finance);
        $offices->method('hasLinkedManager')->willReturn(false);

        return new RegisterChecker($security, $resolver, $plugins, $organizations, $offices);
    }
}
