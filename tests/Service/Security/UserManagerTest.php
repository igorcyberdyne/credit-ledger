<?php

declare(strict_types=1);

namespace App\Tests\Service\Security;

use App\Dto\Command\Security\UserUpdateCommand;
use App\Entity\Shop;
use App\Entity\User;
use App\Enum\UserRoleEnum;
use App\Enum\UserStatusEnum;
use App\Exception\Domain\User\UserException;
use App\Service\Security\UserManager;
use App\Tests\Tools\BasicTestCase;
use App\Validator\UserValidator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserManagerTest extends BasicTestCase
{
    private UserManager $userManager;

    private EntityManagerInterface $entityManager;

    private UserPasswordHasherInterface $passwordHasher;

    private UserValidator $userValidator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->passwordHasher = $this->createMock(UserPasswordHasherInterface::class);
        $this->userValidator = $this->createMock(UserValidator::class);

        $this->userManager = new UserManager(
            $this->entityManager,
            $this->passwordHasher,
            $this->userValidator,
        );
    }

    public static function userAccordingRoleDataProvider(): array
    {
        return [
            'manager' => [
                'role' => UserRoleEnum::MANAGER,
                'expectedRoles' => [UserRoleEnum::MANAGER->value],
            ],
            'employee' => [
                'role' => UserRoleEnum::EMPLOYEE,
                'expectedRoles' => [UserRoleEnum::EMPLOYEE->value],
            ],
        ];
    }

    #[DataProvider(methodName: 'userAccordingRoleDataProvider')]
    public function testCreateUserAccordingRole(
        UserRoleEnum $role,
        array $expectedRoles,
    ): void {
        $command = $this->givenUserCreateCommand();

        $shop = new Shop();

        $this->passwordHasher
            ->expects(self::once())
            ->method('hashPassword')
            ->with(
                self::isInstanceOf(User::class),
                $command->password,
            )
            ->willReturn('hashed-password');

        $this->entityManager
            ->expects(self::once())
            ->method('persist')
            ->with(self::isInstanceOf(User::class));

        $user = match ($role) {
            UserRoleEnum::MANAGER => $this->userManager->createManager($command, $shop),
            UserRoleEnum::EMPLOYEE => $this->userManager->createEmployee($command, $shop),
        };

        self::assertSame($expectedRoles, $user->getRoles());
        self::assertSame(UserStatusEnum::DISABLED, $user->getStatus());
        self::assertSame($shop, $user->getShop());
        self::assertSame('hashed-password', $user->getPassword());
        self::assertSame($command->firstname, $user->getFirstname());
        self::assertSame($command->lastname, $user->getLastname());
        self::assertSame($command->email, $user->getEmail());
    }

    public function testUpdateUserProfile(): void
    {
        $user = $this->createUser(
            new Shop(),
            [UserRoleEnum::EMPLOYEE->value],
        );

        $command = new UserUpdateCommand(
            firstname: 'John',
            lastname: 'Doe',
            phone: '+33123456789',
        );

        $this->userValidator
            ->expects(self::once())
            ->method('validateUpdatingProfile')
            ->with($command);

        $this->entityManager
            ->expects(self::once())
            ->method('flush');

        $updatedUser = $this->userManager->updateUserProfile($user, $command);

        self::assertSame($user, $updatedUser);
        self::assertSame('John', $user->getFirstname());
        self::assertSame('Doe', $user->getLastname());
        self::assertSame('+33123456789', $user->getPhone());
    }

    public function testUpdateUserProfileDoesNotFlushWhenValidationFails(): void
    {
        $user = $this->createUser(
            new Shop(),
            [UserRoleEnum::EMPLOYEE->value],
        );

        $originalFirstname = $user->getFirstname();
        $originalLastname = $user->getLastname();
        $originalPhone = $user->getPhone();

        $command = new UserUpdateCommand(
            firstname: '',
            lastname: 'Doe',
            phone: '+33123456789',
        );

        $this->userValidator
            ->expects(self::once())
            ->method('validateUpdatingProfile')
            ->with($command)
            ->willThrowException(new UserException('Les données du profil ne sont pas valide.'));

        $this->entityManager
            ->expects(self::never())
            ->method('flush');

        try {
            $this->userManager->updateUserProfile($user, $command);
            self::fail('Une UserException aurait dû être levée.');
        } catch (UserException $exception) {
            self::assertSame(
                'Les données du profil ne sont pas valide.',
                $exception->getMessage(),
            );
        }

        self::assertSame($originalFirstname, $user->getFirstname());
        self::assertSame($originalLastname, $user->getLastname());
        self::assertSame($originalPhone, $user->getPhone());
    }

    public function testChangePassword(): void
    {
        $user = $this->createUser(
            new Shop(),
            [UserRoleEnum::EMPLOYEE->value],
        );

        $plainPassword = 'NewPassword123!';

        $this->passwordHasher
            ->expects(self::once())
            ->method('hashPassword')
            ->with($user, $plainPassword)
            ->willReturn('new-hashed-password');

        $updatedUser = $this->userManager->changePassword($user, $plainPassword);

        self::assertSame($user, $updatedUser);
        self::assertSame('new-hashed-password', $user->getPassword());
    }

    public function testActivateUser(): void
    {
        $user = $this->createUser(
            shop: new Shop(),
            roles: [UserRoleEnum::EMPLOYEE->value],
        );

        self::assertSame(UserStatusEnum::DISABLED, $user->getStatus());

        $updatedUser = $this->userManager->activate($user);

        self::assertSame($user, $updatedUser);
        self::assertSame(UserStatusEnum::ACTIVE, $user->getStatus());
    }

    public function testDeactivateUser(): void
    {
        $user = $this->createUser(
            new Shop(),
            [UserRoleEnum::EMPLOYEE->value],
        );

        $user->setStatus(UserStatusEnum::ACTIVE);

        $updatedUser = $this->userManager->deactivate($user);

        self::assertSame($user, $updatedUser);
        self::assertSame(UserStatusEnum::DISABLED, $user->getStatus());
    }
}
