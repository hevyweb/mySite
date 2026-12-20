<?php

namespace App\Tests\Unit\Form\User;

use App\Form\User\RecoverPasswordType;
use App\Tests\Unit\Form\AbstractFormTypeTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class RecoverPasswordTypeTest extends AbstractFormTypeTestCase
{
    /**
     * @return array<FormTypeInterface<mixed>>
     */
    #[\Override]
    protected function getTypes(): array
    {
        return [new RecoverPasswordType($this->getTranslator())];
    }

    public function testSubmitValidEmail(): void
    {
        $form = $this->factory->create(RecoverPasswordType::class);

        $form->submit(['email' => 'user@example.com']);

        $this->assertTrue($form->isValid());
        $this->assertSame(['email' => 'user@example.com'], $form->getData());
    }

    #[DataProvider('invalidEmailDataProvider')]
    public function testSubmitInvalidEmail(string $email): void
    {
        $form = $this->factory->create(RecoverPasswordType::class);

        $form->submit(['email' => $email]);

        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, 'email');
    }

    public static function invalidEmailDataProvider(): \Generator
    {
        yield 'blank' => [''];
        yield 'invalid' => ['not-an-email'];
        yield 'too long' => [str_repeat('a', 53).'@example.com'];
    }

    public function testConfigureOptionsEnablesCsrfProtection(): void
    {
        $resolver = new OptionsResolver();
        $result = (new RecoverPasswordType($this->getTranslator()))->configureOptions($resolver);

        $this->assertSame($resolver, $result);
        $this->assertSame([
            'csrf_protection' => true,
            'csrf_field_name' => '_csrf_token',
            'csrf_token_id' => 'recover_password',
        ], $resolver->resolve());
    }
}
