<?php

namespace App\Tests\Integration\Entity;

use App\Entity\Grave;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class GraveTest extends KernelTestCase
{
    public function testLoadedGraveHasNoChanges(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $grave = $entityManager->getRepository(Grave::class)->findOneBy([]);
        $this->assertInstanceOf(Grave::class, $grave);

        $unitOfWork = $entityManager->getUnitOfWork();
        $unitOfWork->computeChangeSets();

        $this->assertSame([], $unitOfWork->getEntityChangeSet($grave));
        $this->assertFalse($unitOfWork->isScheduledForUpdate($grave));
    }

    public function testGetIdReturnsRfc4122String(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $grave = $entityManager->getRepository(Grave::class)->findOneBy([]);
        $this->assertInstanceOf(Grave::class, $grave);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', (string) $grave->getId());
        $this->assertSame($grave, $entityManager->getRepository(Grave::class)->find((string) $grave->getId()));
    }
}
