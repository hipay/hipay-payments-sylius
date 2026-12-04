<?php

/*
 * HiPay payment integration for Sylius
 *
 * (c) Hipay
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\HiPay\SyliusHiPayPlugin\Integration\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use HiPay\SyliusHiPayPlugin\Entity\PendingNotification;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\DatePoint;

final class PendingNotificationMappingTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        parent::tearDown();
    }

    /** The clock returns immutable dates, which DBAL 4 refuses for the mutable datetime columns. */
    public function testItPersistsDatesFromTheClock(): void
    {
        $pending = new PendingNotification();
        $pending->setEventId('800000000001_116');
        $pending->setStatus(116);
        $pending->setPriority(1);
        $pending->setPayload([]);
        $pending->setAvailableAt(new DatePoint());
        $pending->setClaimedAt(new DatePoint());
        $pending->setProcessedAt(new DatePoint());

        $this->entityManager->persist($pending);
        $this->entityManager->flush();

        $this->assertNotNull($pending->getId());
    }
}
