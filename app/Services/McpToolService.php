<?php

namespace App\Services;

use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;

class McpToolService
{
    public function detectToolIntent(string $message, ?int $projectId = null): array
    {
        $lower = mb_strtolower(trim($message));

        if (preg_match('/\b(create|add|new|assign)\b.*\btask\b/i', $message)) {
            $title = trim(preg_replace('/^(please\s+)?(create|add|make)\s+(a\s+)?(new\s+)?task\s*(to|for|:|-)?\s*/i', '', $message) ?? '');
            if ($title === '' || mb_strlen($title) < 3) {
                $title = 'Follow-up Telecom Operational Check';
            }

            $priority = 'medium';
            if (str_contains($lower, 'high') || str_contains($lower, 'urgent')) {
                $priority = 'high';
            } elseif (str_contains($lower, 'low')) {
                $priority = 'low';
            }

            $project = $projectId ? Project::find($projectId) : Project::first();

            return [
                'type' => 'confirm_write',
                'tool' => 'create_task',
                'summary' => "Create task \"{$title}\" (Priority: {$priority})" . ($project ? " under {$project->code}" : ''),
                'payload' => [
                    'project_id' => $project?->id,
                    'title' => ucfirst($title),
                    'category' => 'Operations',
                    'priority' => $priority,
                    'status' => 'pending',
                ],
            ];
        }

        if (str_contains($lower, 'issue') || str_contains($lower, 'incident') || str_contains($lower, 'ticket')) {
            return ['type' => 'read', 'tool' => 'list_open_issues'];
        }

        if (str_contains($lower, 'task') || str_contains($lower, 'pending work')) {
            return ['type' => 'read', 'tool' => 'list_tasks'];
        }

        return ['type' => 'kmdb_qa'];
    }

    public function executeReadTool(string $tool, ?int $projectId = null): string
    {
        if ($tool === 'list_open_issues') {
            $issues = Issue::with('project')
                ->when($projectId, fn($q) => $q->where('project_id', $projectId))
                ->whereIn('status', ['open', 'investigating'])
                ->latest()
                ->limit(10)
                ->get();

            if ($issues->isEmpty()) {
                return 'No open issues found right now.';
            }

            return "Open Issues:\n" . $issues->map(
                fn($i) => "- [{$i->ticket_no}] {$i->title} (Severity: {$i->severity}, Status: {$i->status})"
            )->implode("\n");
        }

        if ($tool === 'list_tasks') {
            $tasks = Task::with('project')
                ->when($projectId, fn($q) => $q->where('project_id', $projectId))
                ->latest()
                ->limit(10)
                ->get();

            if ($tasks->isEmpty()) {
                return 'No tasks found.';
            }

            return "Current Tasks:\n" . $tasks->map(
                fn($t) => "- #{$t->id} {$t->title} [{$t->status} | Priority: {$t->priority}]"
            )->implode("\n");
        }

        return 'Unknown read tool.';
    }

    public function executeConfirmedWrite(string $tool, array $payload): string
    {
        if ($tool === 'create_task') {
            $projectId = $payload['project_id'] ?? Project::value('id');
            if (!$projectId) {
                return 'Cannot create task: no project exists in database yet.';
            }

            $task = Task::create([
                'project_id' => $projectId,
                'title' => (string) ($payload['title'] ?? 'New Task'),
                'description' => (string) ($payload['description'] ?? 'Created via MCP Assistant after user confirmation.'),
                'category' => (string) ($payload['category'] ?? 'Operations'),
                'priority' => (string) ($payload['priority'] ?? 'medium'),
                'status' => 'pending',
            ]);

            return "Confirmed & Created Task #{$task->id}: {$task->title} (Priority: {$task->priority}, Status: {$task->status}).";
        }

        return 'Unsupported write action.';
    }
}