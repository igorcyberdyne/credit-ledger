<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Documentation de l'API : Swagger UI et spécification OpenAPI écrite à la main
 * (docs/api/openapi.yaml).
 *
 * Les routes ne sont déclarées qu'en dev et en test (config/routes/api_doc.yaml).
 */
#[AsController]
final readonly class ApiDocController
{
    /** Version de Swagger UI chargée depuis jsDelivr, avec ses empreintes SRI. */
    private const string SWAGGER_UI_VERSION = '5.36.0';
    private const string SWAGGER_UI_JS_INTEGRITY = 'sha384-fUpRgC19yPykTqzdrUbdAg8NTiu16NEKf9U12J+IJWCg8/1mEI8f2+PEIz60Wyd+';
    private const string SWAGGER_UI_CSS_INTEGRITY = 'sha384-z/AtSaOHGn5MJ5auAHXUypohywlIWLBZo1jeGmhdpVIbCnFhxAH92cwdV41oyINc';

    public function __construct(
        #[Autowire('%kernel.project_dir%/docs/api/openapi.yaml')]
        private string $specPath,
    ) {
    }

    public function ui(): Response
    {
        $cdn = sprintf('https://cdn.jsdelivr.net/npm/swagger-ui-dist@%s', self::SWAGGER_UI_VERSION);
        $jsIntegrity = self::SWAGGER_UI_JS_INTEGRITY;
        $cssIntegrity = self::SWAGGER_UI_CSS_INTEGRITY;

        $html = <<<HTML
            <!DOCTYPE html>
            <html lang="fr">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <title>credit-ledger API</title>
                <link rel="stylesheet" href="{$cdn}/swagger-ui.css" integrity="{$cssIntegrity}" crossorigin="anonymous">
            </head>
            <body>
                <div id="swagger-ui"></div>
                <script src="{$cdn}/swagger-ui-bundle.js" integrity="{$jsIntegrity}" crossorigin="anonymous"></script>
                <script>
                    window.ui = SwaggerUIBundle({
                        url: '/api/doc.yaml',
                        dom_id: '#swagger-ui',
                        deepLinking: true,
                        persistAuthorization: true,
                    });
                </script>
            </body>
            </html>
            HTML;

        return new Response($html, Response::HTTP_OK, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function spec(): Response
    {
        if (!is_file($this->specPath)) {
            throw new NotFoundHttpException('Spécification OpenAPI introuvable.');
        }

        return new Response(
            (string) file_get_contents($this->specPath),
            Response::HTTP_OK,
            [
                'Content-Type' => 'application/yaml; charset=UTF-8',
                // Toujours relire le fichier : il change pendant le développement.
                'Cache-Control' => 'no-cache',
            ],
        );
    }
}
