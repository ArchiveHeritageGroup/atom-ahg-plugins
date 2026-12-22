@extends('layouts.page')

@section('content')
<style @cspNonce>
/* Page header bar - Primary colour */
.ahg-settings-page .page-header {
    background-color: var(--ahg-primary, #005837) !important;
    color: #fff !important;
    padding: 1rem 1.5rem;
    border-radius: 0.375rem;
}
.ahg-settings-page .page-header * { color: #fff !important; }
.ahg-settings-page .page-header .text-muted { color: rgba(255,255,255,0.75) !important; }
/* Sidebar active item - Secondary colour */
.ahg-settings-page .list-group-item.active {
    background-color: var(--ahg-secondary, #37A07F) !important;
    border-color: var(--ahg-secondary, #37A07F) !important;
    color: #fff !important;
}
/* Sidebar column background and text */
.ahg-settings-page .col-md-3 .card {
    background-color: var(--ahg-sidebar-bg, #f8f9fa);
}
.ahg-settings-page .col-md-3 .list-group-item:not(.active) {
    color: var(--ahg-sidebar-text, #333) !important;
    background-color: var(--ahg-sidebar-bg, #f8f9fa) !important;
}
/* Card headers */
.ahg-settings-page .card-header {
    background-color: var(--ahg-card-header-bg, #005837) !important;
    color: var(--ahg-card-header-text, #fff) !important;
}
.ahg-settings-page .card-header * {
    color: var(--ahg-card-header-text, #fff) !important;
}
/* Buttons - use background shorthand to override webpack gradients */
.ahg-settings-page .btn-outline-secondary,
.ahg-settings-page a.btn-outline-secondary,
.ahg-settings-page .btn-primary,
.ahg-settings-page a.btn-primary {
    background: var(--ahg-button-bg, var(--ahg-btn-bg, #005837)) !important;
    border-color: var(--ahg-button-bg, var(--ahg-btn-bg, #005837)) !important;
    color: var(--ahg-button-text, var(--ahg-btn-text, #fff)) !important;
}
.ahg-settings-page .btn-outline-danger,
.ahg-settings-page a.btn-outline-danger {
    background: var(--ahg-danger, #dc3545) !important;
    border-color: var(--ahg-danger, #dc3545) !important;
    color: #fff !important;
}
.ahg-settings-page .btn:hover { filter: brightness(0.9); }
/* Sample preview button */
.ahg-settings-page #preview-button {
    background: var(--ahg-button-bg, var(--ahg-btn-bg, #005837)) !important;
    color: var(--ahg-button-text, var(--ahg-btn-text, #fff)) !important;
}
</style>
<div class="ahg-settings-page">
    <!-- Back to Overview Link -->
    <div class="mb-3">
        <a href="{{ url_for(['module' => 'ahgSettings', 'action' => 'index']) }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i>{{ __('Back to Settings Overview') }}
        </a>
    </div>

    <!-- Page Header -->
    <div class="page-header mb-4">
        <h1><i class="fas fa-cogs"></i> {{ __('AHG Settings') }}</h1>
        <p class="text-muted">{{ __('Configure AHG theme and plugin settings') }}</p>
    </div>

    <div class="row">
        <!-- Sidebar Navigation -->
        <div class="col-md-3">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-list"></i> {{ __('Settings Sections') }}</h5>
                </div>
                <div class="list-group list-group-flush">
                    @foreach ($sections as $sectionKey => $sectionInfo)
                        <a href="{{ url_for(['module' => 'ahgSettings', 'action' => 'section', 'section' => $sectionKey]) }}"
                           class="list-group-item list-group-item-action {{ $currentSection === $sectionKey ? 'active' : '' }}">
                            <i class="fas {{ $sectionInfo['icon'] }} fa-fw mr-2"></i>
                            {{ __($sectionInfo['label']) }}
                        </a>
                    @endforeach
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-bolt"></i> {{ __('Quick Actions') }}</h5>
                </div>
                <div class="card-body">
                    <a href="{{ url_for(['module' => 'ahgSettings', 'action' => 'export']) }}" class="btn btn-outline-secondary btn-sm btn-block mb-2">
                        <i class="fas fa-download"></i> {{ __('Export Settings') }}
                    </a>
                    <a href="{{ url_for(['module' => 'ahgSettings', 'action' => 'import']) }}" class="btn btn-outline-secondary btn-sm btn-block mb-2">
                        <i class="fas fa-upload"></i> {{ __('Import Settings') }}
                    </a>
                    <a href="{{ url_for(['module' => 'ahgSettings', 'action' => 'reset', 'section' => $currentSection]) }}"
                       class="btn btn-outline-danger btn-sm btn-block"
                       data-ahg-confirm="{{ __('Reset all settings in this section to defaults?') }}">
                        <i class="fas fa-undo"></i> {{ __('Reset to Defaults') }}
                    </a>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="col-md-9">
            <div class="card">
                <div class="card-header">
                    <h4 class="mb-0">
                        <i class="fas {{ $sections[$currentSection]['icon'] }}"></i>
                        {{ __($sections[$currentSection]['label']) }}
                    </h4>
                    <small class="text-muted">{{ __($sections[$currentSection]['description'] ?? '') }}</small>
                </div>
                <div class="card-body">
                    <form method="post" action="{{ url_for(['module' => 'ahgSettings', 'action' => 'section', 'section' => $currentSection]) }}" id="settings-form">

                        @switch($currentSection)
                            @case('whatsapp')
                                <fieldset class="mb-4">
                                    <legend>{{ __('WhatsApp Bubble') }}</legend>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Enable') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="whatsapp_bubble_enabled" name="settings[whatsapp_bubble_enabled]" value="true" {{ ($settings['whatsapp_bubble_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="whatsapp_bubble_enabled">{{ __('Show the floating WhatsApp button') }}</label>
                                            </div>
                                            <small class="form-text text-muted">{{ __('Visible to every visitor, including those who are not logged in. It stays hidden until a number is set below.') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="whatsapp_bubble_number">{{ __('WhatsApp number') }}</label>
                                        <div class="col-sm-9">
                                            <input type="text" class="form-control" id="whatsapp_bubble_number" name="settings[whatsapp_bubble_number]" value="{{ e($settings['whatsapp_bubble_number'] ?? '') }}" placeholder="27648830533">
                                            <small class="form-text text-muted">{{ __('Country code first, digits only. 27648830533 for +27 64 883 0533. Spaces, dashes and a leading plus are stripped automatically.') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="whatsapp_bubble_message">{{ __('Pre-filled message') }}</label>
                                        <div class="col-sm-9">
                                            <input type="text" class="form-control" id="whatsapp_bubble_message" name="settings[whatsapp_bubble_message]" value="{{ e($settings['whatsapp_bubble_message'] ?? '') }}">
                                            <small class="form-text text-muted">{{ __('Optional. Text the visitor starts with, which is useful for telling enquiries apart. Leave empty for a blank chat.') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="whatsapp_bubble_label">{{ __('Button label') }}</label>
                                        <div class="col-sm-9">
                                            <input type="text" class="form-control" id="whatsapp_bubble_label" name="settings[whatsapp_bubble_label]" value="{{ e($settings['whatsapp_bubble_label'] ?? '') }}">
                                            <small class="form-text text-muted">{{ __('Tooltip and screen-reader label. Defaults to "Chat with us on WhatsApp".') }}</small>
                                        </div>
                                    </div>
                                </fieldset>
                                @break

                            @case('general')
                                <!-- General Settings -->
                                <fieldset class="mb-4">
                                    <legend>{{ __('Theme Configuration') }}</legend>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Enable AHG Theme') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="ahg_theme_enabled" name="settings[ahg_theme_enabled]" value="true" {{ $settings['ahg_theme_enabled'] ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="ahg_theme_enabled">{{ __('Use AHG theme customizations') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_active_theme">{{ __('Active Theme') }}</label>
                                        <div class="col-sm-9">
                                            @php $activeTheme = $settings['ahg_active_theme'] ?? 'ahgThemeB5Plugin'; @endphp
                                            <select class="form-control" id="ahg_active_theme" name="settings[ahg_active_theme]">
                                                <option value="ahgThemeB5Plugin" {{ $activeTheme === 'ahgThemeB5Plugin' ? 'selected' : '' }}>{{ __('AHG Heratio (Bootstrap 5)') }}</option>
                                                <option value="arDominionB5Plugin" {{ $activeTheme === 'arDominionB5Plugin' ? 'selected' : '' }}>{{ __('Base AtoM (Dominion B5)') }}</option>
                                            </select>
                                            <small class="form-text text-muted">{{ __('Selecting a non-Heratio theme switches the site to vanilla base AtoM. Applied on save (cache is rebuilt).') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_logo_path">{{ __('Custom Logo') }}</label>
                                        <div class="col-sm-9">
                                            <input type="text" class="form-control" id="ahg_logo_path" name="settings[ahg_logo_path]" value="{{ e($settings['ahg_logo_path'] ?? '') }}" placeholder="/uploads/logo.png">
                                            <small class="form-text text-muted">{{ __('Path to custom logo image') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_primary_color">{{ __('Primary Color') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="color" class="form-control form-control-color" id="ahg_primary_color_picker" value="{{ e($settings['ahg_primary_color'] ?? '#1a5f7a') }}" data-ahg-style="width: 50px; padding: 2px;">
                                                <input type="text" class="form-control" id="ahg_primary_color" name="settings[ahg_primary_color]" value="{{ e($settings['ahg_primary_color'] ?? '#1a5f7a') }}">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_secondary_color">{{ __('Secondary Color') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="color" class="form-control form-control-color" id="ahg_secondary_color_picker" value="{{ e($settings['ahg_secondary_color'] ?? '#57837b') }}" data-ahg-style="width: 50px; padding: 2px;">
                                                <input type="text" class="form-control" id="ahg_secondary_color" name="settings[ahg_secondary_color]" value="{{ e($settings['ahg_secondary_color'] ?? '#57837b') }}">
                                            </div>
                                        </div>
                                    </div>

                                    <hr class="my-4">
                                    <h6 class="text-muted mb-3"><i class="fas fa-palette me-2"></i>{{ __('Extended Color Options') }}</h6>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_card_header_bg">{{ __('Card Header Background') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="color" class="form-control form-control-color" id="ahg_card_header_bg_picker" value="{{ e($settings['ahg_card_header_bg'] ?? '#1a5f2a') }}" data-ahg-style="width: 50px; padding: 2px;">
                                                <input type="text" class="form-control" id="ahg_card_header_bg" name="settings[ahg_card_header_bg]" value="{{ e($settings['ahg_card_header_bg'] ?? '#1a5f2a') }}">
                                            </div>
                                            <small class="form-text text-muted">{{ __('Background color for card headers') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_card_header_text">{{ __('Card Header Text') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="color" class="form-control form-control-color" id="ahg_card_header_text_picker" value="{{ e($settings['ahg_card_header_text'] ?? '#ffffff') }}" data-ahg-style="width: 50px; padding: 2px;">
                                                <input type="text" class="form-control" id="ahg_card_header_text" name="settings[ahg_card_header_text]" value="{{ e($settings['ahg_card_header_text'] ?? '#ffffff') }}">
                                            </div>
                                            <small class="form-text text-muted">{{ __('Text color for card headers') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_button_bg">{{ __('Button Background') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="color" class="form-control form-control-color" id="ahg_button_bg_picker" value="{{ e($settings['ahg_button_bg'] ?? '#1a5f2a') }}" data-ahg-style="width: 50px; padding: 2px;">
                                                <input type="text" class="form-control" id="ahg_button_bg" name="settings[ahg_button_bg]" value="{{ e($settings['ahg_button_bg'] ?? '#1a5f2a') }}">
                                            </div>
                                            <small class="form-text text-muted">{{ __('Background color for primary buttons') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_button_text">{{ __('Button Text') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="color" class="form-control form-control-color" id="ahg_button_text_picker" value="{{ e($settings['ahg_button_text'] ?? '#ffffff') }}" data-ahg-style="width: 50px; padding: 2px;">
                                                <input type="text" class="form-control" id="ahg_button_text" name="settings[ahg_button_text]" value="{{ e($settings['ahg_button_text'] ?? '#ffffff') }}">
                                            </div>
                                            <small class="form-text text-muted">{{ __('Text color for primary buttons') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_link_color">{{ __('Link Color') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="color" class="form-control form-control-color" id="ahg_link_color_picker" value="{{ e($settings['ahg_link_color'] ?? '#1a5f2a') }}" data-ahg-style="width: 50px; padding: 2px;">
                                                <input type="text" class="form-control" id="ahg_link_color" name="settings[ahg_link_color]" value="{{ e($settings['ahg_link_color'] ?? '#1a5f2a') }}">
                                            </div>
                                            <small class="form-text text-muted">{{ __('Color for hyperlinks') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_sidebar_bg">{{ __('Sidebar Background') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="color" class="form-control form-control-color" id="ahg_sidebar_bg_picker" value="{{ e($settings['ahg_sidebar_bg'] ?? '#f8f9fa') }}" data-ahg-style="width: 50px; padding: 2px;">
                                                <input type="text" class="form-control" id="ahg_sidebar_bg" name="settings[ahg_sidebar_bg]" value="{{ e($settings['ahg_sidebar_bg'] ?? '#f8f9fa') }}">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_sidebar_text">{{ __('Sidebar Text') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="color" class="form-control form-control-color" id="ahg_sidebar_text_picker" value="{{ e($settings['ahg_sidebar_text'] ?? '#333333') }}" data-ahg-style="width: 50px; padding: 2px;">
                                                <input type="text" class="form-control" id="ahg_sidebar_text" name="settings[ahg_sidebar_text]" value="{{ e($settings['ahg_sidebar_text'] ?? '#333333') }}">
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Preview Box -->
                                    <div class="form-group row mt-4">
                                        <label class="col-sm-3 col-form-label">{{ __('Preview') }}</label>
                                        <div class="col-sm-9">
                                            <div class="card" id="theme-preview-card">
                                                <div class="card-header" id="preview-card-header" data-ahg-style="background-color: {{ e($settings['ahg_card_header_bg'] ?? '#1a5f2a') }}; color: {{ e($settings['ahg_card_header_text'] ?? '#ffffff') }};">
                                                    <h6 class="mb-0" data-ahg-style="color: inherit;"><i class="fas fa-eye me-2"></i>Preview Header</h6>
                                                </div>
                                                <div class="card-body">
                                                    <p>Sample text with <a href="#" id="preview-link" data-ahg-style="color: {{ e($settings['ahg_link_color'] ?? '#1a5f2a') }};">a link</a>.</p>
                                                    <button type="button" class="btn" id="preview-button" data-ahg-style="background-color: {{ e($settings['ahg_button_bg'] ?? '#1a5f2a') }}; color: {{ e($settings['ahg_button_text'] ?? '#ffffff') }};">Sample Button</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_footer_text">{{ __('Footer Text') }}</label>
                                        <div class="col-sm-9">
                                            <input type="text" class="form-control" id="ahg_footer_text" name="settings[ahg_footer_text]" value="{{ e($settings['ahg_footer_text'] ?? '') }}">
                                        </div>
                                    </div>

                                        <div class="form-group row">
                                            <label class="col-sm-3 col-form-label">{{ __('Hide Error Banner') }}</label>
                                            <div class="col-sm-9">
                                                <div class="custom-control custom-switch">
                                                    <input type="checkbox" class="custom-control-input" id="hide_error_notifications" name="settings[hide_error_notifications]" value="true" {{ in_array(strtolower((string)($settings['hide_error_notifications'] ?? '')), ['1','true','yes','on'], true) ? 'checked' : '' }}>
                                                    <label class="custom-control-label" for="hide_error_notifications">{{ __('Hide the "open system errors" banner from administrators') }}</label>
                                                </div>
                                                <small class="form-text text-muted">{{ __('Hides the banner only. Errors are still recorded and remain readable under Error Log.') }}</small>
                                            </div>
                                        </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Show Branding') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="ahg_show_branding" name="settings[ahg_show_branding]" value="true" {{ ($settings['ahg_show_branding'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="ahg_show_branding">{{ __('Display AHG branding') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="ahg_custom_css">{{ __('Custom CSS') }}</label>
                                        <div class="col-sm-9">
                                            <textarea class="form-control font-monospace" id="ahg_custom_css" name="settings[ahg_custom_css]" rows="6" placeholder="/* Custom CSS styles */">{{ e($settings['ahg_custom_css'] ?? '') }}</textarea>
                                        </div>
                                    </div>
                                </fieldset>
                            @break

                            @case('spectrum')
                                <!-- Spectrum Settings -->
                                <fieldset class="mb-4">
                                    <legend>{{ __('Collections Management') }}</legend>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Enable Collections Procedures') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="spectrum_enabled" name="settings[spectrum_enabled]" value="true" {{ ($settings['spectrum_enabled'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="spectrum_enabled">{{ __('Enable Collections Procedures collections management') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="spectrum_default_currency">{{ __('Default Currency') }}</label>
                                        <div class="col-sm-9">
                                            <select class="form-control" id="spectrum_default_currency" name="settings[spectrum_default_currency]">
                                                @foreach (['ZAR' => 'South African Rand (ZAR)', 'USD' => 'US Dollar (USD)', 'EUR' => 'Euro (EUR)', 'GBP' => 'British Pound (GBP)'] as $code => $name)
                                                    <option value="{{ $code }}" {{ ($settings['spectrum_default_currency'] ?? 'ZAR') === $code ? 'selected' : '' }}>{{ $name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="spectrum_valuation_reminder_days">{{ __('Valuation Reminder') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="number" class="form-control" id="spectrum_valuation_reminder_days" name="settings[spectrum_valuation_reminder_days]" value="{{ $settings['spectrum_valuation_reminder_days'] ?? 365 }}" min="30" max="1825">
                                                <div class="input-group-append">
                                                    <span class="input-group-text">{{ __('days') }}</span>
                                                </div>
                                            </div>
                                            <small class="form-text text-muted">{{ __('Remind to re-value after this many days') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="spectrum_loan_default_period">{{ __('Default Loan Period') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="number" class="form-control" id="spectrum_loan_default_period" name="settings[spectrum_loan_default_period]" value="{{ $settings['spectrum_loan_default_period'] ?? 90 }}" min="1" max="365">
                                                <div class="input-group-append">
                                                    <span class="input-group-text">{{ __('days') }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="spectrum_condition_check_interval">{{ __('Condition Check Interval') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="number" class="form-control" id="spectrum_condition_check_interval" name="settings[spectrum_condition_check_interval]" value="{{ $settings['spectrum_condition_check_interval'] ?? 180 }}" min="30" max="730">
                                                <div class="input-group-append">
                                                    <span class="input-group-text">{{ __('days') }}</span>
                                                </div>
                                            </div>
                                            <small class="form-text text-muted">{{ __('Recommended interval between condition checks') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Auto-create Movements') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="spectrum_auto_create_movement" name="settings[spectrum_auto_create_movement]" value="true" {{ ($settings['spectrum_auto_create_movement'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="spectrum_auto_create_movement">{{ __('Automatically create movement records on location change') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Require Photos') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="spectrum_require_photos" name="settings[spectrum_require_photos]" value="true" {{ ($settings['spectrum_require_photos'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="spectrum_require_photos">{{ __('Require at least one photo for condition reports') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Email Notifications') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="spectrum_email_notifications" name="settings[spectrum_email_notifications]" value="true" {{ ($settings['spectrum_email_notifications'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="spectrum_email_notifications">{{ __('Send email notifications for task assignments and state transitions') }}</label>
                                            </div>
                                            <small class="form-text text-muted">{{ __('Requires SMTP to be configured in Email settings') }}</small>
                                        </div>
                                    </div>
                                </fieldset>
                            @break

                            @case('media')
                                <!-- Media Player Settings -->
                                <fieldset class="mb-4">
                                    <legend>{{ __('Media Player Configuration') }}</legend>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="media_player_type">{{ __('Player Type') }}</label>
                                        <div class="col-sm-9">
                                            <select class="form-control" id="media_player_type" name="settings[media_player_type]">
                                                <option value="basic" {{ ($settings['media_player_type'] ?? 'enhanced') === 'basic' ? 'selected' : '' }}>{{ __('Basic HTML5 Player') }}</option>
                                                <option value="enhanced" {{ ($settings['media_player_type'] ?? 'enhanced') === 'enhanced' ? 'selected' : '' }}>{{ __('Enhanced Player (Recommended)') }}</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Auto-play') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="media_autoplay" name="settings[media_autoplay]" value="true" {{ ($settings['media_autoplay'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="media_autoplay">{{ __('Auto-play media on load') }}</label>
                                            </div>
                                            <small class="form-text text-muted">{{ __('Note: Most browsers block autoplay with sound') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Show Controls') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="media_show_controls" name="settings[media_show_controls]" value="true" {{ ($settings['media_show_controls'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="media_show_controls">{{ __('Display player controls') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Loop Playback') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="media_loop" name="settings[media_loop]" value="true" {{ ($settings['media_loop'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="media_loop">{{ __('Loop media automatically') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="media_default_volume">{{ __('Default Volume') }}</label>
                                        <div class="col-sm-9">
                                            <input type="range" class="form-control-range" id="media_default_volume" name="settings[media_default_volume]" min="0" max="1" step="0.1" value="{{ $settings['media_default_volume'] ?? 0.8 }}">
                                            <small class="form-text text-muted">{{ __('Default volume level (0-100%)') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Show Download') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="media_show_download" name="settings[media_show_download]" value="true" {{ ($settings['media_show_download'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="media_show_download">{{ __('Show download button') }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </fieldset>
                            @break

                            @case('photos')
                                <!-- Photo Settings -->
                                <fieldset class="mb-4">
                                    <legend>{{ __('Photo Upload Settings') }}</legend>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="photo_upload_path">{{ __('Upload Path') }}</label>
                                        <div class="col-sm-9">
                                            <input type="text" class="form-control" id="photo_upload_path" name="settings[photo_upload_path]" value="{{ e($settings['photo_upload_path'] ?? ahg_config('sf_root_dir') . '/uploads/condition_photos') }}">
                                            <small class="form-text text-muted">{{ __('Absolute path for condition photo storage') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="photo_max_upload_size">{{ __('Max Upload Size') }}</label>
                                        <div class="col-sm-9">
                                            <select class="form-control" id="photo_max_upload_size" name="settings[photo_max_upload_size]">
                                                <option value="5242880" {{ ($settings['photo_max_upload_size'] ?? 10485760) == 5242880 ? 'selected' : '' }}>5 MB</option>
                                                <option value="10485760" {{ ($settings['photo_max_upload_size'] ?? 10485760) == 10485760 ? 'selected' : '' }}>10 MB</option>
                                                <option value="20971520" {{ ($settings['photo_max_upload_size'] ?? 10485760) == 20971520 ? 'selected' : '' }}>20 MB</option>
                                                <option value="52428800" {{ ($settings['photo_max_upload_size'] ?? 10485760) == 52428800 ? 'selected' : '' }}>50 MB</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Create Thumbnails') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="photo_create_thumbnails" name="settings[photo_create_thumbnails]" value="true" {{ ($settings['photo_create_thumbnails'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="photo_create_thumbnails">{{ __('Auto-create thumbnails on upload') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Thumbnail Sizes') }}</label>
                                        <div class="col-sm-9">
                                            <div class="row">
                                                <div class="col-4">
                                                    <label class="small">{{ __('Small') }}</label>
                                                    <input type="number" class="form-control" name="settings[photo_thumbnail_small]" value="{{ $settings['photo_thumbnail_small'] ?? 150 }}" min="50" max="300">
                                                </div>
                                                <div class="col-4">
                                                    <label class="small">{{ __('Medium') }}</label>
                                                    <input type="number" class="form-control" name="settings[photo_thumbnail_medium]" value="{{ $settings['photo_thumbnail_medium'] ?? 300 }}" min="100" max="600">
                                                </div>
                                                <div class="col-4">
                                                    <label class="small">{{ __('Large') }}</label>
                                                    <input type="number" class="form-control" name="settings[photo_thumbnail_large]" value="{{ $settings['photo_thumbnail_large'] ?? 600 }}" min="300" max="1200">
                                                </div>
                                            </div>
                                            <small class="form-text text-muted">{{ __('Maximum dimension in pixels') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="photo_jpeg_quality">{{ __('JPEG Quality') }}</label>
                                        <div class="col-sm-9">
                                            <input type="range" class="form-control-range" id="photo_jpeg_quality" name="settings[photo_jpeg_quality]" min="60" max="100" value="{{ $settings['photo_jpeg_quality'] ?? 85 }}">
                                            <small class="form-text text-muted">{{ __('Quality for JPEG thumbnails (60-100)') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Extract EXIF') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="photo_extract_exif" name="settings[photo_extract_exif]" value="true" {{ ($settings['photo_extract_exif'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="photo_extract_exif">{{ __('Extract camera info from EXIF data') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Auto-rotate') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="photo_auto_rotate" name="settings[photo_auto_rotate]" value="true" {{ ($settings['photo_auto_rotate'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="photo_auto_rotate">{{ __('Auto-rotate based on EXIF orientation') }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </fieldset>
                            @break

                            @case('privacy')
                                <fieldset class="mb-4">
                                    <legend>{{ __('PII Scanner Coverage') }}</legend>

                                    <p class="text-muted">
                                        {{ __('Installing a jurisdiction does not by itself mean the scanner can recognise its national identifiers. Email addresses, payment cards, IBANs and international telephone numbers are detected for every jurisdiction, so a scan always returns findings. The table below shows which installed jurisdictions additionally have a national identifier pattern.') }}
                                    </p>

                                    @if(empty($jurisdictionCoverage))
                                    <div class="alert alert-secondary">
                                        {{ __('No installed jurisdictions were found, or the registry could not be read.') }}
                                    </div>
                                    @else
                                    @php $uncovered = array_filter($jurisdictionCoverage, function ($j) { return !$j['covered']; }); @endphp

                                    @if(count($uncovered) > 0)
                                    <div class="alert alert-warning">
                                        <i class="fas fa-search-minus me-2"></i>
                                        {{ __('%1% of %2% installed jurisdictions have no national identifier pattern.', ['%1%' => count($uncovered), '%2%' => count($jurisdictionCoverage)]) }}
                                    </div>
                                    @endif

                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>{{ __('Code') }}</th>
                                                    <th>{{ __('Jurisdiction') }}</th>
                                                    <th>{{ __('Country') }}</th>
                                                    <th>{{ __('National identifier patterns') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($jurisdictionCoverage as $j)
                                                <tr>
                                                    <td><code>{{ $j['code'] }}</code></td>
                                                    <td>{{ $j['name'] }}</td>
                                                    <td>{{ $j['country'] }}</td>
                                                    <td>
                                                        @if($j['covered'])
                                                        @foreach($j['types'] as $t)
                                                        <span class="badge bg-success me-1">{{ $t }}</span>
                                                        @endforeach
                                                        @else
                                                        <span class="badge bg-warning text-dark">
                                                            <i class="fas fa-search-minus me-1"></i>{{ __('None') }}
                                                        </span>
                                                        @endif
                                                    </td>
                                                </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>

                                    <p class="text-muted small mb-0">
                                        {{ __('GDPR is expected to show none: it is a regulation across 27 member states with no identifier of its own, so each state would need its own pattern. Jurisdictions are installed and removed under Admin > Privacy > Jurisdictions.') }}
                                    </p>
                                    @endif
                                </fieldset>
                            @break


                            @case('iiif')
                                <!-- IIIF Settings -->
                                <fieldset class="mb-4">
                                    <legend>{{ __('IIIF Image Viewer') }}</legend>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Enable IIIF') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="iiif_enabled" name="settings[iiif_enabled]" value="true" {{ ($settings['iiif_enabled'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="iiif_enabled">{{ __('Enable IIIF viewer') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="iiif_viewer">{{ __('Viewer Library') }}</label>
                                        <div class="col-sm-9">
                                            <select class="form-control" id="iiif_viewer" name="settings[iiif_viewer]">
                                                <option value="openseadragon" {{ ($settings['iiif_viewer'] ?? 'openseadragon') === 'openseadragon' ? 'selected' : '' }}>OpenSeadragon</option>
                                                <option value="mirador" {{ ($settings['iiif_viewer'] ?? 'openseadragon') === 'mirador' ? 'selected' : '' }}>Mirador</option>
                                                <option value="leaflet" {{ ($settings['iiif_viewer'] ?? 'openseadragon') === 'leaflet' ? 'selected' : '' }}>Leaflet-IIIF</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('IIIF Image Server') }}</label>
                                        <div class="col-sm-9">
                                            <p class="form-control-plaintext mb-0"><code>{{ e(ahg_config('iiif_cantaloupe_url', '/iiif/2')) }}</code></p>
                                            <small class="form-text text-muted">{{ __('Found automatically: the IIIF plugin looks for Cantaloupe at %1% and uses it when it answers; otherwise records show the reference image without a tiling viewer. Nothing to set here.', ['%1%' => ahg_config('iiif_cantaloupe_internal_url', 'http://127.0.0.1:8182')]) }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Show Navigator') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="iiif_show_navigator" name="settings[iiif_show_navigator]" value="true" {{ ($settings['iiif_show_navigator'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="iiif_show_navigator">{{ __('Show mini-map navigator') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Enable Rotation') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="iiif_show_rotation" name="settings[iiif_show_rotation]" value="true" {{ ($settings['iiif_show_rotation'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="iiif_show_rotation">{{ __('Allow image rotation') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="iiif_max_zoom">{{ __('Max Zoom Level') }}</label>
                                        <div class="col-sm-9">
                                            <input type="number" class="form-control" id="iiif_max_zoom" name="settings[iiif_max_zoom]" value="{{ $settings['iiif_max_zoom'] ?? 10 }}" min="1" max="20">
                                        </div>
                                    </div>
                                </fieldset>
                            @break

                            @case('jobs')
                                <!-- Jobs Settings -->
                                <fieldset class="mb-4">
                                    <legend>{{ __('Background Job Settings') }}</legend>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Enable Jobs') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="jobs_enabled" name="settings[jobs_enabled]" value="true" {{ ($settings['jobs_enabled'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="jobs_enabled">{{ __('Enable background job processing') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="jobs_max_concurrent">{{ __('Max Concurrent Jobs') }}</label>
                                        <div class="col-sm-9">
                                            <input type="number" class="form-control" id="jobs_max_concurrent" name="settings[jobs_max_concurrent]" value="{{ $settings['jobs_max_concurrent'] ?? 2 }}" min="1" max="10">
                                            <small class="form-text text-muted">{{ __('Maximum number of jobs to run simultaneously') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="jobs_timeout">{{ __('Job Timeout') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="number" class="form-control" id="jobs_timeout" name="settings[jobs_timeout]" value="{{ $settings['jobs_timeout'] ?? 3600 }}" min="60" max="86400">
                                                <div class="input-group-append">
                                                    <span class="input-group-text">{{ __('seconds') }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="jobs_retry_attempts">{{ __('Retry Attempts') }}</label>
                                        <div class="col-sm-9">
                                            <input type="number" class="form-control" id="jobs_retry_attempts" name="settings[jobs_retry_attempts]" value="{{ $settings['jobs_retry_attempts'] ?? 3 }}" min="0" max="10">
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="jobs_cleanup_days">{{ __('Cleanup After') }}</label>
                                        <div class="col-sm-9">
                                            <div class="input-group">
                                                <input type="number" class="form-control" id="jobs_cleanup_days" name="settings[jobs_cleanup_days]" value="{{ $settings['jobs_cleanup_days'] ?? 30 }}" min="1" max="365">
                                                <div class="input-group-append">
                                                    <span class="input-group-text">{{ __('days') }}</span>
                                                </div>
                                            </div>
                                            <small class="form-text text-muted">{{ __('Delete completed jobs after this many days') }}</small>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Notify on Failure') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="jobs_notify_on_failure" name="settings[jobs_notify_on_failure]" value="true" {{ ($settings['jobs_notify_on_failure'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="jobs_notify_on_failure">{{ __('Send email when jobs fail') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label" for="jobs_notify_email">{{ __('Notification Email') }}</label>
                                        <div class="col-sm-9">
                                            <input type="email" class="form-control" id="jobs_notify_email" name="settings[jobs_notify_email]" value="{{ e($settings['jobs_notify_email'] ?? '') }}" placeholder="admin@example.com">
                                        </div>
                                    </div>
                                </fieldset>

                                <!-- Job Status -->
                                <fieldset class="mb-4">
                                    <legend>{{ __('Job Queue Status') }}</legend>
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle"></i>
                                        <a href="{{ url_for(['module' => 'jobs', 'action' => 'browse']) }}">{{ __('View all jobs in Job Manager') }}</a>
                                    </div>
                                </fieldset>
                            @break

                            @case('fuseki')
                                <!-- Fuseki Connection Settings -->
                                <div class="card mb-4">
                                    <div class="card-header bg-primary text-white">
                                        <h5 class="mb-0"><i class="fa fa-server me-2"></i>{{ __('Fuseki Connection') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-8">
                                                <label for="fuseki_endpoint" class="form-label">{{ __('Fuseki SPARQL Endpoint') }}</label>
                                                <input type="url" class="form-control" id="fuseki_endpoint" name="settings[fuseki_endpoint]"
                                                       value="{{ e($settings['fuseki_endpoint'] ?? ahg_config('ric_fuseki_endpoint', 'http://localhost:3030/ric')) }}"
                                                       placeholder="http://localhost:3030/ric">
                                                <div class="form-text">{{ __('Full URL to Fuseki SPARQL endpoint (e.g., http://localhost:3030/ric)') }}</div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">&nbsp;</label>
                                                <button type="button" class="btn btn-outline-secondary d-block w-100" id="test-fuseki-btn">
                                                    <i class="fa fa-plug me-1"></i>{{ __('Test Connection') }}
                                                </button>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="fuseki_username" class="form-label">{{ __('Username') }}</label>
                                                <input type="text" class="form-control" id="fuseki_username" name="settings[fuseki_username]"
                                                       value="{{ e($settings['fuseki_username'] ?? 'admin') }}">
                                            </div>
                                            <div class="col-md-6">
                                                <label for="fuseki_password" class="form-label">{{ __('Password') }}</label>
                                                <input type="password" class="form-control" id="fuseki_password" name="settings[fuseki_password]"
                                                       value="{{ e($settings['fuseki_password'] ?? '') }}"
                                                       placeholder="{{ __('Leave blank to keep current') }}">
                                            </div>
                                            <div class="col-12">
                                                <div id="fuseki-test-result" class="alert d-none"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- RIC Sync Settings -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fa fa-sync-alt me-2"></i>{{ __('RIC Sync Settings') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="fuseki_sync_enabled"
                                                           name="settings[fuseki_sync_enabled]" value="1"
                                                           {{ ($settings['fuseki_sync_enabled'] ?? '1') === '1' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="fuseki_sync_enabled">
                                                        <strong>{{ __('Enable Automatic Sync') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Master switch for all RIC sync operations') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="fuseki_queue_enabled"
                                                           name="settings[fuseki_queue_enabled]" value="1"
                                                           {{ ($settings['fuseki_queue_enabled'] ?? '1') === '1' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="fuseki_queue_enabled">
                                                        <strong>{{ __('Use Async Queue') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Queue sync operations for background processing') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="fuseki_sync_on_save"
                                                           name="settings[fuseki_sync_on_save]" value="1"
                                                           {{ ($settings['fuseki_sync_on_save'] ?? '1') === '1' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="fuseki_sync_on_save">
                                                        {{ __('Sync on Record Save') }}
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Automatically sync to Fuseki when records are created/updated') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="fuseki_sync_on_delete"
                                                           name="settings[fuseki_sync_on_delete]" value="1"
                                                           {{ ($settings['fuseki_sync_on_delete'] ?? '1') === '1' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="fuseki_sync_on_delete">
                                                        {{ __('Sync on Record Delete') }}
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Remove from Fuseki when records are deleted in AtoM') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="fuseki_cascade_delete"
                                                           name="settings[fuseki_cascade_delete]" value="1"
                                                           {{ ($settings['fuseki_cascade_delete'] ?? '1') === '1' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="fuseki_cascade_delete">
                                                        {{ __('Cascade Delete References') }}
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Also remove triples where deleted record is the object') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="fuseki_batch_size" class="form-label">{{ __('Batch Size') }}</label>
                                                <input type="number" class="form-control" id="fuseki_batch_size"
                                                       name="settings[fuseki_batch_size]" min="10" max="1000" step="10"
                                                       value="{{ e($settings['fuseki_batch_size'] ?? '100') }}">
                                                <div class="form-text">{{ __('Records per batch for bulk sync operations') }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Integrity Check Settings -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fa fa-check-double me-2"></i>{{ __('Integrity Check Settings') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label for="fuseki_integrity_schedule" class="form-label">{{ __('Check Schedule') }}</label>
                                                <select class="form-select" id="fuseki_integrity_schedule" name="settings[fuseki_integrity_schedule]">
                                                    <option value="daily" {{ ($settings['fuseki_integrity_schedule'] ?? '') === 'daily' ? 'selected' : '' }}>
                                                        {{ __('Daily') }}
                                                    </option>
                                                    <option value="weekly" {{ ($settings['fuseki_integrity_schedule'] ?? 'weekly') === 'weekly' ? 'selected' : '' }}>
                                                        {{ __('Weekly') }}
                                                    </option>
                                                    <option value="monthly" {{ ($settings['fuseki_integrity_schedule'] ?? '') === 'monthly' ? 'selected' : '' }}>
                                                        {{ __('Monthly') }}
                                                    </option>
                                                    <option value="disabled" {{ ($settings['fuseki_integrity_schedule'] ?? '') === 'disabled' ? 'selected' : '' }}>
                                                        {{ __('Disabled') }}
                                                    </option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="fuseki_orphan_retention_days" class="form-label">{{ __('Orphan Retention (days)') }}</label>
                                                <input type="number" class="form-control" id="fuseki_orphan_retention_days"
                                                       name="settings[fuseki_orphan_retention_days]" min="1" max="365"
                                                       value="{{ e($settings['fuseki_orphan_retention_days'] ?? '30') }}">
                                                <div class="form-text">{{ __('Days to retain orphaned triples before cleanup') }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Quick Actions -->
                                <div class="card mb-4">
                                    <div class="card-header bg-secondary text-white">
                                        <h5 class="mb-0"><i class="fa fa-bolt me-2"></i>{{ __('Quick Actions') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="d-flex flex-wrap gap-2">
                                            <a href="{{ url_for(['module' => 'ricDashboard', 'action' => 'index']) }}" class="btn btn-outline-primary">
                                                <i class="fa fa-tachometer-alt me-1"></i>{{ __('RIC Dashboard') }}
                                            </a>
                                            <a href="https://www.ica.org/standards/RiC/ontology" target="_blank" class="btn btn-outline-info">
                                                <i class="fa fa-book me-1"></i>{{ __('RiC-O Reference') }}
                                            </a>
                                            @php
                                                $fusekiAdmin = preg_replace('#/[^/]+$#', '/', $settings['fuseki_endpoint'] ?? ahg_config('ric_fuseki_endpoint', 'http://localhost:3030/ric'));
                                            @endphp
                                            <a href="{{ e($fusekiAdmin) }}" target="_blank" class="btn btn-outline-secondary">
                                                <i class="fa fa-database me-1"></i>{{ __('Fuseki Admin') }}
                                            </a>
                                        </div>
                                    </div>
                                </div>

                                <!-- Fuseki Test Connection Script -->
                                <script @cspNonce>
                                document.getElementById('test-fuseki-btn')?.addEventListener('click', function() {
                                    const btn = this;
                                    const resultDiv = document.getElementById('fuseki-test-result');
                                    const endpoint = document.getElementById('fuseki_endpoint').value;
                                    const username = document.getElementById('fuseki_username').value;
                                    const password = document.getElementById('fuseki_password').value;

                                    btn.disabled = true;
                                    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> {{ __("Testing...") }}';
                                    resultDiv.classList.add('d-none');

                                    // Test via AJAX endpoint
                                    fetch('{{ url_for(['module' => 'ahgSettings', 'action' => 'fusekiTest']) }}', {
                                        method: 'POST',
                                        headers: {'Content-Type': 'application/json'},
                                        body: JSON.stringify({endpoint, username, password})
                                    })
                                    .then(r => r.json())
                                    .then(data => {
                                        btn.disabled = false;
                                        btn.innerHTML = '<i class="fa fa-plug me-1"></i>{{ __("Test Connection") }}';
                                        resultDiv.classList.remove('d-none', 'alert-success', 'alert-danger');

                                        if (data.success) {
                                            resultDiv.classList.add('alert-success');
                                            resultDiv.innerHTML = '<i class="fa fa-check-circle me-2"></i>' +
                                                '{{ __("Connection successful!") }} ' +
                                                '{{ __("Triple count") }}: ' + (data.triple_count || 'N/A');
                                        } else {
                                            resultDiv.classList.add('alert-danger');
                                            resultDiv.innerHTML = '<i class="fa fa-times-circle me-2"></i>' +
                                                '{{ __("Connection failed") }}: ' + (data.error || '{{ __("Unknown error") }}');
                                        }
                                    })
                                    .catch(err => {
                                        btn.disabled = false;
                                        btn.innerHTML = '<i class="fa fa-plug me-1"></i>{{ __("Test Connection") }}';
                                        resultDiv.classList.remove('d-none', 'alert-success');
                                        resultDiv.classList.add('alert-danger');
                                        resultDiv.innerHTML = '<i class="fa fa-times-circle me-2"></i>{{ __("Error") }}: ' + err.message;
                                    });
                                });
                                </script>
                            @break

                            @case('metadata')
                                <fieldset class="mb-4">
                                    <legend>{{ __('Metadata Extraction') }}</legend>
                                    <div class="alert alert-info"><i class="fas fa-info-circle"></i> {{ __('Configure automatic metadata extraction.') }}</div>
                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Extract on Upload') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="meta_extract_on_upload" name="settings[meta_extract_on_upload]" value="true" {{ ($settings['meta_extract_on_upload'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="meta_extract_on_upload">{{ __('Read embedded metadata from each uploaded file and fill the description') }}</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Auto-Populate') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="meta_auto_populate" name="settings[meta_auto_populate]" value="true" {{ ($settings['meta_auto_populate'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="meta_auto_populate">{{ __('Populate description fields') }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </fieldset>
                                <fieldset class="mb-4">
                                    <legend>{{ __('File Types') }}</legend>
                                    <div class="row"><div class="col-md-6">
                                        <div class="custom-control custom-switch mb-2"><input type="checkbox" class="custom-control-input" id="meta_images" name="settings[meta_images]" value="true" {{ ($settings['meta_images'] ?? 'true') === 'true' ? 'checked' : '' }}><label class="custom-control-label" for="meta_images"><i class="fas fa-image text-success"></i> Images</label></div>
                                        <div class="custom-control custom-switch mb-2"><input type="checkbox" class="custom-control-input" id="meta_pdf" name="settings[meta_pdf]" value="true" {{ ($settings['meta_pdf'] ?? 'true') === 'true' ? 'checked' : '' }}><label class="custom-control-label" for="meta_pdf"><i class="fas fa-file-pdf text-danger"></i> PDF</label></div>
                                        <div class="custom-control custom-switch mb-2"><input type="checkbox" class="custom-control-input" id="meta_office" name="settings[meta_office]" value="true" {{ ($settings['meta_office'] ?? 'true') === 'true' ? 'checked' : '' }}><label class="custom-control-label" for="meta_office"><i class="fas fa-file-word text-primary"></i> Office</label></div>
                                    </div><div class="col-md-6">
                                        <div class="custom-control custom-switch mb-2"><input type="checkbox" class="custom-control-input" id="meta_video" name="settings[meta_video]" value="true" {{ ($settings['meta_video'] ?? 'true') === 'true' ? 'checked' : '' }}><label class="custom-control-label" for="meta_video"><i class="fas fa-video text-info"></i> Video</label></div>
                                        <div class="custom-control custom-switch mb-2"><input type="checkbox" class="custom-control-input" id="meta_audio" name="settings[meta_audio]" value="true" {{ ($settings['meta_audio'] ?? 'true') === 'true' ? 'checked' : '' }}><label class="custom-control-label" for="meta_audio"><i class="fas fa-music text-warning"></i> Audio</label></div>
                                    </div></div>
                                </fieldset>
                                <fieldset class="mb-4">
                                    <legend>{{ __('Field Mapping') }}</legend>
                                    <p class="text-muted">{{ __('Configure where extracted metadata is saved:') }}</p>
                                    <table class="table table-sm table-bordered">
                                        <thead class="thead-dark"><tr><th data-ahg-style="width:20%">Metadata Source</th><th data-ahg-style="width:26%">Archives (ISAD)</th><th data-ahg-style="width:27%">Museum (Collections Procedures)</th><th data-ahg-style="width:27%">DAM</th></tr></thead>
                                        <tbody>
                                            <tr>
                                                <td><i class="fas fa-heading text-muted"></i> Title</td>
                                                <td><select class="form-control form-control-sm" name="settings[map_title_isad]">
                                                    <option value="title" {{ ($settings['map_title_isad'] ?? 'title') === 'title' ? 'selected' : '' }}>Title</option>
                                                    <option value="alternateTitle" {{ ($settings['map_title_isad'] ?? '') === 'alternateTitle' ? 'selected' : '' }}>Alternate Title</option>
                                                    <option value="none" {{ ($settings['map_title_isad'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_title_museum]">
                                                    <option value="objectName" {{ ($settings['map_title_museum'] ?? 'objectName') === 'objectName' ? 'selected' : '' }}>Object Name</option>
                                                    <option value="title" {{ ($settings['map_title_museum'] ?? '') === 'title' ? 'selected' : '' }}>Title</option>
                                                    <option value="none" {{ ($settings['map_title_museum'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_title_dam]">
                                                    <option value="title" {{ ($settings['map_title_dam'] ?? 'title') === 'title' ? 'selected' : '' }}>Title / Filename</option>
                                                    <option value="caption" {{ ($settings['map_title_dam'] ?? '') === 'caption' ? 'selected' : '' }}>Caption</option>
                                                    <option value="none" {{ ($settings['map_title_dam'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                            </tr>
                                            <tr>
                                                <td><i class="fas fa-user text-muted"></i> Creator/Author</td>
                                                <td><select class="form-control form-control-sm" name="settings[map_creator_isad]">
                                                    <option value="nameAccessPoints" {{ ($settings['map_creator_isad'] ?? 'nameAccessPoints') === 'nameAccessPoints' ? 'selected' : '' }}>Name Access Points</option>
                                                    <option value="creators" {{ ($settings['map_creator_isad'] ?? '') === 'creators' ? 'selected' : '' }}>Creators (Event)</option>
                                                    <option value="none" {{ ($settings['map_creator_isad'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_creator_museum]">
                                                    <option value="productionPerson" {{ ($settings['map_creator_museum'] ?? 'productionPerson') === 'productionPerson' ? 'selected' : '' }}>Production Person</option>
                                                    <option value="nameAccessPoints" {{ ($settings['map_creator_museum'] ?? '') === 'nameAccessPoints' ? 'selected' : '' }}>Name Access Points</option>
                                                    <option value="none" {{ ($settings['map_creator_museum'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_creator_dam]">
                                                    <option value="creator" {{ ($settings['map_creator_dam'] ?? 'creator') === 'creator' ? 'selected' : '' }}>Creator / Photographer</option>
                                                    <option value="creditLine" {{ ($settings['map_creator_dam'] ?? '') === 'creditLine' ? 'selected' : '' }}>Credit Line</option>
                                                    <option value="none" {{ ($settings['map_creator_dam'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                            </tr>
                                            <tr>
                                                <td><i class="fas fa-tags text-muted"></i> Keywords</td>
                                                <td><select class="form-control form-control-sm" name="settings[map_keywords_isad]">
                                                    <option value="subjectAccessPoints" {{ ($settings['map_keywords_isad'] ?? 'subjectAccessPoints') === 'subjectAccessPoints' ? 'selected' : '' }}>Subject Access Points</option>
                                                    <option value="genreAccessPoints" {{ ($settings['map_keywords_isad'] ?? '') === 'genreAccessPoints' ? 'selected' : '' }}>Genre Access Points</option>
                                                    <option value="none" {{ ($settings['map_keywords_isad'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_keywords_museum]">
                                                    <option value="objectCategory" {{ ($settings['map_keywords_museum'] ?? 'objectCategory') === 'objectCategory' ? 'selected' : '' }}>Object Category</option>
                                                    <option value="subjectAccessPoints" {{ ($settings['map_keywords_museum'] ?? '') === 'subjectAccessPoints' ? 'selected' : '' }}>Subject Access Points</option>
                                                    <option value="none" {{ ($settings['map_keywords_museum'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_keywords_dam]">
                                                    <option value="keywords" {{ ($settings['map_keywords_dam'] ?? 'keywords') === 'keywords' ? 'selected' : '' }}>Keywords / Tags</option>
                                                    <option value="category" {{ ($settings['map_keywords_dam'] ?? '') === 'category' ? 'selected' : '' }}>Category</option>
                                                    <option value="none" {{ ($settings['map_keywords_dam'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                            </tr>
                                            <tr>
                                                <td><i class="fas fa-align-left text-muted"></i> Description</td>
                                                <td><select class="form-control form-control-sm" name="settings[map_description_isad]">
                                                    <option value="scopeAndContent" {{ ($settings['map_description_isad'] ?? 'scopeAndContent') === 'scopeAndContent' ? 'selected' : '' }}>Scope and Content</option>
                                                    <option value="archivalHistory" {{ ($settings['map_description_isad'] ?? '') === 'archivalHistory' ? 'selected' : '' }}>Archival History</option>
                                                    <option value="none" {{ ($settings['map_description_isad'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_description_museum]">
                                                    <option value="briefDescription" {{ ($settings['map_description_museum'] ?? 'briefDescription') === 'briefDescription' ? 'selected' : '' }}>Brief Description</option>
                                                    <option value="physicalDescription" {{ ($settings['map_description_museum'] ?? '') === 'physicalDescription' ? 'selected' : '' }}>Physical Description</option>
                                                    <option value="none" {{ ($settings['map_description_museum'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_description_dam]">
                                                    <option value="caption" {{ ($settings['map_description_dam'] ?? 'caption') === 'caption' ? 'selected' : '' }}>Caption / Description</option>
                                                    <option value="instructions" {{ ($settings['map_description_dam'] ?? '') === 'instructions' ? 'selected' : '' }}>Special Instructions</option>
                                                    <option value="none" {{ ($settings['map_description_dam'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                            </tr>
                                            <tr>
                                                <td><i class="fas fa-calendar text-muted"></i> Date Created</td>
                                                <td><select class="form-control form-control-sm" name="settings[map_date_isad]">
                                                    <option value="creationEvent" {{ ($settings['map_date_isad'] ?? 'creationEvent') === 'creationEvent' ? 'selected' : '' }}>Creation Event Date</option>
                                                    <option value="none" {{ ($settings['map_date_isad'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_date_museum]">
                                                    <option value="productionDate" {{ ($settings['map_date_museum'] ?? 'productionDate') === 'productionDate' ? 'selected' : '' }}>Production Date</option>
                                                    <option value="none" {{ ($settings['map_date_museum'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_date_dam]">
                                                    <option value="dateCreated" {{ ($settings['map_date_dam'] ?? 'dateCreated') === 'dateCreated' ? 'selected' : '' }}>Date Created / Taken</option>
                                                    <option value="dateModified" {{ ($settings['map_date_dam'] ?? '') === 'dateModified' ? 'selected' : '' }}>Date Modified</option>
                                                    <option value="none" {{ ($settings['map_date_dam'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                            </tr>
                                            <tr>
                                                <td><i class="fas fa-copyright text-muted"></i> Copyright</td>
                                                <td><select class="form-control form-control-sm" name="settings[map_copyright_isad]">
                                                    <option value="accessConditions" {{ ($settings['map_copyright_isad'] ?? 'accessConditions') === 'accessConditions' ? 'selected' : '' }}>Access Conditions</option>
                                                    <option value="reproductionConditions" {{ ($settings['map_copyright_isad'] ?? '') === 'reproductionConditions' ? 'selected' : '' }}>Reproduction Conditions</option>
                                                    <option value="none" {{ ($settings['map_copyright_isad'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_copyright_museum]">
                                                    <option value="rightsNotes" {{ ($settings['map_copyright_museum'] ?? 'rightsNotes') === 'rightsNotes' ? 'selected' : '' }}>Rights Notes</option>
                                                    <option value="none" {{ ($settings['map_copyright_museum'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_copyright_dam]">
                                                    <option value="copyrightNotice" {{ ($settings['map_copyright_dam'] ?? 'copyrightNotice') === 'copyrightNotice' ? 'selected' : '' }}>Copyright Notice</option>
                                                    <option value="usageRights" {{ ($settings['map_copyright_dam'] ?? '') === 'usageRights' ? 'selected' : '' }}>Usage Rights</option>
                                                    <option value="none" {{ ($settings['map_copyright_dam'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                            </tr>
                                            <tr>
                                                <td><i class="fas fa-camera text-muted"></i> Technical Data</td>
                                                <td><select class="form-control form-control-sm" name="settings[map_technical_isad]">
                                                    <option value="physicalCharacteristics" {{ ($settings['map_technical_isad'] ?? 'physicalCharacteristics') === 'physicalCharacteristics' ? 'selected' : '' }}>Physical Characteristics</option>
                                                    <option value="extentAndMedium" {{ ($settings['map_technical_isad'] ?? '') === 'extentAndMedium' ? 'selected' : '' }}>Extent and Medium</option>
                                                    <option value="none" {{ ($settings['map_technical_isad'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_technical_museum]">
                                                    <option value="technicalDescription" {{ ($settings['map_technical_museum'] ?? 'technicalDescription') === 'technicalDescription' ? 'selected' : '' }}>Technical Description</option>
                                                    <option value="none" {{ ($settings['map_technical_museum'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_technical_dam]">
                                                    <option value="technicalInfo" {{ ($settings['map_technical_dam'] ?? 'technicalInfo') === 'technicalInfo' ? 'selected' : '' }}>Technical Info (EXIF)</option>
                                                    <option value="cameraInfo" {{ ($settings['map_technical_dam'] ?? '') === 'cameraInfo' ? 'selected' : '' }}>Camera / Equipment</option>
                                                    <option value="none" {{ ($settings['map_technical_dam'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                            </tr>
                                            <tr>
                                                <td><i class="fas fa-map-marker-alt text-muted"></i> GPS Location</td>
                                                <td><select class="form-control form-control-sm" name="settings[map_gps_isad]">
                                                    <option value="placeAccessPoints" {{ ($settings['map_gps_isad'] ?? 'placeAccessPoints') === 'placeAccessPoints' ? 'selected' : '' }}>Place Access Points</option>
                                                    <option value="physicalCharacteristics" {{ ($settings['map_gps_isad'] ?? '') === 'physicalCharacteristics' ? 'selected' : '' }}>Physical Characteristics</option>
                                                    <option value="none" {{ ($settings['map_gps_isad'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_gps_museum]">
                                                    <option value="fieldCollectionPlace" {{ ($settings['map_gps_museum'] ?? 'fieldCollectionPlace') === 'fieldCollectionPlace' ? 'selected' : '' }}>Field Collection Place</option>
                                                    <option value="placeAccessPoints" {{ ($settings['map_gps_museum'] ?? '') === 'placeAccessPoints' ? 'selected' : '' }}>Place Access Points</option>
                                                    <option value="none" {{ ($settings['map_gps_museum'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                                <td><select class="form-control form-control-sm" name="settings[map_gps_dam]">
                                                    <option value="gpsLocation" {{ ($settings['map_gps_dam'] ?? 'gpsLocation') === 'gpsLocation' ? 'selected' : '' }}>GPS Coordinates</option>
                                                    <option value="location" {{ ($settings['map_gps_dam'] ?? '') === 'location' ? 'selected' : '' }}>Location Name</option>
                                                    <option value="none" {{ ($settings['map_gps_dam'] ?? '') === 'none' ? 'selected' : '' }}>Do not map</option>
                                                </select></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </fieldset>
                            @break

                            @case('faces')
                                <fieldset class="mb-4">
                                    <legend>{{ __('Face Detection') }}</legend>
                                    <div class="alert alert-warning"><i class="fas fa-exclamation-triangle"></i> {{ __('Experimental feature.') }}</div>
                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Enable') }}</label>
                                        <div class="col-sm-9">
                                            <div class="custom-control custom-switch">
                                                <input type="checkbox" class="custom-control-input" id="face_enabled" name="settings[face_enabled]" value="true" {{ ($settings['face_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="face_enabled">{{ __('Detect faces') }}</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group row">
                                        <label class="col-sm-3 col-form-label">{{ __('Backend') }}</label>
                                        <div class="col-sm-9">
                                            <select class="form-control" name="settings[face_backend]">
                                                <option value="local" {{ ($settings['face_backend'] ?? 'local') === 'local' ? 'selected' : '' }}>Local (OpenCV)</option>
                                                <option value="aws" {{ ($settings['face_backend'] ?? '') === 'aws' ? 'selected' : '' }}>AWS Rekognition</option>
                                                <option value="azure" {{ ($settings['face_backend'] ?? '') === 'azure' ? 'selected' : '' }}>Azure Face API</option>
                                            </select>
                                        </div>
                                    </div>
                                </fieldset>
                            @break

                            @case('multi_tenant')
                                @include('_multiTenantSettings', ['settings' => $settings])
                            @break

                            @case('ingest')
                                <!-- AI & Processing Defaults -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fas fa-brain me-2"></i>{{ __('AI & Processing Defaults') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted mb-3">{{ __('These defaults are pre-selected when creating a new ingest session. Users can override per session.') }}</p>

                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_virus_scan"
                                                           name="settings[ingest_virus_scan]" value="true"
                                                           {{ ($settings['ingest_virus_scan'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_virus_scan">
                                                        <strong><i class="fas fa-shield-virus me-1 text-danger"></i>{{ __('Virus Scan (ClamAV)') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Scan all uploaded files for malware before commit. Infected files are quarantined.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_ocr"
                                                           name="settings[ingest_ocr]" value="true"
                                                           {{ ($settings['ingest_ocr'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_ocr">
                                                        <strong><i class="fas fa-file-alt me-1 text-primary"></i>{{ __('OCR (Tesseract)') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Extract text from images and PDFs using Tesseract / pdftotext.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_ner"
                                                           name="settings[ingest_ner]" value="true"
                                                           {{ ($settings['ingest_ner'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_ner">
                                                        <strong><i class="fas fa-tags me-1 text-success"></i>{{ __('NER (Named Entity Recognition)') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Extract persons, organizations, places and dates from text fields. Creates access points automatically.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_summarize"
                                                           name="settings[ingest_summarize]" value="true"
                                                           {{ ($settings['ingest_summarize'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_summarize">
                                                        <strong><i class="fas fa-compress-alt me-1 text-warning"></i>{{ __('Auto-Summarize') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Generate scope and content summaries for records with extensive text.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_spellcheck"
                                                           name="settings[ingest_spellcheck]" value="true"
                                                           {{ ($settings['ingest_spellcheck'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_spellcheck">
                                                        <strong><i class="fas fa-spell-check me-1 text-info"></i>{{ __('Spell Check (aspell)') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Check spelling and grammar on title, scope and content, and archival history fields.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_format_id"
                                                           name="settings[ingest_format_id]" value="true"
                                                           {{ ($settings['ingest_format_id'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_format_id">
                                                        <strong><i class="fas fa-fingerprint me-1 text-secondary"></i>{{ __('Format Identification (Siegfried/PRONOM)') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Identify file formats using PRONOM registry via Siegfried. Records PUID, MIME type, and confidence.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_face_detect"
                                                           name="settings[ingest_face_detect]" value="true"
                                                           {{ ($settings['ingest_face_detect'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_face_detect">
                                                        <strong><i class="fas fa-user-circle me-1 text-dark"></i>{{ __('Face Detection') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Detect and match faces in images to authority records.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_translate"
                                                           name="settings[ingest_translate]" value="true"
                                                           {{ ($settings['ingest_translate'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_translate">
                                                        <strong><i class="fas fa-language me-1 text-primary"></i>{{ __('Auto-Translate (Argos)') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Translate metadata fields using offline Argos Translate engine.') }}</div>
                                            </div>
                                        </div>

                                        <!-- Translation/Spellcheck language -->
                                        <div class="row g-3 mt-2">
                                            <div class="col-md-4">
                                                <label for="ingest_translate_from" class="form-label">{{ __('Translate from') }}</label>
                                                <select class="form-select" id="ingest_translate_from" name="settings[ingest_translate_from]">
                                                    @foreach (['en' => 'English', 'af' => 'Afrikaans', 'zu' => 'Zulu', 'xh' => 'Xhosa', 'st' => 'Sotho', 'fr' => 'French', 'de' => 'German', 'pt' => 'Portuguese', 'es' => 'Spanish', 'nl' => 'Dutch'] as $code => $name)
                                                        <option value="{{ $code }}" {{ ($settings['ingest_translate_from'] ?? 'en') === $code ? 'selected' : '' }}>{{ $name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label for="ingest_translate_to" class="form-label">{{ __('Translate to') }}</label>
                                                <select class="form-select" id="ingest_translate_to" name="settings[ingest_translate_to]">
                                                    @foreach (['af' => 'Afrikaans', 'en' => 'English', 'zu' => 'Zulu', 'xh' => 'Xhosa', 'st' => 'Sotho', 'fr' => 'French', 'de' => 'German', 'pt' => 'Portuguese', 'es' => 'Spanish', 'nl' => 'Dutch'] as $code => $name)
                                                        <option value="{{ $code }}" {{ ($settings['ingest_translate_to'] ?? 'af') === $code ? 'selected' : '' }}>{{ $name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label for="ingest_spellcheck_lang" class="form-label">{{ __('Spellcheck language') }}</label>
                                                <select class="form-select" id="ingest_spellcheck_lang" name="settings[ingest_spellcheck_lang]">
                                                    @foreach (['en_ZA' => 'English (ZA)', 'en_US' => 'English (US)', 'en_GB' => 'English (UK)', 'af' => 'Afrikaans'] as $code => $name)
                                                        <option value="{{ $code }}" {{ ($settings['ingest_spellcheck_lang'] ?? 'en_ZA') === $code ? 'selected' : '' }}>{{ $name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Output Defaults -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fas fa-cogs me-2"></i>{{ __('Output Defaults') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_create_records"
                                                           name="settings[ingest_create_records]" value="true"
                                                           {{ ($settings['ingest_create_records'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_create_records">{{ __('Create AtoM records') }}</label>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_generate_sip"
                                                           name="settings[ingest_generate_sip]" value="true"
                                                           {{ ($settings['ingest_generate_sip'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_generate_sip">{{ __('Generate SIP package') }}</label>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_generate_aip"
                                                           name="settings[ingest_generate_aip]" value="true"
                                                           {{ ($settings['ingest_generate_aip'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_generate_aip">{{ __('Generate AIP package') }}</label>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_generate_dip"
                                                           name="settings[ingest_generate_dip]" value="true"
                                                           {{ ($settings['ingest_generate_dip'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_generate_dip">{{ __('Generate DIP package') }}</label>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_thumbnails"
                                                           name="settings[ingest_thumbnails]" value="true"
                                                           {{ ($settings['ingest_thumbnails'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_thumbnails">{{ __('Generate thumbnails') }}</label>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ingest_reference"
                                                           name="settings[ingest_reference]" value="true"
                                                           {{ ($settings['ingest_reference'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ingest_reference">{{ __('Generate reference images') }}</label>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="row g-3 mt-2">
                                            <div class="col-md-6">
                                                <label for="ingest_sip_path" class="form-label">{{ __('Default SIP output path') }}</label>
                                                <input type="text" class="form-control" id="ingest_sip_path" name="settings[ingest_sip_path]"
                                                       value="{{ htmlspecialchars($settings['ingest_sip_path'] ?? '') }}"
                                                       placeholder="/uploads/sip">
                                            </div>
                                            <div class="col-md-6">
                                                <label for="ingest_aip_path" class="form-label">{{ __('Default AIP output path') }}</label>
                                                <input type="text" class="form-control" id="ingest_aip_path" name="settings[ingest_aip_path]"
                                                       value="{{ htmlspecialchars($settings['ingest_aip_path'] ?? '') }}"
                                                       placeholder="/uploads/aip">
                                            </div>
                                            <div class="col-md-6">
                                                <label for="ingest_dip_path" class="form-label">{{ __('Default DIP output path') }}</label>
                                                <input type="text" class="form-control" id="ingest_dip_path" name="settings[ingest_dip_path]"
                                                       value="{{ htmlspecialchars($settings['ingest_dip_path'] ?? '') }}"
                                                       placeholder="/uploads/dip">
                                            </div>
                                            <div class="col-md-6">
                                                <label for="ingest_work_retention_days" class="form-label">{{ __('Keep ingest working files for (days)') }}</label>
                                                <input type="number" min="1" max="3650" class="form-control" id="ingest_work_retention_days" name="settings[ingest_work_retention_days]"
                                                       value="{{ htmlspecialchars($settings['ingest_work_retention_days'] ?? '30') }}"
                                                       aria-describedby="ingest_work_retention_days_help">
                                                <div class="form-text" id="ingest_work_retention_days_help">{{ __('Uploaded files, job logs and manifests of finished sessions are deleted after this many days. SIP, AIP and DIP packages are never deleted.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="ingest_default_sector" class="form-label">{{ __('Default sector') }}</label>
                                                <select class="form-select" id="ingest_default_sector" name="settings[ingest_default_sector]">
                                                    @foreach (['archive' => 'Archive', 'museum' => 'Museum', 'library' => 'Library', 'gallery' => 'Gallery', 'dam' => 'DAM'] as $val => $label)
                                                        <option value="{{ $val }}" {{ ($settings['ingest_default_sector'] ?? 'archive') === $val ? 'selected' : '' }}>{{ __($label) }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="ingest_default_standard" class="form-label">{{ __('Default descriptive standard') }}</label>
                                                <select class="form-select" id="ingest_default_standard" name="settings[ingest_default_standard]">
                                                    @foreach (['isadg' => 'ISAD(G)', 'dc' => 'Dublin Core', 'rad' => 'RAD', 'dacs' => 'DACS', 'spectrum' => 'COLLECTIONS PROCEDURES', 'cco' => 'CCO'] as $val => $label)
                                                        <option value="{{ $val }}" {{ ($settings['ingest_default_standard'] ?? 'isadg') === $val ? 'selected' : '' }}>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Service Availability -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fas fa-heartbeat me-2"></i>{{ __('Service Availability') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted mb-3">{{ __('Processing options require the corresponding services to be installed and running.') }}</p>
                                        <div class="table-responsive">
                                            <table class="table table-sm mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>{{ __('Service') }}</th>
                                                        <th>{{ __('Required Plugin / Tool') }}</th>
                                                        <th>{{ __('Status') }}</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @php
                                                    $services = [
                                                        ['Virus Scan', 'ClamAV daemon', @shell_exec('clamdscan --version 2>/dev/null') ? true : false],
                                                        ['OCR', 'tesseract + pdftotext', @shell_exec('tesseract --version 2>&1') ? true : false],
                                                        ['NER', 'ahgAIPlugin + Python API', class_exists('ahgAIPluginConfiguration')],
                                                        ['Summarize', 'ahgAIPlugin + Python API', class_exists('ahgAIPluginConfiguration')],
                                                        ['Spell Check', 'aspell', @shell_exec('aspell --version 2>&1') ? true : false],
                                                        ['Translation', 'ahgAIPlugin + Argos Translate', class_exists('ahgAIPluginConfiguration')],
                                                        ['Format ID', 'ahgPreservationPlugin + Siegfried', @shell_exec('sf -version 2>&1') ? true : false],
                                                        ['Face Detection', 'ahgAIPlugin', class_exists('ahgAIPluginConfiguration')],
                                                    ];
                                                    @endphp
                                                    @foreach ($services as $svc)
                                                    <tr>
                                                        <td><strong>{{ __($svc[0]) }}</strong></td>
                                                        <td><code>{{ $svc[1] }}</code></td>
                                                        <td>
                                                            @if ($svc[2])
                                                                <span class="badge bg-success"><i class="fas fa-check me-1"></i>{{ __('Available') }}</span>
                                                            @else
                                                                <span class="badge bg-secondary"><i class="fas fa-times me-1"></i>{{ __('Not installed') }}</span>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            @break

                            @case('portable_export')
                                <!-- Portable Export Settings -->
                                <div class="card mb-4">
                                    <div class="card-header bg-primary text-white">
                                        <h5 class="mb-0"><i class="fas fa-compact-disc me-2"></i>{{ __('Portable Export Configuration') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted mb-3">{{ __('Configure defaults for standalone portable catalogue exports (CD/USB/ZIP distribution).') }}</p>

                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="portable_export_enabled"
                                                           name="settings[portable_export_enabled]" value="true"
                                                           {{ ($settings['portable_export_enabled'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="portable_export_enabled">
                                                        <strong>{{ __('Enable Portable Export') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Allow creation of offline portable catalogues from Admin UI.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">{{ __('Retention (days)') }}</label>
                                                <input type="number" class="form-control" name="settings[portable_export_retention_days]"
                                                       value="{{ $settings['portable_export_retention_days'] ?? '30' }}" min="1" max="365">
                                                <div class="form-text">{{ __('Completed exports are auto-deleted after this many days. Run portable:cleanup.') }}</div>
                                            </div>
                                        </div>

                                        <hr>
                                        <h6 class="mb-3">{{ __('Default Content Options') }}</h6>
                                        <div class="row g-3">
                                            <div class="col-md-3">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="portable_export_include_objects"
                                                           name="settings[portable_export_include_objects]" value="true"
                                                           {{ ($settings['portable_export_include_objects'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="portable_export_include_objects">{{ __('Digital Objects') }}</label>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="portable_export_include_thumbnails"
                                                           name="settings[portable_export_include_thumbnails]" value="true"
                                                           {{ ($settings['portable_export_include_thumbnails'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="portable_export_include_thumbnails">{{ __('Thumbnails') }}</label>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="portable_export_include_references"
                                                           name="settings[portable_export_include_references]" value="true"
                                                           {{ ($settings['portable_export_include_references'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="portable_export_include_references">{{ __('Reference Images') }}</label>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="portable_export_include_masters"
                                                           name="settings[portable_export_include_masters]" value="true"
                                                           {{ ($settings['portable_export_include_masters'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="portable_export_include_masters">{{ __('Master Files') }}</label>
                                                </div>
                                            </div>
                                        </div>

                                        <hr>
                                        <h6 class="mb-3">{{ __('Default Settings') }}</h6>
                                        <div class="row g-3">
                                            <div class="col-md-4">
                                                <label class="form-label">{{ __('Default Viewer Mode') }}</label>
                                                <select class="form-select" name="settings[portable_export_default_mode]">
                                                    <option value="read_only" {{ ($settings['portable_export_default_mode'] ?? 'read_only') === 'read_only' ? 'selected' : '' }}>{{ __('Read Only') }}</option>
                                                    <option value="editable" {{ ($settings['portable_export_default_mode'] ?? '') === 'editable' ? 'selected' : '' }}>{{ __('Editable') }}</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">{{ __('Default Language') }}</label>
                                                <select class="form-select" name="settings[portable_export_default_culture]">
                                                    <option value="en" {{ ($settings['portable_export_default_culture'] ?? 'en') === 'en' ? 'selected' : '' }}>English</option>
                                                    <option value="fr" {{ ($settings['portable_export_default_culture'] ?? '') === 'fr' ? 'selected' : '' }}>French</option>
                                                    <option value="af" {{ ($settings['portable_export_default_culture'] ?? '') === 'af' ? 'selected' : '' }}>Afrikaans</option>
                                                    <option value="pt" {{ ($settings['portable_export_default_culture'] ?? '') === 'pt' ? 'selected' : '' }}>Portuguese</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">{{ __('Max Export Size (MB)') }}</label>
                                                <input type="number" class="form-control" name="settings[portable_export_max_size_mb]"
                                                       value="{{ $settings['portable_export_max_size_mb'] ?? '2048' }}" min="100" max="10240">
                                            </div>
                                        </div>

                                        <hr>
                                        <h6 class="mb-3">{{ __('Integration') }}</h6>
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="portable_export_description_button"
                                                           name="settings[portable_export_description_button]" value="true"
                                                           {{ ($settings['portable_export_description_button'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="portable_export_description_button">
                                                        {{ __('Show export button on description pages') }}
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Adds "Portable Viewer" to the Export section on archival description pages.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="portable_export_clipboard_button"
                                                           name="settings[portable_export_clipboard_button]" value="true"
                                                           {{ ($settings['portable_export_clipboard_button'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="portable_export_clipboard_button">
                                                        {{ __('Show export button on clipboard page') }}
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Adds "Portable Catalogue" option to the clipboard export page.') }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @break

                            @case('encryption')
                                <!-- Encryption Master Toggle -->
                                <div class="card mb-4">
                                    <div class="card-header bg-dark text-white">
                                        <h5 class="mb-0"><i class="fas fa-lock me-2"></i>{{ __('Encryption Configuration') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted mb-3">{{ __('Encryption for digital object files and sensitive database fields using') }} <strong>{{ $algoName }}</strong>. {{ __('Requires an encryption key at /etc/atom/encryption.key.') }}</p>

                                        @php
                                            $keyExists = file_exists('/etc/atom/encryption.key');
                                            $keyPerms = $keyExists ? substr(sprintf('%o', fileperms('/etc/atom/encryption.key')), -4) : null;
                                            $hasSodium = extension_loaded('sodium') && function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push');
                                            $algoName = $hasSodium ? 'XChaCha20-Poly1305 (libsodium)' : 'AES-256-GCM (OpenSSL)';
                                        @endphp

                                        <!-- Key Status -->
                                        <div class="alert {{ $keyExists ? 'alert-success' : 'alert-warning' }} mb-3">
                                            <i class="fas {{ $keyExists ? 'fa-check-circle' : 'fa-exclamation-triangle' }} me-2"></i>
                                            @if ($keyExists)
                                                <strong>{{ __('Encryption key found') }}</strong>
                                                <span class="ms-2 text-muted">{{ __('Path:') }} <code>/etc/atom/encryption.key</code> | {{ __('Permissions:') }} <code>{{ $keyPerms }}</code> | {{ __('Algorithm:') }} <code>{{ $algoName }}</code></span>
                                                @if ($keyPerms !== '0600')
                                                    <br><small class="text-warning"><i class="fas fa-exclamation-triangle me-1"></i>{{ __('Permissions should be 0600 for security.') }}</small>
                                                @endif
                                            @else
                                                <strong>{{ __('No encryption key found') }}</strong>
                                                <br><small>{{ __('Generate with:') }} <code>php bin/atom encryption:key --generate</code></small>
                                            @endif
                                        </div>

                                        <!-- Master Toggle -->
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" id="encryption_enabled"
                                                   name="settings[encryption_enabled]" value="true"
                                                   {{ ($settings['encryption_enabled'] ?? '') === 'true' ? 'checked' : '' }}
                                                   {{ !$keyExists ? 'disabled' : '' }}>
                                            <label class="form-check-label" for="encryption_enabled">
                                                <strong>{{ __('Enable Encryption') }}</strong>
                                            </label>
                                        </div>
                                        <div class="form-text mb-3">{{ __('Master toggle. When enabled, new file uploads will be encrypted automatically.') }}</div>
                                    </div>
                                </div>

                                <!-- Layer 1: File Encryption -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fas fa-file-shield me-2"></i>{{ __('Layer 1: Digital Object Encryption') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted mb-3">{{ __('Encrypts uploaded files (masters and derivatives) on disk using') }} {{ $algoName }}.</p>

                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" id="encryption_encrypt_derivatives"
                                                   name="settings[encryption_encrypt_derivatives]" value="true"
                                                   {{ ($settings['encryption_encrypt_derivatives'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                            <label class="form-check-label" for="encryption_encrypt_derivatives">
                                                <strong>{{ __('Encrypt derivatives') }}</strong>
                                            </label>
                                        </div>
                                        <div class="form-text mb-3">{{ __('Also encrypt thumbnails and reference images. Recommended for full protection.') }}</div>

                                        @php
                                            $totalDOs = 0;
                                            try {
                                                $totalDOs = \Illuminate\Database\Capsule\Manager::table('digital_object')
                                                    ->whereNotNull('path')
                                                    ->whereNotNull('name')
                                                    ->count();
                                            } catch (\Exception $e) {}
                                        @endphp

                                        <div class="alert alert-info mb-0">
                                            <i class="fas fa-info-circle me-2"></i>
                                            <strong>{{ $totalDOs }}</strong> {{ __('digital objects on disk.') }}
                                            <br><small>{{ __('To encrypt existing files:') }} <code>php bin/atom encryption:encrypt-files --limit=100</code></small>
                                        </div>
                                    </div>
                                </div>

                                <!-- Layer 2: Field Encryption -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fas fa-database me-2"></i>{{ __('Layer 2: Database Field Encryption') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted mb-3">{{ __('Transparent encryption of sensitive database columns. Toggle categories below, then run the CLI to encrypt existing data.') }}</p>

                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="encryption_field_contact_details"
                                                           name="settings[encryption_field_contact_details]" value="true"
                                                           {{ ($settings['encryption_field_contact_details'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="encryption_field_contact_details">
                                                        <strong><i class="fas fa-address-card me-1 text-primary"></i>{{ __('Contact Details') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Email, address, telephone, fax, contact person (contact_information tables).') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="encryption_field_financial_data"
                                                           name="settings[encryption_field_financial_data]" value="true"
                                                           {{ ($settings['encryption_field_financial_data'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="encryption_field_financial_data">
                                                        <strong><i class="fas fa-coins me-1 text-warning"></i>{{ __('Financial Data') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Appraisal values in accession records.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="encryption_field_donor_information"
                                                           name="settings[encryption_field_donor_information]" value="true"
                                                           {{ ($settings['encryption_field_donor_information'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="encryption_field_donor_information">
                                                        <strong><i class="fas fa-user-shield me-1 text-success"></i>{{ __('Donor Information') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Actor history (biographical/administrative history for donors).') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="encryption_field_personal_notes"
                                                           name="settings[encryption_field_personal_notes]" value="true"
                                                           {{ ($settings['encryption_field_personal_notes'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="encryption_field_personal_notes">
                                                        <strong><i class="fas fa-sticky-note me-1 text-info"></i>{{ __('Personal Notes') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Note content (internal staff notes on records).') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="encryption_field_access_restrictions"
                                                           name="settings[encryption_field_access_restrictions]" value="true"
                                                           {{ ($settings['encryption_field_access_restrictions'] ?? '') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="encryption_field_access_restrictions">
                                                        <strong><i class="fas fa-ban me-1 text-danger"></i>{{ __('Access Restrictions') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Rights notes (access restriction details in rights statements).') }}</div>
                                            </div>
                                        </div>

                                        <div class="alert alert-secondary mt-3 mb-0">
                                            <i class="fas fa-terminal me-2"></i>
                                            <strong>{{ __('CLI Commands') }}</strong>
                                            <br><code>php bin/atom encryption:encrypt-fields --category=contact_details</code> - {{ __('Encrypt a category') }}
                                            <br><code>php bin/atom encryption:encrypt-fields --category=contact_details --reverse</code> - {{ __('Decrypt a category') }}
                                            <br><code>php bin/atom encryption:encrypt-fields --list</code> - {{ __('Show category status') }}
                                            <br><code>php bin/atom encryption:status</code> - {{ __('Full encryption dashboard') }}
                                        </div>
                                    </div>
                                </div>

                                <!-- Compliance Note -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fas fa-gavel me-2"></i>{{ __('Compliance') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <p class="mb-2">{{ __('Encryption at rest satisfies requirements from:') }}</p>
                                        <ul class="mb-0">
                                            <li><strong>POPIA</strong> - {{ __('Protection of Personal Information Act (South Africa), Section 19') }}</li>
                                            <li><strong>GDPR</strong> - {{ __('General Data Protection Regulation (EU), Article 32') }}</li>
                                            <li><strong>CCPA</strong> - {{ __('California Consumer Privacy Act, reasonable security measures') }}</li>
                                            <li><strong>NARSSA</strong> - {{ __('National Archives and Record Service of South Africa') }}</li>
                                            <li><strong>PAIA</strong> - {{ __('Promotion of Access to Information Act, secure record keeping') }}</li>
                                        </ul>
                                    </div>
                                </div>
                            @break

                            @case('voice_ai')
                                <!-- Voice Commands -->
                                <fieldset class="mb-4">
                                    <legend><i class="fas fa-microphone me-2"></i>{{ __('Voice Commands') }}</legend>

                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="voice_enabled"
                                                       name="settings[voice_enabled]" value="true"
                                                       {{ ($settings['voice_enabled'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="voice_enabled">
                                                    <strong>{{ __('Enable Voice Commands') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Allow users to navigate and control the application using voice commands.') }}</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="voice_language">{{ __('Voice Language') }}</label>
                                            <select class="form-select" id="voice_language" name="settings[voice_language]">
                                                <option value="en-US" {{ ($settings['voice_language'] ?? 'en-US') === 'en-US' ? 'selected' : '' }}>English (US)</option>
                                                <option value="en-GB" {{ ($settings['voice_language'] ?? '') === 'en-GB' ? 'selected' : '' }}>English (UK)</option>
                                                <option value="af-ZA" {{ ($settings['voice_language'] ?? '') === 'af-ZA' ? 'selected' : '' }}>Afrikaans</option>
                                                <option value="zu-ZA" {{ ($settings['voice_language'] ?? '') === 'zu-ZA' ? 'selected' : '' }}>isiZulu</option>
                                                <option value="xh-ZA" {{ ($settings['voice_language'] ?? '') === 'xh-ZA' ? 'selected' : '' }}>isiXhosa</option>
                                                <option value="st-ZA" {{ ($settings['voice_language'] ?? '') === 'st-ZA' ? 'selected' : '' }}>Sesotho</option>
                                                <option value="fr-FR" {{ ($settings['voice_language'] ?? '') === 'fr-FR' ? 'selected' : '' }}>French</option>
                                                <option value="pt-PT" {{ ($settings['voice_language'] ?? '') === 'pt-PT' ? 'selected' : '' }}>Portuguese</option>
                                                <option value="es-ES" {{ ($settings['voice_language'] ?? '') === 'es-ES' ? 'selected' : '' }}>Spanish</option>
                                                <option value="de-DE" {{ ($settings['voice_language'] ?? '') === 'de-DE' ? 'selected' : '' }}>German</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="row g-3 mt-2">
                                        <div class="col-md-6">
                                            <label class="form-label" for="voice_confidence_threshold">{{ __('Confidence Threshold') }}: <span id="voice_confidence_threshold_val">{{ $settings['voice_confidence_threshold'] ?? '0.4' }}</span></label>
                                            <input type="range" class="form-range" id="voice_confidence_threshold"
                                                   name="settings[voice_confidence_threshold]"
                                                   min="0.3" max="0.95" step="0.05"
                                                   value="{{ $settings['voice_confidence_threshold'] ?? '0.4' }}"
                                                   data-ahg-mirror="#voice_confidence_threshold_val">
                                            <div class="form-text">{{ __('Minimum confidence score for voice recognition (0.3 = lenient, 0.95 = strict).') }}</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="voice_speech_rate">{{ __('Speech Rate') }}: <span id="voice_speech_rate_val">{{ $settings['voice_speech_rate'] ?? '1.0' }}</span></label>
                                            <input type="range" class="form-range" id="voice_speech_rate"
                                                   name="settings[voice_speech_rate]"
                                                   min="0.5" max="2.0" step="0.1"
                                                   value="{{ $settings['voice_speech_rate'] ?? '1.0' }}"
                                                   data-ahg-mirror="#voice_speech_rate_val">
                                            <div class="form-text">{{ __('Text-to-speech playback rate (0.5 = slow, 2.0 = fast).') }}</div>
                                        </div>
                                    </div>

                                    <div class="row g-3 mt-2">
                                        <div class="col-md-6">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="voice_continuous_listening"
                                                       name="settings[voice_continuous_listening]" value="true"
                                                       {{ ($settings['voice_continuous_listening'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="voice_continuous_listening">
                                                    <strong>{{ __('Continuous Listening') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Keep microphone active after each command (no need to re-activate).') }}</div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="voice_show_floating_btn"
                                                       name="settings[voice_show_floating_btn]" value="true"
                                                       {{ ($settings['voice_show_floating_btn'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="voice_show_floating_btn">
                                                    <strong>{{ __('Show Floating Mic Button') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Display a floating microphone button on all pages for quick voice activation.') }}</div>
                                        </div>
                                    </div>

                                    <div class="row g-3 mt-2">
                                        <div class="col-md-6">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="voice_hover_read_enabled"
                                                       name="settings[voice_hover_read_enabled]" value="true"
                                                       {{ ($settings['voice_hover_read_enabled'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="voice_hover_read_enabled">
                                                    <strong>{{ __('Mouseover Read-Aloud') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Read button and link text aloud when hovering with the mouse (when voice mode is active).') }}</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="voice_hover_read_delay">{{ __('Hover Read Delay') }}: <span id="voice_hover_read_delay_val">{{ $settings['voice_hover_read_delay'] ?? '400' }}</span>ms</label>
                                            <input type="range" class="form-range" id="voice_hover_read_delay"
                                                   name="settings[voice_hover_read_delay]"
                                                   min="100" max="1000" step="50"
                                                   value="{{ $settings['voice_hover_read_delay'] ?? '400' }}"
                                                   data-ahg-mirror="#voice_hover_read_delay_val">
                                            <div class="form-text">{{ __('Milliseconds to wait before reading (100 = instant, 1000 = slow). Lower values are more responsive.') }}</div>
                                        </div>
                                    </div>
                                </fieldset>

                                <!-- AI Image Description -->
                                <fieldset class="mb-4">
                                    <legend><i class="fas fa-brain me-2"></i>{{ __('AI Image Description') }}</legend>

                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label" for="voice_llm_provider">{{ __('LLM Provider') }} <span class="badge bg-secondary ms-1">Future</span></label>
                                            <select class="form-select" id="voice_llm_provider" name="settings[voice_llm_provider]">
                                                <option value="local" {{ ($settings['voice_llm_provider'] ?? '') === 'local' ? 'selected' : '' }}>{{ __('Local Only') }}</option>
                                                <option value="cloud" {{ ($settings['voice_llm_provider'] ?? '') === 'cloud' ? 'selected' : '' }}>{{ __('Cloud Only') }}</option>
                                                <option value="hybrid" {{ ($settings['voice_llm_provider'] ?? 'hybrid') === 'hybrid' ? 'selected' : '' }}>{{ __('Hybrid (Local + Cloud Fallback)') }}</option>
                                            </select>
                                            <div class="form-text">{{ __('Choose where AI image descriptions are processed.') }}</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="voice_daily_cloud_limit">{{ __('Daily Cloud Limit') }} <span class="badge bg-secondary ms-1">Future</span></label>
                                            <input type="number" class="form-control" id="voice_daily_cloud_limit"
                                                   name="settings[voice_daily_cloud_limit]"
                                                   value="{{ e($settings['voice_daily_cloud_limit'] ?? '50') }}" min="0" max="10000">
                                            <div class="form-text">{{ __('Maximum cloud API calls per day (0 = unlimited).') }}</div>
                                        </div>
                                    </div>

                                    <hr>
                                    <h6 class="mb-3">{{ __('Local LLM Settings') }}</h6>
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label" for="voice_local_llm_url">{{ __('Local LLM URL') }}</label>
                                            <input type="text" class="form-control" id="voice_local_llm_url"
                                                   name="settings[voice_local_llm_url]"
                                                   value="{{ e($settings['voice_local_llm_url'] ?? 'http://localhost:11434') }}"
                                                   placeholder="http://localhost:11434">
                                            <div class="form-text">{{ __('Ollama or compatible API endpoint.') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label" for="voice_local_llm_model">{{ __('Local LLM Model') }}</label>
                                            <input type="text" class="form-control" id="voice_local_llm_model"
                                                   name="settings[voice_local_llm_model]"
                                                   value="{{ e($settings['voice_local_llm_model'] ?? 'llava:7b') }}"
                                                   placeholder="llava:7b">
                                            <div class="form-text">{{ __('Vision-capable model name (e.g. llava:7b, bakllava).') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label" for="voice_local_llm_timeout">{{ __('Timeout (seconds)') }}</label>
                                            <input type="number" class="form-control" id="voice_local_llm_timeout"
                                                   name="settings[voice_local_llm_timeout]"
                                                   value="{{ e($settings['voice_local_llm_timeout'] ?? '30') }}" min="5" max="300">
                                            <div class="form-text">{{ __('Request timeout for local LLM API calls.') }}</div>
                                        </div>
                                    </div>

                                    <hr>
                                    <h6 class="mb-3">{{ __('Cloud LLM Settings') }} <span class="badge bg-secondary">Future</span></h6>
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label" for="voice_anthropic_api_key">{{ __('Anthropic API Key') }} <span class="badge bg-secondary ms-1">Future</span></label>
                                            <input type="password" class="form-control" id="voice_anthropic_api_key"
                                                   name="settings[voice_anthropic_api_key]"
                                                   value="{{ e($settings['voice_anthropic_api_key'] ?? '') }}"
                                                   placeholder="sk-ant-...">
                                            <div class="form-text">{{ __('API key for Claude cloud vision. Stored encrypted.') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label" for="voice_cloud_model">{{ __('Cloud Model') }} <span class="badge bg-secondary ms-1">Future</span></label>
                                            <input type="text" class="form-control" id="voice_cloud_model"
                                                   name="settings[voice_cloud_model]"
                                                   value="{{ e($settings['voice_cloud_model'] ?? 'claude-sonnet-4-20250514') }}"
                                                   placeholder="claude-sonnet-4-20250514">
                                            <div class="form-text">{{ __('Anthropic model ID for image descriptions.') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch mt-4">
                                                <input class="form-check-input" type="checkbox" id="voice_audit_ai_calls"
                                                       name="settings[voice_audit_ai_calls]" value="true"
                                                       {{ ($settings['voice_audit_ai_calls'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="voice_audit_ai_calls">
                                                    <strong>{{ __('Audit AI Calls') }} <span class="badge bg-secondary ms-1">Future</span></strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Log all AI image description requests to the audit trail.') }}</div>
                                        </div>
                                    </div>
                                </fieldset>
                            @break

                            @case('integrity')
                                <!-- Integrity Verification Defaults -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fas fa-shield-alt me-2"></i>{{ __('Integrity Verification Defaults') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="form-check form-switch mb-3">
                                                    <input class="form-check-input" type="checkbox" id="integrity_enabled"
                                                           name="settings[integrity_enabled]" value="true"
                                                           {{ ($settings['integrity_enabled'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="integrity_enabled">
                                                        <strong>{{ __('Enable Integrity Assurance') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text mb-3">{{ __('Master switch for all integrity verification functionality.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch mb-3">
                                                    <input class="form-check-input" type="checkbox" id="integrity_auto_baseline"
                                                           name="settings[integrity_auto_baseline]" value="true"
                                                           {{ ($settings['integrity_auto_baseline'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="integrity_auto_baseline">
                                                        <strong>{{ __('Auto-Generate Baselines') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text mb-3">{{ __('Automatically generate baseline checksums on first verification if none exist.') }}</div>
                                            </div>
                                        </div>
                                        <div class="row g-3">
                                            <div class="col-md-4">
                                                <label class="form-label" for="integrity_default_algorithm">{{ __('Default Algorithm') }}</label>
                                                <select class="form-select" id="integrity_default_algorithm" name="settings[integrity_default_algorithm]">
                                                    <option value="sha256" {{ ($settings['integrity_default_algorithm'] ?? 'sha256') === 'sha256' ? 'selected' : '' }}>SHA-256 (faster)</option>
                                                    <option value="sha512" {{ ($settings['integrity_default_algorithm'] ?? '') === 'sha512' ? 'selected' : '' }}>SHA-512 (more secure)</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="integrity_default_batch_size">{{ __('Default Batch Size') }}</label>
                                                <input type="number" class="form-control" id="integrity_default_batch_size"
                                                       name="settings[integrity_default_batch_size]"
                                                       value="{{ e($settings['integrity_default_batch_size'] ?? '200') }}" min="0" max="50000">
                                                <div class="form-text">{{ __('Objects per run (0 = unlimited).') }}</div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="integrity_io_throttle_ms">{{ __('IO Throttle (ms)') }}</label>
                                                <input type="number" class="form-control" id="integrity_io_throttle_ms"
                                                       name="settings[integrity_io_throttle_ms]"
                                                       value="{{ e($settings['integrity_io_throttle_ms'] ?? '10') }}" min="0" max="1000">
                                                <div class="form-text">{{ __('Millisecond pause between objects to reduce disk pressure.') }}</div>
                                            </div>
                                        </div>
                                        <div class="row g-3 mt-2">
                                            <div class="col-md-4">
                                                <label class="form-label" for="integrity_default_max_runtime">{{ __('Max Runtime (minutes)') }}</label>
                                                <input type="number" class="form-control" id="integrity_default_max_runtime"
                                                       name="settings[integrity_default_max_runtime]"
                                                       value="{{ e($settings['integrity_default_max_runtime'] ?? '120') }}" min="1" max="1440">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="integrity_default_max_memory">{{ __('Max Memory (MB)') }}</label>
                                                <input type="number" class="form-control" id="integrity_default_max_memory"
                                                       name="settings[integrity_default_max_memory]"
                                                       value="{{ e($settings['integrity_default_max_memory'] ?? '512') }}" min="64" max="4096">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="integrity_dead_letter_threshold">{{ __('Dead Letter Threshold') }}</label>
                                                <input type="number" class="form-control" id="integrity_dead_letter_threshold"
                                                       name="settings[integrity_dead_letter_threshold]"
                                                       value="{{ e($settings['integrity_dead_letter_threshold'] ?? '3') }}" min="1" max="100">
                                                <div class="form-text">{{ __('Consecutive failures before escalation to dead letter queue.') }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Notification Defaults -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fas fa-bell me-2"></i>{{ __('Notification Defaults') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="form-check form-switch mb-3">
                                                    <input class="form-check-input" type="checkbox" id="integrity_notify_on_failure"
                                                           name="settings[integrity_notify_on_failure]" value="true"
                                                           {{ ($settings['integrity_notify_on_failure'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="integrity_notify_on_failure">
                                                        <strong>{{ __('Notify on Run Failure') }}</strong>
                                                    </label>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch mb-3">
                                                    <input class="form-check-input" type="checkbox" id="integrity_notify_on_mismatch"
                                                           name="settings[integrity_notify_on_mismatch]" value="true"
                                                           {{ ($settings['integrity_notify_on_mismatch'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="integrity_notify_on_mismatch">
                                                        <strong>{{ __('Notify on Hash Mismatch') }}</strong>
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label" for="integrity_alert_email">{{ __('Default Alert Email') }}</label>
                                                <input type="email" class="form-control" id="integrity_alert_email"
                                                       name="settings[integrity_alert_email]"
                                                       value="{{ e($settings['integrity_alert_email'] ?? '') }}"
                                                       placeholder="admin@example.com">
                                                <div class="form-text">{{ __('Default email for integrity alerts (used by new schedules and alert rules).') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label" for="integrity_webhook_url">{{ __('Default Webhook URL') }}</label>
                                                <input type="url" class="form-control" id="integrity_webhook_url"
                                                       name="settings[integrity_webhook_url]"
                                                       value="{{ e($settings['integrity_webhook_url'] ?? '') }}"
                                                       placeholder="https://hooks.slack.com/...">
                                                <div class="form-text">{{ __('Default webhook URL for alert notifications (Slack, Teams, PagerDuty, etc).') }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Quick Links -->
                                <div class="card mb-4 border-info">
                                    <div class="card-header bg-info text-white">
                                        <h5 class="mb-0"><i class="fas fa-link me-2"></i>{{ __('Quick Links') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-2">
                                            <div class="col-auto">
                                                <a href="{{ url_for(['module' => 'integrity', 'action' => 'index']) }}" class="btn btn-outline-primary">
                                                    <i class="fas fa-tachometer-alt me-1"></i>{{ __('Dashboard') }}
                                                </a>
                                            </div>
                                            <div class="col-auto">
                                                <a href="{{ url_for(['module' => 'integrity', 'action' => 'schedules']) }}" class="btn btn-outline-primary">
                                                    <i class="fas fa-clock me-1"></i>{{ __('Schedules') }}
                                                </a>
                                            </div>
                                            <div class="col-auto">
                                                <a href="{{ url_for(['module' => 'integrity', 'action' => 'policies']) }}" class="btn btn-outline-warning">
                                                    <i class="fas fa-archive me-1"></i>{{ __('Retention Policies') }}
                                                </a>
                                            </div>
                                            <div class="col-auto">
                                                <a href="{{ url_for(['module' => 'integrity', 'action' => 'alerts']) }}" class="btn btn-outline-dark">
                                                    <i class="fas fa-bell me-1"></i>{{ __('Alert Rules') }}
                                                </a>
                                            </div>
                                            <div class="col-auto">
                                                <a href="{{ url_for(['module' => 'integrity', 'action' => 'export']) }}" class="btn btn-outline-success">
                                                    <i class="fas fa-download me-1"></i>{{ __('Export') }}
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @break

                            @case('accession')
                                <!-- Intake Queue -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fas fa-inbox me-2"></i>{{ __('Intake Queue') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label" for="accession_numbering_mask">{{ __('Numbering Mask') }}</label>
                                                <input type="text" class="form-control" id="accession_numbering_mask"
                                                       name="settings[accession_numbering_mask]"
                                                       value="{{ e($settings['accession_numbering_mask'] ?? 'ACC-{YYYY}-{####}') }}"
                                                       placeholder="ACC-{YYYY}-{####}">
                                                <div class="form-text">{{ __('Pattern for auto-generated accession numbers. Use {YYYY} for year and {####} for sequence.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label" for="accession_default_priority">{{ __('Default Priority') }}</label>
                                                <select class="form-select" id="accession_default_priority" name="settings[accession_default_priority]">
                                                    <option value="low" {{ ($settings['accession_default_priority'] ?? 'normal') === 'low' ? 'selected' : '' }}>{{ __('Low') }}</option>
                                                    <option value="normal" {{ ($settings['accession_default_priority'] ?? 'normal') === 'normal' ? 'selected' : '' }}>{{ __('Normal') }}</option>
                                                    <option value="high" {{ ($settings['accession_default_priority'] ?? 'normal') === 'high' ? 'selected' : '' }}>{{ __('High') }}</option>
                                                    <option value="urgent" {{ ($settings['accession_default_priority'] ?? 'normal') === 'urgent' ? 'selected' : '' }}>{{ __('Urgent') }}</option>
                                                </select>
                                                <div class="form-text">{{ __('Default priority assigned to new accessions in the intake queue.') }}</div>
                                            </div>
                                        </div>
                                        <div class="row g-3 mt-2">
                                            <div class="col-md-4">
                                                <div class="form-check form-switch mb-3">
                                                    <input class="form-check-input" type="checkbox" id="accession_auto_assign_enabled"
                                                           name="settings[accession_auto_assign_enabled]" value="true"
                                                           {{ ($settings['accession_auto_assign_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="accession_auto_assign_enabled">
                                                        <strong>{{ __('Auto-Assign to Archivist') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Automatically assign new accessions to the creating archivist.') }}</div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-check form-switch mb-3">
                                                    <input class="form-check-input" type="checkbox" id="accession_require_donor_agreement"
                                                           name="settings[accession_require_donor_agreement]" value="true"
                                                           {{ ($settings['accession_require_donor_agreement'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="accession_require_donor_agreement">
                                                        <strong>{{ __('Require Donor Agreement') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Donor agreement must be attached before an accession can be finalised.') }}</div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-check form-switch mb-3">
                                                    <input class="form-check-input" type="checkbox" id="accession_require_appraisal"
                                                           name="settings[accession_require_appraisal]" value="true"
                                                           {{ ($settings['accession_require_appraisal'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="accession_require_appraisal">
                                                        <strong>{{ __('Require Appraisal') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Appraisal must be completed before an accession can be finalised.') }}</div>
                                            </div>
                                        </div>
                                        <div class="row g-3 mt-2">
                                            <div class="col-md-8">
                                                <div class="form-check form-switch mb-3">
                                                    <input class="form-check-input" type="checkbox" id="accession_caais_enabled"
                                                           name="settings[accession_caais_enabled]" value="true"
                                                           {{ ($settings['accession_caais_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="accession_caais_enabled">
                                                        <strong>{{ __('CAAIS 1.0 accession profile') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Adds the CAAIS 1.0 section to the accession form and page: extent statements, events, languages and preservation requirements, mandatory-element warnings, revision history, and CAAIS export. Switching it off hides the section; what was recorded is kept.') }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Containers & Rights -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fas fa-box me-2"></i>{{ __('Containers & Rights') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="form-check form-switch mb-3">
                                                    <input class="form-check-input" type="checkbox" id="accession_allow_container_barcodes"
                                                           name="settings[accession_allow_container_barcodes]" value="true"
                                                           {{ ($settings['accession_allow_container_barcodes'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="accession_allow_container_barcodes">
                                                        <strong>{{ __('Allow Container Barcodes') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Enable barcode scanning for linking containers to accessions.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-check form-switch mb-3">
                                                    <input class="form-check-input" type="checkbox" id="accession_rights_inheritance_enabled"
                                                           name="settings[accession_rights_inheritance_enabled]" value="true"
                                                           {{ ($settings['accession_rights_inheritance_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="accession_rights_inheritance_enabled">
                                                        <strong>{{ __('Rights Inheritance') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Automatically inherit rights from the donor agreement to created information objects.') }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @break

                        @case('authority')
                            {{-- Authority Records Settings --}}
                            <div class="card mb-4">
                                <div class="card-header"><i class="fas fa-globe me-2"></i>{{ __('External Authority Sources') }}</div>
                                <div class="card-body">
                                    <p class="text-muted mb-3">{{ __('Enable external authority file linking for reconciliation and enrichment.') }}</p>
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="authority_wikidata_enabled"
                                                       name="settings[authority_wikidata_enabled]" value="true"
                                                       {{ ($settings['authority_wikidata_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="authority_wikidata_enabled">
                                                    <strong>{{ __('Wikidata') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Enable Wikidata entity linking and reconciliation.') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="authority_viaf_enabled"
                                                       name="settings[authority_viaf_enabled]" value="true"
                                                       {{ ($settings['authority_viaf_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="authority_viaf_enabled">
                                                    <strong>{{ __('VIAF') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Virtual International Authority File linking.') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="authority_ulan_enabled"
                                                       name="settings[authority_ulan_enabled]" value="true"
                                                       {{ ($settings['authority_ulan_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="authority_ulan_enabled">
                                                    <strong>{{ __('Getty ULAN') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Union List of Artist Names linking.') }}</div>
                                        </div>
                                    </div>
                                    <div class="row mt-3">
                                        <div class="col-md-4">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="authority_lcnaf_enabled"
                                                       name="settings[authority_lcnaf_enabled]" value="true"
                                                       {{ ($settings['authority_lcnaf_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="authority_lcnaf_enabled">
                                                    <strong>{{ __('LCNAF') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Library of Congress Name Authority File.') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="authority_isni_enabled"
                                                       name="settings[authority_isni_enabled]" value="true"
                                                       {{ ($settings['authority_isni_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="authority_isni_enabled">
                                                    <strong>{{ __('ISNI') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('International Standard Name Identifier linking.') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="authority_auto_verify_wikidata"
                                                       name="settings[authority_auto_verify_wikidata]" value="true"
                                                       {{ ($settings['authority_auto_verify_wikidata'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="authority_auto_verify_wikidata">
                                                    <strong>{{ __('Auto-Verify Wikidata') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Automatically mark Wikidata identifiers as verified when added via reconciliation.') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card mb-4">
                                <div class="card-header"><i class="fas fa-chart-bar me-2"></i>{{ __('Completeness & Quality') }}</div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="authority_completeness_auto_recalc"
                                                       name="settings[authority_completeness_auto_recalc]" value="true"
                                                       {{ ($settings['authority_completeness_auto_recalc'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="authority_completeness_auto_recalc">
                                                    <strong>{{ __('Auto-Recalculate Completeness') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Automatically recalculate completeness scores when the CLI scan runs.') }}</div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="authority_hide_stubs_from_public"
                                                       name="settings[authority_hide_stubs_from_public]" value="true"
                                                       {{ ($settings['authority_hide_stubs_from_public'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="authority_hide_stubs_from_public">
                                                    <strong>{{ __('Hide Stubs from Public') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Hide stub-level authority records from public browse and search results.') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card mb-4">
                                <div class="card-header"><i class="fas fa-robot me-2"></i>{{ __('NER Pipeline') }}</div>
                                <div class="card-body">
                                    <p class="text-muted mb-3">{{ __('Configure how Named Entity Recognition creates authority record stubs.') }}</p>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="authority_ner_auto_stub_enabled"
                                                       name="settings[authority_ner_auto_stub_enabled]" value="true"
                                                       {{ ($settings['authority_ner_auto_stub_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="authority_ner_auto_stub_enabled">
                                                    <strong>{{ __('Auto-Create Stubs') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Automatically create authority record stubs from NER entities above the confidence threshold.') }}</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="authority_ner_auto_stub_threshold" class="form-label">
                                                <strong>{{ __('Confidence Threshold') }}</strong>
                                            </label>
                                            <input type="number" class="form-control" id="authority_ner_auto_stub_threshold"
                                                   name="settings[authority_ner_auto_stub_threshold]"
                                                   value="{{ $settings['authority_ner_auto_stub_threshold'] ?? '0.85' }}"
                                                   min="0" max="1" step="0.05">
                                            <div class="form-text">{{ __('Minimum confidence score (0.0-1.0) for auto-creating stubs. Default: 0.85') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card mb-4">
                                <div class="card-header"><i class="fas fa-code-branch me-2"></i>{{ __('Merge & Deduplication') }}</div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="authority_merge_require_approval"
                                                       name="settings[authority_merge_require_approval]" value="true"
                                                       {{ ($settings['authority_merge_require_approval'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="authority_merge_require_approval">
                                                    <strong>{{ __('Require Approval for Merge') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Require workflow approval before merging authority records. Requires ahgWorkflowPlugin.') }}</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="authority_dedup_threshold" class="form-label">
                                                <strong>{{ __('Dedup Similarity Threshold') }}</strong>
                                            </label>
                                            <input type="number" class="form-control" id="authority_dedup_threshold"
                                                   name="settings[authority_dedup_threshold]"
                                                   value="{{ $settings['authority_dedup_threshold'] ?? '0.80' }}"
                                                   min="0" max="1" step="0.05">
                                            <div class="form-text">{{ __('Minimum similarity score (0.0-1.0) for flagging potential duplicates. Default: 0.80') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card mb-4">
                                <div class="card-header"><i class="fas fa-project-diagram me-2"></i>{{ __('ISDF Functions') }}</div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="authority_function_linking_enabled"
                                                       name="settings[authority_function_linking_enabled]" value="true"
                                                       {{ ($settings['authority_function_linking_enabled'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="authority_function_linking_enabled">
                                                    <strong>{{ __('Function Linking') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Enable structured actor-to-function linking (ISDF). Requires ahgFunctionManagePlugin.') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @break

                        @case('security')
                            {{-- Security & Access Control Settings --}}
                            <div class="card mb-4">
                                <div class="card-header"><i class="fas fa-shield-alt me-2"></i>{{ __('Cross-Site Request Forgery (CSRF)') }}</div>
                                <div class="card-body">
                                    <p class="text-muted mb-3">
                                        {{ __('How CsrfService treats a POST that arrives without a valid token. Requests carrying an X-API-Key, and base AtoM forms carrying their own _csrf_token, are exempt in every mode and are never affected by this setting.') }}
                                    </p>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <label for="csrf_enforcement" class="form-label">
                                                <strong>{{ __('Enforcement mode') }}</strong>
                                            </label>
                                            @php $csrfMode = $settings['csrf_enforcement'] ?? 'enforce'; @endphp
                                            <select class="form-select" id="csrf_enforcement" name="settings[csrf_enforcement]">
                                                <option value="enforce" {{ 'enforce' === $csrfMode ? 'selected' : '' }}>{{ __('Enforce - reject the request with 403 (recommended)') }}</option>
                                                <option value="log" {{ 'log' === $csrfMode ? 'selected' : '' }}>{{ __('Log only - allow the request, record the violation') }}</option>
                                                <option value="off" {{ 'off' === $csrfMode ? 'selected' : '' }}>{{ __('Off - no checking and no logging') }}</option>
                                            </select>
                                            <div class="form-text">
                                                {{ __('Log only is an observation mode: violations appear in the error log but the request still succeeds, so the site is not protected. Review them under Error Log before switching to Enforce.') }}
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            @if('log' === $csrfMode)
                                            <div class="alert alert-warning mb-0 mt-4">
                                                <i class="fas fa-exclamation-triangle me-2"></i>
                                                {{ __('Currently in log-only mode, so CSRF violations are recorded but not blocked.') }}
                                            </div>
                                            @elseif('off' === $csrfMode)
                                            <div class="alert alert-danger mb-0 mt-4">
                                                <i class="fas fa-exclamation-triangle me-2"></i>
                                                {{ __('Currently off: violations are neither blocked nor recorded.') }}
                                            </div>
                                            @else
                                            <div class="alert alert-success mb-0 mt-4">
                                                <i class="fas fa-check-circle me-2"></i>
                                                {{ __('Currently enforcing: requests without a valid token are rejected.') }}
                                            </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card mb-4">
                                <div class="card-header"><i class="fas fa-bug me-2"></i>{{ __('Error Trapping') }}</div>
                                <div class="card-body">
                                    <p class="text-muted mb-3">
                                        {{ __('Which PHP diagnostic levels are recorded to the error log. Uncaught exceptions and fatal errors are always recorded and are not affected by this setting. Repeats of the same fault collapse into one entry with an occurrence count, so a recurring problem does not flood the log.') }}
                                    </p>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <label for="error_trap_level" class="form-label"><strong>{{ __('Record down to') }}</strong></label>
                                            @php $trapLevel = $settings['error_trap_level'] ?? 'error'; @endphp
                                            <select class="form-select" id="error_trap_level" name="settings[error_trap_level]">
                                                <option value="off" {{ 'off' === $trapLevel ? 'selected' : '' }}>{{ __('Off - handled PHP diagnostics are not recorded') }}</option>
                                                <option value="error" {{ 'error' === $trapLevel ? 'selected' : '' }}>{{ __('Errors only (default)') }}</option>
                                                <option value="warning" {{ 'warning' === $trapLevel ? 'selected' : '' }}>{{ __('Errors and warnings') }}</option>
                                                <option value="notice" {{ 'notice' === $trapLevel ? 'selected' : '' }}>{{ __('Errors, warnings and notices') }}</option>
                                                <option value="all" {{ 'all' === $trapLevel ? 'selected' : '' }}>{{ __('Everything, including deprecations') }}</option>
                                            </select>
                                            <div class="form-text">
                                                {{ __('Widen one step at a time. This stack reports every level to PHP already, so it is this setting rather than error_reporting that has kept the log quiet, and the volume of the wider settings has not been measured here.') }}
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            @if('off' === $trapLevel)
                                            <div class="alert alert-warning mb-0 mt-4">
                                                <i class="fas fa-exclamation-triangle me-2"></i>
                                                {{ __('Handled diagnostics are not being recorded. Fatal errors and uncaught exceptions still are.') }}
                                            </div>
                                            @elseif('all' === $trapLevel)
                                            <div class="alert alert-info mb-0 mt-4">
                                                <i class="fas fa-info-circle me-2"></i>
                                                {{ __('Widest setting. Watch the error log size after enabling this.') }}
                                            </div>
                                            @else
                                            <div class="alert alert-success mb-0 mt-4">
                                                <i class="fas fa-check-circle me-2"></i>
                                                {{ __('Recording down to: ') }}<strong>{{ $trapLevel }}</strong>
                                            </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card mb-4">
                                <div class="card-header"><i class="fas fa-key me-2"></i>{{ __('Password Policy') }}</div>
                                <div class="card-body">
                                    <p class="text-muted mb-3">{{ __('Configure password expiry and history requirements. These settings are enforced by the PasswordPolicyService (ISO 27001 A.9.4.3).') }}</p>
                                    <div class="row">
                                        <div class="col-md-4">
                                            <label for="password_expiry_days" class="form-label">
                                                <strong>{{ __('Password Expiry (Days)') }}</strong>
                                            </label>
                                            <input type="number" class="form-control" id="password_expiry_days"
                                                   name="settings[password_expiry_days]"
                                                   value="{{ $settings['password_expiry_days'] ?? '90' }}"
                                                   min="0" max="365" step="1">
                                            <div class="form-text">{{ __('Number of days before passwords expire. Set to 0 to disable. Default: 90') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="password_history_count" class="form-label">
                                                <strong>{{ __('Password History') }}</strong>
                                            </label>
                                            <input type="number" class="form-control" id="password_history_count"
                                                   name="settings[password_history_count]"
                                                   value="{{ $settings['password_history_count'] ?? '5' }}"
                                                   min="0" max="24" step="1">
                                            <div class="form-text">{{ __('Number of previous passwords to remember (prevents reuse). Set to 0 to disable. Default: 5') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="security_password_expiry_warn_days" class="form-label">
                                                <strong>{{ __('Expiry Warning (Days)') }}</strong>
                                            </label>
                                            <input type="number" class="form-control" id="security_password_expiry_warn_days"
                                                   name="settings[security_password_expiry_warn_days]"
                                                   value="{{ $settings['security_password_expiry_warn_days'] ?? '14' }}"
                                                   min="0" max="90" step="1">
                                            <div class="form-text">{{ __('Show warning when password expires within this many days. Default: 14') }}</div>
                                        </div>
                                    </div>
                                    <div class="row mt-3">
                                        <div class="col-md-4">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="security_password_expiry_notify"
                                                       name="settings[security_password_expiry_notify]" value="true"
                                                       {{ ($settings['security_password_expiry_notify'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="security_password_expiry_notify">
                                                    <strong>{{ __('Show Expiry Notification') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Display a flash notification on login when the password is expiring soon or has expired.') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="security_force_password_change"
                                                       name="settings[security_force_password_change]" value="true"
                                                       {{ ($settings['security_force_password_change'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="security_force_password_change">
                                                    <strong>{{ __('Force Password Change') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Redirect users to the password change page when their password has expired. If disabled, only a notification is shown.') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card mb-4">
                                <div class="card-header"><i class="fas fa-lock me-2"></i>{{ __('Account Lockout') }}</div>
                                <div class="card-body">
                                    <p class="text-muted mb-3">{{ __('Brute force protection settings. Managed by LoginSecurityService (OWASP A07).') }}</p>
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="security_lockout_enabled"
                                                       name="settings[security_lockout_enabled]" value="true"
                                                       {{ ($settings['security_lockout_enabled'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="security_lockout_enabled">
                                                    <strong>{{ __('Enable Account Lockout') }}</strong>
                                                </label>
                                            </div>
                                            <div class="form-text">{{ __('Lock accounts after repeated failed login attempts.') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="security_lockout_max_attempts" class="form-label">
                                                <strong>{{ __('Max Failed Attempts') }}</strong>
                                            </label>
                                            <input type="number" class="form-control" id="security_lockout_max_attempts"
                                                   name="settings[security_lockout_max_attempts]"
                                                   value="{{ $settings['security_lockout_max_attempts'] ?? '5' }}"
                                                   min="1" max="20" step="1">
                                            <div class="form-text">{{ __('Number of failed attempts before lockout. Default: 5') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="security_lockout_duration_minutes" class="form-label">
                                                <strong>{{ __('Lockout Duration (Minutes)') }}</strong>
                                            </label>
                                            <input type="number" class="form-control" id="security_lockout_duration_minutes"
                                                   name="settings[security_lockout_duration_minutes]"
                                                   value="{{ $settings['security_lockout_duration_minutes'] ?? '15' }}"
                                                   min="1" max="1440" step="1">
                                            <div class="form-text">{{ __('Minutes to lock the account after max failed attempts. Default: 15') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card mb-4">
                                <div class="card-header"><i class="fas fa-clock me-2"></i>{{ __('Session Security') }}</div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-4">
                                            <label for="security_session_timeout_minutes" class="form-label">
                                                <strong>{{ __('Session Timeout (Minutes)') }}</strong>
                                            </label>
                                            <input type="number" class="form-control" id="security_session_timeout_minutes"
                                                   name="settings[security_session_timeout_minutes]"
                                                   value="{{ $settings['security_session_timeout_minutes'] ?? '30' }}"
                                                   min="5" max="480" step="5">
                                            <div class="form-text">{{ __('Idle session timeout in minutes. Default: 30') }}</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="security_login_attempt_cleanup_hours" class="form-label">
                                                <strong>{{ __('Login Attempt Retention (Hours)') }}</strong>
                                            </label>
                                            <input type="number" class="form-control" id="security_login_attempt_cleanup_hours"
                                                   name="settings[security_login_attempt_cleanup_hours]"
                                                   value="{{ $settings['security_login_attempt_cleanup_hours'] ?? '24' }}"
                                                   min="1" max="720" step="1">
                                            <div class="form-text">{{ __('Hours to retain login attempt records. Default: 24') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card mb-4">
                                <div class="card-header"><i class="fas fa-info-circle me-2"></i>{{ __('Security Status') }}</div>
                                <div class="card-body">
                                    <div class="alert alert-info mb-0">
                                        <h6><i class="fas fa-shield-alt me-2"></i>{{ __('Active Security Features') }}</h6>
                                        <ul class="mb-0 mt-2">
                                            <li><strong>{{ __('Session Fixation Prevention') }}</strong> - {{ __('Session ID regenerated on login (AuthMiddleware)') }}</li>
                                            <li><strong>{{ __('CSRF Protection') }}</strong> - {{ __('Enforced on all state-changing requests (CsrfService)') }}</li>
                                            <li><strong>{{ __('Security Headers') }}</strong> - {{ __('HSTS, X-Frame-Options, Permissions-Policy (SecurityHeadersMiddleware)') }}</li>
                                            <li><strong>{{ __('HttpOnly Cookies') }}</strong> - {{ __('Session cookies inaccessible to JavaScript') }}</li>
                                            <li><strong>{{ __('Bell-LaPadula MAC') }}</strong> - {{ __('Simple Security + Star Property (AccessFilterService)') }}</li>
                                            <li><strong>{{ __('SSRF Protection') }}</strong> - {{ __('DNS pre-resolution, private IP blocking (HttpClientService)') }}</li>
                                            <li><strong>{{ __('XXE Protection') }}</strong> - {{ __('LIBXML_NONET on all XML parsing') }}</li>
                                        </ul>
                                        <hr>
                                        <p class="mb-0 small text-muted">
                                            {{ __('Standards: OWASP Top 10 (2021), ISO 27001:2022, Bell-LaPadula, POPIA Section 19') }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                            @break

                        @case('library')
                            {{-- ===== LOAN RULES ===== --}}
                            <div class="card mb-4">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h5 class="mb-0"><i class="fas fa-balance-scale me-2"></i>{{ __('Loan Rules') }}</h5>
                                </div>
                                <div class="card-body p-0">
                                    <p class="text-muted px-3 pt-3 mb-2">{{ __('Configure loan periods, renewal limits, and fine rates per material type and patron type. Rules are matched in order: exact match → material default (*) → global default.') }}</p>
                                    @php
                                        $loanRules = \Illuminate\Database\Capsule\Manager::table('library_loan_rule')->orderBy('material_type')->orderBy('patron_type')->get();
                                    @endphp
                                    <table class="table table-striped table-hover mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>{{ __('Material Type') }}</th>
                                                <th>{{ __('Patron Type') }}</th>
                                                <th class="text-center">{{ __('Loan Days') }}</th>
                                                <th class="text-center">{{ __('Renewal Days') }}</th>
                                                <th class="text-center">{{ __('Max Renewals') }}</th>
                                                <th class="text-center">{{ __('Fine/Day') }}</th>
                                                <th class="text-center">{{ __('Fine Cap') }}</th>
                                                <th class="text-center">{{ __('Grace Days') }}</th>
                                                <th class="text-center">{{ __('Loanable') }}</th>
                                                <th>{{ __('Actions') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody id="loanRulesBody">
                                            @foreach ($loanRules as $rule)
                                            <tr data-rule-id="{{ $rule->id }}">
                                                <td><strong>{{ $rule->material_type }}</strong></td>
                                                <td>{{ $rule->patron_type === '*' ? __('All') : $rule->patron_type }}</td>
                                                <td class="text-center"><input type="number" class="form-control form-control-sm text-center loan-field" name="loan_rule[{{ $rule->id }}][loan_period_days]" value="{{ $rule->loan_period_days }}" min="0" data-ahg-style="width:70px;display:inline-block"></td>
                                                <td class="text-center"><input type="number" class="form-control form-control-sm text-center loan-field" name="loan_rule[{{ $rule->id }}][renewal_period_days]" value="{{ $rule->renewal_period_days }}" min="0" data-ahg-style="width:70px;display:inline-block"></td>
                                                <td class="text-center"><input type="number" class="form-control form-control-sm text-center loan-field" name="loan_rule[{{ $rule->id }}][max_renewals]" value="{{ $rule->max_renewals }}" min="0" data-ahg-style="width:70px;display:inline-block"></td>
                                                <td class="text-center"><input type="number" class="form-control form-control-sm text-center loan-field" name="loan_rule[{{ $rule->id }}][fine_per_day]" value="{{ $rule->fine_per_day }}" min="0" step="0.01" data-ahg-style="width:80px;display:inline-block"></td>
                                                <td class="text-center"><input type="number" class="form-control form-control-sm text-center loan-field" name="loan_rule[{{ $rule->id }}][fine_cap]" value="{{ $rule->fine_cap ?? '' }}" min="0" step="0.01" data-ahg-style="width:80px;display:inline-block" placeholder="∞"></td>
                                                <td class="text-center"><input type="number" class="form-control form-control-sm text-center loan-field" name="loan_rule[{{ $rule->id }}][grace_period_days]" value="{{ $rule->grace_period_days }}" min="0" data-ahg-style="width:70px;display:inline-block"></td>
                                                <td class="text-center">
                                                    <input type="checkbox" class="form-check-input loan-field" name="loan_rule[{{ $rule->id }}][is_loanable]" value="1" {{ $rule->is_loanable ? 'checked' : '' }}>
                                                </td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-outline-danger btn-delete-rule" data-rule-id="{{ $rule->id }}" title="{{ __('Delete') }}">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                    <div class="p-3 border-top">
                                        <div class="row g-2 align-items-end">
                                            <div class="col-auto">
                                                <label class="form-label small">{{ __('Material Type') }}</label>
                                                <select name="new_rule_material_type" class="form-select form-select-sm" id="newRuleMaterial">
                                                    @foreach (['monograph','serial','volume','issue','article','manuscript','map','pamphlet','score','electronic','audiovisual','microform','kit','realia','music_score','graphic_material','mixed_material','newspaper','thesis','government_document'] as $mt)
                                                        <option value="{{ $mt }}">{{ $mt }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-auto">
                                                <label class="form-label small">{{ __('Patron Type') }}</label>
                                                <select name="new_rule_patron_type" class="form-select form-select-sm" id="newRulePatron">
                                                    <option value="*">{{ __('All (*)') }}</option>
                                                    @foreach (['public','student','faculty','staff','researcher','institutional'] as $pt)
                                                        <option value="{{ $pt }}">{{ $pt }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-auto">
                                                <button type="button" class="btn btn-sm btn-primary" id="btnAddRule">
                                                    <i class="fas fa-plus me-1"></i>{{ __('Add Rule') }}
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- ===== CIRCULATION DEFAULTS ===== --}}
                            <div class="card mb-4">
                                <div class="card-header"><h5 class="mb-0"><i class="fas fa-exchange-alt me-2"></i>{{ __('Circulation Defaults') }}</h5></div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-4 mb-3">
                                            <label for="library_default_loan_days" class="form-label">{{ __('Default Loan Period (days)') }}</label>
                                            <input type="number" class="form-control" id="library_default_loan_days"
                                                   name="settings[library_default_loan_days]"
                                                   value="{{ $settings['library_default_loan_days'] ?? '14' }}" min="1">
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label for="library_max_renewals" class="form-label">{{ __('Default Max Renewals') }}</label>
                                            <input type="number" class="form-control" id="library_max_renewals"
                                                   name="settings[library_max_renewals]"
                                                   value="{{ $settings['library_max_renewals'] ?? '2' }}" min="0">
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label for="library_currency" class="form-label">{{ __('Currency') }}</label>
                                            <input type="text" class="form-control" id="library_currency"
                                                   name="settings[library_currency]"
                                                   value="{{ $settings['library_currency'] ?? 'ZAR' }}" maxlength="3">
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="library_auto_fine"
                                                       name="settings[library_auto_fine]" value="true"
                                                       {{ ($settings['library_auto_fine'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="library_auto_fine">{{ __('Auto-generate daily overdue fines') }}</label>
                                            </div>
                                            <div class="form-text">{{ __('When enabled, library:process-fines cron creates daily fine entries for overdue items.') }}</div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="library_barcode_auto_generate"
                                                       name="settings[library_barcode_auto_generate]" value="true"
                                                       {{ ($settings['library_barcode_auto_generate'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="library_barcode_auto_generate">{{ __('Auto-generate barcodes for new copies') }}</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="library_auto_expire_holds"
                                                       name="settings[library_auto_expire_holds]" value="true"
                                                       {{ ($settings['library_auto_expire_holds'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="library_auto_expire_holds">{{ __('Auto-expire unfulfilled holds') }}</label>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="library_auto_expire_patrons"
                                                       name="settings[library_auto_expire_patrons]" value="true"
                                                       {{ ($settings['library_auto_expire_patrons'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="library_auto_expire_patrons">{{ __('Auto-expire patron memberships') }}</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- ===== PATRON DEFAULTS ===== --}}
                            <div class="card mb-4">
                                <div class="card-header"><h5 class="mb-0"><i class="fas fa-users me-2"></i>{{ __('Patron Defaults') }}</h5></div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-3 mb-3">
                                            <label for="library_patron_max_checkouts" class="form-label">{{ __('Max Checkouts') }}</label>
                                            <input type="number" class="form-control" id="library_patron_max_checkouts"
                                                   name="settings[library_patron_max_checkouts]"
                                                   value="{{ $settings['library_patron_max_checkouts'] ?? '5' }}" min="1">
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label for="library_patron_max_renewals" class="form-label">{{ __('Max Renewals') }}</label>
                                            <input type="number" class="form-control" id="library_patron_max_renewals"
                                                   name="settings[library_patron_max_renewals]"
                                                   value="{{ $settings['library_patron_max_renewals'] ?? '2' }}" min="0">
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label for="library_patron_max_holds" class="form-label">{{ __('Max Holds') }}</label>
                                            <input type="number" class="form-control" id="library_patron_max_holds"
                                                   name="settings[library_patron_max_holds]"
                                                   value="{{ $settings['library_patron_max_holds'] ?? '3' }}" min="0">
                                        </div>
                                        <div class="col-md-3 mb-3">
                                            <label for="library_patron_membership_months" class="form-label">{{ __('Membership Duration (months)') }}</label>
                                            <input type="number" class="form-control" id="library_patron_membership_months"
                                                   name="settings[library_patron_membership_months]"
                                                   value="{{ $settings['library_patron_membership_months'] ?? '12' }}" min="1">
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-4 mb-3">
                                            <label for="library_patron_fine_threshold" class="form-label">{{ __('Fine Threshold (block borrowing)') }}</label>
                                            <div class="input-group">
                                                <span class="input-group-text">{{ $settings['library_currency'] ?? 'ZAR' }}</span>
                                                <input type="number" class="form-control" id="library_patron_fine_threshold"
                                                       name="settings[library_patron_fine_threshold]"
                                                       value="{{ $settings['library_patron_fine_threshold'] ?? '50.00' }}" min="0" step="0.01">
                                            </div>
                                            <div class="form-text">{{ __('Patrons with outstanding fines above this amount cannot borrow.') }}</div>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label for="library_patron_default_type" class="form-label">{{ __('Default Patron Type') }}</label>
                                            <select class="form-select" id="library_patron_default_type" name="settings[library_patron_default_type]">
                                                @foreach (['public','student','faculty','staff','researcher','institutional'] as $pt)
                                                    <option value="{{ $pt }}" {{ ($settings['library_patron_default_type'] ?? 'public') === $pt ? 'selected' : '' }}>{{ ucfirst($pt) }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label for="library_patron_expiry_grace_days" class="form-label">{{ __('Expiry Grace Period (days)') }}</label>
                                            <input type="number" class="form-control" id="library_patron_expiry_grace_days"
                                                   name="settings[library_patron_expiry_grace_days]"
                                                   value="{{ $settings['library_patron_expiry_grace_days'] ?? '7' }}" min="0">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- ===== OPAC SETTINGS ===== --}}
                            <div class="card mb-4">
                                <div class="card-header"><h5 class="mb-0"><i class="fas fa-globe me-2"></i>{{ __('OPAC (Public Catalog)') }}</h5></div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="library_opac_enabled"
                                                       name="settings[library_opac_enabled]" value="true"
                                                       {{ ($settings['library_opac_enabled'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="library_opac_enabled">{{ __('Enable public OPAC') }}</label>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="library_opac_show_availability"
                                                       name="settings[library_opac_show_availability]" value="true"
                                                       {{ ($settings['library_opac_show_availability'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="library_opac_show_availability">{{ __('Show copy availability in search results') }}</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="library_opac_show_covers"
                                                       name="settings[library_opac_show_covers]" value="true"
                                                       {{ ($settings['library_opac_show_covers'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="library_opac_show_covers">{{ __('Show book cover images') }}</label>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="library_opac_allow_holds"
                                                       name="settings[library_opac_allow_holds]" value="true"
                                                       {{ ($settings['library_opac_allow_holds'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                                <label class="form-check-label" for="library_opac_allow_holds">{{ __('Allow patrons to place holds via OPAC') }}</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-4 mb-3">
                                            <label for="library_opac_results_per_page" class="form-label">{{ __('Results Per Page') }}</label>
                                            <input type="number" class="form-control" id="library_opac_results_per_page"
                                                   name="settings[library_opac_results_per_page]"
                                                   value="{{ $settings['library_opac_results_per_page'] ?? '20' }}" min="5" max="100">
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label for="library_opac_new_arrivals_count" class="form-label">{{ __('New Arrivals Count') }}</label>
                                            <input type="number" class="form-control" id="library_opac_new_arrivals_count"
                                                   name="settings[library_opac_new_arrivals_count]"
                                                   value="{{ $settings['library_opac_new_arrivals_count'] ?? '8' }}" min="1" max="50">
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label for="library_opac_popular_days" class="form-label">{{ __('Popular Items - Days Window') }}</label>
                                            <input type="number" class="form-control" id="library_opac_popular_days"
                                                   name="settings[library_opac_popular_days]"
                                                   value="{{ $settings['library_opac_popular_days'] ?? '90' }}" min="7" max="365">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- ===== HOLD SETTINGS ===== --}}
                            <div class="card mb-4">
                                <div class="card-header"><h5 class="mb-0"><i class="fas fa-hand-paper me-2"></i>{{ __('Hold Settings') }}</h5></div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-4 mb-3">
                                            <label for="library_hold_expiry_days" class="form-label">{{ __('Hold Expiry (days after ready)') }}</label>
                                            <input type="number" class="form-control" id="library_hold_expiry_days"
                                                   name="settings[library_hold_expiry_days]"
                                                   value="{{ $settings['library_hold_expiry_days'] ?? '7' }}" min="1">
                                            <div class="form-text">{{ __('Days a hold remains ready for pickup before expiring.') }}</div>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label for="library_hold_max_queue" class="form-label">{{ __('Max Queue Size Per Item') }}</label>
                                            <input type="number" class="form-control" id="library_hold_max_queue"
                                                   name="settings[library_hold_max_queue]"
                                                   value="{{ $settings['library_hold_max_queue'] ?? '10' }}" min="1">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- ===== ISBN PROVIDERS LINK ===== --}}
                            <div class="card mb-4">
                                <div class="card-header"><h5 class="mb-0"><i class="fas fa-barcode me-2"></i>{{ __('ISBN Providers') }}</h5></div>
                                <div class="card-body">
                                    <p class="text-muted mb-3">{{ __('Manage ISBN lookup providers (Open Library, Google Books, WorldCat) for automatic metadata retrieval.') }}</p>
                                    <a href="{{ url_for('library/isbnProviders') }}" class="btn btn-outline-primary">
                                        <i class="fas fa-external-link-alt me-1"></i>{{ __('Manage ISBN Providers') }}
                                    </a>
                                </div>
                            </div>
                            @break

                            @case('ftp')
                                <!-- FTP/SFTP Connection Settings -->
                                <div class="card mb-4">
                                    <div class="card-header bg-primary text-white">
                                        <h5 class="mb-0"><i class="fa fa-server me-2"></i>{{ __('FTP / SFTP Connection') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-4">
                                                <label for="ftp_protocol" class="form-label">{{ __('Protocol') }}</label>
                                                <select class="form-select" id="ftp_protocol" name="settings[ftp_protocol]">
                                                    <option value="sftp" {{ ($settings['ftp_protocol'] ?? 'sftp') === 'sftp' ? 'selected' : '' }}>SFTP (SSH)</option>
                                                    <option value="ftp" {{ ($settings['ftp_protocol'] ?? 'sftp') === 'ftp' ? 'selected' : '' }}>FTP</option>
                                                    <option value="local" {{ ($settings['ftp_protocol'] ?? 'sftp') === 'local' ? 'selected' : '' }}>{{ __('Local folder (no FTP)') }}</option>
                                                </select>
                                                <div class="form-text">{{ __('SFTP recommended for remote servers. Choose "Local folder (no FTP)" to write uploads straight to a folder on this server - then only Server Disk Path below is required (Host/Username/Password are ignored).') }}</div>
                                            </div>
                                            <div class="col-md-5">
                                                <label for="ftp_host" class="form-label">{{ __('Host') }}</label>
                                                <input type="text" class="form-control" id="ftp_host" name="settings[ftp_host]"
                                                       value="{{ e($settings['ftp_host'] ?? '') }}"
                                                       placeholder="192.168.0.112">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="ftp_port" class="form-label">{{ __('Port') }}</label>
                                                <input type="number" class="form-control" id="ftp_port" name="settings[ftp_port]"
                                                       value="{{ e($settings['ftp_port'] ?? '22') }}" min="1" max="65535">
                                            </div>
                                            <div class="col-md-4">
                                                <label for="ftp_username" class="form-label">{{ __('Username') }}</label>
                                                <input type="text" class="form-control" id="ftp_username" name="settings[ftp_username]"
                                                       value="{{ e($settings['ftp_username'] ?? '') }}">
                                            </div>
                                            <div class="col-md-4">
                                                <label for="ftp_password" class="form-label">{{ __('Password') }}</label>
                                                <input type="password" class="form-control" id="ftp_password" name="settings[ftp_password]"
                                                       value="{{ e($settings['ftp_password'] ?? '') }}"
                                                       placeholder="{{ __('Leave blank to keep current') }}">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">&nbsp;</label>
                                                <button type="button" class="btn btn-outline-secondary d-block w-100" id="test-ftp-btn">
                                                    <i class="fa fa-plug me-1"></i>{{ __('Test Connection') }}
                                                </button>
                                            </div>
                                            <div class="col-12">
                                                <div id="ftp-test-result" class="alert d-none"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Remote Path Settings -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fa fa-folder-open me-2"></i>{{ __('Remote Path') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label for="ftp_remote_path" class="form-label">{{ __('Remote Base Path') }}</label>
                                                <input type="text" class="form-control" id="ftp_remote_path" name="settings[ftp_remote_path]"
                                                       value="{{ e($settings['ftp_remote_path'] ?? '/uploads') }}"
                                                       placeholder="/uploads">
                                                <div class="form-text">
                                                    {{ __('Path as seen by the SFTP/FTP user (e.g. /uploads). Used for uploading and listing files.') }}
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="ftp_disk_path" class="form-label">{{ __('Server Disk Path') }}</label>
                                                <input type="text" class="form-control" id="ftp_disk_path" name="settings[ftp_disk_path]"
                                                       value="{{ e($settings['ftp_disk_path'] ?? '') }}"
                                                       placeholder="/sftp/ftpuser/uploads">
                                                <div class="form-text">
                                                    {{ __('Actual filesystem path on the server where files land. Shown to users for the CSV digitalObjectPath column.') }}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- FTP Options -->
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fa fa-cog me-2"></i>{{ __('Options') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="ftp_passive_mode"
                                                           name="settings[ftp_passive_mode]" value="1"
                                                           {{ ($settings['ftp_passive_mode'] ?? 'true') === 'true' || ($settings['ftp_passive_mode'] ?? '') === '1' ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="ftp_passive_mode">
                                                        <strong>{{ __('Passive Mode') }}</strong>
                                                    </label>
                                                </div>
                                                <div class="form-text">{{ __('Enable passive mode for FTP connections (recommended for firewalled servers). Only applies to FTP, not SFTP.') }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Quick Link -->
                                <div class="card mb-4">
                                    <div class="card-header bg-secondary text-white">
                                        <h5 class="mb-0"><i class="fa fa-link me-2"></i>{{ __('Quick Links') }}</h5>
                                    </div>
                                    <div class="card-body">
                                        <a href="{{ url_for(['module' => 'ftpUpload', 'action' => 'index']) }}" class="btn btn-outline-primary">
                                            <i class="fa fa-cloud-upload-alt me-1"></i>{{ __('Go to FTP Upload Page') }}
                                        </a>
                                    </div>
                                </div>

                                <!-- FTP Test Connection + Protocol Toggle Script -->
                                <script @cspNonce>
                                (function() {
                                    // Toggle passive mode visibility based on protocol
                                    var protocolSel = document.getElementById('ftp_protocol');
                                    var passiveCard = document.getElementById('ftp_passive_mode')?.closest('.card.mb-4');
                                    function togglePassive() {
                                        if (passiveCard) {
                                            passiveCard.style.display = protocolSel.value === 'ftp' ? '' : 'none';
                                        }
                                        // Update default port
                                        var portInput = document.getElementById('ftp_port');
                                        if (portInput && portInput.value === '22' && protocolSel.value === 'ftp') {
                                            portInput.value = '21';
                                        } else if (portInput && portInput.value === '21' && protocolSel.value === 'sftp') {
                                            portInput.value = '22';
                                        }
                                    }
                                    if (protocolSel) {
                                        protocolSel.addEventListener('change', togglePassive);
                                        togglePassive();
                                    }

                                    // Test Connection
                                    document.getElementById('test-ftp-btn')?.addEventListener('click', function() {
                                        var btn = this;
                                        var resultDiv = document.getElementById('ftp-test-result');

                                        btn.disabled = true;
                                        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> {{ __("Testing...") }}';
                                        resultDiv.classList.add('d-none');

                                        fetch('{{ url_for(['module' => 'ahgSettings', 'action' => 'ftpTest']) }}', {
                                            method: 'POST',
                                            headers: {'Content-Type': 'application/json'},
                                            body: JSON.stringify({
                                                protocol: document.getElementById('ftp_protocol').value,
                                                host: document.getElementById('ftp_host').value,
                                                port: parseInt(document.getElementById('ftp_port').value) || 22,
                                                username: document.getElementById('ftp_username').value,
                                                password: document.getElementById('ftp_password').value,
                                                remote_path: document.getElementById('ftp_remote_path').value,
                                                passive_mode: document.getElementById('ftp_passive_mode').checked ? 'true' : 'false'
                                            })
                                        })
                                        .then(function(r) { return r.json(); })
                                        .then(function(data) {
                                            btn.disabled = false;
                                            btn.innerHTML = '<i class="fa fa-plug me-1"></i>{{ __("Test Connection") }}';
                                            resultDiv.classList.remove('d-none', 'alert-success', 'alert-danger');

                                            if (data.success) {
                                                resultDiv.classList.add('alert-success');
                                                resultDiv.innerHTML = '<i class="fa fa-check-circle me-2"></i>' + (data.message || '{{ __("Connection successful!") }}');
                                            } else {
                                                resultDiv.classList.add('alert-danger');
                                                resultDiv.innerHTML = '<i class="fa fa-times-circle me-2"></i>' + (data.error || data.message || '{{ __("Connection failed") }}');
                                            }
                                        })
                                        .catch(function(err) {
                                            btn.disabled = false;
                                            btn.innerHTML = '<i class="fa fa-plug me-1"></i>{{ __("Test Connection") }}';
                                            resultDiv.classList.remove('d-none', 'alert-success');
                                            resultDiv.classList.add('alert-danger');
                                            resultDiv.innerHTML = '<i class="fa fa-times-circle me-2"></i>{{ __("Error") }}: ' + err.message;
                                        });
                                    });
                                })();
                                </script>
                            @break

                            @case('sharepoint')
                                <h4 class="mb-3"><i class="fa fa-cloud me-2"></i>{{ __('SharePoint Integration') }}</h4>
                                <p class="text-muted">{{ __('Microsoft 365 SharePoint: tenant, drives, webhook URL, retention map, push.') }}</p>

                                <div class="form-check form-switch mb-2">
                                    <input type="checkbox" class="form-check-input" id="sharepoint_enabled" name="settings[sharepoint_enabled]" value="true" {{ ($settings['sharepoint_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                    <label class="form-check-label" for="sharepoint_enabled">{{ __('SharePoint integration enabled') }}</label>
                                </div>
                                <div class="form-check form-switch mb-2">
                                    <input type="checkbox" class="form-check-input" id="sharepoint_records_handoff_enabled" name="settings[sharepoint_records_handoff_enabled]" value="true" {{ ($settings['sharepoint_records_handoff_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                    <label class="form-check-label" for="sharepoint_records_handoff_enabled">{{ __('Records handoff (auto/declare) - Phase 2.A') }}</label>
                                </div>
                                <div class="form-check form-switch mb-2">
                                    <input type="checkbox" class="form-check-input" id="sharepoint_push_user_create_enabled" name="settings[sharepoint_push_user_create_enabled]" value="true" {{ ($settings['sharepoint_push_user_create_enabled'] ?? 'true') === 'true' ? 'checked' : '' }}>
                                    <label class="form-check-label" for="sharepoint_push_user_create_enabled">{{ __('Auto-create AtoM user on first manual push (Phase 2.B)') }}</label>
                                </div>
                                <div class="form-check form-switch mb-2">
                                    <input type="checkbox" class="form-check-input" id="sharepoint_federated_search_enabled" name="settings[sharepoint_federated_search_enabled]" value="true" {{ ($settings['sharepoint_federated_search_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                    <label class="form-check-label" for="sharepoint_federated_search_enabled">{{ __('Federated search tab in AtoM (Phase 3)') }}</label>
                                </div>
                                <div class="form-check form-switch mb-3">
                                    <input type="checkbox" class="form-check-input" id="sharepoint_m365_search_enabled" name="settings[sharepoint_m365_search_enabled]" value="true" {{ ($settings['sharepoint_m365_search_enabled'] ?? 'false') === 'true' ? 'checked' : '' }}>
                                    <label class="form-check-label" for="sharepoint_m365_search_enabled">{{ __('Microsoft Search connector feed (Phase 3)') }}</label>
                                </div>

                                <div class="form-group mb-3">
                                    <label for="webhook_public_url">{{ __('Public webhook URL (for Graph subscriptions)') }}</label>
                                    <input type="url" class="form-control" id="webhook_public_url" name="settings[webhook_public_url]" value="{{ $settings['webhook_public_url'] ?? '' }}" placeholder="https://psis.theahg.co.za/sharepoint/webhook">
                                    <small class="form-text text-muted">{{ __('Must be HTTPS, publicly reachable. Graph posts notifications here.') }}</small>
                                </div>

                                <div class="form-group mb-3">
                                    <label for="retention_label_map">{{ __('Retention label → AtoM disposition map (JSON)') }}</label>
                                    <textarea class="form-control font-monospace" id="retention_label_map" name="settings[retention_label_map]" rows="6" placeholder='{"Archive-Permanent":{"level_of_description_id":12,"parent_id":345}}'>{{ $settings['retention_label_map'] ?? '' }}</textarea>
                                    <small class="form-text text-muted">{{ __('Per-tenant JSON object keyed by Purview compliance tag.') }}</small>
                                </div>

                                <div class="alert alert-info mb-3">
                                    <i class="fa fa-info-circle me-2"></i>{{ __('Tenant credentials and per-drive auto-ingest label allowlists are managed at') }}
                                    <a href="{{ url_for(['module' => 'sharepoint', 'action' => 'tenants']) }}">{{ __('SharePoint admin') }}</a>.
                                </div>
                            @break

                            @case('share_link')
                                <h4 class="mb-3"><i class="fas fa-share-alt me-2"></i>{{ __('Share Links') }}</h4>
                                <p class="text-muted">{{ __('Time-limited share links let editors send a private URL to a record. Tokens are HMAC-derived, audited end-to-end, and expire automatically.') }}</p>

                                <div class="card mb-4">
                                    <div class="card-header"><h5 class="mb-0">{{ __('Expiry defaults') }}</h5></div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label" for="share_link_default_expiry_days">{{ __('Default expiry (days)') }}</label>
                                                <input type="number" min="1" max="3650" class="form-control" id="share_link_default_expiry_days"
                                                       name="settings[share_link.default_expiry_days]"
                                                       value="{{ $settings['share_link.default_expiry_days'] ?? '14' }}">
                                                <div class="form-text">{{ __('Pre-filled in the Share modal when no expiry is supplied. Default: 14 days.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label" for="share_link_max_expiry_days">{{ __('Maximum expiry (days)') }}</label>
                                                <input type="number" min="1" max="3650" class="form-control" id="share_link_max_expiry_days"
                                                       name="settings[share_link.max_expiry_days]"
                                                       value="{{ $settings['share_link.max_expiry_days'] ?? '90' }}">
                                                <div class="form-text">{{ __('Issuers without the share_link.create_unlimited_expiry permission are capped at this value. Default: 90 days.') }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="card mb-4">
                                    <div class="card-header"><h5 class="mb-0">{{ __('Retention sweeps') }}</h5></div>
                                    <div class="card-body">
                                        <p class="text-muted small">{{ __('Run via the share-link:prune cron (daily by default). Set the AtoM cron in System > Cron Jobs.') }}</p>
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label" for="share_link_token_retain_days">{{ __('Token retention (days)') }}</label>
                                                <input type="number" min="1" max="3650" class="form-control" id="share_link_token_retain_days"
                                                       name="settings[share_link.token_retain_days]"
                                                       value="{{ $settings['share_link.token_retain_days'] ?? '365' }}">
                                                <div class="form-text">{{ __('Delete tokens whose expires_at OR revoked_at is older than this. CASCADE removes their access logs. Default: 365 days.') }}</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label" for="share_link_access_log_retain_days">{{ __('Access-log retention (days)') }}</label>
                                                <input type="number" min="1" max="3650" class="form-control" id="share_link_access_log_retain_days"
                                                       name="settings[share_link.access_log_retain_days]"
                                                       value="{{ $settings['share_link.access_log_retain_days'] ?? '180' }}">
                                                <div class="form-text">{{ __('Trim access-log rows older than this regardless of parent token state. Default: 180 days.') }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="card mb-4">
                                    <div class="card-header"><h5 class="mb-0">{{ __('HMAC secret') }}</h5></div>
                                    <div class="card-body">
                                        <p class="text-muted small mb-2">
                                            {{ __('Tokens are derived from this per-install secret. Auto-generated on first use; rotation invalidates EVERY existing token.') }}
                                        </p>
                                        <div class="alert alert-warning small mb-3">
                                            <i class="fas fa-exclamation-triangle me-1"></i>
                                            {{ __('Rotation is not exposed here for safety. Run the rotation runbook via php symfony share-link:rotate-secret (future enhancement).') }}
                                        </div>
                                        <code data-ahg-style="word-break: break-all;">
                                            {{ isset($settings['share_link.hmac_secret']) && $settings['share_link.hmac_secret'] !== '' ? substr($settings['share_link.hmac_secret'], 0, 12) . '…' : __('(auto-generated on first share-link issue)') }}
                                        </code>
                                    </div>
                                </div>
                            @break

                        @endswitch

                        <!-- Submit Button -->
                        <div class="form-group">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-save"></i> {{ __('Save Settings') }}
                            </button>
                        </div>

                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script @cspNonce>
// Color picker sync
document.querySelectorAll('[id$="_color_picker"]').forEach(function(picker) {
    var textInput = document.getElementById(picker.id.replace('_picker', ''));
    if (textInput) {
        picker.addEventListener('input', function() {
            textInput.value = this.value;
        });
        textInput.addEventListener('input', function() {
            if (/^#[0-9A-Fa-f]{6}$/.test(this.value)) {
                picker.value = this.value;
            }
        });
    }
});

// Range slider value display
document.querySelectorAll('input[type="range"]').forEach(function(range) {
    var display = document.createElement('span');
    display.className = 'ml-2';
    display.textContent = range.value;
    range.parentNode.appendChild(display);

    range.addEventListener('input', function() {
        display.textContent = this.value;
    });
});
</script>

<style @cspNonce>
.ahg-settings-page .list-group-item.active {
    background-color: var(--primary, #007bff);
    border-color: var(--primary, #007bff);
}
.ahg-settings-page .form-control-color {
    padding: 0;
    height: auto;
}
.ahg-settings-page fieldset {
    border: 1px solid #dee2e6;
    padding: 1.5rem;
    border-radius: 0.5rem;
    background: #fafafa;
}
.ahg-settings-page legend {
    font-size: 1.1rem;
    font-weight: 600;
    padding: 0 0.5rem;
    width: auto;
    margin-bottom: 1rem;
}
.ahg-settings-page .font-monospace {
    font-family: SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 0.875rem;
}
</style>

<script @cspNonce>
// Color picker sync for extended options
document.addEventListener('DOMContentLoaded', function() {
    const colorFields = [
        'ahg_card_header_bg', 'ahg_card_header_text',
        'ahg_button_bg', 'ahg_button_text',
        'ahg_link_color', 'ahg_sidebar_bg', 'ahg_sidebar_text'
    ];

    colorFields.forEach(function(field) {
        const picker = document.getElementById(field + '_picker');
        const text = document.getElementById(field);
        if (picker && text) {
            picker.addEventListener('input', function() {
                text.value = this.value;
                updatePreview();
            });
            text.addEventListener('input', function() {
                if (/^#[0-9A-Fa-f]{6}$/.test(this.value)) {
                    picker.value = this.value;
                    updatePreview();
                }
            });
        }
    });

    function updatePreview() {
        const headerBg = document.getElementById('ahg_card_header_bg');
        const headerText = document.getElementById('ahg_card_header_text');
        const buttonBg = document.getElementById('ahg_button_bg');
        const buttonText = document.getElementById('ahg_button_text');
        const linkColor = document.getElementById('ahg_link_color');

        const previewHeader = document.getElementById('preview-card-header');
        const previewButton = document.getElementById('preview-button');
        const previewLink = document.getElementById('preview-link');

        if (previewHeader && headerBg && headerText) {
            previewHeader.style.backgroundColor = headerBg.value;
            previewHeader.style.color = headerText.value;
            previewHeader.querySelector('h6').style.color = headerText.value;
        }
        if (previewButton && buttonBg && buttonText) {
            previewButton.style.backgroundColor = buttonBg.value;
            previewButton.style.color = buttonText.value;
        }
        if (previewLink && linkColor) {
            previewLink.style.color = linkColor.value;
        }
    }
});
</script>

<script @cspNonce>
// Color picker sync for PRIMARY and SECONDARY colors
document.addEventListener('DOMContentLoaded', function() {
    // Sync primary color
    const primaryPicker = document.getElementById('ahg_primary_color_picker');
    const primaryText = document.getElementById('ahg_primary_color');
    if (primaryPicker && primaryText) {
        primaryPicker.addEventListener('input', function() {
            primaryText.value = this.value;
        });
        primaryText.addEventListener('input', function() {
            if (/^#[0-9A-Fa-f]{6}$/.test(this.value)) {
                primaryPicker.value = this.value;
            }
        });
    }

    // Sync secondary color
    const secondaryPicker = document.getElementById('ahg_secondary_color_picker');
    const secondaryText = document.getElementById('ahg_secondary_color');
    if (secondaryPicker && secondaryText) {
        secondaryPicker.addEventListener('input', function() {
            secondaryText.value = this.value;
        });
        secondaryText.addEventListener('input', function() {
            if (/^#[0-9A-Fa-f]{6}$/.test(this.value)) {
                secondaryPicker.value = this.value;
            }
        });
    }

    // Also sync all other color fields on page load (in case they weren't)
    document.querySelectorAll('input[type="color"]').forEach(function(picker) {
        const textId = picker.id.replace('_picker', '');
        const textInput = document.getElementById(textId);
        if (textInput && picker.value !== textInput.value) {
            // Sync picker to text value on load
            if (textInput.value && /^#[0-9A-Fa-f]{6}$/.test(textInput.value)) {
                picker.value = textInput.value;
            }
        }
        // Add listener if not already added
        picker.addEventListener('change', function() {
            if (textInput) {
                textInput.value = this.value;
            }
        });
    });
});

// Library loan rule buttons
document.addEventListener('DOMContentLoaded', function() {
    var addBtn = document.getElementById('btnAddRule');
    if (addBtn) {
        addBtn.addEventListener('click', function() {
            var hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = '_add_rule';
            hidden.value = '1';
            this.closest('form').appendChild(hidden);
            this.closest('form').submit();
        });
    }
    document.querySelectorAll('.btn-delete-rule').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!confirm('Delete this loan rule?')) return;
            var hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = '_delete_rule';
            hidden.value = this.dataset.ruleId;
            this.closest('form').appendChild(hidden);
            this.closest('form').submit();
        });
    });
});
</script>
@endsection
