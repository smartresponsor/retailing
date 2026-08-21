<?php

declare(strict_types=1);

namespace App\Retailing\DataFixtures;

use App\Retailing\Entity\Retail\RetailEntity;
use App\Retailing\Enum\Retail\RetailKind;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;

final class RetailCustomerRequestFixtures extends Fixture implements FixtureGroupInterface
{
    private const REQUESTS = [
        ['emily.customer@smartresponsor.local', 'tv-mounting', 'Mount a 65-inch TV in living room', 18000, '77493', 'Katy', 'TX'],
        ['james.customer@smartresponsor.local', 'ceiling-fan-replacement', 'Replace bedroom ceiling fan', 22000, '77449', 'Katy', 'TX'],
        ['sophia.customer@smartresponsor.local', 'home-cleaning', 'Clean a two-bedroom apartment', 17000, '77084', 'Houston', 'TX'],
        ['michael.customer@smartresponsor.local', 'furniture-assembly', 'Assemble bedroom furniture set', 16000, '77094', 'Houston', 'TX'],
    ];

    public static function getGroups(): array
    {
        return ['retailing_customer_requests'];
    }

    public function load(ObjectManager $manager): void
    {
        if (!$manager instanceof EntityManagerInterface) {
            return;
        }

        foreach (self::REQUESTS as [$email, $categorySlug, $title, $budgetAmountMinor, $postalCode, $city, $state]) {
            $customerId = $manager->getConnection()->fetchOne('SELECT id FROM access WHERE email = :email ORDER BY id LIMIT 1', ['email' => $email]);
            if (false === $customerId) {
                continue;
            }

            $typePath = $this->typePath($manager, 'task', $categorySlug);
            if (null === $typePath) {
                continue;
            }

            $retail = $manager->getRepository(RetailEntity::class)->findOneBy([
                'ownerType' => 'access',
                'owner' => (string) $customerId,
                'title' => $title,
            ]);
            if (!$retail instanceof RetailEntity) {
                $retail = new RetailEntity();
                $retail->setKind(RetailKind::Task);
            } elseif (RetailKind::Task !== $retail->getKind()) {
                continue;
            }

            $retail->setOwnerType('access');
            $retail->setOwner((string) $customerId);
            $retail->setCatalogCode('retailing');
            $retail->setTypePath($typePath);
            $retail->setTitle($title);
            $retail->setDescription('Customer marketplace request fixture with realistic budget and on-site location details.');
            $retail->setAmountMinor($budgetAmountMinor);
            $retail->setCurrency('USD');
            $retail->setLocation(sprintf('%s, %s %s', $city, $state, $postalCode));
            $retail->setLocationProfile([
                'mode' => 'address_hint',
                'postalCode' => $postalCode,
                'city' => $city,
                'state' => $state,
                'country' => 'US',
            ]);
            $retail->setAvailabilityProfile($this->availability($email));
            $retail->setFulfillmentProfile(['mode' => 'onsite', 'customerRequest' => true]);
            $retail->setPricingProfile([
                'mode' => 'customer_budget',
                'budgetAmountMinor' => $budgetAmountMinor,
                'currency' => 'USD',
                'negotiable' => true,
            ]);
            $retail->publish();
            $manager->persist($retail);
        }

        $manager->flush();
    }

    private function typePath(EntityManagerInterface $manager, string $categoryCode, string $typeCode): ?string
    {
        $metadataJson = $manager->getConnection()->fetchOne(
            <<<'SQL'
SELECT category.metadata::text
FROM category
JOIN catalog ON catalog.id = category.catalog_id
WHERE catalog.object_code = 'retailing'
  AND catalog.tenant = 'default'
  AND category.slug = :categoryCode
  AND category.parent_id IS NULL
  AND category.published = TRUE
  AND category.workflow_state = 'published'
LIMIT 1
SQL,
            ['categoryCode' => $categoryCode],
        );
        if (!is_string($metadataJson) || '' === trim($metadataJson)) {
            return null;
        }

        $metadata = json_decode($metadataJson, true, 512, JSON_THROW_ON_ERROR);
        $types = is_array($metadata['types'] ?? null) ? $metadata['types'] : [];

        return $this->findTypePath($types, strtolower(trim($typeCode)));
    }

    /** @param array<int, mixed> $types */
    private function findTypePath(array $types, string $typeCode, string $prefix = ''): ?string
    {
        foreach ($types as $type) {
            if (!is_array($type)) {
                continue;
            }
            $code = strtolower(trim((string) ($type['code'] ?? '')));
            if ('' === $code) {
                continue;
            }
            $path = '' === $prefix ? $code : $prefix.'/'.$code;
            if ($code === $typeCode) {
                return $path;
            }
            $children = is_array($type['types'] ?? null) ? $type['types'] : [];
            $nested = $this->findTypePath($children, $typeCode, $path);
            if (null !== $nested) {
                return $nested;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function availability(string $email): array
    {
        return match ($email) {
            'emily.customer@smartresponsor.local' => [
                'timezone' => 'America/Chicago',
                'preferredWindows' => ['saturday' => [['start' => '10:00', 'end' => '15:00']]],
            ],
            'james.customer@smartresponsor.local' => [
                'timezone' => 'America/Chicago',
                'preferredWindows' => [
                    'thursday' => [['start' => '15:00', 'end' => '18:00']],
                    'friday' => [['start' => '15:00', 'end' => '18:00']],
                ],
            ],
            'sophia.customer@smartresponsor.local' => [
                'timezone' => 'America/Chicago',
                'preferredWindows' => [
                    'tuesday' => [['start' => '09:00', 'end' => '13:00']],
                    'wednesday' => [['start' => '09:00', 'end' => '13:00']],
                ],
            ],
            default => [
                'timezone' => 'America/Chicago',
                'preferredWindows' => ['saturday' => [['start' => '10:00', 'end' => '16:00']]],
            ],
        };
    }
}
