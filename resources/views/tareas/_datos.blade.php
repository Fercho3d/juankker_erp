{{-- Muestra lo que regresa una tarea: texto (Markdown) o datos anidados en tablas. --}}
@if (is_string($datos) || is_numeric($datos) || is_bool($datos) || $datos === null)
    @if (is_string($datos))
        {!! \Illuminate\Support\Str::markdown($datos, ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}
    @else
        {{ is_bool($datos) ? ($datos ? __('Sí') : __('No')) : ($datos ?? '—') }}
    @endif
@elseif (array_is_list($datos) && $datos && is_array($datos[0] ?? null) && ! array_is_list($datos[0]))
    @php($cols = collect($datos)->flatMap(fn ($f) => is_array($f) ? array_keys($f) : [])->unique()->take(8)->values())
    <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:13px;margin:4px 0 14px;">
        <tr>@foreach ($cols as $c)<th style="text-align:left;padding:6px 8px;border-bottom:2px solid #e2e8f0;color:#475569;">{{ str_replace('_', ' ', ucfirst($c)) }}</th>@endforeach</tr>
        @foreach (array_slice($datos, 0, 50) as $fila)
            <tr>@foreach ($cols as $c)<td style="padding:6px 8px;border-bottom:1px solid #f1f5f9;vertical-align:top;">{{ is_scalar($fila[$c] ?? null) ? $fila[$c] : (isset($fila[$c]) ? json_encode($fila[$c], JSON_UNESCAPED_UNICODE) : '') }}</td>@endforeach</tr>
        @endforeach
    </table>
@elseif (array_is_list($datos))
    <ul style="margin:4px 0 14px;padding-left:20px;">
        @foreach (array_slice($datos, 0, 50) as $v)<li>@include('tareas._datos', ['datos' => $v])</li>@endforeach
    </ul>
@else
    <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px;margin:4px 0 14px;">
        @foreach ($datos as $k => $v)
            <tr>
                <td style="padding:6px 12px 6px 0;vertical-align:top;color:#475569;white-space:nowrap;font-weight:600;">{{ str_replace('_', ' ', ucfirst((string) $k)) }}</td>
                <td style="padding:6px 0;border-bottom:1px solid #f1f5f9;">@include('tareas._datos', ['datos' => $v])</td>
            </tr>
        @endforeach
    </table>
@endif
