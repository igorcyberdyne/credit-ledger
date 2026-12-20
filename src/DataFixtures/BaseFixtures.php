<?php

namespace App\DataFixtures;

use Doctrine\Bundle\FixturesBundle\Fixture;
use Faker\Factory;
use Faker\Generator;

abstract class BaseFixtures extends Fixture
{
    /** Graine fixe : les mêmes données à chaque chargement. */
    private const int FAKER_SEED = 2026;

    protected Generator $faker;

    public function __construct()
    {
        $this->faker = Factory::create('fr_FR');
        $this->faker->seed(self::FAKER_SEED);
    }
}
