<?php

namespace App\Tests\Unit\Form\ConstraintValidator;

use App\Form\Constraint\ReCaptcha as ReCaptchaConstraint;
use App\Form\ConstraintValidator\ReCaptchaValidator;
use PHPUnit\Framework\MockObject\MockObject;
use ReCaptcha\ReCaptcha;
use ReCaptcha\Response;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<ReCaptchaValidator>
 */
class ReCaptchaValidatorTest extends ConstraintValidatorTestCase
{
    private ReCaptcha&MockObject $reCaptcha;

    #[\Override]
    protected function createValidator(): ReCaptchaValidator
    {
        $this->reCaptcha = $this->createMock(ReCaptcha::class);

        return new ReCaptchaValidator($this->reCaptcha);
    }

    public function testNoViolationWhenCaptchaIsVerified(): void
    {
        $this->reCaptcha->expects($this->once())
            ->method('verify')
            ->with('captcha-token')
            ->willReturn(new Response(true));

        $this->validator->validate('captcha-token', new ReCaptchaConstraint());

        $this->assertNoViolation();
    }

    public function testViolationWhenCaptchaIsRejected(): void
    {
        $this->reCaptcha->method('verify')->willReturn(new Response(false, ['invalid-input-response']));

        $this->validator->validate('bad-token', new ReCaptchaConstraint());

        $this->buildViolation('Captcha validation error.')->assertRaised();
    }

    public function testViolationUsesConstraintMessage(): void
    {
        $this->reCaptcha->method('verify')->willReturn(new Response(false));
        $constraint = new ReCaptchaConstraint();
        $constraint->message = 'Custom captcha message.';

        $this->validator->validate('bad-token', $constraint);

        $this->buildViolation('Custom captcha message.')->assertRaised();
    }

    public function testConstraintIsValidatedByReCaptchaValidator(): void
    {
        $this->assertSame(ReCaptchaValidator::class, (new ReCaptchaConstraint())->validatedBy());
    }
}
