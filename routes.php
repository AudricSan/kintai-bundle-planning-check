<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Kintai\Bundles\PlanningCheck\Http\PlanningCheckController;

// Chargé dans le groupe du noyau : préfixe /extensions/planning-check, noms bundle.planning-check.*, middlewares web, auth et bundle.
// Le middleware ne vérifie que « droit détenu quelque part » : le magasin visé est revérifié dans `Acces` (magasin hors
// périmètre ou inconnu : 404 identique ; droit d'action manquant : 403). Le jour visé n'est jamais lu dans la requête.
Route::get('/', [PlanningCheckController::class, 'index'])->middleware('permission:planning_check.view')->name('index');
Route::get('/magasins/{magasin}', [PlanningCheckController::class, 'show'])->middleware('permission:planning_check.view')->whereNumber('magasin')->name('show');
Route::post('/magasins/{magasin}/confirmer', [PlanningCheckController::class, 'confirm'])->middleware('permission:planning_check.confirm')->whereNumber('magasin')->name('confirm');
Route::get('/magasins/{magasin}/reglages', [PlanningCheckController::class, 'settings'])->middleware('permission:planning_check.settings')->whereNumber('magasin')->name('settings');
Route::post('/magasins/{magasin}/reglages', [PlanningCheckController::class, 'saveSettings'])->middleware('permission:planning_check.settings')->whereNumber('magasin')->name('settings.save');
Route::get('/validations/{validation}/impression', [PlanningCheckController::class, 'print'])->middleware('permission:planning_check.view')->whereNumber('validation')->name('print');
