<?php
require_once __DIR__ . '/../vendor/autoload.php';

use App\Core\Container\Container;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Middleware\AuthMiddleware;

// Chargement des variables d'environnement
$dotenv = \Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

// Initialisation du container
$container = new Container();

// Chargement des services
$servicesConfig = require __DIR__ . '/../config/services.php';
$servicesConfig($container);

// Chargement des routes
$router = $container->get(\App\Core\Router\Router::class);
$routesConfig = require __DIR__ . '/../config/routes.php';
$routesConfig($router);

// Création de la requête
$request = new Request();

// Récupérer l'URI sans les paramètres GET
$uri = strtok($request->getUri(), '?');

// ✅ Si c'est une route API, on la traite normalement
if (str_starts_with($uri, '/api/')) {
    $site = $request->getHeaders()['SEC-FETCH-SITE'] ?? null;
    if ($request->getMethod() !== 'GET' && in_array($site, ['cross-site', 'same-site'], true)) {
        (new Response())->json(['error' => 'Origine de la requête non autorisée'], 403)->send();
        exit;
    }

    $route = $router->match($uri, $request->getMethod());

    if (!$route) {
        $response = new Response(json_encode(['error' => 'API endpoint not found']), 404);
        $response->setHeader('Content-Type', 'application/json');
        $response->send();
        exit;
    }

    $controllerClass = $route->getController();
    $method = $route->getMethod();
    $parameters = $route->getParameters();

    try {
        $dispatch = static function (Request $request) use ($container, $controllerClass, $method, $parameters): Response {
            $response = $container->get($controllerClass)->$method($request, ...$parameters);
            return $response instanceof Response ? $response : new Response($response);
        };
        $response = $route->getAccess() === 'public'
            ? $dispatch($request)
            : $container->get(AuthMiddleware::class)->handleApi($request, $dispatch, $route->getAccess());
        $response->send();
    } catch (\Throwable $error) {
        error_log((string) $error);
        (new Response())->json(['error' => 'Erreur interne'], 500)->send();
    }
    exit;
}

// ✅ Pour toutes les autres routes, servir l'application Vue (SPA)
$pageTitle = 'Location Chantier - Gestion de matériel';
include __DIR__ . '/../templates/vue/app.php';
