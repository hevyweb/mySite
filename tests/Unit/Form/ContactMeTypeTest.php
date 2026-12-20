<?php

namespace App\Tests\Unit\Form;

use App\Entity\Message;
use App\Form\ContactMeType;
use App\Form\ReCaptchaType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ContactMeTypeTest extends AbstractFormTypeTestCase
{
    /**
     * @return array<FormTypeInterface<mixed>>
     */
    #[\Override]
    protected function getTypes(): array
    {
        return [new ContactMeType($this->getTranslator()), new ReCaptchaType()];
    }

    public function testSubmitValidDataMapsMessage(): void
    {
        $message = new Message();
        $form = $this->factory->create(ContactMeType::class, $message);

        $form->submit($this->validData());

        $this->assertTrue($form->isSynchronized());
        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertSame('John Doe', $message->getName());
        $this->assertSame('john@example.com', $message->getEmail());
        $this->assertSame('Hello', $message->getSubject());
        $this->assertSame('Nice website!', $message->getMessage());
    }

    public function testSubjectIsOptional(): void
    {
        $form = $this->factory->create(ContactMeType::class, new Message());

        $form->submit(['subject' => ''] + $this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
    }

    /**
     * @param array<string, string> $data
     */
    #[DataProvider('invalidDataProvider')]
    public function testSubmitInvalidData(array $data, string $field): void
    {
        $form = $this->factory->create(ContactMeType::class, new Message());

        $form->submit($data + $this->validData());

        $this->assertFalse($form->isValid());
        $this->assertArrayHasKey($field, $this->getErrorMessages($form));
    }

    public static function invalidDataProvider(): \Generator
    {
        yield 'blank name' => [['name' => ''], 'name'];
        yield 'too long name' => [['name' => str_repeat('a', 65)], 'name'];
        yield 'blank email' => [['email' => ''], 'email'];
        yield 'too long email' => [['email' => str_repeat('a', 117).'@example.com'], 'email'];
        yield 'too long subject' => [['subject' => str_repeat('a', 256)], 'subject'];
        yield 'blank message' => [['message' => ''], 'message'];
        yield 'blank recaptcha' => [['recaptcha' => ''], 'recaptcha'];
    }

    public function testFailedReCaptchaAddsErrorAndDoesNotMapIt(): void
    {
        $this->reCaptchaSucceeds = false;
        $message = new Message();
        $form = $this->factory->create(ContactMeType::class, $message);

        $form->submit($this->validData());

        $this->assertFalse($form->isValid());
        $this->assertSame(['recaptcha' => ['Captcha validation error.']], $this->getErrorMessages($form));
        $this->assertFalse($form->get('recaptcha')->getConfig()->getMapped());
    }

    public function testReCaptchaFieldIsHidden(): void
    {
        $view = $this->factory->create(ContactMeType::class, new Message())->createView();

        $this->assertSame('display: none', $view['recaptcha']->vars['attr']['style']);
        $this->assertContains('recaptcha', $view['recaptcha']->vars['block_prefixes']);
    }

    public function testConfigureOptionsEnablesCsrfProtection(): void
    {
        $resolver = new OptionsResolver();
        (new ContactMeType($this->getTranslator()))->configureOptions($resolver);

        $this->assertSame([
            'data_class' => Message::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => 'message',
            'csrf_message' => 'Invalid CSRF token.',
        ], $resolver->resolve());
    }

    /**
     * @return array<string, string>
     */
    private function validData(): array
    {
        return [
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'subject' => 'Hello',
            'message' => 'Nice website!',
            'recaptcha' => 'token',
        ];
    }
}
