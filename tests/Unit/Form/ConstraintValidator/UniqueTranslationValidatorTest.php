<?php

namespace App\Tests\Unit\Form\ConstraintValidator;

use App\Entity\ArticleTranslation;
use App\Form\Constraint\UniqueTranslation;
use App\Form\ConstraintValidator\UniqueTranslationValidator;
use App\Repository\ArticleTranslationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NoResultException;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<UniqueTranslationValidator>
 */
class UniqueTranslationValidatorTest extends ConstraintValidatorTestCase
{
    private ArticleTranslationRepository&MockObject $repository;
    private LoggerInterface&MockObject $logger;

    #[\Override]
    protected function createValidator(): UniqueTranslationValidator
    {
        $this->repository = $this->createMock(ArticleTranslationRepository::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($this->repository);

        return new UniqueTranslationValidator($entityManager, $this->logger);
    }

    public function testNoViolationWhenTranslationDoesNotExist(): void
    {
        $this->setRoot($this->createRootForm('my-article', $this->createTranslation(null)));
        $this->repository->expects($this->once())
            ->method('getTranslationBySlug')
            ->with('my-article', 'uk')
            ->willThrowException(new NoResultException());
        $this->logger->expects($this->once())->method('debug');

        $this->validator->validate('uk', new UniqueTranslation());

        $this->assertNoViolation();
    }

    public function testNoViolationWhenEditingTheSameTranslation(): void
    {
        $translation = $this->createTranslation(7);
        $this->setRoot($this->createRootForm('my-article', $translation));
        $this->repository->method('getTranslationBySlug')->willReturn($this->createTranslation(7));

        $this->validator->validate('en', new UniqueTranslation());

        $this->assertNoViolation();
    }

    public function testViolationWhenAnotherTranslationExists(): void
    {
        $this->setRoot($this->createRootForm('my-article', $this->createTranslation(7)));
        $this->repository->method('getTranslationBySlug')->willReturn($this->createTranslation(8));

        $this->validator->validate('en', new UniqueTranslation());

        $this->buildViolation(UniqueTranslation::$message)
            ->atPath('property.path.translation.locale')
            ->assertRaised();
    }

    public function testViolationWhenNewTranslationDuplicatesExistingOne(): void
    {
        $this->setRoot($this->createRootForm('my-article', $this->createTranslation(null)));
        $this->repository->method('getTranslationBySlug')->willReturn($this->createTranslation(8));

        $this->validator->validate('en', new UniqueTranslation());

        $this->buildViolation(UniqueTranslation::$message)
            ->atPath('property.path.translation.locale')
            ->assertRaised();
    }

    public function testMissingSlugAndLocaleAreLookedUpAsEmptyStrings(): void
    {
        $this->setRoot($this->createRootForm(null, $this->createTranslation(null)));
        $this->repository->expects($this->once())
            ->method('getTranslationBySlug')
            ->with('', '')
            ->willThrowException(new NoResultException());

        $this->validator->validate(null, new UniqueTranslation());

        $this->assertNoViolation();
    }

    /**
     * @return FormInterface<mixed>
     */
    private function createRootForm(?string $slug, ArticleTranslation $translation): FormInterface
    {
        $slugField = $this->createStub(FormInterface::class);
        $slugField->method('getData')->willReturn($slug);

        $article = $this->createStub(FormInterface::class);
        $article->method('get')->willReturnMap([['slug', $slugField]]);

        $translationForm = $this->createStub(FormInterface::class);
        $translationForm->method('getData')->willReturn($translation);

        $root = $this->createStub(FormInterface::class);
        $root->method('get')->willReturnMap([
            ['article', $article],
            ['translation', $translationForm],
        ]);

        return $root;
    }

    private function createTranslation(?int $id): ArticleTranslation
    {
        $translation = new ArticleTranslation();
        (new \ReflectionProperty($translation, 'id'))->setValue($translation, $id);

        return $translation;
    }
}
