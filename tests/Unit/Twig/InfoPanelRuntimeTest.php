<?php declare(strict_types=1);

namespace Tests\Unit\Twig;

use App\Entity\User;
use App\Twig\InfoPanelRuntime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\Component\Translation\TranslatorBagInterface;

class InfoPanelRuntimeTest extends TestCase
{
    /**
     * @param array<string, string> $messages
     * @param list<array{title: ?string, paragraphs: list<string>, items: list<string>}> $expected
     */
    #[DataProvider('provideBoxCases')]
    public function testDiscoversBoxesFromTheSourceCatalogue(array $messages, array $expected): void
    {
        // Arrange
        $subject = new InfoPanelRuntime($this->createStub(Security::class), $this->translatorWith($messages));

        // Act
        $result = $subject->boxes('page.info');

        // Assert
        static::assertSame($expected, $result);
    }

    public static function provideBoxCases(): iterable
    {
        yield 'no keys means no boxes' => [[], []];
        yield 'title, paragraphs and list items' => [
            ['page.info_1_title' => 'T', 'page.info_1_p1' => 'A', 'page.info_1_p2' => 'B', 'page.info_1_li1' => 'C'],
            [['title' => 'page.info_1_title', 'paragraphs' => ['page.info_1_p1', 'page.info_1_p2'], 'items' => ['page.info_1_li1']]],
        ];
        yield 'a box without a title' => [
            ['page.info_1_p1' => 'A'],
            [['title' => null, 'paragraphs' => ['page.info_1_p1'], 'items' => []]],
        ];
        yield 'counting stops at the first missing box' => [
            ['page.info_1_p1' => 'A', 'page.info_2_title' => 'T', 'page.info_4_p1' => 'D'],
            [
                ['title' => null, 'paragraphs' => ['page.info_1_p1'], 'items' => []],
                ['title' => 'page.info_2_title', 'paragraphs' => [], 'items' => []],
            ],
        ];
        yield 'counting stops at the first missing paragraph' => [
            ['page.info_1_p1' => 'A', 'page.info_1_p3' => 'C'],
            [['title' => null, 'paragraphs' => ['page.info_1_p1'], 'items' => []]],
        ];
        yield 'a longer key with the same start is not a box' => [['page.info_extra_1_p1' => 'A'], []];
    }

    public function testGuestNeverHasHiddenBoxes(): void
    {
        // Arrange
        $securityStub = $this->createStub(Security::class);
        $securityStub->method('getUser')->willReturn(null);
        $subject = new InfoPanelRuntime($securityStub, $this->translatorWith([]));

        // Act
        $result = $subject->isHidden('page.info');

        // Assert
        static::assertFalse($result);
    }

    public function testMemberSeesTheKeysTheyHid(): void
    {
        // Arrange
        $user = new User()->setInfoPanelHidden('page.info', true);
        $securityStub = $this->createStub(Security::class);
        $securityStub->method('getUser')->willReturn($user);
        $subject = new InfoPanelRuntime($securityStub, $this->translatorWith([]));

        // Act
        $hidden = $subject->isHidden('page.info');
        $other = $subject->isHidden('page.other');

        // Assert
        static::assertTrue($hidden);
        static::assertFalse($other);
    }

    /** @param array<string, string> $messages */
    private function translatorWith(array $messages): TranslatorBagInterface
    {
        $translatorStub = $this->createStub(TranslatorBagInterface::class);
        $translatorStub->method('getCatalogue')->willReturn(new MessageCatalogue('en', ['messages' => $messages]));

        return $translatorStub;
    }
}
