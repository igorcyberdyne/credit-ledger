<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;

final class ApiDocControllerTest extends WebTestCase
{
    private const string SPEC_PATH = __DIR__.'/../../docs/api/openapi.yaml';

    /** Routes qui ne sont pas des endpoints de l'API. */
    private const array UNDOCUMENTED_ROUTES = ['api_doc_ui', 'api_doc_spec'];

    public function testSwaggerUiIsPublic(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/doc');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/html; charset=UTF-8');
        self::assertStringContainsString('SwaggerUIBundle', (string) $client->getResponse()->getContent());
        self::assertStringContainsString("url: '/api/doc.yaml'", (string) $client->getResponse()->getContent());
    }

    public function testSpecIsPublicAndServedAsIs(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/doc.yaml');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/yaml; charset=UTF-8');
        self::assertSame(file_get_contents(self::SPEC_PATH), $client->getResponse()->getContent());
    }

    /**
     * Chaque endpoint de l'API doit être décrit dans docs/api/openapi.yaml, et la spec ne doit
     * pas décrire d'endpoint qui n'existe pas.
     */
    public function testSpecMatchesApiRoutes(): void
    {
        self::bootKernel();
        /** @var RouterInterface $router */
        $router = self::getContainer()->get(RouterInterface::class);

        $routes = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/api') || in_array($name, self::UNDOCUMENTED_ROUTES, true)) {
                continue;
            }
            // Routes sans méthode (login, refresh) : documentées en POST.
            foreach ($route->getMethods() ?: ['POST'] as $method) {
                $routes[] = sprintf('%s %s', $method, $route->getPath());
            }
        }

        $documented = [];
        foreach (Yaml::parseFile(self::SPEC_PATH)['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = sprintf('%s %s', strtoupper($method), $path);
            }
        }

        sort($routes);
        sort($documented);

        self::assertSame([], array_values(array_diff($routes, $documented)), 'Routes absentes de docs/api/openapi.yaml.');
        self::assertSame([], array_values(array_diff($documented, $routes)), 'Endpoints documentés qui n\'existent pas.');
    }
}
