<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Assistant & Dashboard - Telecom PM POC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
        <div class="container">
            <a class="navbar-brand fw-bold" href="{{ route('agent.index') }}">Telecom PM POC</a>
            <div class="navbar-nav">
                <a class="nav-link active" href="{{ route('agent.index') }}">Dashboard & AI Agent</a>
                <a class="nav-link" href="{{ route('kmdb.index') }}">KMDB Portal</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger mb-3">
                @foreach ($errors->all() as $err)
                <div>{{ $err }}</div> @endforeach
            </div>
        @endif

        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="card shadow-sm border-primary">
                    <div class="card-body">
                        <div class="text-muted small">Active Projects</div>
                        <div class="fs-4 fw-bold text-primary">{{ $stats['projects'] }}</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card shadow-sm border-warning">
                    <div class="card-body">
                        <div class="text-muted small">Open Tasks</div>
                        <div class="fs-4 fw-bold text-warning">{{ $stats['open_tasks'] }}</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card shadow-sm border-danger">
                    <div class="card-body">
                        <div class="text-muted small">Open Issues</div>
                        <div class="fs-4 fw-bold text-danger">{{ $stats['open_issues'] }}</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card shadow-sm border-success">
                    <div class="card-body">
                        <div class="text-muted small">KMDB Docs</div>
                        <div class="fs-4 fw-bold text-success">{{ $stats['kmdb_docs'] }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card shadow-sm">
                    <div class="card-header bg-dark text-white fw-semibold">
                        AI Assistant (Local Qwen 2.5 + KMDB + MCP Actions)
                    </div>
                    <div class="card-body" style="max-height: 380px; overflow-y: auto;">
                        @forelse ($messages as $msg)
                            <div
                                class="mb-3 p-2 rounded {{ $msg->role === 'user' ? 'bg-primary text-white ms-4' : 'bg-white border me-4' }}">
                                <div class="small opacity-75 mb-1">
                                    <strong>{{ strtoupper($msg->role) }}</strong>
                                    @if ($msg->model_name) ({{ $msg->model_name }}) @endif
                                </div>
                                <div style="white-space: pre-line;">{{ $msg->content }}</div>
                            </div>
                        @empty
                            <div class="text-muted small">
                                Try asking:<br>
                                • <em>"What are the steps in Network Maintenance SOP?"</em><br>
                                • <em>"Show open issues"</em> or <em>"List tasks"</em><br>
                                • <em>"Create high priority task to verify router backup"</em>
                            </div>
                        @endforelse
                    </div>

                    @if ($pendingAction)
                        <div class="card-footer bg-warning-subtle border-top">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="small fw-semibold">Pending MCP Write: {{ $pendingAction['summary'] }}</span>
                                <form method="POST" action="{{ route('agent.confirm') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-success">Confirm Action</button>
                                </form>
                            </div>
                        </div>
                    @endif

                    <div class="card-footer bg-white">
                        <form method="POST" action="{{ route('agent.chat') }}" class="row g-2">
                            @csrf
                            <div class="col-md-8">
                                <input type="text" name="message" class="form-control"
                                    placeholder="Ask KMDB, list issues, or create a task..." required>
                            </div>
                            <div class="col-md-2">
                                <select name="project_id" class="form-select">
                                    <option value="">All</option>
                                    @foreach ($projects as $proj)
                                        <option value="{{ $proj->id }}">{{ $proj->code }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2 d-grid">
                                <button type="submit" class="btn btn-primary">Send</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-success text-white fw-semibold">
                        AI SOP / MOP Draft Generator
                    </div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('agent.draft') }}">
                            @csrf
                            <div class="mb-2">
                                <label class="form-label">Document Type</label>
                                <select name="doc_type" class="form-select">
                                    <option value="SOP">SOP (Standard Operating Procedure)</option>
                                    <option value="MOP">MOP (Method of Procedure)</option>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Topic / Activity</label>
                                <input type="text" name="topic" class="form-control"
                                    placeholder="e.g. Daily Fiber Link Health Check" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Project (Optional)</label>
                                <select name="project_id" class="form-select">
                                    <option value="">Global / None</option>
                                    @foreach ($projects as $proj)
                                        <option value="{{ $proj->id }}">{{ $proj->code }} - {{ $proj->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="btn btn-success w-100">Generate Draft with Qwen</button>
                        </form>
                    </div>
                </div>

                <div class="card shadow-sm">
                    <div class="card-header fw-semibold">Recent AI Drafts (Pending Approval)</div>
                    <ul class="list-group list-group-flush">
                        @forelse ($recentDrafts as $draft)
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-semibold small">{{ $draft->title }}</div>
                                    <div class="text-muted" style="font-size: 12px;">{{ $draft->doc_code }} •
                                        {{ $draft->version }}</div>
                                </div>
                                <span class="badge bg-warning text-dark">{{ $draft->status }}</span>
                            </li>
                        @empty
                            <li class="list-group-item text-muted small">No AI drafts generated yet.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
    </div>
</body>

</html>