<?php

namespace App\Tests\Unit\Form;

use App\DataTransformer\TagDataTransformer;
use App\Entity\Article;
use App\Entity\ArticleTranslation;
use App\Form\ArticleTranslationType;
use App\Form\ArticleType;
use App\Form\Constraint\UniqueTranslation;
use App\Form\ConstraintValidator\UniqueTranslationValidator;
use App\Repository\ArticleTranslationRepository;
use App\Service\Language;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\NoResultException;
use Psr\Log\NullLogger;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

class ArticleTranslationTypeTest extends AbstractFormTypeTestCase
{
    private const IMAGE = __DIR__.'/../../Application/Controller/Resource/test_test.jpg';

    private ?ArticleTranslation $duplicate = null;
    private ?string $textFile = null;

    #[\Override]
    protected function tearDown(): void
    {
        if (null !== $this->textFile && file_exists($this->textFile)) {
            unlink($this->textFile);
        }
        parent::tearDown();
    }

    /**
     * @return array<FormTypeInterface<mixed>>
     */
    #[\Override]
    protected function getTypes(): array
    {
        $tagRepository = $this->createStub(EntityRepository::class);
        $tagRepository->method('findBy')->willReturn([]);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($tagRepository);

        return [
            new ArticleType($this->getTranslator(), new TagDataTransformer($entityManager)),
            new ArticleTranslationType($this->getTranslator(), new Language($this->getTranslator(), ['en', 'uk', 'ru'])),
        ];
    }

    #[\Override]
    protected function getConstraintValidators(): array
    {
        $repository = $this->createStub(ArticleTranslationRepository::class);
        $repository->method('getTranslationBySlug')->willReturnCallback(
            fn () => $this->duplicate ?? throw new NoResultException()
        );
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        return [UniqueTranslationValidator::class => new UniqueTranslationValidator($entityManager, new NullLogger())];
    }

    public function testGetAvailableLocalesExcludesLocalesOfOtherTranslations(): void
    {
        [, $english] = $this->createArticleWithTranslations();
        $type = new ArticleTranslationType($this->getTranslator(), new Language($this->getTranslator(), ['en', 'uk', 'ru']));

        $this->assertSame(['en' => 'en', 'ru' => 'ru'], $type->getAvailableLocales($english));
    }

    public function testGetAvailableLocalesForNewTranslationOffersOnlyUnusedLocales(): void
    {
        [$article] = $this->createArticleWithTranslations();
        $translation = (new ArticleTranslation())->setArticle($article);
        $type = new ArticleTranslationType($this->getTranslator(), new Language($this->getTranslator(), ['en', 'uk', 'ru']));

        $this->assertSame(['ru' => 'ru'], $type->getAvailableLocales($translation));
    }

    public function testGetAvailableLocalesIgnoresUnknownLocales(): void
    {
        [$article] = $this->createArticleWithTranslations();
        $german = $this->createTranslation($article, 3, 'de');
        $type = new ArticleTranslationType($this->getTranslator(), new Language($this->getTranslator(), ['en', 'uk', 'ru']));

        $this->assertSame(['ru' => 'ru'], $type->getAvailableLocales($german));
    }

    public function testLocaleChoicesComeFromAvailableLocales(): void
    {
        [, $english] = $this->createArticleWithTranslations();

        $form = $this->createRootForm($english);

        $choices = array_map(fn ($choice) => $choice->value, $form->get('translation')->get('locale')->createView()->vars['choices']);
        $this->assertSame(['en', 'ru'], array_values($choices));
    }

    public function testImageIsRequiredForNewTranslation(): void
    {
        $translation = (new ArticleTranslation())->setArticle(new Article());

        $form = $this->createRootForm($translation);
        $form->submit($this->validData(['image' => null]));

        $image = $form->get('translation')->get('image');
        $this->assertTrue($image->getConfig()->getRequired());
        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, 'translation.image');
    }

    public function testImageIsOptionalForExistingTranslation(): void
    {
        [, $english] = $this->createArticleWithTranslations();

        $form = $this->createRootForm($english);
        $form->submit($this->validData(['image' => null]));

        $this->assertFalse($form->get('translation')->get('image')->getConfig()->getRequired());
        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertSame('Updated title', $english->getTitle());
        $this->assertFalse($english->isDraft());
    }

    public function testImageIsOptionalForAutosave(): void
    {
        $translation = (new ArticleTranslation())->setArticle(new Article());

        $form = $this->createRootForm($translation, true);
        $form->submit($this->validData(['image' => null]));

        $this->assertFalse($form->get('translation')->get('image')->getConfig()->getRequired());
        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
    }

    public function testNewTranslationWithImageIsValid(): void
    {
        $translation = (new ArticleTranslation())->setArticle(new Article());

        $form = $this->createRootForm($translation);
        $form->submit($this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertSame('en', $translation->getLocale());
        $this->assertInstanceOf(UploadedFile::class, $form->get('translation')->get('image')->getData());
    }

    public function testNonImageUploadIsRejected(): void
    {
        $this->textFile = (string) tempnam(sys_get_temp_dir(), 'article_');
        file_put_contents($this->textFile, 'not an image');
        $translation = (new ArticleTranslation())->setArticle(new Article());

        $form = $this->createRootForm($translation);
        $form->submit($this->validData(['image' => new UploadedFile($this->textFile, 'image.jpg', 'image/jpeg', null, true)]));

        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, 'translation.image');
    }

    public function testTooLongTitleIsRejected(): void
    {
        [, $english] = $this->createArticleWithTranslations();

        $form = $this->createRootForm($english);
        $form->submit($this->validData(['title' => str_repeat('a', 256), 'image' => null]));

        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, 'translation.title');
    }

    public function testLocaleOutsideOfAvailableLocalesIsRejected(): void
    {
        [, $english] = $this->createArticleWithTranslations();

        $form = $this->createRootForm($english);
        $form->submit($this->validData(['locale' => 'uk', 'image' => null]));

        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, 'translation.locale');
    }

    public function testDuplicateTranslationOfAnotherArticleIsRejected(): void
    {
        $this->duplicate = $this->createTranslation(new Article(), 99, 'en');
        $translation = (new ArticleTranslation())->setArticle(new Article());

        $form = $this->createRootForm($translation);
        $form->submit($this->validData());

        $this->assertFalse($form->isValid());
        $this->assertSame(['translation.locale' => [UniqueTranslation::$message]], $this->getErrorMessages($form));
    }

    public function testAutosaveOptionMustBeBoolean(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->factory->create(ArticleTranslationType::class, (new ArticleTranslation())->setArticle(new Article()), ['autosave' => 'yes']);
    }

    /**
     * @return FormInterface<mixed>
     */
    private function createRootForm(ArticleTranslation $translation, bool $autosave = false): FormInterface
    {
        return $this->factory->createBuilder(FormType::class, [
            'article' => $translation->getArticle(),
            'translation' => $translation,
        ])
            ->add('article', ArticleType::class)
            ->add('translation', ArticleTranslationType::class, ['autosave' => $autosave])
            ->getForm();
    }

    /**
     * @param array<string, mixed> $translation
     *
     * @return array<string, mixed>
     */
    private function validData(array $translation = []): array
    {
        return [
            'article' => ['slug' => 'my-article', 'tags' => ''],
            'translation' => $translation + [
                'title' => 'Updated title',
                'body' => '<p>Body</p>',
                'preview' => 'Preview',
                'draft' => false,
                'locale' => 'en',
                'image' => new UploadedFile(self::IMAGE, 'image.jpg', 'image/jpeg', null, true),
            ],
        ];
    }

    /**
     * @return array{0: Article, 1: ArticleTranslation, 2: ArticleTranslation}
     */
    private function createArticleWithTranslations(): array
    {
        $article = new Article();
        $article->setSlug('my-article');
        $english = $this->createTranslation($article, 1, 'en');
        $ukrainian = $this->createTranslation($article, 2, 'uk');

        return [$article, $english, $ukrainian];
    }

    private function createTranslation(Article $article, int $id, string $locale): ArticleTranslation
    {
        $translation = new ArticleTranslation();
        $this->setEntityId($translation, $id);
        $translation->setLocale($locale);
        $translation->setTitle('Title '.$locale);
        $translation->setBody('Body');
        $translation->setPreview('Preview');
        $translation->setArticle($article);
        $article->addArticleTranslation($translation);

        return $translation;
    }
}
