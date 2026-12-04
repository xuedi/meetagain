<?php declare(strict_types=1);

namespace Tests\Unit\Form;

use App\Entity\User;
use App\Form\ChangePassword;
use App\Form\NewPasswordType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

final class PasswordMinimumTest extends TestCase
{
    #[DataProvider('passwordForms')]
    public function testAPasswordOneShorterThanTheMinimumIsRefused(string $type, string $field): void
    {
        // Arrange
        $form = $this->create($type);

        // Act
        $form->submit([$field => str_repeat('a', User::PASSWORD_MIN_LENGTH - 1)]);

        // Assert
        static::assertFalse($form->isValid());
        static::assertCount(1, $form->get($field)->getErrors());
    }

    #[DataProvider('passwordForms')]
    public function testAPasswordOfExactlyTheMinimumIsAccepted(string $type, string $field): void
    {
        // Arrange
        $form = $this->create($type);

        // Act
        $form->submit([$field => str_repeat('a', User::PASSWORD_MIN_LENGTH)]);

        // Assert
        static::assertCount(0, $form->get($field)->getErrors());
    }

    public static function passwordForms(): iterable
    {
        yield 'reset' => [NewPasswordType::class, 'password'];
        yield 'change' => [ChangePassword::class, 'newPassword'];
    }

    private function create(string $type): FormInterface
    {
        return Forms::createFormFactoryBuilder()->addExtension(new ValidatorExtension(Validation::createValidator()))->getFormFactory()->create($type);
    }
}
