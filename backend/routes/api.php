<?php

use App\Http\Controllers\Api\AiTaskController;
use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\JobPostController;
use App\Http\Controllers\Api\ResumeController;
use Illuminate\Support\Facades\Route;

// Auth (Sanctum tokens). Login/register are throttled against password guessing.
Route::middleware('throttle:auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Background AI tasks: the frontend polls this for progress.
    Route::get('/tasks/{aiTask}', [AiTaskController::class, 'show']);

    // Resume
    Route::get('/resume', [ResumeController::class, 'show']);
    Route::put('/resume/{resume}', [ResumeController::class, 'update']);

    // Jobs (list, detail, delete, stats)
    Route::get('/stats', [JobPostController::class, 'stats']);
    Route::get('/jobs', [JobPostController::class, 'index']);
    Route::get('/jobs/{jobPost}', [JobPostController::class, 'show'])->whereNumber('jobPost');
    Route::delete('/jobs/{jobPost}', [JobPostController::class, 'destroy']);

    // Smart search calls the Gemini embedding API: own, more generous limit.
    Route::get('/jobs/search', [JobPostController::class, 'search'])->middleware('throttle:search');

    // Everything that calls Gemini's generation API is rate limited per user,
    // so button mashing cannot burn through the free quota.
    Route::middleware('throttle:ai')->group(function () {
        Route::post('/resume', [ResumeController::class, 'store']);
        Route::post('/jobs', [JobPostController::class, 'store']);
        Route::post('/jobs/{jobPost}/analyze', [ApplicationController::class, 'analyze']);
        Route::post('/jobs/{jobPost}/cover-letter', [ApplicationController::class, 'coverLetter']);
        Route::post('/jobs/{jobPost}/interview-questions', [ApplicationController::class, 'interviewQuestions']);
    });

    // Application tracker
    Route::patch('/applications/{application}', [ApplicationController::class, 'update']);
});
