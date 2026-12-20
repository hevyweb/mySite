<?php

namespace App\Tests\Application\Controller;

use App\Entity\Page;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;

class PageControllerTest extends AbstractApplicationTestCase
{
    public function testPageList(): void
    {
        $this->logInAdmin();
        $this->client->request('GET', $this->router->generate('page-list'));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.section-header h1', 'Page content');
    }

    public function testPageCreate(): void
    {
        $this->logInAdmin();
        $this->client->request('GET', $this->router->generate('page-create'));
        $this->assertResponseIsSuccessful();

        $this->client->submitForm('Save', [
            'page[title]' => 'Test Page Title',
            'page[body]' => 'Test page content.',
            'page[locale]' => 'en',
            'page[route]' => 'home',
        ]);

        $this->assertResponseRedirects($this->router->generate('page-list'));

        /** @var EntityManagerInterface $em */
        $em = $this->getContainer()->get(EntityManagerInterface::class);
        $page = $em->getRepository(Page::class)->findOneBy(['title' => 'Test Page Title']);
        $this->assertNotNull($page);
    }

    public function testPageUpdate(): void
    {
        $this->logInAdmin();

        /** @var EntityManagerInterface $em */
        $em = $this->getContainer()->get(EntityManagerInterface::class);

        /** @var Page $page */
        $page = $em->getRepository(Page::class)->findOneBy(['title' => 'Initial Title']);
        $pageId = $page->getId();

        $this->client->request('GET', $this->router->generate('page-update', ['id' => $pageId]));
        $this->assertResponseIsSuccessful();

        $this->client->submitForm('Save', [
            'page[title]' => 'Updated Page Title',
        ]);

        $this->assertResponseRedirects($this->router->generate('page-list'));

        $em->clear();
        $updatedPage = $em->getRepository(Page::class)->find($pageId);
        $this->assertEquals('Updated Page Title', $updatedPage->getTitle());
    }

    public function testPageUpdateNotFound(): void
    {
        $this->logInAdmin();
        $this->client->request('GET', $this->router->generate('page-update', ['id' => 99999]));
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testPageDeleteRedirects(): void
    {
        $this->logInAdmin();
        $crawler = $this->client->request('GET', $this->router->generate('page-list'));

        $form = $crawler->filter('form')->form();

        $field = $form['id[1]'];
        /* @phpstan-ignore method.nonObject */
        $field->tick();

        $this->client->submit($form);

        $this->assertResponseRedirects($this->router->generate('page-list'));

        /** @var EntityManagerInterface $em */
        $em = $this->getContainer()->get(EntityManagerInterface::class);
        $page = $em->getRepository(Page::class)->findOneBy(['title' => 'Initial Title']);
        $this->assertNull($page);
    }

    /**
     * @return \Generator<string, array{0: array<string, string>}>
     */
    public static function invalidCsrfTokenDataProvider(): \Generator
    {
        yield 'invalid token' => [['_token' => 'invalid']];
        yield 'empty token' => [['_token' => '']];
        yield 'missing token' => [[]];
    }

    /**
     * @param array<string, string> $tokenData
     *
     * @dataProvider invalidCsrfTokenDataProvider
     */
    public function testPageDeleteFailsWithInvalidCsrfToken(array $tokenData): void
    {
        $this->logInAdmin();

        /** @var EntityManagerInterface $em */
        $em = $this->getContainer()->get(EntityManagerInterface::class);

        /** @var Page $page */
        $page = $em->getRepository(Page::class)->findOneBy(['title' => 'Initial Title']);
        $pageId = $page->getId();

        $this->client->request('POST', $this->router->generate('page-delete'), ['id' => [$pageId => 'on']] + $tokenData);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertSelectorTextContains('#access_denied h1', 'Access Denied.');

        $em = $this->getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $this->assertNotNull($em->getRepository(Page::class)->find($pageId));
    }

    public function testPageListAccessDeniedForRegularUser(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('page-list'));
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testPageCreateAccessDeniedForRegularUser(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('page-create'));
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testPageUpdateAccessDeniedForRegularUser(): void
    {
        $this->logInUser();
        $this->client->request('GET', $this->router->generate('page-update', ['id' => 1]));
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
