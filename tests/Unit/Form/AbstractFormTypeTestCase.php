<?php

namespace App\Tests\Unit\Form;

use App\Form\ConstraintValidator\ReCaptchaValidator;
use ReCaptcha\ReCaptcha;
use ReCaptcha\Response as ReCaptchaResponse;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractFormTypeTestCase extends TypeTestCase
{
    protected bool $reCaptchaSucceeds = true;

    /**
     * @return array<string, ConstraintValidatorInterface>
     */
    protected function getConstraintValidators(): array
    {
        return [];
    }

    #[\Override]
    protected function getExtensions(): array
    {
        $test = $this;
        $reCaptcha = new class('secret', $test) extends ReCaptcha {
            public function __construct(string $secret, private readonly AbstractFormTypeTestCase $test)
            {
                parent::__construct($secret);
            }

            #[\Override]
            public function verify($response, $remoteIp = null): ReCaptchaResponse
            {
                return new ReCaptchaResponse($this->test->isReCaptchaSuccessful() && '' !== (string) $response);
            }
        };

        $validators = $this->getConstraintValidators() + [
            ReCaptchaValidator::class => new ReCaptchaValidator($reCaptcha),
        ];

        $validator = Validation::createValidatorBuilder()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory($validators))
            ->getValidator();

        return [
            new HttpFoundationExtension(),
            new ValidatorExtension($validator),
        ];
    }

    public function isReCaptchaSuccessful(): bool
    {
        return $this->reCaptchaSucceeds;
    }

    protected function getTranslator(): TranslatorInterface
    {
        return new IdentityTranslator();
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return array<string, list<string>>
     */
    protected function getErrorMessages(FormInterface $form): array
    {
        $messages = [];
        foreach ($form->getErrors(true) as $error) {
            $origin = $error->getOrigin();
            $path = [];
            while (null !== $origin && null !== $origin->getParent()) {
                array_unshift($path, $origin->getName());
                $origin = $origin->getParent();
            }
            $messages[implode('.', $path)][] = $error->getMessage();
        }

        return $messages;
    }

    /**
     * @param FormInterface<mixed> $form
     */
    protected function assertHasErrorOn(FormInterface $form, string $field): void
    {
        $fields = array_keys($this->getErrorMessages($form));
        $matching = array_filter($fields, fn (string $path) => $path === $field || str_starts_with($path, $field.'.'));

        $this->assertNotEmpty($matching, sprintf('Expected an error on "%s", got errors on: [%s].', $field, implode(', ', $fields)));
    }

    protected function setEntityId(object $entity, int $id): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
