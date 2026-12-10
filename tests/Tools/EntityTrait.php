<?php

namespace App\Tests\Tools;

use App\Dto\Command\Security\UserCreateCommand;
use App\Entity\Shop;
use App\Entity\User;
use App\Mapper\UserMapper;
use Doctrine\ORM\EntityManagerInterface;
use Faker\Generator;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

trait EntityTrait
{
    abstract protected function getGenerator(): Generator;

    abstract protected function getEntityManager(): EntityManagerInterface;

    abstract protected function getUserPasswordHasherInterface(): UserPasswordHasherInterface;

    public function createUser(
        Shop $shop,
        array $roles = [],
        ?string $email = null,
    ): User {
        $user = UserMapper::fromCreateUserCommand($this->givenUserCreateCommand(), $roles);
        $user->setShop($shop);
        if (!empty($email)) {
            $user->setEmail($email);
        }

        $user->setPassword($this->getUserPasswordHasherInterface()->hashPassword($user, $user->getEmail()));

        return $user;
    }

    public function givenUserCreateCommand(): UserCreateCommand
    {
        return new UserCreateCommand(
            firstname: $this->getGenerator()->firstName(),
            lastname: $this->getGenerator()->lastName(),
            email: $this->getGenerator()->unique()->email(),
            phone: $this->getGenerator()->phoneNumber(),
            password: $this->getGenerator()->password(),
        );
    }
}
