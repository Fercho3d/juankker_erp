{{--
    Google Analytics 4, sólo para visitantes (el layout lo incluye en @guest):
    dentro del ERP no se mide nada. Sin señales de publicidad. Los clics a
    /register cuentan como "begin_sign_up" con el plan, para medir conversiones.
--}}
@php $ga = (string) config('services.google.analytics'); @endphp
@if(preg_match('/^G-[A-Z0-9]{4,20}$/', $ga))
<script async src="https://www.googletagmanager.com/gtag/js?id={{ $ga }}"></script>
<script>
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);}
    gtag('js', new Date());
    gtag('config', '{{ $ga }}', { allow_google_signals: false, allow_ad_personalization_signals: false });
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href*="/register"]');
        if (a) {
            gtag('event', 'begin_sign_up', { plan: new URL(a.href, location.href).searchParams.get('plan') || 'prueba' });
        }
    });
</script>
@endif
