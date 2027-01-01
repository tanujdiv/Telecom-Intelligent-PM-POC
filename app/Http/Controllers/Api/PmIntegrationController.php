<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PmIntegrationController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $projectId = $request->query('project_id');

        $tasksQuery = Task::query()->when($projectId, fn($q) => $q->where('project_id', $projectId));
        $issuesQuery = Issue::query()->when($projectId, fn($q) => $q->where('project_id', $projectId));

        return response()->json([
            'ok' => true,
            'data' => [
                'projects' => Project::count(),
                'tasks_total' => (clone $tasksQuery)->count(),
                'tasks_open' => (clone $tasksQuery)->where('status', '!=', 'completed')->count(),
                'issues_open' => (clone $issuesQuery)->whereIn('status', ['open', 'investigating'])->count(),
                'kmdb_docs' => Document::count(),
            ],
        ]);
    }

    public function tasks(Request $request): JsonResponse
    {
        $projectId = $request->query('project_id');

        $tasks = Task::with('project:id,code,name')
            ->when($projectId, fn($q) => $q->where('project_id', $projectId))
            ->latest()
            ->limit(100)
            ->get();

        return response()->json(['ok' => true, 'data' => $tasks]);
    }

    public function issues(Request $request): JsonResponse
    {
        $projectId = $request->query('project_id');

        $issues = Issue::with('project:id,code,name')
            ->when($projectId, fn($q) => $q->where('project_id', $projectId))
            ->latest()
            ->limit(100)
            ->get();

        return response()->json(['ok' => true, 'data' => $issues]);
    }

    public function createTaskFromAnalytics(Request $request): JsonResponse
    {
        $data = $request->validate([
            'project_id' => ['nullable', 'exists:projects,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'priority' => ['nullable', 'in:low,medium,high'],
            'category' => ['nullable', 'string', 'max:100'],
        ]);

        $projectId = $data['project_id'] ?? Project::value('id');
        if (!$projectId) {
            return response()->json(['ok' => false, 'error' => 'No project found.'], 422);
        }

        $task = Task::create([
            'project_id' => $projectId,
            'title' => $data['title'],
            'description' => $data['description'] ?? 'Created via Standalone Data Analysis Tool API.',
            'category' => $data['category'] ?? 'Operations Analytics',
            'priority' => $data['priority'] ?? 'medium',
            'status' => 'pending',
        ]);

        return response()->json(['ok' => true, 'data' => $task], 201);
    }
}