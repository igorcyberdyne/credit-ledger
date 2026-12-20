<?php

namespace App\Controller\RestApi;

use App\Dto\Command\Domain\UpdateShopCommand;
use App\Mapper\ShopMapper;
use App\Service\Domain\Shop\Contracts\ShopServiceInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_EMPLOYEE')]
final class ShopController extends ApiController
{
    #[Route('/shop', name: 'shop', methods: ['PATCH'])]
    public function __invoke(
        #[MapRequestPayload]
        UpdateShopCommand $command,
        ShopServiceInterface $service,
    ): JsonResponse {
        $shop = $service->update($command, $this->getAuthenticatedUser());

        return $this->apiSuccess(ShopMapper::toResponse($shop));
    }
}
