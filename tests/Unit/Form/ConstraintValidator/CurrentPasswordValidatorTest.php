<?php

namespace App\Tests\Unit\Form\ConstraintValidator;

use App\Entity\User;
use App\Form\Constraint\CurrentPassword;
use App\Form\ConstraintValidator\CurrentPasswordValidator;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<CurrentPasswordValidator>
 */
class CurrentPasswordValidatorTest extends ConstraintValidatorTestCase
{
    private UserPasswordHasherInterface&MockObject $hasher;
    private User $user;

    #[\Override]
    protected function createValidator(): CurrentPasswordValidator
    {
        $this->user = new User();
        $this->hasher = $this->createMock(UserPasswordHasherInterface::class);

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);

        return new CurrentPasswordValidator($security, $this->hasher);
    }

    public function testNoViolationWhenPasswordMatchesCurrentUser(): void
    {
        $this->hasher->expects($this->once())
            ->method('isPasswordValid')
            ->with($this->user, 'current-password')
            ->willReturn(true);

        $this->validator->validate('current-password', new CurrentPassword());

        $this->assertNoViolation();
    }

    public function testViolationWhenPasswordIsWrong(): void
    {
        $this->hasher->method('isPasswordValid')->willReturn(false);

        $this->validator->validate('wrong-password', new CurrentPassword());

        $this->buildViolation('Current password is incorrect.')
            ->setTranslationDomain('user')
            ->assertRaised();
    }

    public function testNullPasswordIsCheckedAsEmptyString(): void
    {
        $this->hasher->expects($this->once())
            ->method('isPasswordValid')
            ->with($this->user, '')
            ->willReturn(false);

        $this->validator->validate(null, new CurrentPassword());

        $this->buildViolation('Current password is incorrect.')
            ->setTranslationDomain('user')
            ->assertRaised();
    }

    public function testConstraintIsValidatedByCurrentPasswordValidator(): void
    {
        $this->assertSame(CurrentPasswordValidator::class, (new CurrentPassword())->validatedBy());
    }
}
