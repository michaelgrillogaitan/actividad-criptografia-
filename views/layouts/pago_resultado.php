<?php
/**
 * Página a la que Wompi devuelve al titular después de pagar (routes/wompi_retorno.php).
 * Es independiente, sin menú ni sesión: en esa petición la cookie de sesión no viaja.
 *
 * Espera, de WompiController::retorno():
 *   $pago      → el intento con su concepto y es_reserva (TransaccionWompiModel::getDetalle()), o null
 *   $id        → id de la transacción en Wompi ('' si no llegó uno válido)
 *   $refrescar → dirección a la que recargar sola mientras el pago sigue en proceso, o null
 */
$estado   = $pago['estado'] ?? '';
$aplicada = !empty($pago['aplicada']);
$reserva  = $pago && !empty($pago['es_reserva']);

// [ícono, clases del círculo, título, mensaje]
[$icono, $circulo, $titulo, $mensaje] = match (true) {
    $estado === 'aprobada' && $aplicada => [
        'fa-circle-check', 'bg-green-100 text-green-600', '¡Pago aprobado!',
        $reserva
            ? 'Tu reserva quedó confirmada. El código para presentar en portería está en «Reservas» y en tu correo.'
            : 'Tu pago ya quedó aplicado a la factura. Te enviamos el comprobante al correo.',
    ],
    $estado === 'aprobada' => [
        'fa-triangle-exclamation', 'bg-yellow-100 text-yellow-600', 'Pago recibido',
        'Recibimos tu pago, pero no se aplicó a la factura. La administración revisará tu caso: '
            . 'conserva el número de la transacción.',
    ],
    $estado === 'rechazada' => [
        'fa-circle-xmark', 'bg-red-100 text-red-600', 'El pago no fue aprobado',
        'No se hizo ningún cobro. Puedes intentarlo de nuevo desde tu estado de cuenta.',
    ],
    $estado === 'anulada' => [
        'fa-circle-xmark', 'bg-red-100 text-red-600', 'El pago fue anulado',
        'La transacción se anuló y no quedó aplicada. Puedes intentarlo de nuevo desde tu estado de cuenta.',
    ],
    $estado === 'error' => [
        'fa-circle-xmark', 'bg-red-100 text-red-600', 'No se pudo procesar el pago',
        'El medio de pago reportó un error y no se hizo ningún cobro. Inténtalo de nuevo en unos minutos.',
    ],
    $id !== '' => [
        'fa-spinner fa-spin', 'bg-blue-100 text-blue-600', 'Tu pago está en proceso',
        'El banco todavía lo está confirmando. Puedes cerrar esta página: en cuanto se apruebe, '
            . 'el pago se aplica solo y te llega un correo.',
    ],
    default => [
        'fa-circle-question', 'bg-slate-100 text-slate-500', 'No encontramos el pago',
        'Esta dirección no corresponde a ningún pago. Revisa tu estado de cuenta.',
    ],
};

$destino = ($reserva && $aplicada)
    ? ['views/titular/reservas.php', 'Ver mis reservas']
    : ['views/titular/estado_cuenta.php', 'Ir a mi estado de cuenta'];

include_once __DIR__ . '/../auth/_cabecera.php';
// Sin <meta> de CSRF: esta página no tiene sesión ni formularios.
habbit_vista_cabecera_auth('Resultado del pago – Habbit', false);
?>
<?php if ($refrescar): ?>
    <meta http-equiv="refresh" content="5;url=<?= htmlspecialchars($refrescar) ?>">
<?php endif; ?>
    <?= habbit_css_tailwind() ?>

</head>
<body class="login-bg min-h-screen flex items-center justify-center p-4">

    <div class="w-full max-w-md">
        <div class="card-login p-8">

            <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4 <?= $circulo ?>">
                <i class="fa-solid <?= $icono ?> text-3xl"></i>
            </div>

            <h1 class="text-2xl font-bold text-dark text-center mb-2"><?= $titulo ?></h1>
            <p class="text-slate-500 text-sm text-center mb-6"><?= $mensaje ?></p>

            <?php if ($estado === 'aprobada' && !$aplicada && !empty($pago['detalle'])): ?>
            <p class="bg-yellow-50 border border-yellow-200 text-yellow-800 rounded-xl px-4 py-3 mb-5 text-sm">
                <?= htmlspecialchars($pago['detalle']) ?>
            </p>
            <?php endif; ?>

            <?php if ($pago): ?>
            <table class="w-full text-sm mb-6">
                <tr class="border-t border-slate-100">
                    <th scope="row" class="py-2 pr-3 text-left font-normal text-slate-500">Valor</th>
                    <td class="py-2 text-right font-bold text-dark">$<?= number_format($pago['monto_centavos'] / 100, 0, ',', '.') ?></td>
                </tr>
                <?php if (!empty($pago['costo_centavos'])): ?>
                <tr class="border-t border-slate-100">
                    <th scope="row" class="py-2 pr-3 text-left font-normal text-slate-500">Incluye costo de transacción</th>
                    <td class="py-2 text-right text-dark">$<?= number_format($pago['costo_centavos'] / 100, 0, ',', '.') ?></td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($pago['concepto'])): ?>
                <tr class="border-t border-slate-100">
                    <th scope="row" class="py-2 pr-3 text-left font-normal text-slate-500">Concepto</th>
                    <td class="py-2 text-right text-dark"><?= htmlspecialchars($pago['concepto']) ?></td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($pago['factura_id'])): ?>
                <tr class="border-t border-slate-100">
                    <th scope="row" class="py-2 pr-3 text-left font-normal text-slate-500">Factura</th>
                    <td class="py-2 text-right text-dark">Orden # <?= str_pad((string) $pago['factura_id'], 6, '0', STR_PAD_LEFT) ?></td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($pago['metodo'])): ?>
                <tr class="border-t border-slate-100">
                    <th scope="row" class="py-2 pr-3 text-left font-normal text-slate-500">Medio de pago</th>
                    <td class="py-2 text-right text-dark"><?= htmlspecialchars(WompiService::etiquetaMetodo($pago['metodo'])) ?></td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($pago['wompi_id'])): ?>
                <tr class="border-t border-slate-100">
                    <th scope="row" class="py-2 pr-3 text-left font-normal text-slate-500">Transacción</th>
                    <td class="py-2 text-right text-dark font-mono text-xs break-all"><?= htmlspecialchars($pago['wompi_id']) ?></td>
                </tr>
                <?php endif; ?>
            </table>
            <?php endif; ?>

            <?php if ($refrescar): ?>
            <p class="text-center text-xs text-slate-400 mb-4">
                <i class="fa-solid fa-rotate mr-1"></i>Esta página se actualiza sola cada 5 segundos.
            </p>
            <?php endif; ?>

            <a href="<?= BASE_URL . $destino[0] ?>" class="btn-primary">
                <i class="fa-solid fa-arrow-right text-sm"></i>
                <?= $destino[1] ?>
            </a>

            <p class="text-center text-xs text-slate-400 mt-6">
                <i class="fa-solid fa-lock mr-1"></i>Pago procesado por Wompi · © <?= date('Y') ?> Habbit
            </p>
        </div>
    </div>

</body>
</html>
