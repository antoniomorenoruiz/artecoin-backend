<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WpPostAdminReader;
use Illuminate\Http\JsonResponse;

class AdminDashboardController extends Controller
{
    public function __construct(
        private readonly WpPostAdminReader $reader,
    ) {}

    public function summary(): JsonResponse
    {
        return response()->json([
            'data' => $this->reader->summary(),
        ]);
    }
}