<?php

namespace App\Tests\Integration\Service;

use App\DataFixtures\Tests\UserFixtures;
use App\Entity\User;
use App\Service\StatsTracker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;

class StatsTrackerTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private StatsTracker $statsTracker;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();

        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->statsTracker = $container->get(StatsTracker::class);
    }

    public function testTrackDoesNotFlushOtherPendingChanges(): void
    {
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['username' => UserFixtures::REGULAR_USER]);
        $this->assertInstanceOf(User::class, $user);
        $originalFirstName = $user->getFirstName();
        $user->setFirstName('Not flushed');

        $this->statsTracker->track($this->createRequest('/tracker-pending-'.uniqid()));

        $storedFirstName = $this->entityManager->getConnection()
            ->fetchOne('SELECT first_name FROM user WHERE id = ?', [$user->getId()]);

        $this->assertSame($originalFirstName, $storedFirstName);
    }

    public function testTrackStoresNewVisitAndIncrementsRepeatedVisit(): void
    {
        $path = '/tracker-visit-'.uniqid();

        $this->statsTracker->track($this->createRequest($path));
        $this->statsTracker->track($this->createRequest($path));

        $hits = $this->entityManager->getConnection()
            ->fetchAllAssociative('SELECT hits FROM stats WHERE path = ?', [$path]);

        $this->assertCount(1, $hits);
        $this->assertSame(2, (int) $hits[0]['hits']);
    }

    private function createRequest(string $path): Request
    {
        return Request::create($path, 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (X11; Linux x86_64; rv:109.0) Gecko/20100101 Firefox/115.0',
        ]);
    }
}
