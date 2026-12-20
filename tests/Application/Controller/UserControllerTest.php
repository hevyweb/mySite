<?php

namespace App\Tests\Application\Controller;

use App\Controller\UserController;
use App\DataFixtures\Tests\UserFixtures;
use App\Entity\Role;
use App\Entity\User;
use App\Exception\UserNotFoundException;
use App\Type\Gender;
use Doctrine\ORM\EntityManagerInterface;
use ReCaptcha\ReCaptcha;
use ReCaptcha\Response as ReCaptchaResponse;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserControllerTest extends AbstractApplicationTestCase
{
    private EntityManagerInterface $entityManager;

    #[\Override]
    public function setUp(): void
    {
        parent::setUp();
        $this->entityManager = $this->getContainer()->get(EntityManagerInterface::class);
    }

    public static function InvalidCredentialsDataProvider(): \Generator
    {
        yield 'empty' => ['', ''];
        yield 'null values' => [null, null];
        yield 'invalid username' => ['user_not_exist', 'test'];
        yield 'invalid password' => ['user', 'invalid password'];
        yield 'empty password' => ['user', ''];
        yield 'empty user' => ['', 'user'];
        yield 'sql injection' => ['user', '1\' OR \'1\' =\'1'];
    }

    public static function invalidUserDataProvider(): \Generator
    {
        yield 'blank email' => [
            ['edit_user[email]' => ''],
            'This value should not be blank.',
        ];

        yield 'invalid email' => [
            ['edit_user[email]' => 'invalid email address'],
            'This value is not a valid email address.',
        ];

        yield 'very long email' => [
            ['edit_user[email]' => str_repeat('a', 59).'@a.com'],
            'This value is too long. It should have 64 characters or less.',
        ];

        yield 'blank first name' => [
            ['edit_user[firstName]' => ''],
            'This value should not be blank.',
        ];

        yield 'First name is too short' => [
            ['edit_user[firstName]' => 'a'],
            'This value is too short. It should have 2 characters or more.',
        ];

        yield 'first name too long' => [
            ['edit_user[firstName]' => str_repeat('a', 33)],
            'This value is too long. It should have 32 characters or less.',
        ];

        yield 'blank last name' => [
            ['edit_user[lastName]' => ''],
            'This value should not be blank.',
        ];

        yield 'Last name is too short' => [
            ['edit_user[lastName]' => 'a'],
            'This value is too short. It should have 2 characters or more.',
        ];

        yield 'last name too long' => [
            ['edit_user[lastName]' => str_repeat('a', 33)],
            'This value is too long. It should have 32 characters or less.',
        ];

        yield 'invalid birth date' => [
            ['edit_user[birthday]' => '27.13.1659'],
            'This value is not a valid birthdate.',
        ];

        yield 'Birthday out of the date range' => [
            ['edit_user[birthday]' => (new \DateTime('-101 year'))->format('d.m.Y')],
            'You cannot be older than 100 years.',
        ];

        yield 'Birthday is too close' => [
            ['edit_user[birthday]' => (new \DateTime('-6 year'))->format('d.m.Y')],
            'You must be at least 7 years old.',
        ];
    }

    public static function passwordChangeFailureDataProvider(): \Generator
    {
        yield 'empty current password' => [
            ['user_passwords[currentPassword]' => null],
            'This value should not be blank.',
        ];

        yield 'too big current password' => [
            ['user_passwords[currentPassword]' => str_repeat('a', 33)],
            'This value is too long. It should have 32 characters or less.',
        ];

        yield 'incorrect current password' => [
            ['user_passwords[currentPassword]' => 'this is not a password'],
            'Current password is incorrect.',
        ];

        yield 'empty new password' => [
            [
                'user_passwords[newPassword][first]' => null,
                'user_passwords[newPassword][second]' => null,
            ],
            'This value should not be blank.',
        ];

        yield 'too long new password' => [
            [
                'user_passwords[newPassword][first]' => str_repeat('a', 33),
                'user_passwords[newPassword][second]' => str_repeat('a', 33),
            ],
            'This value is too long. It should have 32 characters or less.',
        ];

        yield 'passwords do not match' => [
            [
                'user_passwords[newPassword][first]' => str_repeat('a', 32),
                'user_passwords[newPassword][second]' => str_repeat('b', 32),
            ],
            'The password fields must match.',
        ];
    }

    public static function registerFailureDataProvider(): \Generator
    {
        yield 'Username is missing' => [
            ['registration[username]' => null],
            'This value should not be blank.',
        ];

        yield 'Username is too short' => [
            ['registration[username]' => 'a'],
            'This value is too short. It should have 3 characters or more.',
        ];

        yield 'Username is too long' => [
            ['registration[username]' => str_repeat('a', 33)],
            'This value is too long. It should have 32 characters or less.',
        ];

        yield 'Username has illegal characters' => [
            ['registration[username]' => 'test space'],
            'Username should contain only letters, numbers, minus sign or underscore.',
        ];

        yield 'Email is missing' => [
            ['registration[email]' => null],
            'This value should not be blank.',
        ];

        yield 'Email is incorrect' => [
            ['registration[email]' => 'dummy value'],
            'This value is not a valid email address.',
        ];

        yield 'Email is too long' => [
            ['registration[email]' => str_repeat('a', 56).'@fake.com'],
            'This value is too long. It should have 64 characters or less.',
        ];

        yield 'Email is already registered' => [
            ['registration[email]' => 'user@fake.com'],
            'This email has been already registered.',
        ];

        yield 'Password is empty' => [
            [
                'registration[password][first]' => null,
                'registration[password][second]' => null,
            ],
            'This value should not be blank.',
        ];

        yield 'Passwords do not match' => [
            [
                'registration[password][first]' => 'first',
                'registration[password][second]' => 'second',
            ],
            'The password fields must match.',
        ];

        yield 'Password is too long' => [
            [
                'registration[password][first]' => str_repeat('a', 33),
                'registration[password][second]' => str_repeat('a', 33),
            ],
            'This value is too long. It should have 32 characters or less.',
        ];

        yield 'Password is too short' => [
            [
                'registration[password][first]' => str_repeat('a', 7),
                'registration[password][second]' => str_repeat('a', 7),
            ],
            'This value is too short. It should have 8 characters or more.',
        ];

        yield 'First name is empty' => [
            ['registration[firstName]' => null],
            'This value should not be blank.',
        ];

        yield 'First name is too short' => [
            ['registration[firstName]' => 'a'],
            'This value is too short. It should have 2 characters or more.',
        ];

        yield 'First name is too long' => [
            ['registration[firstName]' => str_repeat('a', 33)],
            'This value is too long. It should have 32 characters or less.',
        ];

        yield 'Last name is empty' => [
            ['registration[lastName]' => null],
            'This value should not be blank.',
        ];

        yield 'Last name is too short' => [
            ['registration[lastName]' => 'a'],
            'This value is too short. It should have 2 characters or more.',
        ];

        yield 'Last name is too long' => [
            ['registration[lastName]' => str_repeat('a', 33)],
            'This value is too long. It should have 32 characters or less.',
        ];

        yield 'Invalid birthday' => [
            ['registration[birthday]' => '99.32.2029'],
            'This value is not a valid birthdate.',
        ];

        yield 'Birthday out of the date range' => [
            ['registration[birthday]' => (new \DateTime('-101 year'))->format('d.m.Y')],
            'You cannot be older than 100 years.',
        ];

        yield 'Birthday is too close' => [
            ['registration[birthday]' => (new \DateTime('-6 year'))->format('d.m.Y')],
            'You must be at least 7 years old.',
        ];
    }

    public function testIndex(): void
    {
        $this->logInAdmin();
        $this->client->request('GET', $this->router->generate('user-list'));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.section-header h1', 'Users');
        $this->assertSelectorExists('table.table');
    }

    public function testIndexWithSearch(): void
    {
        $this->logInAdmin();
        $this->client->request('GET', $this->router->generate('user-list', ['search' => 'user']));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.section-header h1', 'Users');
        $this->assertSelectorExists('table.table');
    }

    public function testLogout(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-logout'));
        $this->assertResponseRedirects($this->router->generate('home'));
    }

    public function testLoginSuccess(): void
    {
        $this->client->request('GET', $this->router->generate('user-login'));
        $this->client->submitForm('user-login', [
            '_username' => 'user',
            '_password' => 'user',
        ]);
        $this->assertResponseRedirects($this->router->generate('home'));
        $this->client->followRedirect();
        $this->assertSelectorExists('#mainNav a[href$="'.$this->router->generate('user-edit-general').'"]');
    }

    /**
     * @dataProvider InvalidCredentialsDataProvider
     */
    public function testLoginFailed(?string $username, ?string $password): void
    {
        $this->client->request('GET', $this->router->generate('user-login'));
        $this->client->submitForm('user-login', [
            '_username' => $username,
            '_password' => $password,
        ]);
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert-danger', 'Invalid credentials.');
    }

    public function testLoginThrottledAfterTooManyFailedAttempts(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->client->request('GET', $this->router->generate('user-login'));
            $this->client->submitForm('user-login', [
                '_username' => 'user',
                '_password' => 'wrong password',
            ]);
            $this->client->followRedirect();
            $this->assertSelectorTextContains('.alert-danger', 'Invalid credentials.');
        }

        $this->client->request('GET', $this->router->generate('user-login'));
        $this->client->submitForm('user-login', [
            '_username' => 'user',
            '_password' => 'user',
        ]);
        $this->assertResponseRedirects($this->router->generate('user-login'));
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-danger', 'Too many failed login attempts');
        $this->assertSelectorNotExists('#mainNav a[href$="'.$this->router->generate('user-edit-general').'"]');
    }

    public function testEditUserData(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-edit-general'));

        $this->client->submitForm('Save', [
            'edit_user[email]' => 'test@email.com',
            'edit_user[firstName]' => 'New firstname',
            'edit_user[lastName]' => 'New lastname',
            'edit_user[birthday]' => '01.01.1961',
            'edit_user[sex]' => Gender::FEMALE,
        ]);

        $this->assertSelectorTextContains('.toast-body', 'User data updated.');
        $user = $this->getUser('user');
        $this->assertEquals('user@fake.com', $user->getEmail());
        $this->assertEquals('New firstname', $user->getFirstName());
        $this->assertEquals('New lastname', $user->getLastName());
        $this->assertEquals('01.01.1961', $user->getBirthday()->format('d.m.Y'));
        $this->assertEquals(Gender::FEMALE, $user->getSex());
    }

    public function testEditUserDataEmailChange(): void
    {
        $this->logInUser(UserFixtures::NAKED_USER);
        $user = $this->getUser(UserFixtures::NAKED_USER);
        $oldEmail = $user->getEmail();

        $this->client->request('GET', $this->router->generate('user-edit-general'));

        // Change email
        $this->client->submitForm('Save', [
            'edit_user[email]' => 'newemail@example.com',
            'edit_user[firstName]' => $user->getFirstName(),
            'edit_user[lastName]' => $user->getLastName(),
            'edit_user[birthday]' => '24.02.2000',
            'edit_user[sex]' => Gender::FEMALE,
        ]);

        $this->assertSelectorTextContains('.toast-body', 'User data updated.');

        $this->entityManager->clear();
        $user = $this->getUser(UserFixtures::NAKED_USER);

        $this->assertEquals($oldEmail, $user->getEmail());

        $emailHistories = $user->getEmailHistories();
        $this->assertGreaterThan(0, $emailHistories->count());
        $lastHistory = $emailHistories->last();
        $this->assertEquals('newemail@example.com', $lastHistory->getNewEmail());

        /* @phpstan-ignore method.alreadyNarrowedType */
        $this->assertNotNull($lastHistory->getOldConfirmationToken());
        /* @phpstan-ignore method.alreadyNarrowedType */
        $this->assertNotNull($lastHistory->getNewConfirmationToken());

        $this->assertEquals($oldEmail, $lastHistory->getOldEmail());
    }

    /**
     * @param array<string, string|null> $invalidData
     *
     * @dataProvider invalidUserDataProvider
     */
    public function testEditUserDataError(array $invalidData, string $errorMessage): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-edit-general'));

        $validData = [
            'edit_user[email]' => 'test@email.com',
            'edit_user[firstName]' => 'New firstname',
            'edit_user[lastName]' => 'New lastname',
            'edit_user[birthday]' => '01.01.1961',
            'edit_user[sex]' => Gender::FEMALE,
        ];

        $data = array_merge($validData, $invalidData);

        $this->client->submitForm('Save', $data);
        $this->assertSelectorTextContains('.form_validation_error', $errorMessage);
    }

    public function testIncorrectGender(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-edit-general'));

        $select = $this->client->getCrawler()->filter('#edit_user_sex')->getNode(0);
        $invalidOption = $select->ownerDocument->createElement('option', 'invalid gender');
        $invalidOption->setAttribute('value', '3');
        $select->appendChild($invalidOption);

        $this->client->submitForm('Save', [
            'edit_user[sex]' => 3,
        ]);

        $this->assertSelectorTextContains('.form_validation_error', 'The selected choice is invalid.');
    }

    public function testNotAllowedToUpdateOtherUser(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-edit-general', ['id' => 1]));
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testAdminCanUpdateOtherUsers(): void
    {
        $this->logInAdmin();
        $this->client->request('GET', $this->router->generate('user-edit-general', ['id' => 2]));
        $this->client->submitForm('Save', [
            'edit_user[email]' => 'test@email.com',
            'edit_user[firstName]' => 'New firstname',
            'edit_user[lastName]' => 'New lastname',
            'edit_user[birthday]' => '01.01.1961',
            'edit_user[sex]' => Gender::FEMALE,
        ]);

        $this->assertSelectorTextContains('.toast-body', 'User data updated.');
        $this->assertInputValueSame('edit_user[email]', 'test@email.com');
        $this->assertInputValueSame('edit_user[firstName]', 'New firstname');
        $this->assertInputValueSame('edit_user[lastName]', 'New lastname');
        $this->assertInputValueSame('edit_user[birthday]', '01.01.1961');
        $this->assertFormValue('form[name="edit_user"]', 'edit_user[sex]', (string) Gender::FEMALE);
    }

    public function testPasswordChangesSuccess(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-edit-password'));

        $this->client->submitForm('Save', [
            'user_passwords[currentPassword]' => 'user',
            'user_passwords[newPassword][first]' => 'new password',
            'user_passwords[newPassword][second]' => 'new password',
        ]);

        $this->assertSelectorTextContains('.toast-body', 'User password changed.');

        $user = $this->getUser('user');

        $hasher = $this->getContainer()->get(UserPasswordHasherInterface::class);

        $this->assertTrue($hasher->isPasswordValid($user, 'new password'));
    }

    public function testPasswordChangeIgnoresUserIdInQuery(): void
    {
        $victim = $this->getUser(UserFixtures::ADMIN_USER);
        $victimPasswordHash = $victim->getPassword();

        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-edit-password'));
        $form = $this->client->getCrawler()->selectButton('Save')->form([
            'user_passwords[currentPassword]' => 'user',
            'user_passwords[newPassword][first]' => 'new password',
            'user_passwords[newPassword][second]' => 'new password',
        ]);

        $this->client->request('POST', $this->router->generate('user-edit-password', ['id' => $victim->getId()]), $form->getPhpValues());

        $this->entityManager->clear();
        $hasher = $this->getContainer()->get(UserPasswordHasherInterface::class);

        $this->assertSame($victimPasswordHash, $this->getUser(UserFixtures::ADMIN_USER)->getPassword());
        $this->assertTrue($hasher->isPasswordValid($this->getUser(UserFixtures::REGULAR_USER), 'new password'));
    }

    public function testEditUserDataIgnoresUserIdInQuery(): void
    {
        $victim = $this->getUser(UserFixtures::ADMIN_USER);
        $victimEmail = $victim->getEmail();

        $this->logInUser();
        $url = $this->router->generate('user-edit-general').'?id='.$victim->getId();
        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $this->assertInputValueNotSame('edit_user[email]', $victimEmail);

        $form = $this->client->getCrawler()->selectButton('Save')->form([
            'edit_user[firstName]' => 'Hijacked',
        ]);
        $this->client->request('POST', $url, $form->getPhpValues());

        $this->entityManager->clear();

        $this->assertNotSame('Hijacked', $this->getUser(UserFixtures::ADMIN_USER)->getFirstName());
        $this->assertSame('Hijacked', $this->getUser(UserFixtures::REGULAR_USER)->getFirstName());
    }

    /**
     * @param array<string, string|null> $invalidData
     *
     * @dataProvider passwordChangeFailureDataProvider
     */
    public function testPasswordChangeFailure(array $invalidData, string $errorMessage): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-edit-password'));

        $validData = [
            'user_passwords[currentPassword]' => 'user',
            'user_passwords[newPassword][first]' => 'new password',
            'user_passwords[newPassword][second]' => 'new password',
        ];

        $data = array_merge($validData, $invalidData);

        $this->client->submitForm('Save', $data);
        $this->assertSelectorTextContains('.form_validation_error', $errorMessage);
    }

    public function testRoleChange(): void
    {
        $user = $this->getUser('user');
        $this->logInAdmin();
        $this->client->request('GET', $this->router->generate('user-edit-roles', ['id' => $user->getId()]));

        $form = $this->client->getCrawler()->selectButton('Set roles')->form();

        foreach ($form->get('roles') as $checkbox) {
            $this->assertTrue($checkbox instanceof ChoiceFormField);
            /*
             * @var ChoiceFormField $checkbox
             */
            $checkbox->tick();
        }

        $this->client->submit($form);

        $user = $this->getUser('user');

        $this->assertSelectorTextContains('.toast-body', 'Saved successfully');

        $this->assertTrue($user->hasRole(Role::ROLE_ADMIN));
    }

    public function testEditUserRolesRequiresCsrfToken(): void
    {
        $this->logInAdmin();
        $user = $this->getUser('user');
        $adminRole = $this->entityManager->getRepository(Role::class)->findOneBy(['code' => Role::ROLE_ADMIN]);
        $this->assertNotNull($adminRole);

        $this->client->request('POST', $this->router->generate('user-edit-roles', ['id' => $user->getId()]), [
            'roles' => [$adminRole->getId()],
            '_token' => 'invalid',
        ]);

        $this->assertResponseStatusCodeSame(403);
        $this->assertFalse($this->getUser('user')->hasRole(Role::ROLE_ADMIN));
    }

    public static function nonNumericUserIdDataProvider(): \Generator
    {
        yield 'id with suffix' => ['%dx'];
        yield 'id with dash suffix' => ['%d-1'];
        yield 'non-numeric id' => ['abc'];
    }

    /**
     * @dataProvider nonNumericUserIdDataProvider
     */
    public function testRegularUserCannotOpenRolesPageWithNonNumericId(string $idPattern): void
    {
        $user = $this->logInUser();
        $url = '/user/roles/'.sprintf($idPattern, $user->getId());

        $this->client->request('GET', $url);
        $this->assertContains($this->client->getResponse()->getStatusCode(), [403, 404]);
        $this->assertSelectorNotExists('input[name="roles[]"]');

        $adminRole = $this->entityManager->getRepository(Role::class)->findOneBy(['code' => Role::ROLE_ADMIN]);
        $this->assertNotNull($adminRole);
        $this->client->request('POST', $url, ['roles' => [$adminRole->getId()], '_token' => 'invalid']);
        $this->assertContains($this->client->getResponse()->getStatusCode(), [403, 404]);

        $this->entityManager->clear();
        $this->assertFalse($this->getUser(UserFixtures::REGULAR_USER)->hasRole(Role::ROLE_ADMIN));
    }

    public function testRegularUserCannotOpenRolesPage(): void
    {
        $user = $this->logInUser();

        $this->client->request('GET', $this->router->generate('user-edit-roles', ['id' => $user->getId()]));
        $this->assertResponseStatusCodeSame(403);
        $this->assertSelectorTextContains('#access_denied h1', 'Access Denied.');
        $this->assertSelectorExists('#access_denied img[src="/images/403.jpeg"]');
        $this->assertSelectorExists('#access_denied a.btn[href="/"]');

        $this->client->request('GET', $this->router->generate('user-edit-roles'));
        $this->assertResponseStatusCodeSame(403);
    }

    /**
     * @dataProvider nonNumericUserIdDataProvider
     */
    public function testRegularUserCannotOpenOtherUserProfile(string $idPattern): void
    {
        $admin = $this->getUser(UserFixtures::ADMIN_USER);
        $adminEmail = $admin->getEmail();
        $url = '/user/general/'.sprintf($idPattern, $admin->getId());

        $this->logInUser();
        $this->client->request('GET', $url);

        $this->assertContains($this->client->getResponse()->getStatusCode(), [403, 404]);
        $this->assertStringNotContainsString($adminEmail, (string) $this->client->getResponse()->getContent());
    }

    public function testRegularUserCannotOpenOtherUserProfileById(): void
    {
        $adminId = $this->getUser(UserFixtures::ADMIN_USER)->getId();

        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-edit-general', ['id' => $adminId]));

        $this->assertResponseStatusCodeSame(403);
    }

    public function testAdminCanOpenOtherUserProfile(): void
    {
        $user = $this->getUser(UserFixtures::REGULAR_USER);
        $userEmail = $user->getEmail();

        $this->logInAdmin();
        $this->client->request('GET', $this->router->generate('user-edit-general', ['id' => $user->getId()]));

        $this->assertResponseIsSuccessful();
        $this->assertInputValueSame('edit_user[email]', $userEmail);
    }

    public static function protectedPagesDataProvider(): \Generator
    {
        yield 'admin dashboard' => ['/administrator'];
        yield 'admin users' => ['/administrator/users'];
        yield 'own roles' => ['/user/roles'];
        yield 'user profile' => ['/user/general'];
        yield 'password' => ['/user/password'];
        yield 'other user profile' => ['/user/general/1'];
    }

    /**
     * @dataProvider protectedPagesDataProvider
     */
    public function testAnonymousUserSeesNotFoundPageOnProtectedPages(string $url): void
    {
        $this->client->request('GET', $url);

        $this->assertResponseStatusCodeSame(404);
        $this->assertSelectorTextContains('h1', 'Page not found.');
        $this->assertSelectorExists('img[src="/images/404.jpeg"]');
        $this->assertSelectorNotExists('#access_denied');
    }

    public function testRegisterFormHasCaptcha(): void
    {
        $this->client->request('GET', $this->router->generate('user-registration'));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('.register-form .g-recaptcha[data-sitekey][data-control="registration_recaptcha"]');
        $this->assertSelectorExists('textarea[name="registration[recaptcha]"]');
    }

    public function testRegisterFailsWhenCaptchaIsRejected(): void
    {
        $this->client->request('GET', $this->router->generate('user-registration'));
        $this->client->disableReboot();
        static::getContainer()->set(ReCaptcha::class, new class('secret') extends ReCaptcha {
            #[\Override]
            public function verify($response, $remoteIp = null): ReCaptchaResponse
            {
                return new ReCaptchaResponse(false);
            }
        });

        $this->client->submitForm('Sign up', [
            'registration[username]' => 'bot-user',
            'registration[email]' => 'bot-user@fake.com',
            'registration[password][first]' => 'password',
            'registration[password][second]' => 'password',
            'registration[firstName]' => 'Bot',
            'registration[lastName]' => 'User',
            'registration[recaptcha]' => 'forged-token',
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.form_validation_error', 'Captcha validation error.');
        $this->assertNull($this->entityManager->getRepository(User::class)->findOneBy(['username' => 'bot-user']));
    }

    public function testRegisterSuccess(): void
    {
        $this->client->request('GET', $this->router->generate('user-registration'));

        $data = [
            'registration[username]' => 'new-user',
            'registration[email]' => 'new-user-email@fake.com',
            'registration[password][first]' => 'password',
            'registration[password][second]' => 'password',
            'registration[firstName]' => 'First name',
            'registration[lastName]' => 'Last name',
            'registration[birthday]' => (new \DateTime('-7 years'))
                ->sub(new \DateInterval('P1M'))
                ->format('d.m.Y'),
            'registration[sex]' => Gender::FEMALE,
        ];

        $this->client->submitForm('Sign up', $data);

        try {
            $user = $this->getUser('new-user');
        } catch (UserNotFoundException $exception) {
            $this->fail('User is not saved.');
        }
        $this->assertEquals($data['registration[username]'], $user->getUsername());
        $this->assertEquals($data['registration[email]'], $user->getEmail());
        $this->assertEquals($data['registration[firstName]'], $user->getFirstName());
        $this->assertEquals($data['registration[lastName]'], $user->getLastName());
        $this->assertEquals($data['registration[birthday]'], $user->getBirthday()->format('d.m.Y'));
        $this->assertEquals($data['registration[sex]'], $user->getSex());
        $hasher = $this->getContainer()->get(UserPasswordHasherInterface::class);

        $this->assertTrue($hasher->isPasswordValid($user, 'password'));

        $token = (string) $user->getEmailConfirm();
        $this->assertMatchesRegularExpression('/^[a-z0-9\-]{64}$/', $token);

        $this->client->request('GET', $this->router->generate('user-confirm-email', ['token' => $token]));
        $this->assertResponseRedirects($this->router->generate('home'));
        $user = $this->getUser('new-user');
        $this->assertTrue($user->getActive());
        $this->assertNull($user->getEmailConfirm());
    }

    /**
     * @param array<string, string|null> $invalidData
     *
     * @dataProvider registerFailureDataProvider
     */
    public function testRegisterFailure(array $invalidData, string $errorMessage): void
    {
        $this->client->request('GET', $this->router->generate('user-registration'));

        $validData = [
            'registration[username]' => 'new-user',
            'registration[email]' => 'new-user-email@fake.com',
            'registration[password][first]' => 'password',
            'registration[password][second]' => 'password',
            'registration[firstName]' => 'First name',
            'registration[lastName]' => 'Last name',
            'registration[birthday]' => '24.02.1999',
            'registration[sex]' => Gender::FEMALE,
        ];

        $data = array_merge($validData, $invalidData);

        $this->client->submitForm('Sign up', $data);
        $this->assertSelectorTextContains('.form_validation_error', $errorMessage);
    }

    public function testSetWrongGenderOnRegister(): void
    {
        $this->client->request('GET', $this->router->generate('user-registration'));

        $select = $this->client->getCrawler()->filter('#registration_sex')->getNode(0);
        $invalidOption = $select->ownerDocument->createElement('option', 'invalid gender');
        $invalidOption->setAttribute('value', '3');
        $select->appendChild($invalidOption);

        $this->client->submitForm('Sign up', [
            'registration[username]' => 'new-user',
            'registration[email]' => 'new-user-email@fake.com',
            'registration[password][first]' => 'password',
            'registration[password][second]' => 'password',
            'registration[firstName]' => 'First name',
            'registration[lastName]' => 'Last name',
            'registration[birthday]' => '24.02.1999',
            'registration[sex]' => 3,
        ]);

        $this->assertSelectorTextContains('.form_validation_error', 'The selected choice is invalid.');
    }

    public function testRegisterLoggedInUser(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-registration'));
        $this->assertResponseRedirects($this->router->generate('user-edit-general'));
    }

    public function testLogOutUser(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-logout'));
        $this->assertResponseRedirects($this->router->generate('home'));
        $session = $this->client->getRequest()->getSession();
        $this->assertFalse($session->has('_security_main'), 'User is logged in');
    }

    public function testConfirmEmail(): void
    {
        $token = str_repeat('a', 64);
        $user = $this->getUser('user');
        $user->setActive(false)
            ->setEmailConfirm($token);
        $this->entityManager->flush();

        $this->client->request('GET', $this->router->generate('user-confirm-email', [
            'token' => $token,
        ]));

        $this->entityManager->refresh($user);
        $this->assertTrue($user->getActive());
        $this->assertNull($user->getEmailConfirm());
    }

    public function testConfirmEmailUserLoggedIn(): void
    {
        $this->logInUser();
        $token = str_repeat('a', 64);
        $this->client->request('GET', $this->router->generate('user-confirm-email', [
            'token' => $token,
        ]));

        $this->assertResponseRedirects($this->router->generate('user-edit-general'));
    }

    public function testConfirmEmailInvalidCode(): void
    {
        $token = str_repeat('a', 64);
        $this->client->request('GET', $this->router->generate('user-confirm-email', [
            'token' => $token,
        ]));
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testRecoverPasswordWhenLoggedIn(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-recover-password'));
        $this->assertResponseRedirects($this->router->generate('user-edit-general'));
    }

    public function testRecoverPasswordSuccess(): void
    {
        $this->client->request('GET', $this->router->generate('user-recover-password'));
        $this->client->submitForm('Recover password', [
            'recover_password[email]' => 'user@fake.com',
        ]);
        $this->assertResponseRedirects($this->router->generate('home'));
        $user = $this->getUser('user');

        /** @var string|null $recovery */
        $recovery = $user->getRecovery();
        $this->assertNotNull($recovery);

        /** @var \DateTimeInterface|null $recoveredAt */
        $recoveredAt = $user->getRecoveredAt();
        $this->assertNotNull($recoveredAt);
    }

    public function testResetPasswordSuccess(): void
    {
        $token = str_repeat('aA-zA123', 8);

        $user = $this->getUser('user');
        $user->setRecovery($token);
        $user->setRecoveredAt(new \DateTime());
        $this->entityManager->flush();
        $oldPassword = $user->getPassword();

        $crawler = $this->client->request('GET', $this->router->generate('user-reset-password', ['token' => $token]));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Set new password');

        $form = $crawler->selectButton('Set new password')->form([
            'reset_password[newPassword][first]' => 'chosen password',
            'reset_password[newPassword][second]' => 'chosen password',
        ]);
        $this->client->submit($form);
        $this->assertResponseRedirects($this->router->generate('user-login'));

        $user = $this->getUser('user');
        $this->assertNotSame($oldPassword, $user->getPassword());
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $this->getContainer()->get(UserPasswordHasherInterface::class);
        $this->assertTrue($hasher->isPasswordValid($user, 'chosen password'));
        $this->assertNull($user->getRecovery());
        $this->assertNull($user->getRecoveredAt());

        $this->client->followRedirect();
        $this->assertSelectorTextContains('.toast-body', 'Your password has been changed. You can sign in now.');
    }

    public function testResetPasswordGetDoesNotChangePassword(): void
    {
        $token = str_repeat('aA-zA123', 8);

        $user = $this->getUser('user');
        $user->setRecovery($token);
        $user->setRecoveredAt(new \DateTime());
        $this->entityManager->flush();
        $oldPassword = $user->getPassword();

        $this->client->request('GET', $this->router->generate('user-reset-password', ['token' => $token]));
        $this->assertResponseIsSuccessful();

        $user = $this->getUser('user');
        $this->assertSame($oldPassword, $user->getPassword());
        $this->assertSame($token, $user->getRecovery());
    }

    public function testResetPasswordMismatchKeepsToken(): void
    {
        $token = str_repeat('aA-zA123', 8);

        $user = $this->getUser('user');
        $user->setRecovery($token);
        $user->setRecoveredAt(new \DateTime());
        $this->entityManager->flush();
        $oldPassword = $user->getPassword();

        $crawler = $this->client->request('GET', $this->router->generate('user-reset-password', ['token' => $token]));
        $form = $crawler->selectButton('Set new password')->form([
            'reset_password[newPassword][first]' => 'chosen password',
            'reset_password[newPassword][second]' => 'other password',
        ]);
        $this->client->submit($form);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.form_validation_error', 'The password fields must match.');

        $user = $this->getUser('user');
        $this->assertSame($oldPassword, $user->getPassword());
        $this->assertSame($token, $user->getRecovery());
    }

    public function testResetPasswordRequiresCsrfToken(): void
    {
        $token = str_repeat('aA-zA123', 8);

        $user = $this->getUser('user');
        $user->setRecovery($token);
        $user->setRecoveredAt(new \DateTime());
        $this->entityManager->flush();
        $oldPassword = $user->getPassword();

        $this->client->request('POST', $this->router->generate('user-reset-password', ['token' => $token]), [
            'reset_password' => [
                'newPassword' => [
                    'first' => 'chosen password',
                    'second' => 'chosen password',
                ],
            ],
        ]);
        $this->assertResponseIsSuccessful();

        $user = $this->getUser('user');
        $this->assertSame($oldPassword, $user->getPassword());
        $this->assertSame($token, $user->getRecovery());
    }

    public function testResetPasswordExpiredToken(): void
    {
        $token = str_repeat('aA-zA123', 8);

        $user = $this->getUser('user');
        $user->setRecovery($token);
        $user->setRecoveredAt(new \DateTime('-'.(UserController::RECOVERY_TOKEN_TTL + 60).' seconds'));
        $this->entityManager->flush();
        $oldPassword = $user->getPassword();

        $this->client->request('GET', $this->router->generate('user-reset-password', ['token' => $token]));
        $this->assertResponseRedirects($this->router->generate('user-recover-password'));

        $user = $this->getUser('user');
        $this->assertSame($oldPassword, $user->getPassword());
        $this->assertNull($user->getRecovery());

        $this->client->followRedirect();
        $this->assertSelectorTextContains('.toast-body', 'The password reset link is invalid or has expired.');
    }

    public function testConfirmEmailChangeSuccess(): void
    {
        $this->logInUser();
        $token = str_repeat('aA-zA123', 8);
        $this->entityManager->flush();
        $this->client->request('GET', $this->router->generate('user-new-email-confirm', ['token' => $token]));
        $user = $this->getUser('user');

        $this->assertEquals('user@fake.com', $user->getEmail());
        $this->client->request('GET', $this->router->generate('user-old-email-confirm', ['token' => $token]));
        $user = $this->getUser('user');

        $this->assertEquals('test2@fake.com', $user->getEmail());
    }

    public function testUserNotExists(): void
    {
        $this->logInAdmin();
        $this->client->request('GET', $this->router->generate('user-edit-general', ['id' => 999]));
        $this->assertResponseStatusCodeSame(404);
    }

    public function testLoginUserAlreadyLoggedIn(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-login'));
        $this->assertResponseRedirects($this->router->generate('user-edit-general'));
    }

    public function testRegistrationAlreadyClosed(): void
    {
        putenv('REGISTRATION_ENABLED=0');
        $_ENV['REGISTRATION_ENABLED'] = 0;

        $this->client->request('GET', $this->router->generate('user-registration'));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Sign up');
        $this->assertPageTitleSame('Sign up is closed');
    }

    public function testRecoverEmailForNonExistingUser(): void
    {
        $this->client->request('GET', $this->router->generate('user-recover-password'));
        $this->client->submitForm('Recover password', [
            'recover_password[email]' => 'non-existing@email.com',
        ]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.toast-body', 'We have sent an email with a password reset request to the email address provided.');
    }

    public function testRecoverEmailTooOften(): void
    {
        $this->client->request('GET', $this->router->generate('user-recover-password'));
        $this->client->submitForm('Recover password', [
            'recover_password[email]' => 'user@fake.com',
        ]);
        $this->assertResponseRedirects($this->router->generate('home'));
        $user = $this->getUser('user');
        $recovery = $user->getRecovery();
        $recoveredAt = $user->getRecoveredAt()?->getTimestamp();

        $this->client->request('GET', $this->router->generate('user-recover-password'));
        $this->client->submitForm('Recover password', [
            'recover_password[email]' => 'user@fake.com',
        ]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.toast-body', 'We have sent an email with a password reset request to the email address provided.');

        $user = $this->getUser('user');
        $this->assertSame($recovery, $user->getRecovery());
        $this->assertSame($recoveredAt, $user->getRecoveredAt()?->getTimestamp());
    }

    public function testRecoverPasswordAfterCoolDown(): void
    {
        $user = $this->getUser('user');
        $user->setRecovery(str_repeat('aA-zA123', 8));
        $user->setRecoveredAt(new \DateTime('-'.(UserController::RECOVERY_COOL_DOWN + 60).' seconds'));
        $this->entityManager->flush();

        $this->client->request('GET', $this->router->generate('user-recover-password'));
        $this->client->submitForm('Recover password', [
            'recover_password[email]' => 'user@fake.com',
        ]);
        $this->assertResponseRedirects($this->router->generate('home'));

        $user = $this->getUser('user');
        $this->assertNotSame(str_repeat('aA-zA123', 8), $user->getRecovery());
        /** @var \DateTimeInterface $recoveredAt */
        $recoveredAt = $user->getRecoveredAt();
        $this->assertGreaterThan(time() - 60, $recoveredAt->getTimestamp());
    }

    public function testRecoveryTokenNotFound(): void
    {
        $this->client->request('GET', $this->router->generate('user-reset-password', ['token' => 'qVP08TKzb3docoztxJJP-jxZL3D1oBMbqIq8JLQ-ohfLjPNGUe9-Ls662mDjpzRd']));
        $this->assertResponseRedirects($this->router->generate('user-recover-password'));
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.toast-body', 'The password reset link is invalid or has expired.');
    }

    public function testConfirmNewEmailNotFound(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-new-email-confirm', ['token' => 'qVP08TKzb3docoztxJJP-jxZL3D1oBMbqIq8JLQ-ohfLjPNGUe9-Ls662mDjpzRd']));
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.toast-body', 'The confirmation link is expired.');
    }

    public function testConfirmOldEmailNotFound(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-old-email-confirm', ['token' => 'qVP08TKzb3docoztxJJP-jxZL3D1oBMbqIq8JLQ-ohfLjPNGUe9-Ls662mDjpzRd']));
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.toast-body', 'The confirmation link is expired.');
    }

    /**
     * @depends testConfirmEmailChangeSuccess
     */
    public function testConfirmOldEmailSuccess(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('user-old-email-confirm',
            ['token' => str_repeat('aA-zA123', 8)]));
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.toast-body', 'Old email successfully confirmed.');
    }
}
