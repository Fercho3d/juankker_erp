@if (session('impersonator_id'))
    <div class="shell-trial is-viendo" role="status">
        <span>{{ __('Estás viendo el ERP como :nombre (:empresa).', ['nombre' => auth()->user()->name, 'empresa' => auth()->user()->organization?->name]) }}</span>
        <form method="POST" action="{{ route('superadmin.stop-impersonating') }}">
            @csrf
            <button type="submit">{{ __('Volver al panel de superadmin') }}</button>
        </form>
    </div>
@endif
