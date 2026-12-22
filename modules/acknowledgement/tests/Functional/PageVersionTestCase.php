<?php declare(strict_types=1);

namespace Module\Acknowledgement\Tests\Functional;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Module\Acknowledgement\Internal\Checksums;
use Module\Acknowledgement\Internal\Entity\Page;
use Module\Acknowledgement\Internal\Entity\Version;
use Module\Acknowledgement\Internal\Repository\PageRepository;
use Module\Acknowledgement\Internal\Watchlist;
use Module\Acknowledgement\Tests\Stub\PageSource;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Tests\Module\Members;

abstract class PageVersionTestCase extends WebTestCase
{
    protected const string BASE = '/en/admin/logs/page-versions';

    protected KernelBrowser $client;
    protected User $admin;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->admin = $this->members()->admin('Admin');
    }

    protected function watched(): Page
    {
        self::assertTrue($this->service(Watchlist::class)->watch(PageSource::PAGE, $this->admin));
        $page = $this->service(PageRepository::class)->findByCmsId(PageSource::PAGE);
        self::assertNotNull($page);

        return $page;
    }

    /**
     * @param array<string, list<string>> $texts
     */
    protected function approve(Page $page, array $texts, bool $consentRequired = false, bool $showDiff = false, bool $mandatory = false): Version
    {
        $source = $this->service(PageSource::class);
        $source->publish($texts);
        $content = $source->content(PageSource::PAGE);
        self::assertNotNull($content);
        $checksum = $this->service(Checksums::class)->ofPage($content);
        $version = $this->service(Watchlist::class)->approve($page, $checksum, $consentRequired, $showDiff, $this->admin, $mandatory);
        self::assertNotNull($version);

        return $version;
    }

    protected function member(string $name, string $locale = 'en', string $registeredAt = '-1 month'): User
    {
        $member = $this->members()->member($name);
        $member->setLocale($locale)->setCreatedAt(new DateTimeImmutable($registeredAt));
        $this->em()->flush();

        return $member;
    }

    protected function members(): Members
    {
        return new Members($this->em());
    }

    protected function em(): EntityManagerInterface
    {
        return $this->service(EntityManagerInterface::class);
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    protected function service(string $class): object
    {
        return self::getContainer()->get($class);
    }
}
