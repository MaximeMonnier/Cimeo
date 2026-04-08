<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ApiResponds;
use App\Services\AdminStatusService;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    use ApiResponds;

    public function index(): Response
    {
        return Inertia::render('Admin');
    }

    public function status(AdminStatusService $service): JsonResponse
    {
        return $this->apiSuccess($service->getStatus());
    }
}
