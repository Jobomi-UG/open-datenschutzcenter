<?php

namespace App\Tests\Support;

use Doctrine\Common\Collections\ArrayCollection;

/**
 * Doctrine hydrates some collection properties (they are not set in the constructor).
 * Unit tests build entities by hand, so they have to initialize those properties themselves.
 */
trait InitializesCollectionsTrait
{
    private function initCollections(object $entity, string ...$properties): object
    {
        foreach ($properties as $property) {
            $ref = new \ReflectionProperty($entity, $property);
            $ref->setAccessible(true);
            $ref->setValue($entity, new ArrayCollection());
        }

        return $entity;
    }

    private function withId(object $entity, int $id): object
    {
        $ref = new \ReflectionProperty($entity, 'id');
        $ref->setAccessible(true);
        $ref->setValue($entity, $id);

        return $entity;
    }
}
