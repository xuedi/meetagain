<?php declare(strict_types=1);

namespace Module\Proposal\Tests\Functional\Change;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Module\Proposal\Contract\Change\ChangeInterface;
use Module\Proposal\Contract\Change\FieldChange;
use Module\Proposal\Contract\Status;
use Module\Proposal\Internal\Change\ChangeService;
use Module\Proposal\Internal\Change\FieldBallotService;
use Module\Proposal\Internal\ChangeException;
use Module\Proposal\Internal\Entity\Change;
use Module\Proposal\Tests\Stub\Change\SoleTarget;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Tests\Module\Members;

final class SoleReviewerTest extends WebTestCase
{
    private const string PAGE = '/en/review/proposals/' . SoleTarget::TYPE . '/7';

    private KernelBrowser $client;
    private User $reviewer;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->reviewer = $this->member('Reviewer');
        $this->target()->reviewerIds = [(int) $this->reviewer->getId()];
    }

    public function testAProposerSeesOnlyTheirOwnProposals(): void
    {
        // Arrange
        $first = $this->member('First');
        $this->propose($first, 'First Name');
        $this->propose($this->member('Second'), 'Second Name');

        // Act
        $this->client->loginUser($first);
        $proposer = $this->client->request('GET', self::PAGE)->text();
        $this->client->loginUser($this->reviewer);
        $reviewer = $this->client->request('GET', self::PAGE)->text();

        // Assert
        self::assertStringContainsString('First Name', $proposer);
        self::assertStringNotContainsString('Second Name', $proposer);
        self::assertStringContainsString('First Name', $reviewer);
        self::assertStringContainsString('Second Name', $reviewer);
    }

    public function testNoFieldGoesToABallot(): void
    {
        // Arrange
        $this->propose($this->member('First'), 'First Name');
        $this->propose($this->member('Second'), 'Second Name');
        $this->client->loginUser($this->reviewer);
        $page = $this->client->request('GET', self::PAGE);

        // Assert
        $this->expectException(ChangeException::class);
        self::assertCount(0, $page->filter('form[action$="/ballot"]'));

        // Act
        $this->service(FieldBallotService::class)->open(SoleTarget::TYPE, 7, 'name', $this->reviewer);
    }

    public function testAProposalApprovedAsAWholeArrivesInOneCall(): void
    {
        // Arrange
        $id = $this->propose($this->member('First'), 'First Name');
        $stored = $this->service(EntityManagerInterface::class)->find(Change::class, $id);
        self::assertInstanceOf(Change::class, $stored);

        // Act
        $this->service(ChangeService::class)->approveAll($stored, $this->reviewer);

        // Assert
        self::assertSame([['targetId' => 7, 'values' => ['name' => 'First Name', 'street' => 'Main 2']]], $this->target()->joint);
        self::assertSame([], $this->target()->applied);
        self::assertSame(Status::Approved, $this->service(ChangeInterface::class)->find($id)?->status);
    }

    private function propose(User $proposer, string $name): int
    {
        $id = $this->service(ChangeInterface::class)->propose(SoleTarget::TYPE, 7, (int) $proposer->getId(), [
            new FieldChange('name', 'Cafe', $name),
            new FieldChange('street', 'Main 1', 'Main 2'),
        ]);
        self::assertNotNull($id);

        return $id;
    }

    private function member(string $name): User
    {
        return new Members($this->service(EntityManagerInterface::class))->member($name);
    }

    private function target(): SoleTarget
    {
        return $this->service(SoleTarget::class);
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
