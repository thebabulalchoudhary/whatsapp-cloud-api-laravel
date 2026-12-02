<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WhatsApp Business Cloud API Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f4f6f9;
        }
        .navbar-brand i {
            color: #25D366;
        }
        .stat-card {
            border: 0;
            border-radius: 0.75rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.04);
        }
        .card-panel {
            border: 0;
            border-radius: 0.75rem;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.05);
        }
        .wa-id-cell {
            max-width: 170px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-family: monospace;
            font-size: 0.82rem;
        }
        .message-cell {
            max-width: 280px;
            word-break: break-word;
        }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="{{ route('dashboard') }}">
            <i class="bi bi-whatsapp me-2"></i>WhatsApp Business Cloud API
        </a>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-secondary">Graph {{ $configStatus['api_version'] }}</span>
            @if ($configStatus['configured'])
                <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>API Configured</span>
            @else
                <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle me-1"></i>Credentials Missing</span>
            @endif
        </div>
    </div>
</nav>

<main class="container py-4">
    {{-- Flash Alerts --}}
    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-exclamation-octagon-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <strong>Validation Error:</strong>
            <ul class="mb-0 mt-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- Connection & Credential Summary --}}
    <div class="card card-panel mb-4">
        <div class="card-body d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
            <div>
                <h5 class="card-title mb-1">Meta Cloud API Connection</h5>
                <div class="text-muted small d-flex flex-wrap gap-3">
                    <span>
                        <strong>WABA ID:</strong>
                        <code>{{ $configStatus['business_account_id_masked'] ?? 'Not Set' }}</code>
                    </span>
                    <span>
                        <strong>Phone Number ID:</strong>
                        <code>{{ $configStatus['phone_number_id_masked'] ?? 'Not Set' }}</code>
                    </span>
                    <span>
                        <strong>Access Token:</strong>
                        @if ($configStatus['access_token_configured'])
                            <span class="text-success fw-semibold">Configured (Hidden)</span>
                        @else
                            <span class="text-danger fw-semibold">Missing</span>
                        @endif
                    </span>
                    <span>
                        <strong>Webhook Secret:</strong>
                        @if ($configStatus['app_secret_configured'])
                            <span class="text-success fw-semibold">Configured (Hidden)</span>
                        @else
                            <span class="text-danger fw-semibold">Missing</span>
                        @endif
                    </span>
                    <span>
                        <strong>Webhook Events Logged:</strong> {{ $recentWebhookCount }}
                    </span>
                </div>
            </div>
            <form method="POST" action="{{ route('dashboard.verify-connection') }}">
                @csrf
                <button type="submit" class="btn btn-outline-success btn-sm" @disabled(! $configStatus['configured'])>
                    <i class="bi bi-shield-check me-1"></i>Verify Connection
                </button>
            </form>
        </div>
    </div>

    {{-- KPI Stats --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card stat-card h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase fw-semibold">Total Sent</div>
                    <div class="fs-2 fw-bold text-primary mt-1">{{ $stats['total_sent'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase fw-semibold">Incoming Messages</div>
                    <div class="fs-2 fw-bold text-info mt-1">{{ $stats['total_incoming'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase fw-semibold">Delivered / Read</div>
                    <div class="fs-2 fw-bold text-success mt-1">{{ $stats['delivered'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card h-100">
                <div class="card-body">
                    <div class="text-muted small text-uppercase fw-semibold">Failed</div>
                    <div class="fs-2 fw-bold text-danger mt-1">{{ $stats['failed'] }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        {{-- Send Test Message Panel --}}
        <div class="col-lg-4">
            <div class="card card-panel h-100">
                <div class="card-header bg-white border-bottom pt-3">
                    <ul class="nav nav-tabs card-header-tabs" id="sendTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="text-tab" data-bs-toggle="tab" data-bs-target="#text-pane" type="button" role="tab">
                                <i class="bi bi-chat-text me-1"></i>Text Message
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="template-tab" data-bs-toggle="tab" data-bs-target="#template-pane" type="button" role="tab">
                                <i class="bi bi-file-earmark-text me-1"></i>Template
                            </button>
                        </li>
                    </ul>
                </div>
                <div class="card-body">
                    <div class="tab-content">
                        {{-- Text Message Form --}}
                        <div class="tab-pane fade show active" id="text-pane" role="tabpanel">
                            <form method="POST" action="{{ route('dashboard.send-message') }}">
                                @csrf
                                <div class="mb-3">
                                    <label for="text_to" class="form-label">Recipient Phone Number</label>
                                    <input type="text" class="form-control" id="text_to" name="to"
                                           value="{{ old('to') }}" placeholder="e.g., 919876543210" required>
                                    <div class="form-text">Include country code without <code>+</code>.</div>
                                </div>
                                <div class="mb-3">
                                    <label for="text_message" class="form-label">Message</label>
                                    <textarea class="form-control" id="text_message" name="message" rows="4"
                                              placeholder="Hello! This is a WhatsApp Cloud API test." required>{{ old('message') }}</textarea>
                                </div>
                                <button type="submit" class="btn btn-success w-100">
                                    <i class="bi bi-send me-1"></i>Send Text Message
                                </button>
                            </form>
                        </div>

                        {{-- Template Message Form --}}
                        <div class="tab-pane fade" id="template-pane" role="tabpanel">
                            <form method="POST" action="{{ route('dashboard.send-template') }}">
                                @csrf
                                <div class="mb-3">
                                    <label for="tpl_to" class="form-label">Recipient Phone Number</label>
                                    <input type="text" class="form-control" id="tpl_to" name="to"
                                           value="{{ old('to') }}" placeholder="e.g., 919876543210" required>
                                </div>
                                <div class="mb-3">
                                    <label for="template_name" class="form-label">Template Name</label>
                                    <input type="text" class="form-control" id="template_name" name="template_name"
                                           value="{{ old('template_name', 'hello_world') }}" placeholder="hello_world" required>
                                </div>
                                <div class="mb-3">
                                    <label for="language_code" class="form-label">Language Code</label>
                                    <input type="text" class="form-control" id="language_code" name="language_code"
                                           value="{{ old('language_code', 'en_US') }}" placeholder="en_US" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Body Parameters (Optional)</label>
                                    <input type="text" class="form-control mb-2" name="parameters[]" placeholder="Parameter {{1}}">
                                    <input type="text" class="form-control" name="parameters[]" placeholder="Parameter {{2}}">
                                </div>
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-send-check me-1"></i>Send Template Message
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Recent Message History Table --}}
        <div class="col-lg-8">
            <div class="card card-panel h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                    <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Recent Message History</h5>
                    <a href="{{ url('/api/whatsapp/messages') }}" target="_blank" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-braces me-1"></i>JSON API
                    </a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th>Direction</th>
                            <th>Type</th>
                            <th>From / To</th>
                            <th>Message</th>
                            <th>Status</th>
                            <th>WA Message ID</th>
                            <th>Time</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($messages as $msg)
                            @php
                                $statusBadge = match ($msg->status) {
                                    'accepted' => 'bg-info text-dark',
                                    'sent' => 'bg-primary',
                                    'delivered' => 'bg-success',
                                    'read' => 'bg-success',
                                    'received' => 'bg-secondary',
                                    'failed' => 'bg-danger',
                                    default => 'bg-light text-dark',
                                };
                            @endphp
                            <tr>
                                <td>
                                    @if ($msg->direction === 'outgoing')
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                            <i class="bi bi-arrow-up-right"></i> Outgoing
                                        </span>
                                    @else
                                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                                            <i class="bi bi-arrow-down-left"></i> Incoming
                                        </span>
                                    @endif
                                </td>
                                <td><span class="badge bg-light text-dark border">{{ $msg->message_type }}</span></td>
                                <td class="small">
                                    <div><strong>From:</strong> {{ $msg->from_number ?? '—' }}</div>
                                    <div><strong>To:</strong> {{ $msg->to_number ?? '—' }}</div>
                                </td>
                                <td class="message-cell small">{{ $msg->message }}</td>
                                <td>
                                    <span class="badge {{ $statusBadge }} text-uppercase">{{ $msg->status }}</span>
                                </td>
                                <td class="wa-id-cell" title="{{ $msg->wa_message_id ?? 'N/A' }}">
                                    {{ $msg->wa_message_id ?? '—' }}
                                </td>
                                <td class="small text-muted text-nowrap">
                                    {{ ($msg->timestamp ?? $msg->created_at)?->format('Y-m-d H:i:s') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-5">
                                    <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                    No messages recorded yet. Send a test message or trigger a webhook to see activity here.
                                </td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($messages->hasPages())
                    <div class="card-footer bg-white">
                        {{ $messages->links('pagination::bootstrap-5') }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
