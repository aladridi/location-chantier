<?php
use App\Core\Router\Router;
use App\Controller\AuthApiController;
use App\Controller\EquipmentController;
use App\Controller\ClientController;
use App\Controller\RentalController;
use App\Controller\CategoryController;
use App\Controller\CatalogController;
use App\Controller\OwnerController;
use App\Controller\HomeSupportController;

return function (Router $router) {
    // ============================================
    // AUTHENTIFICATION API
    // ============================================
    $router->addRoute('/api/auth/login', AuthApiController::class, 'login', 'POST', 'public');
    $router->addRoute('/api/auth/register', AuthApiController::class, 'register', 'POST', 'public');
    $router->addRoute('/api/auth/me', AuthApiController::class, 'me', 'GET');
    $router->addRoute('/api/auth/logout', AuthApiController::class, 'logout', 'POST');

    $router->addRoute('/api/catalog', CatalogController::class, 'list', 'GET', 'public');
    $router->addRoute('/api/home-support', HomeSupportController::class, 'showPublic', 'GET', 'public');
    $router->addRoute('/api/admin/home-support', HomeSupportController::class, 'show', 'GET', 'admin');
    $router->addRoute('/api/admin/home-support', HomeSupportController::class, 'update', 'PUT', 'admin');
    $router->addRoute('/api/catalog/{id}', CatalogController::class, 'show', 'GET', 'public');
    $router->addRoute('/api/catalog/{id}/photos/{photoId}', CatalogController::class, 'photo', 'GET', 'public');
    $router->addRoute('/api/catalog/{id}/quote', CatalogController::class, 'quote', 'POST');
    $router->addRoute('/api/catalog/{id}/reservations', CatalogController::class, 'reserve', 'POST');
    $router->addRoute('/api/equipment/{id}/listing', CatalogController::class, 'ownerListing', 'GET');
    $router->addRoute('/api/equipment/{id}/listing', CatalogController::class, 'saveOwnerListing', 'PUT');

    // ============================================
    // API PROTÉGÉES
    // ============================================
    $router->addRoute('/api/equipment', EquipmentController::class, 'list', 'GET');
    $router->addRoute('/api/equipment/stats', EquipmentController::class, 'stats', 'GET', 'admin');
    $router->addRoute('/api/equipment', EquipmentController::class, 'create', 'POST');
    $router->addRoute('/api/equipment/{id}', EquipmentController::class, 'show', 'GET');
    $router->addRoute('/api/equipment/{id}', EquipmentController::class, 'update', 'PUT');
    $router->addRoute('/api/equipment/{id}', EquipmentController::class, 'delete', 'DELETE');

    $router->addRoute('/api/owners', OwnerController::class, 'list', 'GET', 'admin');
    $router->addRoute('/api/owners/{id}/commission', OwnerController::class, 'updateCommission', 'PUT', 'admin');

    $router->addRoute('/api/clients', ClientController::class, 'list', 'GET', 'admin');
    $router->addRoute('/api/clients/accounts', ClientController::class, 'registeredAccounts', 'GET', 'admin');
    $router->addRoute('/api/clients/search', ClientController::class, 'search', 'GET', 'admin');
    $router->addRoute('/api/clients/stats', ClientController::class, 'stats', 'GET', 'admin');
    $router->addRoute('/api/clients', ClientController::class, 'create', 'POST', 'admin');
    $router->addRoute('/api/clients/{id}', ClientController::class, 'show', 'GET', 'admin');
    $router->addRoute('/api/clients/{id}', ClientController::class, 'update', 'PUT', 'admin');
    $router->addRoute('/api/clients/{id}', ClientController::class, 'delete', 'DELETE', 'admin');

    $router->addRoute('/api/rentals', RentalController::class, 'list', 'GET');
    $router->addRoute('/api/rentals/stats', RentalController::class, 'stats', 'GET', 'admin');
    $router->addRoute('/api/rentals/recent', RentalController::class, 'recent', 'GET', 'admin');
    $router->addRoute('/api/rentals/ending-soon', RentalController::class, 'endingSoon', 'GET', 'admin');
    $router->addRoute('/api/rentals/monthly-revenue', RentalController::class, 'monthlyRevenue', 'GET', 'admin');
    $router->addRoute('/api/rentals/monthly-bookings', RentalController::class, 'monthlyBookingAmounts', 'GET', 'admin');
    $router->addRoute('/api/rentals', RentalController::class, 'create', 'POST');
    $router->addRoute('/api/rentals/{id}/return', RentalController::class, 'return', 'POST');
    $router->addRoute('/api/rentals/{id}/test-payment', RentalController::class, 'simulatePayment', 'POST');
    $router->addRoute('/api/rentals/estimate', RentalController::class, 'estimate', 'GET');
    $router->addRoute('/api/rentals/{id}', RentalController::class, 'show', 'GET');
    // ============================================
    // API CATÉGORIES
    // ============================================
    $router->addRoute('/api/categories', CategoryController::class, 'list', 'GET', 'admin');
    $router->addRoute('/api/categories/active', CategoryController::class, 'active', 'GET');
    $router->addRoute('/api/categories', CategoryController::class, 'create', 'POST', 'admin');
    $router->addRoute('/api/categories/reorder', CategoryController::class, 'reorder', 'POST', 'admin');
    $router->addRoute('/api/categories/{id}', CategoryController::class, 'show', 'GET', 'admin');
    $router->addRoute('/api/categories/{id}', CategoryController::class, 'update', 'PUT', 'admin');
    $router->addRoute('/api/categories/{id}', CategoryController::class, 'delete', 'DELETE', 'admin');

    // ============================================
    // API IMAGES DES ÉQUIPEMENTS
    // ============================================
    $router->addRoute('/api/equipment/{id}/images', EquipmentController::class, 'getImages', 'GET');
    $router->addRoute('/api/equipment/{id}/images', EquipmentController::class, 'uploadImage', 'POST');
    $router->addRoute('/api/equipment/{id}/images/main', EquipmentController::class, 'setMainImage', 'PUT');
    $router->addRoute('/api/equipment/{id}/images/reorder', EquipmentController::class, 'reorderImages', 'PUT');
    $router->addRoute('/api/equipment/images/{imageId}', EquipmentController::class, 'deleteImage', 'DELETE');
};
