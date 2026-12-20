<?php

namespace App\Tests\Unit\Form\User;

use App\Entity\User;
use App\Form\ReCaptchaType;
use App\Form\User\RegistrationType;
use App\Tests\Unit\Form\AbstractFormTypeTestCase;
use App\Type\Gender;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class RegistrationTypeTest extends AbstractFormTypeTestCase
{
    /**
     * @return array<FormTypeInterface<mixed>>
     */
    #[\Override]
    protected function getTypes(): array
    {
        return [new RegistrationType($this->getTranslator(), 'dd.MM.yyyy'), new ReCaptchaType()];
    }

    public function testSubmitValidDataMapsUser(): void
    {
        $user = new User();
        $form = $this->factory->create(RegistrationType::class, $user);

        $form->submit($this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertSame('new_user-1', $user->getUsername());
        $this->assertSame('new@example.com', $user->getEmail());
        $this->assertSame('John', $user->getFirstName());
        $this->assertSame('Doe', $user->getLastName());
        $this->assertSame(Gender::FEMALE, $user->getSex());
        $this->assertSame('1990-05-17', $user->getBirthday()?->format('Y-m-d'));
        $this->assertSame('secret-password', $form->get('password')->getData());
    }

    public function testPasswordAndReCaptchaAreNotMapped(): void
    {
        $form = $this->factory->create(RegistrationType::class, new User());

        $this->assertFalse($form->get('password')->getConfig()->getMapped());
        $this->assertFalse($form->get('recaptcha')->getConfig()->getMapped());
    }

    public function testOptionalFieldsCanBeEmpty(): void
    {
        $form = $this->factory->create(RegistrationType::class, new User());

        $form->submit(['birthday' => '', 'sex' => ''] + $this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidDataProvider')]
    public function testSubmitInvalidData(array $data, string $field): void
    {
        $form = $this->factory->create(RegistrationType::class, new User());

        $form->submit($data + $this->validData());

        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, $field);
    }

    public static function invalidDataProvider(): \Generator
    {
        yield 'blank username' => [['username' => ''], 'username'];
        yield 'too short username' => [['username' => 'ab'], 'username'];
        yield 'too long username' => [['username' => str_repeat('a', 33)], 'username'];
        yield 'username with spaces' => [['username' => 'john doe'], 'username'];
        yield 'username with special chars' => [['username' => 'john<script>'], 'username'];
        yield 'blank email' => [['email' => ''], 'email'];
        yield 'invalid email' => [['email' => 'not-an-email'], 'email'];
        yield 'too long email' => [['email' => str_repeat('a', 53).'@example.com'], 'email'];
        yield 'blank password' => [['password' => ['first' => '', 'second' => '']], 'password'];
        yield 'too short password' => [['password' => ['first' => 'short', 'second' => 'short']], 'password'];
        yield 'too long password' => [['password' => ['first' => str_repeat('a', 33), 'second' => str_repeat('a', 33)]], 'password'];
        yield 'passwords do not match' => [['password' => ['first' => 'secret-password', 'second' => 'other-password']], 'password'];
        yield 'blank first name' => [['firstName' => ''], 'firstName'];
        yield 'too short first name' => [['firstName' => 'J'], 'firstName'];
        yield 'too long last name' => [['lastName' => str_repeat('a', 33)], 'lastName'];
        yield 'invalid birthday format' => [['birthday' => '1990-05-17'], 'birthday'];
        yield 'too young' => [['birthday' => (new \DateTime('-6 years'))->format('d.m.Y')], 'birthday'];
        yield 'too old' => [['birthday' => (new \DateTime('-101 years'))->format('d.m.Y')], 'birthday'];
        yield 'unknown sex' => [['sex' => '3'], 'sex'];
        yield 'blank recaptcha' => [['recaptcha' => ''], 'recaptcha'];
    }

    public function testFailedReCaptchaIsReported(): void
    {
        $this->reCaptchaSucceeds = false;
        $form = $this->factory->create(RegistrationType::class, new User());

        $form->submit($this->validData());

        $this->assertSame(['recaptcha' => ['Captcha validation error.']], $this->getErrorMessages($form));
    }

    public function testBirthdayUsesConfiguredDateFormat(): void
    {
        $birthday = $this->factory->create(RegistrationType::class, new User())->get('birthday')->getConfig();

        $this->assertSame('dd.MM.yyyy', $birthday->getOption('format'));
        $this->assertSame('dd.MM.yyyy', $birthday->getOption('attr')['placeholder']);
        $this->assertSame('single_text', $birthday->getOption('widget'));
        $this->assertFalse($birthday->getOption('html5'));
    }

    public function testConfigureOptionsEnablesCsrfProtection(): void
    {
        $resolver = new OptionsResolver();
        (new RegistrationType($this->getTranslator(), 'dd.MM.yyyy'))->configureOptions($resolver);

        $this->assertSame([
            'data_class' => User::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_csrf_token',
            'csrf_token_id' => 'registration',
        ], $resolver->resolve());
    }

    /**
     * @return array<string, mixed>
     */
    private function validData(): array
    {
        return [
            'username' => 'new_user-1',
            'email' => 'new@example.com',
            'password' => ['first' => 'secret-password', 'second' => 'secret-password'],
            'firstName' => 'John',
            'lastName' => 'Doe',
            'birthday' => '17.05.1990',
            'sex' => (string) Gender::FEMALE,
            'recaptcha' => 'token',
        ];
    }
}
