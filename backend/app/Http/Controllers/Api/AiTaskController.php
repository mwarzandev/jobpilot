<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiTaskController extends Controller
{
    /** Polled by the frontend every ~1.5s while a task is running. */
    public function show(Request $request, AiTask $aiTask): JsonResponse
    {
        $this->ensureOwns($aiTask, $request->user());

        // A task left behind by a dead worker would otherwise poll forever.
        $aiTask->failIfStale();

        return response()->json(['data' => $aiTask]);
    }
}
