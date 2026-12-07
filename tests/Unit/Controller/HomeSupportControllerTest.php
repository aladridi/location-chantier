<?php

namespace Tests\Unit\Controller;

use App\Controller\HomeSupportController;
use App\Core\Database\DatabaseInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Router\Router;
use App\Repository\HomeSupportRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class HomeSupportControllerTest extends TestCase
{
    public function testThePublicRouteAndAdminRoutesHaveSeparateAccess(): void
    {
        $router = new Router();
        (require __DIR__ . '/../../../config/routes.php')($router);
        self::assertSame('public', $router->match('/api/home-support', 'GET')->getAccess());
        self::assertSame('admin', $router->match('/api/admin/home-support', 'GET')->getAccess());
        self::assertSame('admin', $router->match('/api/admin/home-support', 'PUT')->getAccess());
    }

    public function testHiddenContentIsOnlyReturnedByTheAdminEndpoint(): void
    {
        $settings = self::settings('mailto:assistance@example.test');
        $settings['enabled'] = false;
        $repository = $this->createMock(HomeSupportRepository::class);
        $repository->method('get')->willReturn($settings);
        $controller = new HomeSupportController($repository);

        self::assertSame(['data' => null], $this->body($controller->showPublic()));
        self::assertSame(['data' => $settings], $this->body($controller->show()));
    }

    #[DataProvider('invalidLinks')]
    public function testInvalidLinksAreRejectedBeforeSaving(string $href): void
    {
        $repository = $this->createMock(HomeSupportRepository::class);
        $repository->expects(self::never())->method('save');
        $controller = new HomeSupportController($repository);

        $response = $controller->update($this->request(self::settings($href)));
        self::assertSame(400, (new ReflectionProperty(Response::class, 'statusCode'))->getValue($response));
        self::assertStringContainsString('Carte 1', $this->body($response)['error']);
    }

    public static function invalidLinks(): array
    {
        return [
            'incomplete link' => [''],
            'scheme-relative link' => ['//example.test'],
            'unrecognized scheme' => ['ftp://example.test/'],
            'incorrect email' => ['mailto:invalid'],
            'incorrect phone number' => ['tel:bonjour'],
        ];
    }

    public function testSavingStoresTheWholeSectionAndReturnsNormalizedSettings(): void
    {
        $settings = self::settings('tel:+33123456789');
        $submitted = $settings;
        $submitted['title'] = '  ' . $settings['title'] . '  ';
        $db = $this->createMock(DatabaseInterface::class);
        $stored = json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $db->expects(self::once())->method('execute')->with(
            self::stringContains('ON DUPLICATE KEY UPDATE'),
            [$stored, $stored]
        );
        $controller = new HomeSupportController(new HomeSupportRepository($db));

        self::assertSame(['data' => $settings], $this->body($controller->update($this->request($submitted))));
    }

    private function request(array $settings): Request
    {
        $request = $this->createMock(Request::class);
        $request->method('toArray')->willReturn($settings);
        return $request;
    }

    private function body(Response $response): array
    {
        return json_decode((new ReflectionProperty(Response::class, 'content'))->getValue($response), true, flags: JSON_THROW_ON_ERROR);
    }

    private static function settings(string $href): array
    {
        return [
            'enabled' => true,
            'title' => 'Aide à la location',
            'description' => '',
            'cards' => [[
                'icon' => 'headset',
                'title' => 'Assistance',
                'description' => '',
                'label' => 'Contacter',
                'href' => $href,
            ]],
        ];
    }
}
