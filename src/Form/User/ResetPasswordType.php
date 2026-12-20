<?php

namespace App\Form\User;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractType<array{newPassword: string}>
 */
class ResetPasswordType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('newPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => $this->translator->trans('The password fields must match.', [], 'user'),
                'first_options' => [
                    'label' => $this->translator->trans('New password', [], 'user'),
                    'attr' => [
                        'class' => 'form-control',
                        'placeholder' => $this->translator->trans('New password', [], 'user'),
                        'autocomplete' => 'new-password',
                        'maxlength' => 32,
                    ],
                ],
                'second_options' => [
                    'label' => $this->translator->trans('Repeat new password', [], 'user'),
                    'attr' => [
                        'class' => 'form-control',
                        'placeholder' => $this->translator->trans('Repeat new password', [], 'user'),
                        'autocomplete' => 'new-password',
                        'maxlength' => 32,
                    ],
                ],
                'constraints' => [
                    new NotBlank(),
                    new Length([
                        'max' => 32,
                    ]),
                ],
                'required' => true,
            ])
            ->add('submit', SubmitType::class, [
                'label' => $this->translator->trans('Set new password', [], 'user'),
                'attr' => [
                    'class' => 'btn btn-primary',
                ],
            ])
        ;
    }
}
