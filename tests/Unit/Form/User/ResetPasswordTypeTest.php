<?php

namespace App\Tests\Unit\Form\User;

use App\Form\User\ResetPasswordType;
use App\Tests\Unit\Form\AbstractFormTypeTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\FormTypeInterface;

class ResetPasswordTypeTest extends AbstractFormTypeTestCase
{
    /**
     * @return array<FormTypeInterface<mixed>>
     */
    #[\Override]
    protected function getTypes(): array
    {
        return [new ResetPasswordType($this->getTranslator())];
    }

    public function testSubmitMatchingPasswords(): void
    {
        $form = $this->factory->create(ResetPasswordType::class);

        $form->submit(['newPassword' => ['first' => 'new-password', 'second' => 'new-password']]);

        $this->assertTrue($form->isValid());
        $this->assertSame(['newPassword' => 'new-password'], $form->getData());
    }

    /**
     * @param array{first: string, second: string} $newPassword
     */
    #[DataProvider('invalidPasswordDataProvider')]
    public function testSubmitInvalidPassword(array $newPassword, string $expectedMessage): void
    {
        $form = $this->factory->create(ResetPasswordType::class);

        $form->submit(['newPassword' => $newPassword]);

        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, 'newPassword');
        $this->assertStringContainsString($expectedMessage, (string) $form->getErrors(true));
    }

    public static function invalidPasswordDataProvider(): \Generator
    {
        yield 'blank' => [['first' => '', 'second' => ''], 'This value should not be blank.'];
        yield 'too long' => [['first' => str_repeat('a', 33), 'second' => str_repeat('a', 33)], 'This value is too long.'];
        yield 'mismatch' => [['first' => 'new-password', 'second' => 'other-password'], 'The password fields must match.'];
    }

    public function testPasswordFieldsAreRenderedAsPasswordInputs(): void
    {
        $view = $this->factory->create(ResetPasswordType::class)->createView();

        $this->assertContains('password', $view['newPassword']['first']->vars['block_prefixes']);
        $this->assertContains('password', $view['newPassword']['second']->vars['block_prefixes']);
        $this->assertSame('new-password', $view['newPassword']['second']->vars['attr']['autocomplete']);
    }
}
