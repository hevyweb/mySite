<?php

namespace App\Tests\Unit\Form;

use App\DataTransformer\TagDataTransformer;
use App\Entity\Article;
use App\Entity\Tag;
use App\Form\ArticleType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\FormTypeInterface;

class ArticleTypeTest extends AbstractFormTypeTestCase
{
    private Tag $existingTag;

    #[\Override]
    protected function setUp(): void
    {
        $this->existingTag = (new Tag())->setName('php');
        parent::setUp();
    }

    /**
     * @return array<FormTypeInterface<mixed>>
     */
    #[\Override]
    protected function getTypes(): array
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturnCallback(
            fn (array $criteria) => in_array('php', $criteria['name'], true) ? [$this->existingTag] : []
        );
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        return [new ArticleType($this->getTranslator(), new TagDataTransformer($entityManager))];
    }

    public function testSubmitValidDataMapsSlugAndTags(): void
    {
        $article = new Article();
        $form = $this->factory->create(ArticleType::class, $article);

        $form->submit(['slug' => 'my-article', 'tags' => ' php, symfony,, php ']);

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertSame('my-article', $article->getSlug());
        $this->assertSame(['php', 'symfony'], array_map(fn (Tag $tag) => $tag->getName(), $article->getTags()->getValues()));
        $this->assertSame($this->existingTag, $article->getTags()->first());
    }

    public function testExistingTagsAreRenderedAsCommaSeparatedString(): void
    {
        $article = new Article();
        $article->setSlug('my-article');
        $article->addTag((new Tag())->setName('php'));
        $article->addTag((new Tag())->setName('symfony'));

        $view = $this->factory->create(ArticleType::class, $article)->createView();

        $this->assertSame('php, symfony', $view['tags']->vars['value']);
        $this->assertSame('my-article', $view['slug']->vars['value']);
    }

    public function testEmptyTagsClearArticleTags(): void
    {
        $article = new Article();
        $article->addTag((new Tag())->setName('php'));
        $form = $this->factory->create(ArticleType::class, $article);

        $form->submit(['slug' => 'my-article', 'tags' => '']);

        $this->assertTrue($form->isValid());
        $this->assertCount(0, $article->getTags());
    }

    #[DataProvider('invalidSlugDataProvider')]
    public function testSubmitInvalidSlug(string $slug): void
    {
        $form = $this->factory->create(ArticleType::class, new Article());

        $form->submit(['slug' => $slug, 'tags' => '']);

        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, 'slug');
    }

    public static function invalidSlugDataProvider(): \Generator
    {
        yield 'blank' => [''];
        yield 'too long' => [str_repeat('a', 256)];
    }
}
