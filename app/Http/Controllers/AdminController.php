<?php

namespace App\Http\Controllers;

use App\Services\AdminStatusService;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin');
    }

    public function status(AdminStatusService $service): JsonResponse
    {
        return response()->json($service->getStatus());
    }
}
