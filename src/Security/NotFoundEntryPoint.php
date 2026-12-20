<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Twig\Environment;

readonly class NotFoundEntryPoint implements AuthenticationEntryPointInterface
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    #[\Override]
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new Response(
            $this->twig->render('bundles/TwigBundle/Exception/error404.html.twig'),
            Response::HTTP_NOT_FOUND
        );
    }
}
