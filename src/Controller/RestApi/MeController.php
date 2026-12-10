<?php

namespace App\Controller\RestApi;

use App\Dto\Command\Security\UserUpdateCommand;
use App\Mapper\UserMapper;
use App\Service\Security\UserManager;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class MeController extends ApiController
{
    #[Route('/me', name: 'me', methods: ['GET'])]
    public function me(): JsonResponse
    {
        return $this->apiSuccess(UserMapper::toResponse($this->getAuthenticatedUser()));
    }

    #[Route('/me', name: 'update_me', methods: ['PATCH'])]
    public function update(
        #[MapRequestPayload]
        UserUpdateCommand $command,
        UserManager $userManager,
    ): JsonResponse {
        $currentUser = $this->getAuthenticatedUser();

        $userUpdated = $userManager->updateUserProfile($currentUser, $command);

        return $this->apiSuccess(UserMapper::toResponse($userUpdated));
    }
}
