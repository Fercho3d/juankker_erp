{{-- Permiso expreso para guardar la e.firma; se guarda con fecha e IP. --}}
<label style="display:flex;align-items:flex-start;gap:.5rem;font-size:.78rem;color:#374151;margin:.25rem 0 .75rem;cursor:pointer;">
    <input type="checkbox" name="{{ $campo ?? 'acepto_resguardo' }}" value="1" {{ ($requerido ?? true) ? 'required' : '' }} style="margin-top:.15rem;accent-color:#7c3aed;">
    <span>{{ __('Autorizo a Juancker ERP a guardar mi e.firma cifrada, sólo para descargar del SAT mis propias facturas. Nadie de Juancker puede verla ni usarla, y la puedo borrar cuando quiera.') }}
        <a href="{{ route('legal.privacidad') }}" target="_blank" style="color:#7c3aed;">{{ __('Aviso de privacidad') }}</a></span>
</label>
