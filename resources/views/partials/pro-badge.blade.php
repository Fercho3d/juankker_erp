{{-- Con porPlan, el módulo no viene en el plan actual aunque sea de pago (p. ej. la descarga del SAT en Básico). --}}
@if(($porPlan ?? false) || (auth()->check() && auth()->user()->organization && !auth()->user()->organization->esPremium()))
    <span class="pro-badge" title="{{ ($porPlan ?? false) ? __('Disponible desde el plan Profesional') : __('Disponible en los planes de pago') }}">PRO</span>
@endif
