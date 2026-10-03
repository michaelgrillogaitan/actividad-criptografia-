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
                            <tr class="hover:bg-slate-50/80 transition cursor-pointer ticket-row"
                                data-ticket="<?= htmlspecialchars(json_encode($td), ENT_QUOTES) ?>"
                                tabindex="0"
                                onclick="abrirDetalle(JSON.parse(this.dataset.ticket), this)"
                                onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();abrirDetalle(JSON.parse(this.dataset.ticket),this)}">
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
