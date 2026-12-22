<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Functional;

use Module\Acknowledgement\Contract\AcknowledgementsInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ContainerTest extends KernelTestCase
{
    public function testTheContractResolvesWithoutAnyPlugin(): void
    {
        // Arrange
        self::bootKernel();

        // Act
        $service = self::getContainer()->get(AcknowledgementsInterface::class);

        // Assert
        self::assertInstanceOf(AcknowledgementsInterface::class, $service);
    }
}
