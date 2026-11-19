<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $nombre }}</title>
<style>
  :root { --c: {{ $color }}; --t: #0f172a; --m: #475569; --b: #e2e8f0; --f: #f8fafc; }
  * { box-sizing: border-box; margin: 0; }
  body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--t); background: #fff; line-height: 1.55; }
  a { color: inherit; text-decoration: none; }
  .muestra { background: #0f172a; color: #e2e8f0; font-size: 13px; text-align: center; padding: 8px 16px; }
  .muestra a { color: #fff; text-decoration: underline; }
  .wrap { max-width: 1080px; margin: 0 auto; padding: 0 20px; }
  header { border-bottom: 1px solid var(--b); }
  header .wrap { display: flex; align-items: center; justify-content: space-between; gap: 12px; height: 64px; }
  .logo { font-weight: 800; font-size: 19px; letter-spacing: -.01em; }
  .logo span { color: var(--c); }
  .btn { display: inline-flex; align-items: center; gap: 8px; border-radius: 999px; padding: 12px 22px; font-weight: 600; font-size: 15px; }
  .btn-wa { background: #16a34a; color: #fff; }
  .btn-sec { border: 1.5px solid rgba(255,255,255,.7); color: #fff; }
  header .btn { padding: 9px 16px; font-size: 14px; }
  .hero { background: linear-gradient(135deg, var(--c), #0f172a); color: #fff; padding: 72px 0 80px; }
  .hero h1 { font-size: clamp(30px, 5vw, 48px); line-height: 1.1; letter-spacing: -.02em; max-width: 720px; }
  .hero p { margin-top: 16px; font-size: 18px; opacity: .9; max-width: 620px; }
  .hero .acciones { margin-top: 28px; display: flex; gap: 12px; flex-wrap: wrap; }
  section { padding: 64px 0; }
  h2 { font-size: 28px; letter-spacing: -.01em; }
  .sub { color: var(--m); margin-top: 6px; }
  .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-top: 28px; }
  .card { border: 1px solid var(--b); border-radius: 14px; padding: 22px; }
  .card b { display: block; font-size: 17px; }
  .card i { display: block; width: 36px; height: 4px; border-radius: 4px; background: var(--c); margin-bottom: 14px; }
  .card p { color: var(--m); margin-top: 4px; font-size: 15px; }
  .contacto { background: var(--f); }
  .contacto .wrap { display: grid; grid-template-columns: 1fr 1.2fr; gap: 28px; }
  .dato { margin-top: 18px; }
  .dato small { display: block; color: var(--m); font-size: 13px; text-transform: uppercase; letter-spacing: .04em; }
  .mapa { width: 100%; min-height: 320px; border: 0; border-radius: 14px; }
  footer { padding: 28px 0; color: var(--m); font-size: 14px; text-align: center; }
  .flotante { position: fixed; right: 18px; bottom: 18px; width: 58px; height: 58px; border-radius: 50%; background: #16a34a; display: grid; place-items: center; box-shadow: 0 8px 24px rgba(0,0,0,.25); }
  @media (max-width: 760px) { .contacto .wrap { grid-template-columns: 1fr; } header .btn span { display: none; } .hero { padding: 48px 0 56px; } }
</style>
</head>
<body>
@php
    $wa = $telefono ? 'https://wa.me/52'.$telefono.'?text='.rawurlencode('Hola, vi su página y me gustaría recibir información.') : null;
    $icono = '<svg width="20" height="20" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm5.3 14.2c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7-2.8-1.1-4.6-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.9s.7-2 1-2.3c.3-.3.6-.3.8-.3h.6c.2 0 .4 0 .6.5l.9 2.1c.1.2.1.4 0 .5l-.4.6-.4.4c-.1.2-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.3 2.4 1.5.3.1.5.1.6-.1l.9-1c.2-.3.4-.2.6-.1l2 .9c.3.2.5.2.5.4.1.1.1.7-.1 1.3Z"/></svg>';
@endphp
<div class="muestra">Muestra preparada por <a href="https://juancker.com">Juancker</a> para {{ $nombre }} · El contenido es de ejemplo y se ajusta con ustedes</div>

<header>
  <div class="wrap">
    <a class="logo" href="#">{{ $nombre }}<span>.</span></a>
    @if ($wa)<a class="btn btn-wa" href="{{ $wa }}">{!! $icono !!}<span>Escríbanos</span></a>@endif
  </div>
</header>

<div class="hero">
  <div class="wrap">
    <h1>{{ $titular }}</h1>
    <p>{{ $giro ?? 'Atención directa y de confianza.' }}@if ($direccion) · {{ \Illuminate\Support\Str::afterLast($direccion, ', ') }}@endif</p>
    <div class="acciones">
      @if ($wa)<a class="btn btn-wa" href="{{ $wa }}">{!! $icono !!} Pedir información por WhatsApp</a>@endif
      @if ($telefono)<a class="btn btn-sec" href="tel:{{ $telefono }}">Llamar al {{ substr($telefono, 0, 3) }} {{ substr($telefono, 3, 3) }} {{ substr($telefono, 6) }}</a>@endif
    </div>
  </div>
</div>

<section>
  <div class="wrap">
    <h2>Lo que hacemos por usted</h2>
    <p class="sub">{{ $nombre }}, con la atención de siempre.</p>
    <div class="grid">
      @foreach ($servicios as [$titulo, $texto])
        <div class="card"><i></i><b>{{ $titulo }}</b><p>{{ $texto }}</p></div>
      @endforeach
    </div>
  </div>
</section>

<section class="contacto">
  <div class="wrap">
    <div>
      <h2>Visítenos</h2>
      @if ($direccion)<div class="dato"><small>Dirección</small>{{ $direccion }}</div>@endif
      <div class="dato"><small>Horario</small>{{ $horario }}</div>
      @if ($telefono)<div class="dato"><small>Teléfono y WhatsApp</small>{{ substr($telefono, 0, 3) }} {{ substr($telefono, 3, 3) }} {{ substr($telefono, 6) }}</div>@endif
      <div class="dato"><small>Correo</small>{{ $correo }}</div>
    </div>
    @if ($direccion)
      <iframe class="mapa" loading="lazy" title="Ubicación" src="https://www.google.com/maps?q={{ rawurlencode($nombre.', '.$direccion) }}&output=embed"></iframe>
    @endif
  </div>
</section>

<footer>© {{ date('Y') }} {{ $nombre }} · {{ $dominio }}</footer>
@if ($wa)<a class="flotante" href="{{ $wa }}" aria-label="WhatsApp">{!! $icono !!}</a>@endif
</body>
</html>
