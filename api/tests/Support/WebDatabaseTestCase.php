<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Country;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class WebDatabaseTestCase extends WebTestCase
{
    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $server
     */
    protected function createDatabaseClient(array $options = [], array $server = []): KernelBrowser
    {
        return static::createClient($options, $server);
    }

    protected function anyCountryId(): int
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $country = $entityManager->getRepository(Country::class)->findOneBy([]);
        if (!$country instanceof Country) {
            $country = new Country('ZZ', 'Testland');
            $entityManager->persist($country);
            $entityManager->flush();
        }

        return (int) $country->getId();
    }
}
