<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;


/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::post('/admin/login', [AuthController::class, 'apiLogin'])->middleware('throttle:5,1,admin-login');
Route::post('/admin/logout', [AuthController::class, 'apiLogout'])->middleware('auth:sanctum');

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
Route::get('/hospital',[AdminController::class,'hospital']);
Route::post('/data-gps',[AdminController::class,'dataGPS']);
Route::get('/alldata',[AdminController::class,'allData']);
Route::post('/search',[AdminController::class,'Search']);

