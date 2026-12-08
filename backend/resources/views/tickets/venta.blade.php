@php
    $money = fn($v) => '$' . number_format((float) $v, 2);
    $metodos = ['EFECTIVO' => 'Efectivo', 'TARJETA' => 'Tarjeta', 'TRANSFERENCIA' => 'Transferencia'];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ticket #{{ $venta->venta_id }}</title>
    <style>
        @page { margin: 8pt 8pt; }
        body { font-family: Courier, monospace; font-size: 8pt; color: #000; margin: 0; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .small { font-size: 7pt; }
        .titulo { font-size: 11pt; font-weight: bold; }
        .line { border-top: 1px dashed #000; margin: 5pt 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 1pt 0; vertical-align: top; }
        .total td { font-size: 10pt; font-weight: bold; }
        .cancelada { border: 2px solid #000; padding: 3pt; margin: 4pt 0; text-align: center; font-weight: bold; font-size: 10pt; }
    </style>
</head>
<body>
    <div class="center titulo">{{ $negocio['negocio'] }}</div>
    @if (!empty($negocio['direccion']))
        <div class="center small">{{ $negocio['direccion'] }}</div>
    @endif
    @if (!empty($negocio['rfc']))
        <div class="center small">RFC: {{ $negocio['rfc'] }}</div>
    @endif

    <div class="line"></div>
    <table>
        <tr><td>Folio:</td><td class="right bold">#{{ $venta->venta_id }}</td></tr>
        <tr><td>Fecha:</td><td class="right">{{ \Carbon\Carbon::parse($venta->fecha)->format('d/m/Y H:i') }}</td></tr>
        @if ($cajero)
            <tr><td>Cajero:</td><td class="right">{{ $cajero }}</td></tr>
        @endif
    </table>

    @if ($venta->estado === 'CANCELADA')
        <div class="cancelada">VENTA CANCELADA</div>
        @if ($venta->motivo_cancelacion)
            <div class="small">Motivo: {{ $venta->motivo_cancelacion }}</div>
        @endif
    @endif

    <div class="line"></div>
    <table>
        @foreach ($venta->detalles as $d)
            <tr><td colspan="2">{{ $d->nombre_producto }}</td></tr>
            <tr>
                <td class="small">{{ $d->cantidad }} x {{ $money($d->precio_unitario) }}@if ((float) $d->descuento > 0) &nbsp;(-{{ $money($d->descuento) }})@endif</td>
                <td class="right">{{ $money($d->subtotal) }}</td>
            </tr>
        @endforeach
    </table>

    <div class="line"></div>
    <table>
        <tr><td>Subtotal</td><td class="right">{{ $money($venta->subtotal) }}</td></tr>
        @if ((float) $venta->descuento > 0)
            <tr><td>Descuento</td><td class="right">-{{ $money($venta->descuento) }}</td></tr>
        @endif
        <tr class="total"><td>TOTAL</td><td class="right">{{ $money($venta->total) }}</td></tr>
        <tr><td class="small">IVA incluido</td><td class="right small">{{ $money($venta->impuestos) }}</td></tr>
    </table>

    <div class="line"></div>
    <table>
        @foreach ($venta->pagos as $p)
            <tr>
                <td>{{ $metodos[$p->metodo] ?? $p->metodo }}@if ($p->referencia) <span class="small">({{ $p->referencia }})</span>@endif</td>
                <td class="right">{{ $money($p->monto) }}</td>
            </tr>
        @endforeach
        <tr><td>Recibido</td><td class="right">{{ $money($venta->pago_con) }}</td></tr>
        <tr class="bold"><td>Cambio</td><td class="right">{{ $money($venta->cambio) }}</td></tr>
    </table>

    <div class="line"></div>
    <div class="center">{{ $negocio['mensaje'] }}</div>
</body>
</html>
