<?php

namespace App\Tests\Unit\Security;

use App\Security\NotFoundEntryPoint;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\InsufficientAuthenticationException;
use Twig\Environment;

class NotFoundEntryPointTest extends TestCase
{
    public function testStartReturnsNotFoundResponseWithRenderedTemplate(): void
    {
        $twig = $this->createMock(Environment::class);
        $twig->expects($this->once())
            ->method('render')
            ->with('bundles/TwigBundle/Exception/error404.html.twig')
            ->willReturn('<html>Not Found Page</html>');

        $response = (new NotFoundEntryPoint($twig))->start(Request::create('/administrator'), new InsufficientAuthenticationException());

        $this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        $this->assertSame('<html>Not Found Page</html>', $response->getContent());
    }
}
