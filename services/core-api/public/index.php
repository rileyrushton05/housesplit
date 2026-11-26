<?php

require_once __DIR__ . '/../shared/bootstrap.php';
require_once __DIR__ . '/../src/UserRepository.php';
require_once __DIR__ . '/../src/AuthController.php';
require_once __DIR__ . '/../src/SettingsController.php';
require_once __DIR__ . '/../src/HouseRepository.php';
require_once __DIR__ . '/../src/HouseController.php';
require_once __DIR__ . '/../src/HouseAccess.php';
require_once __DIR__ . '/../src/SubscriptionRepository.php';
require_once __DIR__ . '/../src/SubscriptionController.php';
require_once __DIR__ . '/../src/PaymentRepository.php';
require_once __DIR__ . '/../src/PaymentController.php';
require_once __DIR__ . '/../src/UsageRepository.php';
require_once __DIR__ . '/../src/UsageController.php';

// only connects to the db when a route needs it
function authController(): AuthController
{
    return new AuthController(new UserRepository(Database::connect()));
}

function settingsController(): SettingsController
{
    $db = Database::connect();

    return new SettingsController(new UserRepository($db), new HouseRepository($db));
}

function houseController(): HouseController
{
    return new HouseController(new HouseRepository(Database::connect()));
}

function subscriptionController(): SubscriptionController
{
    $db = Database::connect();

    return new SubscriptionController(
        new SubscriptionRepository($db), new HouseRepository($db), new UsageRepository($db)
    );
}

function paymentController(): PaymentController
{
    $db = Database::connect();

    return new PaymentController(
        new PaymentRepository($db),
        new SubscriptionRepository($db),
        new HouseRepository($db),
        new UsageRepository($db)
    );
}

function usageController(): UsageController
{
    $db = Database::connect();

    return new UsageController(new UsageRepository($db), new HouseRepository($db));
}

// /api/core/login -> /login
$path  = substr(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), strlen('/api/core'));
$route = $_SERVER['REQUEST_METHOD'] . ' ' . $path;

Request::requireJsonForChanges();

switch ($route) {
    case 'GET /health':
        [$body, $status] = Health::check('core-api');
        Response::json($body, $status);
        break;

    case 'POST /register':
        authController()->register();
        break;

    case 'POST /login':
        authController()->login();
        break;

    case 'POST /logout':
        authController()->logout();
        break;

    case 'GET /me':
        authController()->me();
        break;

    case 'POST /settings/nickname':
        settingsController()->changeNickname();
        break;

    case 'GET /house':
        houseController()->show();
        break;

    case 'POST /house':
        houseController()->create();
        break;

    case 'POST /house/join':
        houseController()->join();
        break;

    case 'GET /subscriptions':
        subscriptionController()->list();
        break;

    case 'POST /subscriptions':
        subscriptionController()->create();
        break;

    case 'POST /subscriptions/edit':
        subscriptionController()->edit();
        break;

    case 'POST /subscriptions/cancel':
        subscriptionController()->cancel();
        break;

    case 'GET /payments':
        paymentController()->summary();
        break;

    case 'POST /payments/paid':
        paymentController()->markPaid();
        break;

    case 'POST /payments/undo':
        paymentController()->undoPaid();
        break;

    case 'GET /payments/history':
        paymentController()->history();
        break;

    case 'POST /usage/toggle':
        usageController()->toggle();
        break;

    default:
        Response::error('Not found', 404);
}
