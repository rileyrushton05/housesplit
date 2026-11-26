<?php

require_once __DIR__ . '/../shared/bootstrap.php';
require_once __DIR__ . '/../src/InsightsRepository.php';
require_once __DIR__ . '/../src/Settlement.php';
require_once __DIR__ . '/../src/InsightsController.php';

// only connects to the db when a route needs it
function insightsController(): InsightsController
{
    return new InsightsController(new InsightsRepository(Database::connect()));
}

// /api/insights/health -> /health
$path  = substr(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), strlen('/api/insights'));
$route = $_SERVER['REQUEST_METHOD'] . ' ' . $path;

switch ($route) {
    case 'GET /health':
        [$body, $status] = Health::check('insights-api');
        Response::json($body, $status);
        break;

    case 'GET /cancel-flags':
        insightsController()->cancelFlags();
        break;

    case 'GET /balances':
        insightsController()->balances();
        break;

    case 'GET /shame-board':
        insightsController()->shameBoard();
        break;

    case 'GET /spending':
        insightsController()->spending();
        break;

    case 'GET /feed':
        insightsController()->feed();
        break;

    default:
        Response::error('Not found', 404);
}
