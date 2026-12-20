<?php

namespace App\Tests\Unit\Form\User;

use App\Entity\User;
use App\Form\ConstraintValidator\CurrentPasswordValidator;
use App\Form\User\UserPasswordsType;
use App\Tests\Unit\Form\AbstractFormTypeTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserPasswordsTypeTest extends AbstractFormTypeTestCase
{
    private User $user;

    #[\Override]
    protected function setUp(): void
    {
        $this->user = new User();
        parent::setUp();
    }

    /**
     * @return array<FormTypeInterface<mixed>>
     */
    #[\Override]
    protected function getTypes(): array
    {
        return [new UserPasswordsType($this->getTranslator())];
    }

    #[\Override]
    protected function getConstraintValidators(): array
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);

        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('isPasswordValid')->willReturnCallback(
            fn (User $user, string $password) => $user === $this->user && 'current-password' === $password
        );

        return [CurrentPasswordValidator::class => new CurrentPasswordValidator($security, $hasher)];
    }

    public function testSubmitValidPasswords(): void
    {
        $form = $this->factory->create(UserPasswordsType::class);

        $form->submit($this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertSame('new-password', $form->get('newPassword')->getData());
        $this->assertFalse($form->get('currentPassword')->getConfig()->getMapped());
    }

    public function testWrongCurrentPasswordIsRejected(): void
    {
        $form = $this->factory->create(UserPasswordsType::class);

        $form->submit(['currentPassword' => 'wrong-password'] + $this->validData());

        $this->assertSame(['currentPassword' => ['Current password is incorrect.']], $this->getErrorMessages($form));
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidDataProvider')]
    public function testSubmitInvalidData(array $data, string $field, string $expectedMessage): void
    {
        $form = $this->factory->create(UserPasswordsType::class);

        $form->submit($data + $this->validData());

        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, $field);
        $this->assertStringContainsString($expectedMessage, (string) $form->getErrors(true));
    }

    public static function invalidDataProvider(): \Generator
    {
        yield 'blank current password' => [['currentPassword' => ''], 'currentPassword', 'This value should not be blank.'];
        yield 'too long current password' => [['currentPassword' => str_repeat('a', 33)], 'currentPassword', 'This value is too long.'];
        yield 'blank new password' => [['newPassword' => ['first' => '', 'second' => '']], 'newPassword', 'This value should not be blank.'];
        yield 'too long new password' => [['newPassword' => ['first' => str_repeat('a', 33), 'second' => str_repeat('a', 33)]], 'newPassword', 'This value is too long.'];
        yield 'new passwords do not match' => [['newPassword' => ['first' => 'new-password', 'second' => 'other']], 'newPassword', 'The password fields must match.'];
    }

    public function testCurrentPasswordIsCheckedOnlyAfterBasicConstraintsPass(): void
    {
        $form = $this->factory->create(UserPasswordsType::class);

        $form->submit(['currentPassword' => ''] + $this->validData());

        $this->assertSame(['currentPassword' => ['This value should not be blank.']], $this->getErrorMessages($form));
    }

    /**
     * @return array<string, mixed>
     */
    private function validData(): array
    {
        return [
            'currentPassword' => 'current-password',
            'newPassword' => ['first' => 'new-password', 'second' => 'new-password'],
        ];
    }
}
