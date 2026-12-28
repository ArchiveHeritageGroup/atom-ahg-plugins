@extends('layouts.page')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="mb-0"><i class="fas fa-puzzle-piece"></i> {{ __('Plugin Management') }}</h1>
    <a href="{{ url_for(['module' => 'ahgSettings', 'action' => 'index']) }}" class="btn btn-outline-secondary">
        <i class="fas fa-arrow-left me-1"></i>{{ __('Back to AHG Settings') }}
    </a>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <div class="row align-items-center">
            <div class="col-auto">
                <strong><i class="fas fa-filter me-2"></i>Category</strong>
                <div class="btn-group btn-group-sm ms-2" role="group">
                    <button type="button" class="btn btn-outline-primary active" data-filter="all">All</button>
                    @foreach ($categories as $key => $cat)
                    <button type="button" class="btn btn-outline-{{ $cat['class'] }}" data-filter="{{ $key }}">
                        <i class="fas {{ $cat['icon'] }} me-1"></i>{{ $cat['label'] }}
                    </button>
                    @endforeach
                </div>
            </div>
            <div class="col-auto">
                <strong><i class="fas fa-toggle-on me-2"></i>Status</strong>
                <div class="btn-group btn-group-sm ms-2" role="group">
                    <button type="button" class="btn btn-outline-primary active" data-status="all">All</button>
                    <button type="button" class="btn btn-outline-success" data-status="enabled">
                        <i class="fas fa-check me-1"></i>Enabled
                    </button>
                    <button type="button" class="btn btn-outline-secondary" data-status="disabled">
                        <i class="fas fa-times me-1"></i>Disabled
                    </button>
                    <button type="button" class="btn btn-outline-dark" data-status="notinstalled">
                        <i class="fas fa-download me-1"></i>{{ __('Not installed') }}
                    </button>
                </div>
            </div>
            <div class="col-auto ms-auto">
                @php
                    $enabledCount = 0;
                    $disabledCount = 0;
                    $notInstalledCount = 0;
                    foreach ($plugins as $p) {
                        if (!empty($p['not_installed'])) { $notInstalledCount++; } elseif (!empty($p['is_enabled'])) { $enabledCount++; } else { $disabledCount++; }
                    }
                @endphp
                <span class="badge bg-success">{{ $enabledCount }} Enabled</span>
                <span class="badge bg-secondary">{{ $disabledCount }} Disabled</span>
                <span class="badge bg-dark">{{ $notInstalledCount }} {{ __('Not installed') }}</span>
                <span class="badge bg-primary">{{ count($plugins) }} Total</span>
            </div>
        </div>
    </div>
    <div class="card-body py-2 small text-muted" id="plugin-maturity-legend">
        <span class="badge bg-warning text-dark"><i class="fas fa-flask me-1"></i>{{ __('Preview') }}</span>
        {{ __('Off on new installs; an administrator may switch it on. A site where it is already on keeps it on.') }}
        <span class="badge bg-danger ms-3"><i class="fas fa-hourglass-end me-1"></i>{{ __('Deprecated') }}</span>
        {{ __('Still working; it will be removed no earlier than version 5.0.') }}
    </div>
</div>

<div class="row" id="plugins-grid">
    @if (empty($plugins))
    <div class="col-12">
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>No plugins found in database.
            Run <code>php bin/atom extension:discover</code> to see available plugins.
        </div>
    </div>
    @else
    @foreach ($plugins as $plugin)
    @php
        $isEnabled = !empty($plugin['is_enabled']);
        $notInstalled = !empty($plugin['not_installed']);
        $category = $plugin['category'] ?? 'other';
        $catInfo = $categories[$category] ?? $categories['other'];
    @endphp
    <div class="col-lg-4 col-md-6 mb-4 plugin-card"
         data-category="{{ $category }}"
         data-status="{{ $notInstalled ? 'notinstalled' : ($isEnabled ? 'enabled' : 'disabled') }}">
        <div class="card h-100 {{ $isEnabled ? '' : 'border-secondary opacity-75' }}">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="badge bg-{{ $catInfo['class'] }}">
                    <i class="fas {{ $catInfo['icon'] }} me-1"></i>{{ $catInfo['label'] }}
                </span>
                <span>
                    @if (($plugin['maturity'] ?? 'stable') === 'preview')
                    <span class="badge bg-warning text-dark plugin-maturity" title="{{ __('Preview: off on new installs; an administrator may switch it on.') }}"><i class="fas fa-flask me-1"></i>{{ __('Preview') }}</span>
                    @elseif (($plugin['maturity'] ?? 'stable') === 'deprecated')
                    <span class="badge bg-danger plugin-maturity" title="{{ __('Deprecated: still working; it will be removed no earlier than version 5.0.') }}"><i class="fas fa-hourglass-end me-1"></i>{{ __('Deprecated') }}</span>
                    @endif
                    @if ($notInstalled)
                    <span class="badge bg-dark plugin-not-installed">{{ __('Not installed') }}</span>
                    @else
                    <span class="badge {{ $isEnabled ? 'bg-success' : 'bg-secondary' }}">
                        {{ $isEnabled ? 'Enabled' : 'Disabled' }}
                    </span>
                    @endif
                </span>
            </div>
            <div class="card-body">
                <h5 class="card-title">
                    <i class="fas fa-plug me-2 text-muted"></i>
                    {{ e($plugin['name']) }}
                    <a href="https://heratio.theahg.co.za/help/article/{{ strtolower($plugin['name']) }}"
                       target="_blank" rel="noopener"
                       class="float-end text-info text-decoration-none"
                       title="{{ __('Help for this plugin') }}">
                        <i class="fas fa-question-circle"></i>
                    </a>
                </h5>
                <p class="card-text text-muted small">
                    {{ e($plugin['description'] ?? 'No description available') }}
                </p>
                @if (!empty($plugin['version']))
                <small class="text-muted">
                    <i class="fas fa-code-branch me-1"></i>v{{ e($plugin['version']) }}
                </small>
                @endif
            </div>
            <div class="card-footer bg-white">
                <form method="post" action="{{ url_for(['module' => 'ahgSettings', 'action' => 'plugins']) }}" class="d-inline">
                    <input type="hidden" name="plugin_name" value="{{ e($plugin['name']) }}">
                    @php $isLocked = !empty($plugin['is_locked']); $isCore = !empty($plugin['is_core']); @endphp
                    @if ($notInstalled)
                    <button type="submit" name="plugin_action" value="install"
                            class="btn btn-sm btn-primary btn-plugin-install"
                            data-plugin-name="{{ e($plugin['name']) }}">
                        <i class="fas fa-download me-1"></i>{{ __('Install') }}
                    </button>
                    @elseif ($isCore)
                    <span class="badge bg-primary"><i class="fas fa-shield-alt me-1"></i>Core</span>
                    @elseif ($isLocked)
                    <span class="badge bg-secondary"><i class="fas fa-lock me-1"></i>Locked</span>
                    @elseif ($isEnabled)
                    <button type="submit" name="plugin_action" value="disable"
                            class="btn btn-sm btn-outline-danger btn-plugin-disable"
                            data-plugin-name="{{ e($plugin['name']) }}">
                        <i class="fas fa-power-off me-1"></i>Disable
                    </button>
                    @else
                    <button type="submit" name="plugin_action" value="enable"
                            class="btn btn-sm btn-success">
                        <i class="fas fa-check me-1"></i>Enable
                    </button>
                    @endif
                    @if (!empty($plugin['record_check_query']) && $isEnabled)
                    <span class="badge bg-info ms-1" title="This plugin has a record check query - cannot be disabled if records exist"><i class="fas fa-database me-1"></i>Record-linked</span>
                    @endif
                </form>
            </div>
        </div>
    </div>
    @endforeach
    @endif
</div>

<script @cspNonce>
document.addEventListener('DOMContentLoaded', function() {
    var activeCategory = 'all';
    var activeStatus = 'all';
    var cards = document.querySelectorAll('.plugin-card');

    function filterCards() {
        cards.forEach(function(card) {
            var catMatch = (activeCategory === 'all' || card.dataset.category === activeCategory);
            var statusMatch = (activeStatus === 'all' || card.dataset.status === activeStatus);
            card.style.display = (catMatch && statusMatch) ? '' : 'none';
        });
    }

    // Category filter buttons
    document.querySelectorAll('.card-header [data-filter]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.card-header [data-filter]').forEach(function(b) { b.classList.remove('active'); });
            btn.classList.add('active');
            activeCategory = btn.dataset.filter;
            filterCards();
        });
    });

    // Status filter buttons
    document.querySelectorAll('.card-header [data-status]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.card-header [data-status]').forEach(function(b) { b.classList.remove('active'); });
            btn.classList.add('active');
            activeStatus = btn.dataset.status;
            filterCards();
        });
    });

    // Install button confirmation
    document.querySelectorAll('.btn-plugin-install').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            if (!confirm({!! json_encode(__('Install and enable this plugin? Its database tables are created now.')) !!} + ' ' + btn.dataset.pluginName)) {
                e.preventDefault();
            }
        });
    });

    // Disable button confirmation
    document.querySelectorAll('.btn-plugin-disable').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            if (!confirm('Disable ' + btn.dataset.pluginName + '?')) {
                e.preventDefault();
            }
        });
    });
});
</script>
@endsection
