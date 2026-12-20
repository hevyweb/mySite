<?php

namespace App\Form;

use App\Entity\ArticleTranslation;
use App\Form\Constraint\UniqueTranslation;
use App\Service\Language;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractType<ArticleTranslation>
 */
class ArticleTranslationType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly Language $language,
    ) {
    }

    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => $this->translator->trans('Title', [], 'article'),
                'attr' => [
                    'maxlength' => 255,
                    'class' => 'form-control slug-source',
                ],
                'constraints' => [
                    new Length([
                        'max' => 255,
                    ]),
                ],
            ])
            ->add('body', TextareaType::class, [
                'attr' => [
                    'rows' => 10,
                    'class' => 'html-editor',
                ],
                'label' => $this->translator->trans('Body', [], 'article'),
            ])
            ->add('preview', TextareaType::class, [
                'attr' => [
                    'rows' => 10,
                    'class' => 'form-control',
                ],
                'label' => $this->translator->trans('Preview', [], 'article'),
            ])
            ->add('draft', CheckboxType::class, [
                'label' => $this->translator->trans('Draft', [], 'article'),
                'required' => false,
                'attr' => [
                    'class' => 'form-check-input',
                    'role' => 'switch',
                ],
                'label_attr' => [
                    'class' => 'form-check-label',
                ],
            ])
        ;

        $builder->addEventListener(FormEvents::PRE_SET_DATA, fn (FormEvent $event) => $this->buildImage($event, $options['autosave']));
        $builder->addEventListener(FormEvents::PRE_SET_DATA, $this->buildLocale(...));
    }

    private function buildImage(FormEvent $event, bool $autosave): void
    {
        /** @var ArticleTranslation $articleTranslation */
        $articleTranslation = $event->getData();
        $required = !$autosave && null === $articleTranslation->getId();

        $constraints = [
            new Image(),
            new File([
                'mimeTypes' => [
                    'image/jpeg',
                    'image/png',
                ],
                'mimeTypesMessage' => $this->translator->trans('Please upload valid image. Supported formats: jpg, jpeg, png'),
            ]),
        ];
        if ($required) {
            $constraints[] = new NotBlank();
        }

        $event->getForm()
            ->add('image', FileType::class, [
                'label' => $this->translator->trans('Image', [], 'article'),
                'mapped' => false,
                'required' => $required,
                'constraints' => $constraints,
                'attr' => [
                    'class' => 'form-control',
                    'accept' => 'image/jpeg,image/png',
                ],
            ]);
    }

    private function buildLocale(FormEvent $event): void
    {
        $event->getForm()
            ->add('locale', ChoiceType::class, [
                'choices' => $this->getAvailableLocales($event->getData()),
                'label' => $this->translator->trans('Locale', [], 'article'),
                'attr' => [
                    'class' => 'form-select',
                ],
                'constraints' => [
                    new UniqueTranslation(),
                ],
            ]);
    }

    /**
     * @return array<string, string>
     */
    public function getAvailableLocales(ArticleTranslation $articleTranslation): array
    {
        $availableLocales = array_flip($this->language->buildLanguages());
        $translations = $articleTranslation->getArticle()->getArticleTranslations();
        foreach ($translations as $translation) {
            if ($translation->getId() != $articleTranslation->getId() && isset($availableLocales[$translation->getLocale()])) {
                unset($availableLocales[$translation->getLocale()]);
            }
        }

        return array_flip($availableLocales);
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ArticleTranslation::class,
            'autosave' => false,
        ]);
        $resolver->setAllowedTypes('autosave', 'bool');
    }
}
