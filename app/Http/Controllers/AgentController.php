<?php

namespace App\Http\Controllers;

use App\Models\AgentConversation;
use App\Models\AgentMessage;
use App\Models\Document;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Services\KmdbService;
use App\Services\McpToolService;
use App\Services\OllamaQwenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AgentController extends Controller
{
    public function index(Request $request): View
    {
        $projects = Project::orderBy('name')->get();
        $conversation = AgentConversation::with('messages')->latest()->first();

        $stats = [
            'projects' => Project::count(),
            'open_tasks' => Task::where('status', '!=', 'completed')->count(),
            'open_issues' => Issue::whereIn('status', ['open', 'investigating'])->count(),
            'kmdb_docs' => Document::count(),
        ];

        $recentDrafts = Document::where('status', 'draft')->latest()->limit(5)->get();

        return view('agent.index', [
            'projects' => $projects,
            'conversation' => $conversation,
            'messages' => $conversation?->messages ?? collect(),
            'stats' => $stats,
            'recentDrafts' => $recentDrafts,
            'pendingAction' => session('pending_mcp_action'),
        ]);
    }

    public function sendMessage(
        Request $request,
        KmdbService $kmdb,
        OllamaQwenService $qwen,
        McpToolService $mcp
    ): RedirectResponse {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'project_id' => ['nullable', 'exists:projects,id'],
        ]);

        $projectId = !empty($data['project_id']) ? (int) $data['project_id'] : null;

        $conversation = AgentConversation::firstOrCreate(
            ['title' => 'Telecom PM Assistant Session'],
            ['project_id' => $projectId]
        );

        AgentMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $data['message'],
        ]);

        $intent = $mcp->detectToolIntent($data['message'], $projectId);

        if ($intent['type'] === 'confirm_write') {
            session(['pending_mcp_action' => $intent]);

            AgentMessage::create([
                'conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => "Confirmation required before saving to database:\n• " . $intent['summary'] . "\n\nPlease click 'Confirm Action' below to proceed.",
                'provider' => 'mcp',
                'model_name' => 'mcp-guardrail',
            ]);

            return redirect()->route('agent.index');
        }

        if ($intent['type'] === 'read') {
            $toolOutput = $mcp->executeReadTool($intent['tool'], $projectId);

            AgentMessage::create([
                'conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => $toolOutput,
                'provider' => 'mcp',
                'model_name' => $intent['tool'],
            ]);

            return redirect()->route('agent.index');
        }

        $rag = $kmdb->askWithContext($data['message'], $qwen, $projectId);
        $replyText = $rag['ok'] ? $rag['answer'] : ('Error: ' . ($rag['error'] ?? 'Qwen unavailable'));

        if ($rag['ok'] && !empty($rag['sources'])) {
            $codes = collect($rag['sources'])->map(fn($s) => $s['doc_code'] . ' ' . $s['version'])->unique()->implode(', ');
            $replyText .= "\n\nSources: " . $codes;
        }

        AgentMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $replyText,
            'provider' => 'ollama',
            'model_name' => $rag['model'] ?? 'qwen2.5:3b',
            'meta_json' => ['sources' => $rag['sources'] ?? []],
        ]);

        return redirect()->route('agent.index');
    }

    public function confirmAction(McpToolService $mcp): RedirectResponse
    {
        $pending = session()->pull('pending_mcp_action');
        if (!$pending || empty($pending['tool'])) {
            return redirect()->route('agent.index')->with('status', 'No pending action to confirm.');
        }

        $resultText = $mcp->executeConfirmedWrite($pending['tool'], $pending['payload'] ?? []);

        $conversation = AgentConversation::latest()->first();
        if ($conversation) {
            AgentMessage::create([
                'conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => $resultText,
                'provider' => 'mcp',
                'model_name' => $pending['tool'],
            ]);
        }

        return redirect()->route('agent.index')->with('status', $resultText);
    }

    public function generateDraft(
        Request $request,
        KmdbService $kmdb,
        OllamaQwenService $qwen
    ): RedirectResponse {
        $data = $request->validate([
            'topic' => ['required', 'string', 'max:200'],
            'doc_type' => ['required', 'in:SOP,MOP'],
            'project_id' => ['nullable', 'exists:projects,id'],
        ]);

        $projectId = !empty($data['project_id']) ? (int) $data['project_id'] : null;
        $res = $kmdb->generateDraftDocument($data['topic'], $data['doc_type'], $qwen, $projectId);

        if (!$res['ok']) {
            return redirect()->route('agent.index')->withErrors(['topic' => $res['error']]);
        }

        return redirect()->route('agent.index')->with(
            'status',
            "AI Draft created ({$res['document']->doc_code}) and saved as 'draft' in KMDB!"
        );
    }
}