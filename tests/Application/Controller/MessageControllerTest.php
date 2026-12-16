<?php

namespace App\Tests\Application\Controller;

use App\Entity\Message;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;

class MessageControllerTest extends AbstractApplicationTestCase
{
    public function testMessageList(): void
    {
        $this->logInAdmin();
        $this->client->request('GET', $this->router->generate('message-list'));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.section-header h1', 'Messages');
    }

    public function testMessageView(): void
    {
        $this->logInAdmin();

        /** @var EntityManagerInterface $em */
        $em = $this->getContainer()->get(EntityManagerInterface::class);
        /** @var Message $message */
        $message = $em->getRepository(Message::class)->findOneBy(['name' => 'Test User 1']);

        $this->client->request('GET', $this->router->generate('message-view', ['id' => $message->getId()]));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.section-header h1', $message->getSubject());

        $em->refresh($message);
        $this->assertTrue($message->isSeen());
    }

    public function testMessageViewNotFound(): void
    {
        $this->logInAdmin();
        $this->client->request('GET', $this->router->generate('message-view', ['id' => 99999]));
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testMessageDelete(): void
    {
        $this->logInAdmin();

        /** @var EntityManagerInterface $em */
        $em = $this->getContainer()->get(EntityManagerInterface::class);
        /** @var Message $message */
        $message = $em->getRepository(Message::class)->findOneBy(['name' => 'Test User 2']);
        $id = $message->getId();

        $token = $this->getCsrfToken($this->router->generate('message-list'));
        $this->client->request('POST', $this->router->generate('message-delete'), ['id' => [$id => 'on'], '_token' => $token]);

        $this->assertResponseRedirects($this->router->generate('message-list'));

        $em->clear();
        $this->assertNull($em->getRepository(Message::class)->find($id));
    }

    public function testMessageDeleteSingleId(): void
    {
        $this->logInAdmin();

        /** @var EntityManagerInterface $em */
        $em = $this->getContainer()->get(EntityManagerInterface::class);
        /** @var Message $message */
        $message = $em->getRepository(Message::class)->findOneBy(['name' => 'Test User 4']);
        $id = $message->getId();

        $token = $this->getCsrfToken($this->router->generate('message-view', ['id' => $id]));
        $this->client->request('POST', $this->router->generate('message-delete'), ['id' => $id, '_token' => $token]);

        $this->assertResponseRedirects($this->router->generate('message-list'));

        $em->clear();
        $this->assertNull($em->getRepository(Message::class)->find($id));
    }

    public function testMessageDeleteNotFound(): void
    {
        $this->logInAdmin();
        $token = $this->getCsrfToken($this->router->generate('message-list'));
        $this->client->request('POST', $this->router->generate('message-delete'), ['id' => [99999 => 'on'], '_token' => $token]);
        $this->assertResponseRedirects($this->router->generate('message-list'));
    }

    public function testMessageDeleteInvalidToken(): void
    {
        $this->logInAdmin();
        $this->client->request('POST', $this->router->generate('message-delete'), ['id' => [99999 => 'on'], '_token' => 'invalid']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testMessageDeleteGetNotAllowed(): void
    {
        $this->logInAdmin();
        $this->client->request('GET', $this->router->generate('message-delete'));
        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    public function testMessageMarkSeen(): void
    {
        $this->logInAdmin();

        /** @var EntityManagerInterface $em */
        $em = $this->getContainer()->get(EntityManagerInterface::class);
        /** @var Message $message */
        $message = $em->getRepository(Message::class)->findOneBy(['name' => 'Test User 3']);
        $id = $message->getId();

        $token = $this->getCsrfToken($this->router->generate('message-list'));
        $this->client->request('POST', $this->router->generate('message-seen'), ['id' => [$id => 'on'], '_token' => $token]);

        $this->assertResponseRedirects($this->router->generate('message-list'));

        $em->clear();
        $this->assertTrue($em->getRepository(Message::class)->find($id)->isSeen());
    }

    public function testMessageMarkSeenInvalidId(): void
    {
        $this->logInAdmin();
        $token = $this->getCsrfToken($this->router->generate('message-list'));
        $this->client->request('POST', $this->router->generate('message-seen'), ['id' => 123, '_token' => $token]);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testMessageMarkSeenInvalidToken(): void
    {
        $this->logInAdmin();
        $this->client->request('POST', $this->router->generate('message-seen'), ['id' => [1 => 'on'], '_token' => 'invalid']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
