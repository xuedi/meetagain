<?php declare(strict_types=1);

namespace Tests\Unit\Form;

use App\Form\SupportRequestType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

final class SupportRequestTypeTest extends TestCase
{
    /**
     * @return iterable<string, array{0: bool}>
     */
    public static function choiceProvider(): iterable
    {
        yield 'the sender picks the audience when nothing fixes it' => [true];
        yield 'a fixed audience leaves no field to pick it' => [false];
    }

    #[DataProvider('choiceProvider')]
    public function testTheAudienceFieldFollowsTheOption(bool $audienceChoice): void
    {
        // Arrange
        $factory = Forms::createFormFactoryBuilder()->addExtension(new ValidatorExtension(Validation::createValidator()))->getFormFactory();

        // Act
        $form = $factory->create(SupportRequestType::class, null, ['guest' => false, 'audience_choice' => $audienceChoice]);

        // Assert
        static::assertSame($audienceChoice, $form->has('audience'));
        static::assertTrue($form->has('message'));
    }
}
