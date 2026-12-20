<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Article;
use App\Entity\ArticleTranslation;
use PHPUnit\Framework\TestCase;

class ArticleTest extends TestCase
{
    public function testPublishedTranslationForLocale(): void
    {
        $article = $this->createArticle(['en' => false, 'uk' => false]);

        $this->assertSame('uk', $article->getPublishedArticleTranslationWithFallBack('uk')?->getLocale());
    }

    public function testPublishedTranslationFallsBackWhenLocaleIsDraft(): void
    {
        $article = $this->createArticle(['en' => true, 'uk' => false]);

        $this->assertSame('uk', $article->getPublishedArticleTranslationWithFallBack('en')?->getLocale());
    }

    public function testPublishedTranslationFallsBackWhenLocaleIsMissing(): void
    {
        $article = $this->createArticle(['uk' => false]);

        $this->assertSame('uk', $article->getPublishedArticleTranslationWithFallBack('en')?->getLocale());
    }

    public function testPublishedTranslationIsNullWhenAllAreDrafts(): void
    {
        $article = $this->createArticle(['en' => true, 'uk' => true]);

        $this->assertNull($article->getPublishedArticleTranslationWithFallBack('en'));
    }

    public function testPublishedTranslationIsNullWithoutTranslations(): void
    {
        $this->assertNull((new Article())->getPublishedArticleTranslationWithFallBack('en'));
    }

    /**
     * @param array<string, bool> $drafts
     */
    private function createArticle(array $drafts): Article
    {
        $article = new Article();
        foreach ($drafts as $locale => $draft) {
            $article->addArticleTranslation((new ArticleTranslation())->setLocale($locale)->setDraft($draft));
        }

        return $article;
    }
}
