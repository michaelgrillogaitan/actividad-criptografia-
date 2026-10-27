<?php
// Primera parte de una fila del listado de solicitudes: de # a Estado. Cada vista agrega
// después sus columnas propias (Asignado a / Estado designado por admin) y cierra con
// _fila_solicitud_fin.php.
// Espera, del foreach de la vista: $t (la solicitud), $td (su JSON para el panel),
// $prioBadge/$prioLabel y $estadoBadge/$estadoLabel. Se llama en cada vuelta del foreach.
// Se carga con include_once y se llama a habbit_vista_fila_solicitud_inicio() en cada uso: antes era un partial que
// se incluía con include dentro de un bucle (SonarQube pide include_once, y con
// include_once un partial solo se pintaría la primera vez).
if (!function_exists('habbit_vista_fila_solicitud_inicio')) {
    function habbit_vista_fila_solicitud_inicio(array $t, array $td, string $prioBadge, string $prioLabel, string $estadoBadge, string $estadoLabel): void
    {
?>
                            <?php // El clic en la fila lo atiende assets/js/solicitudes.js; con teclado se
                                  // abre con el botón «Abrir» de la última celda, que es nativo. ?>
                            <tr class="hover:bg-slate-50/80 transition cursor-pointer ticket-row"
                                data-ticket="<?= htmlspecialchars(json_encode($td), ENT_QUOTES) ?>">
                                <td class="px-4 py-3 font-semibold text-primary text-sm">#<?= $t['id'] ?></td>
                                <td class="px-4 py-3">
                                    <span class="text-xs bg-slate-100 text-slate-600 px-2 py-0.5 rounded-full font-medium">
                                        <?= htmlspecialchars($t['categoria']) ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-dark text-sm max-w-[150px] truncate"
                                       title="<?= htmlspecialchars($t['titulo']) ?>">
                                        <?= htmlspecialchars($t['titulo']) ?>
                                    </p>
                                </td>
                                <td class="px-4 py-3 text-slate-600 text-sm">
                                    <?= htmlspecialchars($t['creador_nombre'] . ' ' . $t['creador_apellido']) ?>
                                    <?php if (!empty($t['creador_apto'])): ?>
                                    <span class="block text-[11px] text-slate-400">
                                        <?= htmlspecialchars(($t['creador_torre'] ?? '') . ' · Apto ' . $t['creador_apto']) ?>
                                    </span>
                                    <?php endif; ?>
                                    <?php // Unidad señalada como «posible implicado» (la pone el celador o el titular al
                                          // radicar, o el staff según el caso). Lleva su ícono para no confundirla con
                                          // la unidad de quien radica, que es la línea de arriba.
                                    if (!empty($t['implicado_apto'])): ?>
                                    <span class="block text-[11px] text-slate-500 whitespace-nowrap" title="Posible implicado">
                                        <i class="fa-solid fa-house-circle-exclamation text-amber-400 mr-0.5"></i><span class="sr-only">Posible implicado: </span><?= htmlspecialchars(trim(($t['implicado_torre'] ?? '') . ' · Apto ' . $t['implicado_apto'])) ?>
                                    </span>
                                    <?php endif; ?>
                                    <?php // Antecedentes de quien radicó (los mismos del detalle): llamados de atención
                                          // vigentes, solo si es titular, y solicitudes radicadas en total.
                                    $ant = habbit_sol_antecedentes((int) ($t['creado_por'] ?? 0));
                                    $nSol = $ant['solicitudes']; ?>
                                    <span class="block text-[11px] mt-0.5 whitespace-nowrap">
                                        <?php if (($t['creador_rol'] ?? '') === 'titular'): ?>
                                        <?php if ($ant['llamados'] > 0): ?>
                                        <span class="text-red-600 font-semibold"><i class="fa-solid fa-triangle-exclamation mr-0.5"></i><?= $ant['llamados'] ?> <?= $ant['llamados'] === 1 ? 'llamado' : 'llamados' ?></span>
                                        <?php else: ?>
                                        <span class="text-slate-400">Sin llamados</span>
                                        <?php endif; ?>
                                        <span class="text-slate-300">·</span>
                                        <?php endif; ?>
                                        <span class="text-slate-400"><?= $nSol ?> <?= $nSol === 1 ? 'solicitud' : 'solicitudes' ?></span>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span class="<?= $prioBadge ?> text-xs font-semibold px-2.5 py-1 rounded-full">
                                        <?= $prioLabel ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span class="<?= $estadoBadge ?> text-xs font-semibold px-2.5 py-1 rounded-full">
                                        <?= $estadoLabel ?>
                                    </span>
                                </td>
<?php
    }
}
