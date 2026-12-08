<?php

declare(strict_types=1);

use RoyalCrm\Controllers\AuthController;
use RoyalCrm\Controllers\CalendarController;
use RoyalCrm\Controllers\DashboardController;
use RoyalCrm\Controllers\ExportController;
use RoyalCrm\Controllers\LeadController;
use RoyalCrm\Controllers\ProposalController;
use RoyalCrm\Controllers\SetupController;
use RoyalCrm\Controllers\UpdateController;
use RoyalCrm\Controllers\UserController;
use RoyalCrm\Core\Router;

$router = new Router();

$router->get('/setup', [SetupController::class, 'show'], 'guest');
$router->post('/setup', [SetupController::class, 'store'], 'guest');
$router->get('/login', [AuthController::class, 'showLogin'], 'guest');
$router->post('/login', [AuthController::class, 'login'], 'guest');
$router->post('/logout', [AuthController::class, 'logout']);

$router->get('/', [DashboardController::class, 'index']);

$router->get('/leads', [LeadController::class, 'index']);
$router->get('/leads/new', [LeadController::class, 'createForm']);
$router->post('/leads', [LeadController::class, 'store']);
$router->get('/leads/{id}', [LeadController::class, 'show']);
$router->get('/leads/{id}/edit', [LeadController::class, 'editForm']);
$router->post('/leads/{id}', [LeadController::class, 'update']);
$router->post('/leads/{id}/archive', [LeadController::class, 'archive']);
$router->post('/leads/{id}/restore', [LeadController::class, 'restore']);
$router->post('/leads/{id}/stage', [LeadController::class, 'changeStage']);
$router->post('/leads/{id}/reopen', [LeadController::class, 'reopen']);
$router->post('/leads/{id}/start-project', [LeadController::class, 'startProject']);
$router->post('/leads/{id}/checks', [LeadController::class, 'toggleCheck']);
$router->post('/leads/{id}/needs', [LeadController::class, 'saveNeeds']);
$router->post('/leads/{id}/interactions', [LeadController::class, 'addInteraction']);

$router->get('/leads/{id}/proposals/new', [ProposalController::class, 'createForm']);
$router->post('/leads/{id}/proposals', [ProposalController::class, 'store']);
$router->get('/proposals/{id}', [ProposalController::class, 'show']);
$router->get('/proposals/{id}/edit', [ProposalController::class, 'editForm']);
$router->post('/proposals/{id}', [ProposalController::class, 'update']);
$router->post('/proposals/{id}/send', [ProposalController::class, 'send']);
$router->post('/proposals/{id}/accept', [ProposalController::class, 'accept']);
$router->post('/proposals/{id}/reject', [ProposalController::class, 'reject']);
$router->get('/proposals/{id}/print', [ProposalController::class, 'print']);

$router->get('/calendar', [CalendarController::class, 'index'], 'admin');
$router->post('/calendar', [CalendarController::class, 'store'], 'admin');
$router->post('/calendar/delete', [CalendarController::class, 'delete'], 'admin');

$router->get('/users', [UserController::class, 'index'], 'admin');
$router->post('/users', [UserController::class, 'store'], 'admin');
$router->post('/users/{id}/toggle', [UserController::class, 'toggle'], 'admin');

$router->get('/update', [UpdateController::class, 'index'], 'admin');
$router->post('/update/run', [UpdateController::class, 'run'], 'admin');
$router->post('/update/upload', [UpdateController::class, 'upload'], 'admin');
$router->post('/update/database', [UpdateController::class, 'database'], 'admin');
$router->get('/account/password', [UserController::class, 'passwordForm']);
$router->post('/account/password', [UserController::class, 'changePassword']);

$router->get('/export/leads.csv', [ExportController::class, 'leads'], 'admin');

$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
