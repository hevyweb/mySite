<?php

namespace App\Controller;

use App\Entity\Article;
use App\Entity\ArticleTranslation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @psalm-api
 */
class BlogController extends AbstractController
{
    public const PER_PAGE = 6;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function index(Request $request): Response
    {
        $page = (int) $request->get('page', 1);

        $articleRepository = $this->entityManager->getRepository(Article::class);

        $count = $articleRepository->countBlogArticles($request->getLocale());

        return $this->render('blog/index.html.twig', [
            'title' => $this->translator->trans('Blog', [], 'article'),
            'articles' => $articleRepository->getBlogArticles(self::PER_PAGE, $page, $request->getLocale()),
            'lastPage' => ceil($count / self::PER_PAGE),
            'currentPage' => $page,
        ]);
    }

    public function view(Request $request): Response
    {
        $articleRepository = $this->entityManager->getRepository(Article::class);
        $article = $articleRepository->findOneBySlug($request->get('slug'));

        $translation = null;
        if (!empty($article)) {
            $translation = $this->isGranted('ROLE_ADMIN')
                ? $article->getArticleTranslationWithFallBack($request->getLocale())
                : $article->getPublishedArticleTranslationWithFallBack($request->getLocale());
        }

        if (null === $translation) {
            throw new NotFoundHttpException($this->translator->trans('Article not found.', [], 'article'));
        }

        return $this->render('blog/view.html.twig', [
            'title' => $translation->getTitle(),
            'article' => $article,
            'translation' => $translation,
        ], $translation->isDraft() ? null : $this->incrementHitAndGetResponse($request, $translation)
        );
    }

    private function incrementHitAndGetResponse(Request $request, ArticleTranslation $articleTranslation): Response
    {
        $hit = $request->cookies->get('hit', '');

        if ('' === $hit) {
            $hit = [];
        } else {
            $hit = array_unique(array_map('intval', explode(',', $hit)));
        }
        $response = new Response();
        if (!in_array($articleTranslation->getId(), $hit)) {
            $articleTranslation->setHit($articleTranslation->getHit() + 1);
            $hit[] = $articleTranslation->getId();
            $cookie = Cookie::create('hit')
                ->withValue(implode(',', $hit))
                ->withExpires(new \DateTime('+24 hours'))
                ->withSecure();
            $response->headers->setCookie($cookie);
            $this->entityManager->flush();
        }

        return $response;
    }
}
