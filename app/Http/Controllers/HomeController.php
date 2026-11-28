<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Home', [
            'links' => [
                'garage' => Route::has('garage') ? route('garage', absolute: false) : '/garage',
                'login' => Route::has('login') ? route('login', absolute: false) : '/login',
                'register' => Route::has('register') ? route('register', absolute: false) : '/register',
                'workshop' => '/workshop',
            ],
        ]);
    }
}
