<?php
// Requiere que $statsBase esté definido en el scope del archivo que lo incluye.
// Los tickets de Convivencia usan su propio ciclo de vida de estados (ver habbit_catalogo_estados_ticket()):
// se tratan como "abierto" mientras están recién creados y como "cerrado" una vez Archivados,
// y todo estado intermedio (de cualquiera de los dos flujos) cuenta como "en proceso".
$_tk_total       = count($statsBase);
$_tk_abiertos    = count(array_filter($statsBase, fn($t) => in_array($t['estado'], ['abierto', 'en_revision', 'en_revision_convivencia'], true)));
$_tk_cerrados    = count(array_filter($statsBase, fn($t) => habbit_estado_ticket_es_final($t['estado'])));
$_tk_enProceso   = $_tk_total - $_tk_abiertos - $_tk_cerrados;
$_tk_prioUrgente = count(array_filter($statsBase, fn($t) => $t['prioridad'] === 'urgente'));
$_tk_prioMedia   = count(array_filter($statsBase, fn($t) => $t['prioridad'] === 'media'));
$_tk_prioBaja    = count(array_filter($statsBase, fn($t) => $t['prioridad'] === 'baja'));
$_tk_respondidos = $_tk_enProceso + $_tk_cerrados;
$nivelResp   = $_tk_total > 0 ? round($_tk_respondidos / $_tk_total * 100)      : 0;
$pctAbiertos = $_tk_total > 0 ? round($_tk_abiertos    / $_tk_total * 100, 1)   : 0;
$pctUrgente  = $_tk_total > 0 ? round($_tk_prioUrgente / $_tk_total * 100, 1)   : 0;
$pctMedia    = $_tk_total > 0 ? round($_tk_prioMedia   / $_tk_total * 100, 1)   : 0;
$pctBaja     = $_tk_total > 0 ? round($_tk_prioBaja    / $_tk_total * 100, 1)   : 0;
$pctResp     = $_tk_total > 0 ? round($_tk_respondidos / $_tk_total * 100, 1)   : 0;

// Expone las variables calculadas al scope padre (para que los archivos que las usaban sigan funcionando)
$total       = $_tk_total;
$abiertos    = $_tk_abiertos;
$enProceso   = $_tk_enProceso;
$cerrados    = $_tk_cerrados;
$prioUrgente = $_tk_prioUrgente;
$prioMedia   = $_tk_prioMedia;
$prioBaja    = $_tk_prioBaja;
$respondidos = $_tk_respondidos;
unset($_tk_total,$_tk_abiertos,$_tk_enProceso,$_tk_cerrados,$_tk_prioUrgente,$_tk_prioMedia,$_tk_prioBaja,$_tk_respondidos);

$_kpis = [
    ['icon'=>'fa-envelope-open-text','ic'=>'text-primary',   'bg'=>'bg-blue-50',   'val'=>$abiertos,     'label'=>'Tickets abiertos',          'sub'=>$pctAbiertos.'% del total','arrow'=>false],
    ['icon'=>'fa-flag',              'ic'=>'text-red-500',   'bg'=>'bg-red-50',    'val'=>$prioUrgente,  'label'=>'Prioridad urgente',         'sub'=>$pctUrgente.'% del total', 'arrow'=>false],
    ['icon'=>'fa-circle-half-stroke','ic'=>'text-orange-500','bg'=>'bg-orange-50', 'val'=>$prioMedia,    'label'=>'Prioridad media',           'sub'=>$pctMedia.'% del total',   'arrow'=>false],
    ['icon'=>'fa-arrow-trend-down',  'ic'=>'text-success',   'bg'=>'bg-green-50',  'val'=>$prioBaja,     'label'=>'Prioridad baja',            'sub'=>$pctBaja.'% del total',    'arrow'=>false],
    ['icon'=>'fa-inbox',             'ic'=>'text-primary',   'bg'=>'bg-blue-50',   'val'=>$total,        'label'=>'Recibidos en el periodo',   'sub'=>'100% del total',          'arrow'=>false],
    ['icon'=>'fa-circle-check',      'ic'=>'text-success',   'bg'=>'bg-green-50',  'val'=>$respondidos,  'label'=>'Respondidos en el periodo', 'sub'=>$pctResp.'% del total',    'arrow'=>false],
    ['icon'=>'fa-chart-pie',         'ic'=>'text-primary',   'bg'=>'bg-blue-50',   'val'=>$nivelResp.'%','label'=>'Nivel de respuesta',        'sub'=>'Objetivo: 80%',           'arrow'=>true],
];
?>
<div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-7 gap-3 mb-6">
    <?php foreach ($_kpis as $_k): ?>
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 flex flex-col gap-1">
        <div class="w-9 h-9 rounded-xl <?= $_k['bg'] ?> flex items-center justify-center mb-1">
            <i class="fa-solid <?= $_k['icon'] ?> <?= $_k['ic'] ?> text-sm"></i>
        </div>
        <p class="text-2xl font-black text-dark leading-none"><?= $_k['val'] ?></p>
        <p class="text-xs text-slate-500 leading-tight"><?= $_k['label'] ?></p>
        <p class="text-xs text-slate-400 flex items-center gap-1">
            <?php if ($_k['arrow']): ?>
            <i class="fa-solid <?= $nivelResp >= 80 ? 'fa-arrow-up text-success' : 'fa-arrow-down text-danger' ?> text-[10px]"></i>
            <?php endif; ?>
            <?= $_k['sub'] ?>
        </p>
    </div>
    <?php endforeach; unset($_kpis, $_k); ?>
</div>
