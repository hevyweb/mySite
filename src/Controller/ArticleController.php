<?php

namespace App\Controller;

use App\DTO\SearchArticle;
use App\Entity\Article;
use App\Entity\ArticleTranslation;
use App\Form\ArticleTranslationType;
use App\Form\ArticleType;
use App\Service\ArrayService;
use App\Service\Factory\FactoryInterface;
use App\Service\FileSystem\FileManagerInterface;
use App\Traits\FlashMessageTrait;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Filesystem\Exception\FileNotFoundException;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @psalm-api
 */
class ArticleController extends AbstractController
{
    use LoggerAwareTrait;
    use FlashMessageTrait;

    /**
     * @param FactoryInterface<ArticleTranslation> $articleTranslationFactory
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly FileManagerInterface $fileManager,
        private readonly ParameterBagInterface $parameterBag,
        private readonly ArrayService $arrayService,
        private readonly FactoryInterface $articleTranslationFactory,
    ) {
    }

    public function index(#[MapQueryString] ?SearchArticle $searchArticle = new SearchArticle()): Response
    {
        return $this->render('article/index.html.twig', [
            'articles' => $this->entityManager->getRepository(Article::class)->search($searchArticle),
            'title' => $this->translator->trans('Articles', [], 'article'),
            'currentFilters' => [
                'search' => $searchArticle->search,
                'sorting' => $searchArticle->sorting,
                'dir' => $searchArticle->dir,
            ],
            'lastPage' => ceil($this->entityManager->getRepository(Article::class)->getCount($searchArticle) / $searchArticle->limit),
            'currentPage' => $searchArticle->page,
            'tagFiltering' => $searchArticle->tag,
        ]);
    }

    public function create(Request $request): Response
    {
        $translation = $this->articleTranslationFactory->build();

        $form = $this->buildForm($translation->getArticle(), $translation);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->setImage($form, $translation);
                $this->entityManager->persist($translation);
                $this->entityManager->flush();

                return $this->redirectToRoute('article-list');
            } catch (FileException $fileException) {
                $error = new FormError($fileException->getMessage());
                $form->get('image')->addError($error);
            }
        }

        return $this->render('article/create.html.twig', [
            'title' => $this->translator->trans('Create an article', [], 'article'),
            'form' => $form->createView(),
            'submit' => $this->translator->trans('Save'),
            'article' => $translation->getArticle(),
            'translation' => $translation,
        ]);
    }

    public function translate(Request $request): Response
    {
        $articleTranslationId = $request->get('id');

        $articleTranslationRepository = $this->entityManager->getRepository(ArticleTranslation::class);

        $articleTranslation = $articleTranslationRepository->find($articleTranslationId);

        if (!$articleTranslation) {
            throw new NotFoundHttpException($this->translator->trans('Article translation with id {{ id }} not found.', ['id' => $articleTranslationId], 'article'));
        }

        $locale = $request->get('locale');

        if ($existingTranslation = $articleTranslationRepository->findOneBy([
            'article' => $articleTranslation->getArticle(),
            'locale' => $locale])
        ) {
            return $this->redirectToRoute('article-edit', [
                'slug' => $existingTranslation->getArticle()->getSlug(),
                'locale' => $existingTranslation->getLocale(),
            ]);
        }

        $newArticleTranslation = clone $articleTranslation;
        $newArticleTranslation
            ->setLocale($locale)
            ->setCreatedBy($this->getUserEntity())
            ->setUpdatedAt(new \DateTime())
            ->setUpdatedBy($this->getUserEntity())
        ;
        try {
            $this->cloneImage($articleTranslation, $newArticleTranslation);
        } catch (FileException $e) {
            $this->logger->error($e->getMessage());
            $this->addFlash(self::ERROR, $this->translator->trans('Error occurred. Not able to copy the image.', [], 'article'));

            return $this->redirectToRoute('article-edit', [
                'slug' => $articleTranslation->getArticle()->getSlug(),
                'locale' => $articleTranslation->getLocale(),
            ]);
        }

        $this->entityManager->persist($newArticleTranslation);
        $this->entityManager->flush();

        return $this->redirectToRoute('article-edit', [
            'slug' => $newArticleTranslation->getArticle()->getSlug(),
            'locale' => $newArticleTranslation->getLocale(),
        ]);
    }

    public function update(Request $request): Response
    {
        $locale = $request->get('locale');
        $article = $this->entityManager->getRepository(Article::class)->findOneBySlug($request->get('slug'));
        if (!$article) {
            throw $this->createNotFoundException();
        }
        $translation = $article->getArticleTranslation($locale);

        if (!$translation) {
            $translation = $article->getArticleTranslationWithFallBack($locale);
            if (!$translation) {
                return $this->redirectToRoute('article-create');
            }
        }

        $form = $this->buildForm($article, $translation);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->setImage($form, $translation);
                $translation
                    ->setUpdatedBy($this->getUserEntity())
                    ->setUpdatedAt(new \DateTime());
                $this->entityManager->flush();

                return $this->redirectToRoute('article-list');
            } catch (FileException $fileException) {
                $error = new FormError($fileException->getMessage());
                $form->get('image')->addError($error);
            }
        }

        return $this->render('article/create.html.twig', [
            'title' => $this->translator->trans('Update an article', [], 'article'),
            'article' => $article,
            'form' => $form->createView(),
            'submit' => $this->translator->trans('Update'),
            'translation' => $translation,
        ]);
    }

    public function delete(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('delete-article', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $ids = $this->arrayService->getIntegerIds($request->request->all()['id'] ?? null);
        if (count($ids)) {
            $articles = $this->entityManager->getRepository(Article::class)->findBy(['id' => $ids]);
            if (count($articles)) {
                foreach ($articles as $article) {
                    $this->removeImage($article);
                    $this->entityManager->remove($article);
                }
                $this->entityManager->flush();
            }
        }

        return $this->redirectToRoute('article-list');
    }

    /**
     * @param FormInterface<array{article: Article, translation: ArticleTranslation}> $form
     */
    private function setImage(FormInterface $form, ArticleTranslation $articleTranslation): void
    {
        $file = $form->get('translation')->get('image')->getData();
        if ($file) {
            $fileName = $this->fileManager->save($file, $this->parameterBag->get('images_article'));
            if (!empty($articleTranslation->getImage())) {
                $this->fileManager->remove($articleTranslation->getImage(), $this->parameterBag->get('images_article'));
            }
            $articleTranslation->setImage($fileName);
        }
    }

    private function cloneImage(ArticleTranslation $articleTranslation, ArticleTranslation $newArticleTranslation): void
    {
        if (null != $articleTranslation->getImage()) {
            $destination = $this->parameterBag->get('images_article');
            $newImage = $this->fileManager->copy($articleTranslation->getImage(), $destination, $destination);
            $newArticleTranslation->setImage($newImage);
        }
    }

    private function removeImage(Article $article): void
    {
        foreach ($article->getArticleTranslations() as $articleTranslation) {
            try {
                if ($articleTranslation->getImage()) {
                    $this->fileManager->remove($articleTranslation->getImage(), $this->parameterBag->get('images_article'));
                }
            } catch (FileNotFoundException $exception) {
                $this->logger->error($exception->getMessage());
                $this->addFlash(self::SUCCESS, $this->translator->trans('Can not remove image of the article.', [], 'article'));
            }
        }
    }

    /**
     * @return FormInterface<array{article: Article, translation: ArticleTranslation}>
     */
    private function buildForm(Article $article, ArticleTranslation $articleTranslation, bool $autosave = false): FormInterface
    {
        return $this->createFormBuilder([
            'article' => $article,
            'translation' => $articleTranslation,
        ])
            ->add('article', ArticleType::class)
            ->add('translation', ArticleTranslationType::class, ['autosave' => $autosave])
            ->getForm();
    }

    public function formUpdate(Request $request): JsonResponse
    {
        try {
            $translation = $this->getTranslationObject($request);
            $form = $this->buildForm($translation->getArticle(), $translation, true);
            $form->handleRequest($request);
            if (!$form->isSubmitted() || !$form->isValid()) {
                $this->entityManager->clear();
                $errors = [];
                foreach ($form->getErrors(true) as $error) {
                    $errors[] = $error->getMessage();
                }

                return $this->json([
                    'error' => implode(' ', array_unique($errors)),
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $translation->setDraft(true);
            $this->entityManager->persist($translation);
            $this->entityManager->flush();

            return $this->json([
                'message' => $this->translator->trans('Autosaved success.', [], 'article'),
                'action' => $this->generateUrl('article-edit', [
                    'slug' => $translation->getArticle()->getSlug(),
                    'locale' => $translation->getLocale(),
                ], UrlGeneratorInterface::ABSOLUTE_URL),
                'url' => $this->generateUrl('article-form-update', ['id' => $translation->getId()],
                    UrlGeneratorInterface::ABSOLUTE_URL),
            ]);
        } catch (HttpExceptionInterface $exception) {
            return $this->json([
                'error' => $exception->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    private function getTranslationObject(Request $request): ArticleTranslation
    {
        $id = (int) $request->get('id');
        if ($id) {
            $translation = $this->entityManager->getRepository(ArticleTranslation::class)->find($id);
            if (null === $translation) {
                throw new NotFoundHttpException($this->translator->trans('Autosave failed because of invalid id.', [], 'article'));
            }

            return $translation;
        }

        return $this->articleTranslationFactory->build();
    }
}
