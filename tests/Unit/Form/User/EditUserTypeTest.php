<?php

namespace App\Tests\Unit\Form\User;

use App\Entity\User;
use App\Form\User\EditUserType;
use App\Tests\Unit\Form\AbstractFormTypeTestCase;
use App\Type\Gender;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\FormTypeInterface;

class EditUserTypeTest extends AbstractFormTypeTestCase
{
    /**
     * @return array<FormTypeInterface<mixed>>
     */
    #[\Override]
    protected function getTypes(): array
    {
        return [new EditUserType($this->getTranslator())];
    }

    public function testSubmitValidDataUpdatesUser(): void
    {
        $user = $this->createUser();
        $form = $this->factory->create(EditUserType::class, $user);

        $form->submit($this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertSame('changed@example.com', $user->getEmail());
        $this->assertSame('Jane', $user->getFirstName());
        $this->assertSame('Smith', $user->getLastName());
        $this->assertSame(Gender::FEMALE, $user->getSex());
        $this->assertSame('1985-12-01', $user->getBirthday()?->format('Y-m-d'));
        $this->assertSame('user', $user->getUsername());
    }

    public function testFormDoesNotExposeUsernameOrPassword(): void
    {
        $form = $this->factory->create(EditUserType::class, $this->createUser());

        $this->assertSame(['email', 'firstName', 'lastName', 'birthday', 'sex'], array_keys($form->all()));
    }

    public function testFormIsPrefilledWithUserData(): void
    {
        $view = $this->factory->create(EditUserType::class, $this->createUser())->createView();

        $this->assertSame('user@example.com', $view['email']->vars['value']);
        $this->assertSame('John', $view['firstName']->vars['value']);
        $this->assertSame('Doe', $view['lastName']->vars['value']);
    }

    /**
     * @param array<string, string> $data
     */
    #[DataProvider('invalidDataProvider')]
    public function testSubmitInvalidData(array $data, string $field): void
    {
        $form = $this->factory->create(EditUserType::class, $this->createUser());

        $form->submit($data + $this->validData());

        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, $field);
    }

    public static function invalidDataProvider(): \Generator
    {
        yield 'blank email' => [['email' => ''], 'email'];
        yield 'invalid email' => [['email' => 'not-an-email'], 'email'];
        yield 'too long email' => [['email' => str_repeat('a', 53).'@example.com'], 'email'];
        yield 'blank first name' => [['firstName' => ''], 'firstName'];
        yield 'too short first name' => [['firstName' => 'J'], 'firstName'];
        yield 'too long first name' => [['firstName' => str_repeat('a', 33)], 'firstName'];
        yield 'blank last name' => [['lastName' => ''], 'lastName'];
        yield 'too short last name' => [['lastName' => 'D'], 'lastName'];
        yield 'invalid birthday' => [['birthday' => '31.02.1990'], 'birthday'];
        yield 'too young' => [['birthday' => (new \DateTime('-6 years'))->format('d.m.Y')], 'birthday'];
        yield 'too old' => [['birthday' => (new \DateTime('-101 years'))->format('d.m.Y')], 'birthday'];
        yield 'unknown sex' => [['sex' => '3'], 'sex'];
    }

    private function createUser(): User
    {
        $user = new User();
        $user->setUsername('user');
        $user->setEmail('user@example.com');
        $user->setFirstName('John');
        $user->setLastName('Doe');

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private function validData(): array
    {
        return [
            'email' => 'changed@example.com',
            'firstName' => 'Jane',
            'lastName' => 'Smith',
            'birthday' => '01.12.1985',
            'sex' => (string) Gender::FEMALE,
        ];
    }
}
