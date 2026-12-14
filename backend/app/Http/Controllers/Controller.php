<?php

namespace App\Http\Controllers;

use App\Jobs\RunAiTask;
use App\Models\AiTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

abstract class Controller
{
    /** Return 404 (not 403) for other users' records so their IDs are not revealed. */
    protected function ensureOwns(Model $model, User $user): void
    {
        abort_unless((int) $model->getAttribute('user_id') === (int) $user->id, 404);
    }

    /**
     * Queue an AI task and answer 202 straight away. If the same task is already
     * waiting or running (double click, two tabs), return that one instead of
     * spending another Gemini call.
     */
    protected function queueAiTask(User $user, string $type, array $input = [], ?string $subjectType = null, ?int $subjectId = null): JsonResponse
    {
        // Same type, same target and same input (two different job posts are two tasks).
        $existing = $user->aiTasks()
            ->where('type', $type)
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->whereIn('status', ['queued', 'running'])
            ->where('created_at', '>', now()->subMinutes(5))
            ->latest()
            ->get()
            // A stuck task must not block the retry.
            ->first(fn (AiTask $task) => $task->input == $input && ! $task->failIfStale());

        if ($existing) {
            return response()->json(['data' => $existing], 202);
        }

        $task = $user->aiTasks()->create([
            'type' => $type,
            'status' => 'queued',
            'progress' => 0,
            'message' => 'Waiting in queue',
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'input' => $input,
        ]);

        RunAiTask::dispatch($task);

        // With QUEUE_CONNECTION=sync the job has already finished here.
        return response()->json(['data' => $task->fresh()], 202);
    }
}
