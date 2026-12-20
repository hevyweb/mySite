<?php

namespace App\Tests\Unit\Form;

use App\Entity\Page;
use App\Form\PageType;
use App\Service\Language;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

class PageTypeTest extends AbstractFormTypeTestCase
{
    /**
     * @return array<FormTypeInterface<mixed>>
     */
    #[\Override]
    protected function getTypes(): array
    {
        return [$this->createPageType()];
    }

    public function testBuildRouteListGroupsRoutesByPrefix(): void
    {
        $this->assertSame([
            'blog' => [
                'list' => 'blog-list',
                'show' => 'blog-show',
            ],
            'home' => [
                'home' => 'home',
            ],
            'user' => [
                'edit-roles' => 'user-edit-roles',
            ],
            'contact_me' => [
                'contact_me' => 'contact_me',
            ],
        ], $this->createPageType()->buildRouteList());
    }

    public function testBuildRouteListIsEmptyWithoutRoutes(): void
    {
        $this->assertSame([], $this->createPageType(new RouteCollection())->buildRouteList());
    }

    public function testSubmitValidDataMapsPage(): void
    {
        $page = new Page();
        $form = $this->factory->create(PageType::class, $page);

        $form->submit($this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertSame('About me', $page->getTitle());
        $this->assertSame('<p>Hello</p>', $page->getBody());
        $this->assertSame('uk', $page->getLocale());
        $this->assertSame('blog-list', $page->getRoute());
    }

    public function testRouteChoicesAreGroupedAndExcludeServiceRoutes(): void
    {
        $view = $this->factory->create(PageType::class, new Page())->createView();

        $groups = array_keys($view['route']->vars['choices']);
        $this->assertSame(['blog', 'home', 'user', 'contact_me'], $groups);
        $this->assertSame(['en', 'uk'], array_map(fn ($choice) => $choice->value, array_values($view['locale']->vars['choices'])));
    }

    /**
     * @param array<string, string> $data
     */
    #[DataProvider('invalidDataProvider')]
    public function testSubmitInvalidData(array $data, string $field): void
    {
        $form = $this->factory->create(PageType::class, new Page());

        $form->submit($data + $this->validData());

        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, $field);
    }

    public static function invalidDataProvider(): \Generator
    {
        yield 'blank title' => [['title' => ''], 'title'];
        yield 'too long title' => [['title' => str_repeat('a', 256)], 'title'];
        yield 'unknown locale' => [['locale' => 'de'], 'locale'];
        yield 'service route' => [['route' => '_wdt'], 'route'];
        yield 'unknown route' => [['route' => 'missing-route'], 'route'];
    }

    private function createPageType(?RouteCollection $routes = null): PageType
    {
        if (null === $routes) {
            $routes = new RouteCollection();
            foreach (['_wdt', '_profiler_home', 'blog-list', 'blog-show', 'home', 'user-edit-roles', 'contact_me'] as $name) {
                $routes->add($name, new Route('/'.$name));
            }
        }

        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn($routes);

        return new PageType($this->getTranslator(), $router, new Language($this->getTranslator(), ['en', 'uk']));
    }

    /**
     * @return array<string, string>
     */
    private function validData(): array
    {
        return [
            'title' => 'About me',
            'body' => '<p>Hello</p>',
            'locale' => 'uk',
            'route' => 'blog-list',
        ];
    }
}
